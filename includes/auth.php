<?php // stakeholders/includes/auth.php — sign-in, permissions, guard and change log
//
// Access layers:
//   .htaccess password  read everything (unchanged)
//   signed in           plus edit your own person record; create organisations and projects
//   admin of org/project plus edit it and the links to it (roles, funding, tags); grant the same to others
//   superadmin          everything; grant superadmin
//
// Settings live in auth_config.php next to config.php (not in git). See auth_config.example.php.

function auth_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $file = dirname(__DIR__) . '/auth_config.php';
        $cfg  = is_readable($file) ? (require $file) : [];
        if (!is_array($cfg)) $cfg = [];
        $cfg += [
            'enforce'   => false,
            'base_url'  => 'https://stroke.logicalmodel.net/stakeholders',
            'providers' => [],
            'mail'      => [],
        ];
    }
    return $cfg;
}

function auth_enforced(): bool {
    return !empty(auth_config()['enforce']);
}

function auth_url(string $path): string {
    return rtrim(auth_config()['base_url'], '/') . '/' . ltrim($path, '/');
}

/* ---------- Current user ---------- */

function current_user(): ?array {
    global $pdo;
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) session_start();
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid > 0 && $pdo instanceof PDO) {
        $stmt = $pdo->prepare('SELECT u.*, p.full_name FROM users u LEFT JOIN persons p ON p.person_id = u.person_id WHERE u.user_id = ?');
        $stmt->execute([$uid]);
        $cache = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($cache === null) unset($_SESSION['uid']);
    }
    return $cache;
}

function current_user_id(): int {
    $u = current_user();
    return $u ? (int)$u['user_id'] : 0;
}

function user_label(?array $u): string {
    if (!$u) return '';
    return (string)($u['full_name'] ?: ($u['display_name'] ?: 'Signed in'));
}

function is_superadmin(?array $u = null): bool {
    $u = $u ?? current_user();
    return $u && (int)$u['is_superadmin'] === 1;
}

/* ---------- Permission rules ---------- */

function person_is_claimed(PDO $pdo, int $personId): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE person_id = ?');
    $stmt->execute([$personId]);
    return (bool)$stmt->fetchColumn();
}

function can_edit_person(PDO $pdo, int $personId): bool {
    $u = current_user();
    if (!$u) return false;
    if (is_superadmin($u)) return true;
    if ((int)$u['person_id'] === $personId) return true;
    // The creator can fix the record until the person signs in for the first time
    $stmt = $pdo->prepare('SELECT created_by_user_id FROM persons WHERE person_id = ?');
    $stmt->execute([$personId]);
    $creator = (int)$stmt->fetchColumn();
    return $creator === (int)$u['user_id'] && !person_is_claimed($pdo, $personId);
}

function can_delete_person(PDO $pdo, int $personId): bool {
    $u = current_user();
    if (!$u) return false;
    if (is_superadmin($u)) return true;
    $stmt = $pdo->prepare('SELECT created_by_user_id FROM persons WHERE person_id = ?');
    $stmt->execute([$personId]);
    return (int)$stmt->fetchColumn() === (int)$u['user_id'] && !person_is_claimed($pdo, $personId);
}

function is_org_admin(PDO $pdo, int $orgId): bool {
    $u = current_user();
    if (!$u || $orgId <= 0) return false;
    if (is_superadmin($u)) return true;
    $stmt = $pdo->prepare('SELECT 1 FROM user_org_admins WHERE user_id = ? AND organisation_id = ?');
    $stmt->execute([(int)$u['user_id'], $orgId]);
    return (bool)$stmt->fetchColumn();
}

function is_project_admin(PDO $pdo, int $projectId): bool {
    $u = current_user();
    if (!$u || $projectId <= 0) return false;
    if (is_superadmin($u)) return true;
    $stmt = $pdo->prepare('SELECT 1 FROM user_project_admins WHERE user_id = ? AND project_id = ?');
    $stmt->execute([(int)$u['user_id'], $projectId]);
    return (bool)$stmt->fetchColumn();
}

/** True if the current user is admin of anything (used to decide whether to show "add role" forms). */
function has_any_admin_scope(PDO $pdo): bool {
    $u = current_user();
    if (!$u) return false;
    if (is_superadmin($u)) return true;
    $stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM user_org_admins WHERE user_id = ?) + (SELECT COUNT(*) FROM user_project_admins WHERE user_id = ?)');
    $stmt->execute([(int)$u['user_id'], (int)$u['user_id']]);
    return (int)$stmt->fetchColumn() > 0;
}

function can_edit_entity(PDO $pdo, string $type, int $id): bool {
    switch ($type) {
        case 'person':       return can_edit_person($pdo, $id);
        case 'organisation': return is_org_admin($pdo, $id);
        case 'project':      return is_project_admin($pdo, $id);
        default:             return is_superadmin();
    }
}

/* ---------- Central guard for every edit page ---------- */

function auth_row(PDO $pdo, string $sql, int $id): ?array {
    if ($id <= 0) return null;
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Works out, for the page being run, whether the current user may use it.
 * Returns [allowed(bool), reason(string), entity_type, entity_id, table, pk] or null if the page isn't an edit page.
 */
function auth_check_page(PDO $pdo, string $script): ?array {
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $g = function (string $k) { return (int)($_GET[$k] ?? 0); };
    $p = function (string $k) { return (int)($_POST[$k] ?? 0); };
    $signedIn = current_user() !== null;

    switch ($script) {
        case 'person_form.php':
            $id = $g('id');
            if ($id > 0) return [can_edit_person($pdo, $id), 'Only this person, their record\'s creator before they sign in, or a superadmin can edit these details.', 'person', $id, 'persons', 'person_id'];
            return [$signedIn, 'Sign in to add a person.', 'person', 0, 'persons', 'person_id'];

        case 'person_delete.php':
            $id = $p('id');
            return [can_delete_person($pdo, $id), 'Only a superadmin can delete a person who has signed in.', 'person', $id, 'persons', 'person_id'];

        case 'organisation_form.php':
            $id = $g('id');
            if ($id > 0) return [is_org_admin($pdo, $id), 'Only this organisation\'s admins or a superadmin can edit it.', 'organisation', $id, 'organisations', 'organisation_id'];
            return [$signedIn, 'Sign in to add an organisation.', 'organisation', 0, 'organisations', 'organisation_id'];

        case 'project_form.php':
            $id = $g('id');
            if ($id > 0) return [is_project_admin($pdo, $id), 'Only this project\'s admins or a superadmin can edit it.', 'project', $id, 'projects', 'project_id'];
            return [$signedIn, 'Sign in to add a project.', 'project', 0, 'projects', 'project_id'];

        case 'organisation_delete.php':
            return [is_superadmin(), 'Only a superadmin can delete an organisation.', 'organisation', $p('id'), 'organisations', 'organisation_id'];
        case 'project_delete.php':
            return [is_superadmin(), 'Only a superadmin can delete a project.', 'project', $p('id'), 'projects', 'project_id'];

        case 'person_org_role_form.php':
        case 'person_org_role_delete.php':
            $id  = $script === 'person_org_role_delete.php' ? $p('id') : $g('id');
            $row = auth_row($pdo, 'SELECT organisation_id FROM person_organisation_roles WHERE person_org_role_id = ?', $id);
            $orgs = [];
            if ($row) $orgs[] = (int)$row['organisation_id'];
            if ($post && $p('organisation_id')) $orgs[] = $p('organisation_id');
            if (!$post && !$row) {
                $pre = $g('organisation_id') ?: $g('orgid');
                if ($pre) $orgs[] = $pre;
                else return [has_any_admin_scope($pdo), 'Sign in as an organisation admin to add roles.', 'person_org_role', $id, 'person_organisation_roles', 'person_org_role_id'];
            }
            $ok = (bool)$orgs;
            foreach ($orgs as $o) $ok = $ok && is_org_admin($pdo, $o);
            return [$ok, 'Only that organisation\'s admins or a superadmin can change who is linked to it.', 'person_org_role', $id, 'person_organisation_roles', 'person_org_role_id'];

        case 'person_project_role_form.php':
        case 'person_project_role_delete.php':
            $id  = $script === 'person_project_role_delete.php' ? $p('id') : $g('id');
            $row = auth_row($pdo, 'SELECT project_id FROM person_project_roles WHERE person_project_role_id = ?', $id);
            $projs = [];
            if ($row) $projs[] = (int)$row['project_id'];
            if ($post && $p('project_id')) $projs[] = $p('project_id');
            if (!$post && !$row) {
                if ($g('project_id')) $projs[] = $g('project_id');
                else return [has_any_admin_scope($pdo), 'Sign in as a project admin to add roles.', 'person_project_role', $id, 'person_project_roles', 'person_project_role_id'];
            }
            $ok = (bool)$projs;
            foreach ($projs as $x) $ok = $ok && is_project_admin($pdo, $x);
            return [$ok, 'Only that project\'s admins or a superadmin can change who is linked to it.', 'person_project_role', $id, 'person_project_roles', 'person_project_role_id'];

        case 'project_funding_form.php':
        case 'project_funding_delete.php':
            $id  = $script === 'project_funding_delete.php' ? $p('id') : $g('id');
            $row = auth_row($pdo, 'SELECT project_id FROM project_funding WHERE project_funding_id = ?', $id);
            $projs = [];
            if ($row) $projs[] = (int)$row['project_id'];
            if ($post && $p('project_id')) $projs[] = $p('project_id');
            if (!$post && !$row) {
                if ($g('projectid')) $projs[] = $g('projectid');
                else return [has_any_admin_scope($pdo), 'Sign in as a project admin to add funding.', 'project_funding', $id, 'project_funding', 'project_funding_id'];
            }
            $ok = (bool)$projs;
            foreach ($projs as $x) $ok = $ok && is_project_admin($pdo, $x);
            return [$ok, 'Only that project\'s admins or a superadmin can change its funding.', 'project_funding', $id, 'project_funding', 'project_funding_id'];

        case 'entity_domain_form.php':
        case 'entity_domain_delete.php':
            $id  = $script === 'entity_domain_delete.php' ? $p('id') : $g('id');
            $row = auth_row($pdo, 'SELECT entity_type, entity_id FROM entity_domains WHERE entity_domain_id = ?', $id);
            $targets = [];
            if ($row) $targets[] = [$row['entity_type'], (int)$row['entity_id']];
            if ($post && !empty($_POST['entity_type'])) $targets[] = [(string)$_POST['entity_type'], $p('entity_id')];
            if (!$post && !$row && !empty($_GET['entitytype'])) $targets[] = [(string)$_GET['entitytype'], $g('entityid')];
            if (!$targets) return [is_superadmin(), 'Only a superadmin can do this.', 'entity_domain', $id, 'entity_domains', 'entity_domain_id'];
            $ok = true;
            foreach ($targets as $t) $ok = $ok && can_edit_entity($pdo, $t[0], $t[1]);
            return [$ok, 'Only someone who can edit that record can change its domain tags.', 'entity_domain', $id, 'entity_domains', 'entity_domain_id'];

        case 'domain_form.php':
        case 'domain_delete.php':
            $id = $script === 'domain_delete.php' ? $p('id') : $g('id');
            return [is_superadmin(), 'Only a superadmin can change the list of domains.', 'domain', $id, 'domains', 'domain_id'];
        case 'framework_form.php':
        case 'framework_delete.php':
            $id = $script === 'framework_delete.php' ? $p('id') : $g('id');
            return [is_superadmin(), 'Only a superadmin can change frameworks.', 'framework', $id, 'frameworks', 'framework_id'];
        case 'funding_scheme_form.php':
        case 'funding_scheme_delete.php':
            $id = $script === 'funding_scheme_delete.php' ? $p('id') : $g('id');
            return [is_superadmin(), 'Only a superadmin can change funding schemes.', 'funding_scheme', $id, 'funding_schemes', 'funding_scheme_id'];

        // Maintenance scripts left by Cursor
        case 'run_db_deploy.php':
        case 'fixphpstatmentnamesscripts.php':
        case 'errorlist.php':
        case 'ShowTABLES.php':
        case 'debug.php':
            return [is_superadmin(), 'Only a superadmin can run maintenance scripts.', null, 0, null, null];
    }
    return null;
}

/** Runs on every page (from helpers.php). Blocks or flags edit pages, and logs saved edits. */
function auth_guard(PDO $pdo): void {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $check  = auth_check_page($pdo, $script);
    if ($check === null) return;
    [$allowed, $reason, $etype, $eid, $table, $pk] = $check;

    $GLOBALS['AUTH_PAGE_ALLOWED'] = $allowed;
    $GLOBALS['AUTH_PAGE_REASON']  = $reason;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        edit_log_begin($pdo, $script, $etype, (int)$eid, $table, $pk, $allowed);
    }
    if (!$allowed && auth_enforced()) {
        auth_refuse($reason);
    }
}

function auth_refuse(string $reason): void {
    http_response_code(403);
    $pageTitle   = 'Not allowed';
    $breadcrumbs = [['label' => 'Not allowed']];
    require dirname(__DIR__) . '/includes/header.php';
    echo '<div class="page-header"><h1>You can\'t change this</h1></div>';
    echo '<div class="alert alert-warning">' . h($reason) . '</div>';
    if (!current_user()) {
        echo '<p><a class="btn btn-primary" href="login.php?next=' . h(urlencode($_SERVER['REQUEST_URI'] ?? '')) . '">Sign in</a></p>';
    } else {
        echo '<p>You\'re signed in as ' . h(user_label(current_user())) . '. Ask one of the record\'s admins, or a superadmin, to make the change or to make you an admin.</p>';
    }
    echo '<p><a href="help.php#permissions">Who can change what</a> · <a href="javascript:history.back()">Go back</a></p>';
    require dirname(__DIR__) . '/includes/footer.php';
    exit;
}

/** Banner for test mode, shown at the top of edit pages the user wouldn't be allowed to use. */
function auth_test_mode_banner(): string {
    if (auth_enforced()) return '';
    if (!isset($GLOBALS['AUTH_PAGE_ALLOWED']) || $GLOBALS['AUTH_PAGE_ALLOWED']) return '';
    return '<div class="alert alert-info">Test mode: once sign-in is switched on, this page will be refused. ' . h($GLOBALS['AUTH_PAGE_REASON']) . ' <a href="help.php#test-mode">What is test mode?</a></div>';
}

/* ---------- Change log ---------- */

function edit_log_begin(PDO $pdo, string $page, ?string $etype, int $eid, ?string $table, ?string $pk, bool $allowed): void {
    $before = null;
    if ($table && $pk && $eid > 0) {
        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE `$pk` = ?");
        $stmt->execute([$eid]);
        $before = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $isDelete = substr($page, -11) === '_delete.php';
    $action   = $isDelete ? 'delete' : ($eid > 0 ? 'update' : 'create');
    $uid      = current_user_id() ?: null;
    register_shutdown_function(function () use ($pdo, $page, $etype, $eid, $table, $pk, $allowed, $before, $action, $uid) {
        try {
            $after = null;
            $id    = $eid;
            if ($action === 'create' && $table) {
                // The page redirects to the new record's page; read its id from there
                $detail = ['persons' => 'person_detail.php', 'organisations' => 'organisation_detail.php', 'projects' => 'project_detail.php'][$table] ?? null;
                foreach (headers_list() as $hdr) {
                    if ($detail && stripos($hdr, 'Location:') === 0 && preg_match('/' . preg_quote($detail, '/') . '\?id=(\d+)/', $hdr, $m)) {
                        $id = (int)$m[1];
                    }
                }
                if (!$id && !$detail) $id = (int)$pdo->lastInsertId();
            }
            if ($action !== 'delete' && $table && $pk && $id > 0) {
                $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE `$pk` = ?");
                $stmt->execute([$id]);
                $after = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if ($action !== 'delete' && $after == $before) return; // nothing changed (form shown with errors, say)
            $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, allowed, before_json, after_json) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$uid, $page, $etype, $id ?: null, $action, $allowed ? 1 : 0,
                           $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
                           $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : null]);
            // A new person, organisation or project: record its creator, and make them admin of what they made
            if ($action === 'create' && $uid && $id > 0) {
                if ($table === 'persons') {
                    $pdo->prepare('UPDATE persons SET created_by_user_id = ? WHERE person_id = ? AND created_by_user_id IS NULL')->execute([$uid, $id]);
                } elseif ($table === 'organisations') {
                    $pdo->prepare('INSERT IGNORE INTO user_org_admins (user_id, organisation_id, granted_by) VALUES (?,?,?)')->execute([$uid, $id, $uid]);
                } elseif ($table === 'projects') {
                    $pdo->prepare('INSERT IGNORE INTO user_project_admins (user_id, project_id, granted_by) VALUES (?,?,?)')->execute([$uid, $id, $uid]);
                }
            }
        } catch (Throwable $e) {
            error_log('edit_log: ' . $e->getMessage());
        }
    });
}

/* ---------- CSRF for the new sign-in and admin forms ---------- */

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('This form has expired. Go back, reload the page and try again.');
    }
}

/* ---------- Signing in ---------- */

function random_token(): string {
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

function http_post_form(string $url, array $fields, array $headers = []): ?array {
    $headers[] = 'Accept: application/json';
    $headers[] = 'User-Agent: SIG-Stakeholder-Database/1.0';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    return is_array($data) ? $data : null;
}

function provider_settings(): array {
    return [
        'orcid' => [
            'label'     => 'ORCID',
            'authorize' => 'https://orcid.org/oauth/authorize',
            'token'     => 'https://orcid.org/oauth/token',
            'scope'     => '/authenticate',
            'userinfo'  => null,
        ],
        'google' => [
            'label'     => 'Google',
            'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token'     => 'https://oauth2.googleapis.com/token',
            'scope'     => 'openid email profile',
            'userinfo'  => 'https://openidconnect.googleapis.com/v1/userinfo',
        ],
        'linkedin' => [
            'label'     => 'LinkedIn',
            'authorize' => 'https://www.linkedin.com/oauth/v2/authorization',
            'token'     => 'https://www.linkedin.com/oauth/v2/accessToken',
            'scope'     => 'openid profile email',
            'userinfo'  => 'https://api.linkedin.com/v2/userinfo',
        ],
    ];
}

/** Providers that have credentials in auth_config.php. */
function enabled_providers(): array {
    $out = [];
    foreach (provider_settings() as $key => $s) {
        $c = auth_config()['providers'][$key] ?? [];
        if (!empty($c['client_id']) && !empty($c['client_secret'])) $out[$key] = $s + $c;
    }
    return $out;
}

/**
 * Finishes any sign-in. Finds or creates the user, attaches the login, claims a person record where it can.
 * $verifiedEmail: an address the provider has confirmed belongs to them (or null).
 */
function finish_login(PDO $pdo, string $provider, string $subject, ?string $verifiedEmail, ?string $name, ?string $orcid = null): int {
    $verifiedEmail = $verifiedEmail ? strtolower(trim($verifiedEmail)) : null;

    $stmt = $pdo->prepare('SELECT user_id FROM user_logins WHERE provider = ? AND provider_subject = ?');
    $stmt->execute([$provider, $subject]);
    $uid = (int)$stmt->fetchColumn();

    // Already signed in another way: add this login to the same user
    if (!$uid && current_user_id()) $uid = current_user_id();

    // A personal invite claims a specific person record
    $invitePerson = 0;
    if (!empty($_SESSION['invite_token'])) {
        $stmt = $pdo->prepare('SELECT invite_id, person_id FROM user_invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute([hash('sha256', $_SESSION['invite_token'])]);
        if ($inv = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $invitePerson = (int)$inv['person_id'];
            $pdo->prepare('UPDATE user_invites SET used_at = NOW() WHERE invite_id = ?')->execute([$inv['invite_id']]);
        }
        unset($_SESSION['invite_token']);
    }

    // Otherwise match a person record: verified ORCID iD, then a verified email that matches exactly one person
    $matchPerson = $invitePerson;
    if (!$matchPerson && $orcid) {
        $stmt = $pdo->prepare('SELECT person_id FROM persons WHERE orcid = ?');
        $stmt->execute([$orcid]);
        $matchPerson = (int)$stmt->fetchColumn();
    }
    if (!$matchPerson && $verifiedEmail) {
        $stmt = $pdo->prepare('SELECT person_id FROM persons WHERE LOWER(TRIM(email)) = ?');
        $stmt->execute([$verifiedEmail]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($rows) === 1) $matchPerson = (int)$rows[0];
    }

    if (!$uid && $matchPerson) {
        // The person may already have a user (for example the first superadmin, set up in the database)
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE person_id = ?');
        $stmt->execute([$matchPerson]);
        $uid = (int)$stmt->fetchColumn();
    }
    if (!$uid) {
        $pdo->prepare('INSERT INTO users (display_name) VALUES (?)')->execute([$name ?: $verifiedEmail]);
        $uid = (int)$pdo->lastInsertId();
    }

    // Claim the matched person if this user hasn't got one and nobody else has claimed it
    if ($matchPerson) {
        $stmt = $pdo->prepare('SELECT person_id FROM users WHERE user_id = ?');
        $stmt->execute([$uid]);
        if (!$stmt->fetchColumn() && !person_is_claimed($pdo, $matchPerson)) {
            $pdo->prepare('UPDATE users SET person_id = ? WHERE user_id = ?')->execute([$matchPerson, $uid]);
        }
    }

    $pdo->prepare('INSERT INTO user_logins (user_id, provider, provider_subject, email, last_used_at) VALUES (?,?,?,?,NOW())
                   ON DUPLICATE KEY UPDATE last_used_at = NOW(), email = COALESCE(VALUES(email), email)')
        ->execute([$uid, $provider, $subject, $verifiedEmail]);
    $pdo->prepare('UPDATE users SET last_login_at = NOW(), display_name = COALESCE(display_name, ?) WHERE user_id = ?')
        ->execute([$name ?: $verifiedEmail, $uid]);

    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    return $uid;
}

function after_login_redirect(): void {
    $next = $_SESSION['login_next'] ?? '';
    unset($_SESSION['login_next']);
    // Only ever return to a page on this site
    if (!is_string($next) || $next === '' || $next[0] !== '/' || strpos($next, '//') === 0) {
        global $pdo;
        $stmt = $pdo->prepare('SELECT person_id FROM users WHERE user_id = ?');
        $stmt->execute([(int)($_SESSION['uid'] ?? 0)]);
        $pid  = (int)$stmt->fetchColumn();
        $next = $pid ? 'person_detail.php?id=' . $pid : 'account.php';
    }
    header('Location: ' . $next);
    exit;
}

/* ---------- Email ---------- */

function send_email(string $to, string $subject, string $text): bool {
    $m = auth_config()['mail'];
    $mailer = $m['mailer_file'] ?? '';
    $cfgFile = $m['config_file'] ?? '';
    if ($mailer && $cfgFile && is_readable($mailer) && is_readable($cfgFile)) {
        require_once $mailer;
        $cfg = require $cfgFile;
        if (is_array($cfg) && function_exists('sig_send_mail')) {
            if (!empty($m['from_name']))  $cfg['mail']['from_name']  = $m['from_name'];
            if (!empty($m['from_email'])) $cfg['mail']['from_email'] = $m['from_email'];
            $r = sig_send_mail($cfg, $to, $subject, $text);
            if (!$r['ok']) error_log('send_email: ' . $r['error']);
            return $r['ok'];
        }
    }
    $from = $m['from_email'] ?? 'noreply@logicalmodel.net';
    return @mail($to, $subject, $text, 'From: ' . $from . "\r\nContent-Type: text/plain; charset=UTF-8");
}

/* ---------- Admin panels shown on organisation and project pages ---------- */

function all_users(PDO $pdo): array {
    return $pdo->query('SELECT u.user_id, COALESCE(p.full_name, u.display_name, CONCAT("User ", u.user_id)) AS label
                        FROM users u LEFT JOIN persons p ON p.person_id = u.person_id ORDER BY label')->fetchAll(PDO::FETCH_ASSOC);
}

/** $kind is 'organisation' or 'project'. */
function render_admin_panel(PDO $pdo, string $kind, int $id): string {
    $isOrg = $kind === 'organisation';
    $table = $isOrg ? 'user_org_admins' : 'user_project_admins';
    $col   = $isOrg ? 'organisation_id' : 'project_id';
    $stmt = $pdo->prepare("SELECT u.user_id, COALESCE(p.full_name, u.display_name) AS label, p.person_id
                           FROM $table a JOIN users u ON u.user_id = a.user_id LEFT JOIN persons p ON p.person_id = u.person_id
                           WHERE a.$col = ? ORDER BY label");
    $stmt->execute([$id]);
    $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $canManage = $isOrg ? is_org_admin($pdo, $id) : is_project_admin($pdo, $id);
    $back = $_SERVER['REQUEST_URI'] ?? '';

    $out  = '<div class="rel-section"><h2>Admins <span class="rel-count">' . count($admins) . '</span></h2>';
    $out .= '<p class="field-hint">Admins can edit this ' . $kind . ' and who is linked to it, and can make others admin. Superadmins can always edit. <a href="help.php#admins">More about admins</a>.</p>';
    if ($admins) {
        $out .= '<ul class="admin-list">';
        foreach ($admins as $a) {
            $name = $a['person_id'] ? '<a href="person_detail.php?id=' . (int)$a['person_id'] . '">' . h($a['label']) . '</a>' : h($a['label']);
            $out .= '<li>' . $name;
            if ($canManage) {
                $out .= '<form method="POST" action="admin_action.php" style="display:inline">' . csrf_field()
                      . '<input type="hidden" name="action" value="revoke_' . ($isOrg ? 'org' : 'project') . '_admin">'
                      . '<input type="hidden" name="' . $col . '" value="' . $id . '">'
                      . '<input type="hidden" name="user_id" value="' . (int)$a['user_id'] . '">'
                      . '<input type="hidden" name="back" value="' . h($back) . '">'
                      . '<button class="btn btn-sm btn-ghost" onclick="return confirm(\'Remove this admin?\')">Remove</button></form>';
            }
            $out .= '</li>';
        }
        $out .= '</ul>';
    } else {
        $out .= '<div class="empty">No admins yet.</div>';
    }
    if ($canManage) {
        $out .= '<form method="POST" action="admin_action.php" class="search-bar">' . csrf_field()
              . '<input type="hidden" name="action" value="grant_' . ($isOrg ? 'org' : 'project') . '_admin">'
              . '<input type="hidden" name="' . $col . '" value="' . $id . '">'
              . '<input type="hidden" name="back" value="' . h($back) . '">'
              . '<select name="user_id" required><option value="">Add an admin…</option>';
        foreach (all_users($pdo) as $u) {
            $out .= '<option value="' . (int)$u['user_id'] . '">' . h($u['label']) . '</option>';
        }
        $out .= '</select> <button class="btn btn-sm btn-secondary">Add</button></form>'
              . '<p class="field-hint">Only people who have signed in at least once appear in this list. To bring someone in, use "Invite to sign in" on their page.</p>';
    }
    return $out . '</div>';
}

/** Sign-in status and invite button for a person's page. */
function render_person_signin_panel(PDO $pdo, int $personId, ?string $email): string {
    $me = current_user();
    $claimed = person_is_claimed($pdo, $personId);
    $out = '<div class="rel-section"><h2>Sign-in <a class="help-link" href="help.php#invites">?</a></h2>';
    if ($me && (int)$me['person_id'] === $personId) {
        return $out . '<p>This is your entry. You can edit it.</p></div>';
    }
    if ($claimed) {
        return $out . '<p>This person signs in and looks after their own details.</p></div>';
    }
    $out .= '<p>This person hasn\'t signed in yet.';
    if (!empty($_SESSION['new_invite']) && (int)$_SESSION['new_invite']['person_id'] === $personId) {
        $link = $_SESSION['new_invite']['link'];
        unset($_SESSION['new_invite']);
        $out .= '</p><p>Invite link (lasts 30 days, works once):</p><input class="form-control invite-link" readonly onclick="this.select()" value="' . h($link) . '">';
        return $out . '</div>';
    }
    $out .= '</p>';
    if ($me) {
        $out .= '<form method="POST" action="admin_action.php">' . csrf_field()
              . '<input type="hidden" name="action" value="create_invite">'
              . '<input type="hidden" name="person_id" value="' . $personId . '">'
              . '<input type="hidden" name="back" value="' . h($_SERVER['REQUEST_URI'] ?? '') . '">';
        if ($email) {
            $out .= '<button class="btn btn-sm btn-secondary" name="send_email" value="1">Email them an invite</button> ';
        }
        $out .= '<button class="btn btn-sm btn-ghost">Create an invite link to send yourself</button></form>';
    }
    return $out . '</div>';
}
