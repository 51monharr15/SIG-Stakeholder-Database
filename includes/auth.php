<?php // stakeholders/includes/auth.php — sign-in, permissions, guard and change log
//
// Access layers:
//   .htaccess password  read everything (unchanged)
//   signed in           plus edit your own person record; create organisations and projects
//   admin of org/project plus edit it and the links to it (roles, funding, tags); grant the same to others
//   system admin          everything; grant system admin
//
// Settings live in auth_config.php next to config.php (not in git). See auth_config.example.php.

require_once __DIR__ . '/switches.php';
require_once __DIR__ . '/claims.php';
require_once __DIR__ . '/forget.php';

function auth_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $file = dirname(__DIR__) . '/auth_config.php';
        $cfg  = is_readable($file) ? (require $file) : [];
        if (!is_array($cfg)) $cfg = [];
        $cfg += [
            'enforce'   => true,
            'base_url'  => 'https://stroke.logicalmodel.net/stakeholders',
            'providers' => [],
            'mail'      => [],
        ];
        $cfg['messages'] = ($cfg['messages'] ?? []) + ['per_user_per_day' => 3, 'admin_group_per_day' => 3];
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
    require_once __DIR__ . '/session.php';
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
        case 'organisation': return can_edit_org($pdo, $id);
        case 'project':      return can_edit_project($pdo, $id);
        default:             return is_superadmin();
    }
}

/** Own-roles rule: a signed-in person may add, change and remove roles on their own entry (release switch "own_roles"). */
function auth_own_role_ok(PDO $pdo, string $table, string $pk, int $id, array $GET, array $POST, bool $post, bool $isDelete): bool {
    $u = current_user();
    if (!$u || empty($u['person_id']) || !feature('own_roles')) return false;
    $me = (int)$u['person_id'];
    if ($id > 0) {
        $row = auth_row($pdo, "SELECT person_id FROM `$table` WHERE `$pk` = ?", $id);
        if (!$row || (int)$row['person_id'] !== $me) return false;
    }
    if ($post && !$isDelete) return (int)($POST['person_id'] ?? 0) === $me;
    if (!$post && $id === 0) return (int)($GET['person_id'] ?? 0) === $me;
    return true;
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
function auth_check_page(PDO $pdo, string $script, ?array $GET = null, ?array $POST = null, ?string $method = null): ?array {
    $GET  = $GET  ?? $_GET;
    $POST = $POST ?? $_POST;
    $post = ($method ?? $_SERVER['REQUEST_METHOD']) === 'POST';
    $g = function (string $k) use ($GET) { return (int)($GET[$k] ?? 0); };
    $p = function (string $k) use ($POST) { return (int)($POST[$k] ?? 0); };
    $signedIn = current_user() !== null;

    switch ($script) {
        case 'person_form.php':
            $id = $g('id');
            if ($id > 0) return [can_edit_person($pdo, $id), 'Only this person, their record\'s creator before they sign in, or a system admin can edit these details.', 'person', $id, 'persons', 'person_id'];
            return [$signedIn, 'Sign in to add a person.', 'person', 0, 'persons', 'person_id'];

        case 'person_delete.php':
            $id = $p('id');
            return [can_delete_person($pdo, $id), 'Only a system admin can delete a person who has signed in.', 'person', $id, 'persons', 'person_id'];

        case 'organisation_form.php':
            $id = $g('id');
            if ($id > 0) return [can_edit_org($pdo, $id), 'Only this organisation\'s admins, or a system admin, or its creator until it has an admin, can edit it.', 'organisation', $id, 'organisations', 'organisation_id'];
            return [$signedIn, 'Sign in to add an organisation.', 'organisation', 0, 'organisations', 'organisation_id'];

        case 'project_form.php':
            $id = $g('id');
            if ($id > 0) return [can_edit_project($pdo, $id), 'Only this project\'s admins, or a system admin, or its creator until it has an admin, can edit it.', 'project', $id, 'projects', 'project_id'];
            return [$signedIn, 'Sign in to add a project.', 'project', 0, 'projects', 'project_id'];

        case 'organisation_delete.php':
            return [can_delete_org($pdo, $p('id')), 'Only a system admin, or the creator until the organisation has an admin, can delete an organisation.', 'organisation', $p('id'), 'organisations', 'organisation_id'];
        case 'project_delete.php':
            return [can_delete_project($pdo, $p('id')), 'Only a system admin, or the creator until the project has an admin, can delete a project.', 'project', $p('id'), 'projects', 'project_id'];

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
                elseif (auth_own_role_ok($pdo, 'person_organisation_roles', 'person_org_role_id', 0, $GET, $POST, false, false)) return [true, '', 'person_org_role', 0, 'person_organisation_roles', 'person_org_role_id'];
                else return [has_any_admin_scope($pdo), 'Sign in as an organisation admin to add roles.', 'person_org_role', $id, 'person_organisation_roles', 'person_org_role_id'];
            }
            $ok = (bool)$orgs;
            foreach ($orgs as $o) $ok = $ok && can_edit_org($pdo, $o);
            $self = !$ok && auth_own_role_ok($pdo, 'person_organisation_roles', 'person_org_role_id', $id, $GET, $POST, $post, $script === 'person_org_role_delete.php');
            return [$ok || $self, 'Only that organisation\'s admins or a system admin can change who is linked to it. You can change your own roles.', 'person_org_role', $id, 'person_organisation_roles', 'person_org_role_id', $self ? ['organisation', $p('organisation_id')] : null];

        case 'person_project_role_form.php':
        case 'person_project_role_delete.php':
            $id  = $script === 'person_project_role_delete.php' ? $p('id') : $g('id');
            $row = auth_row($pdo, 'SELECT project_id FROM person_project_roles WHERE person_project_role_id = ?', $id);
            $projs = [];
            if ($row) $projs[] = (int)$row['project_id'];
            if ($post && $p('project_id')) $projs[] = $p('project_id');
            if (!$post && !$row) {
                if ($g('project_id')) $projs[] = $g('project_id');
                elseif (auth_own_role_ok($pdo, 'person_project_roles', 'person_project_role_id', 0, $GET, $POST, false, false)) return [true, '', 'person_project_role', 0, 'person_project_roles', 'person_project_role_id'];
                else return [has_any_admin_scope($pdo), 'Sign in as a project admin to add roles.', 'person_project_role', $id, 'person_project_roles', 'person_project_role_id'];
            }
            $ok = (bool)$projs;
            foreach ($projs as $x) $ok = $ok && can_edit_project($pdo, $x);
            $self = !$ok && auth_own_role_ok($pdo, 'person_project_roles', 'person_project_role_id', $id, $GET, $POST, $post, $script === 'person_project_role_delete.php');
            return [$ok || $self, 'Only that project\'s admins or a system admin can change who is linked to it. You can change your own roles.', 'person_project_role', $id, 'person_project_roles', 'person_project_role_id', $self ? ['project', $p('project_id')] : null];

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
            foreach ($projs as $x) $ok = $ok && can_edit_project($pdo, $x);
            return [$ok, 'Only that project\'s admins or a system admin can change its funding.', 'project_funding', $id, 'project_funding', 'project_funding_id'];

        case 'entity_domain_form.php':
        case 'entity_domain_delete.php':
            $id  = $script === 'entity_domain_delete.php' ? $p('id') : $g('id');
            $row = auth_row($pdo, 'SELECT entity_type, entity_id FROM entity_domains WHERE entity_domain_id = ?', $id);
            $targets = [];
            if ($row) $targets[] = [$row['entity_type'], (int)$row['entity_id']];
            if ($post && !empty($POST['entity_type'])) $targets[] = [(string)$POST['entity_type'], $p('entity_id')];
            if (!$post && !$row && !empty($GET['entitytype'])) $targets[] = [(string)$GET['entitytype'], $g('entityid')];
            if (!$targets) return [is_superadmin(), 'Only a system admin can do this.', 'entity_domain', $id, 'entity_domains', 'entity_domain_id'];
            $ok = true;
            foreach ($targets as $t) $ok = $ok && can_edit_entity($pdo, $t[0], $t[1]);
            return [$ok, 'Only someone who can edit that record can change its domain tags.', 'entity_domain', $id, 'entity_domains', 'entity_domain_id'];

        case 'domain_form.php':
        case 'domain_delete.php':
            $id = $script === 'domain_delete.php' ? $p('id') : $g('id');
            return [is_superadmin(), 'Only a system admin can change the list of domains.', 'domain', $id, 'domains', 'domain_id'];
        case 'framework_form.php':
        case 'framework_delete.php':
            $id = $script === 'framework_delete.php' ? $p('id') : $g('id');
            return [is_superadmin(), 'Only a system admin can change frameworks.', 'framework', $id, 'frameworks', 'framework_id'];
        case 'funding_scheme_form.php':
        case 'funding_scheme_delete.php':
            $id = $script === 'funding_scheme_delete.php' ? $p('id') : $g('id');
            return [is_superadmin(), 'Only a system admin can change funding schemes.', 'funding_scheme', $id, 'funding_schemes', 'funding_scheme_id'];

    }
    return null;
}

/** Runs on every page (from helpers.php). Blocks or flags edit pages, and logs saved edits. */
function auth_guard(PDO $pdo): void {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $check  = auth_check_page($pdo, $script);
    if ($check === null) return;
    [$allowed, $reason, $etype, $eid, $table, $pk] = $check;
    $selfScope = $check[6] ?? null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        edit_log_begin($pdo, $script, $etype, (int)$eid, $table, $pk, $allowed);
        // Someone added, changed or removed their own role: it's live now, and that project's or organisation's admins get a to-do item
        if ($allowed && $selfScope) {
            $u        = current_user();
            $isDelete = substr($script, -11) === '_delete.php';
            $before   = $eid > 0 ? auth_row($pdo, "SELECT * FROM `$table` WHERE `$pk` = ?", (int)$eid) : null;
            $kind     = $selfScope[0];
            $col      = $kind === 'organisation' ? 'organisation_id' : 'project_id';
            register_shutdown_function(function () use ($pdo, $u, $before, $kind, $col, $table, $pk, $isDelete) {
                $saved = false;
                foreach (headers_list() as $hdr) if (stripos($hdr, 'Location:') === 0) $saved = true;
                if (!$saved) return;
                $nameOf = function (int $id) use ($pdo, $kind) {
                    $r = auth_row($pdo, $kind === 'organisation' ? 'SELECT name FROM organisations WHERE organisation_id = ?' : 'SELECT name FROM projects WHERE project_id = ?', $id);
                    return $r['name'] ?? 'a ' . $kind;
                };
                $who  = user_label($u);
                $pid  = (int)$u['person_id'];
                $old  = $before ? (int)$before[$col] : 0;
                $new  = $isDelete ? 0 : (int)($_POST[$col] ?? 0);
                $after = null;
                if (!$isDelete) {
                    $st = $pdo->prepare("SELECT * FROM `$table` WHERE person_id = ? AND `$col` = ? ORDER BY `$pk` DESC LIMIT 1");
                    $st->execute([$pid, $new]);
                    $after = $before ? auth_row($pdo, "SELECT * FROM `$table` WHERE `$pk` = ?", (int)$before[$pk]) : ($st->fetch(PDO::FETCH_ASSOC) ?: null);
                }
                $title = function (?array $r) { return $r && trim((string)$r['role_title']) !== '' ? ' (' . $r['role_title'] . ')' : ''; };
                // Left, or moved away from, the old one
                if ($old && $old !== $new) {
                    todo_add($pdo, 'self_leave', $who . ' removed themselves from ' . $nameOf($old) . $title($before) . '.', $kind, $old, $pid, ['before' => $before]);
                }
                // Joined, or moved to, a new one
                if ($new && $old !== $new) {
                    todo_add($pdo, 'self_join', $who . ' added themselves to ' . $nameOf($new) . $title($after) . '. Check this connection is right.',
                             $kind, $new, $pid, ['role_title' => (string)($_POST['role_title'] ?? ''), 'role_table' => $table, 'role_id' => $after ? (int)$after[$pk] : 0]);
                }
                // Changed their role in the same one
                if ($old && $old === $new && $after) {
                    $labels = ['role_title' => 'role', 'start_year' => 'start year', 'end_year' => 'end year', 'email' => 'role email', 'notes' => 'notes'];
                    $diffs = [];
                    foreach ($labels as $f => $lbl) {
                        if (!array_key_exists($f, $after)) continue;
                        $a = trim((string)($before[$f] ?? '')); $b = trim((string)($after[$f] ?? ''));
                        if ($a === $b) continue;
                        $diffs[] = $f === 'notes' ? 'notes changed' : $lbl . ' from "' . ($a === '' ? 'blank' : $a) . '" to "' . ($b === '' ? 'blank' : $b) . '"';
                    }
                    if ($diffs) todo_add($pdo, 'self_change', $who . ' changed their role on ' . $nameOf($new) . ': ' . implode('; ', $diffs) . '.',
                                         $kind, $new, $pid, ['role_table' => $table, 'role_id' => (int)$after[$pk]]);
                }
            });
        }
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
        echo '<p>You\'re signed in as ' . h(user_label(current_user())) . '. Ask one of the record\'s admins, or a system admin, to make the change or to make you an admin.</p>';
    }
    echo '<p><a href="help.php#permissions">Who can change what</a> · <a href="javascript:history.back()">Go back</a></p>';
    require dirname(__DIR__) . '/includes/footer.php';
    exit;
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
            // A new person, organisation or project: record its creator. Creators are not made admin; they may propose admins.
            if ($action === 'create' && $uid && $id > 0) {
                if ($table === 'persons') {
                    $pdo->prepare('UPDATE persons SET created_by_user_id = ? WHERE person_id = ? AND created_by_user_id IS NULL')->execute([$uid, $id]);
                } elseif ($table === 'organisations') {
                    record_creator($pdo, 'organisation', $id);
                } elseif ($table === 'projects') {
                    record_creator($pdo, 'project', $id);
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
/** An ORCID iD fits a person record when the record has none (and no other record holds it) or already holds this one. */
function claim_orcid_fits(PDO $pdo, int $personId, string $orcid): bool {
    $st = $pdo->prepare('SELECT orcid FROM persons WHERE person_id = ?');
    $st->execute([$personId]);
    $has = trim((string)$st->fetchColumn());
    if ($has !== '') return $has === $orcid;
    $st = $pdo->prepare('SELECT 1 FROM persons WHERE orcid = ?');
    $st->execute([$orcid]);
    return !$st->fetchColumn();
}

function finish_login(PDO $pdo, string $provider, string $subject, ?string $verifiedEmail, ?string $name, ?string $orcid = null): int {
    $verifiedEmail = $verifiedEmail ? strtolower(trim($verifiedEmail)) : null;

    $stmt = $pdo->prepare('SELECT user_id FROM user_logins WHERE provider = ? AND provider_subject = ?');
    $stmt->execute([$provider, $subject]);
    $uid = (int)$stmt->fetchColumn();

    // Already signed in another way: add this login to the same user
    if (!$uid && current_user_id()) $uid = current_user_id();

    // A personal invite claims a specific person record
    $invitePerson = 0;
    $claimMethod  = null;
    $claimEmail   = $verifiedEmail;
    $probation    = false;   // claimed with an email address the claimant typed in: cannot add others for 72 hours
    $saveOrcid    = null;    // the claimant's ORCID iD, saved on a record that had none
    $orcidClaimed = (int)($_SESSION['claim_orcid_person'] ?? 0);
    unset($_SESSION['claim_orcid_person']);
    if (!empty($_SESSION['invite_token'])) {
        $stmt = $pdo->prepare('SELECT invite_id, person_id, sent_to, typed_email FROM user_invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute([hash('sha256', $_SESSION['invite_token'])]);
        if ($inv = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $invitePerson = (int)$inv['person_id'];
            $claimMethod  = $inv['typed_email'] ? 'claim link to typed email' : 'claim link to recorded email';
            if ($inv['sent_to']) $claimEmail = $inv['sent_to'];
            // A claim link sent to a typed-in address fills a blank email on the entry
            if ($inv['typed_email'] && $inv['sent_to']) {
                $pdo->prepare('UPDATE persons SET email = ? WHERE person_id = ? AND (email IS NULL OR email = \'\')')->execute([$inv['sent_to'], $invitePerson]);
                // Signing in with an ORCID iD that is not another entry's, or is this entry's own, confirms the claim at once.
                // Any other way in (Google, LinkedIn, an email link) means 72 hours before the claimant can add others.
                if ($orcid && claim_orcid_fits($pdo, $invitePerson, $orcid)) { $saveOrcid = $orcid; $claimMethod = 'claim link to typed email, ORCID iD given'; }
                else $probation = true;
            }
            $pdo->prepare('UPDATE user_invites SET used_at = NOW() WHERE invite_id = ?')->execute([$inv['invite_id']]);
        }
        unset($_SESSION['invite_token']);
    }

    // "Claim with my ORCID iD" on an entry with no email: the iD given confirms the claim at once
    if (!$invitePerson && $orcid && $orcidClaimed > 0 && claim_orcid_fits($pdo, $orcidClaimed, $orcid)) {
        $st = $pdo->prepare('SELECT 1 FROM persons WHERE person_id = ? AND (email IS NULL OR email = \'\')');
        $st->execute([$orcidClaimed]);
        if ($st->fetchColumn()) { $invitePerson = $orcidClaimed; $claimMethod = 'ORCID iD given'; $claimEmail = $orcid; $saveOrcid = $orcid; }
    }

    // Otherwise match a person record: verified ORCID iD, then a verified email that matches exactly one person
    $matchPerson = $invitePerson;
    if (!$matchPerson && $orcid) {
        $stmt = $pdo->prepare('SELECT person_id FROM persons WHERE orcid = ?');
        $stmt->execute([$orcid]);
        $matchPerson = (int)$stmt->fetchColumn();
        if ($matchPerson) { $claimMethod = 'ORCID'; $claimEmail = $orcid; }
    }
    $chooseFrom = [];
    if (!$matchPerson && $verifiedEmail) {
        $rows = persons_with_email($pdo, $verifiedEmail, true);
        if (count($rows) === 1) { $matchPerson = (int)$rows[0]; $claimMethod = 'sign-in email matched'; }
        elseif (count($rows) > 1) $chooseFrom = array_map('intval', $rows);
    }

    if (!$uid && $matchPerson) {
        // The person may already have a user (for example the first system admin, set up in the database)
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
            record_claim($pdo, $matchPerson, $uid, $claimMethod ?: 'sign-in', $claimEmail);
            $_SESSION['first_claim'] = 1;
            if ($saveOrcid && $matchPerson === $invitePerson) {
                $pdo->prepare('UPDATE persons SET orcid = ? WHERE person_id = ? AND (orcid IS NULL OR orcid = \'\')')->execute([$saveOrcid, $matchPerson]);
            }
            if ($probation && $matchPerson === $invitePerson) {
                try { $pdo->prepare('UPDATE users SET trusted_from = NOW() + INTERVAL 72 HOUR WHERE user_id = ?')->execute([$uid]); } catch (Throwable $e) { error_log('trusted_from: ' . $e->getMessage()); }
            }
        }
    }

    $pdo->prepare('INSERT INTO user_logins (user_id, provider, provider_subject, email, last_used_at) VALUES (?,?,?,?,NOW())
                   ON DUPLICATE KEY UPDATE last_used_at = NOW(), email = COALESCE(VALUES(email), email)')
        ->execute([$uid, $provider, $subject, $verifiedEmail]);
    $pdo->prepare('UPDATE users SET last_login_at = NOW(), display_name = COALESCE(display_name, ?) WHERE user_id = ?')
        ->execute([$name ?: $verifiedEmail, $uid]);

    session_regenerate_id(true);
    $_SESSION['uid']          = $uid;
    $_SESSION['signed_in_at'] = time();
    $_SESSION['seen']         = time();
    $keep = (string)($_SESSION['keep_pending'] ?? '30');
    $_SESSION['shared']       = $keep === 'shared' ? 1 : 0;
    unset($_SESSION['keep_pending'], $_SESSION['timed_out'], $_SESSION['remembered']);
    remember_issue($pdo, $uid, $keep);

    // Steps to show after signing in, in this order: agreement, choosing between entries, finding yourself
    $stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
    $stmt->execute([$uid]);
    $urow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    unset($_SESSION['after_login']);
    $steps = [];
    if (feature('agreement', $urow) && empty($urow['agreed_at'])) $steps[] = 'agree.php';
    if (empty($urow['person_id']) && feature('claim_fixes', $urow)) {
        // Entries with this sign-in email that nobody has claimed (main or role email)
        $open = array_values(array_filter($chooseFrom, function ($pid) use ($pdo) { return !person_is_claimed($pdo, $pid); }));
        if (count($open) === 1) {
            $pdo->prepare('UPDATE users SET person_id = ? WHERE user_id = ?')->execute([$open[0], $uid]);
            record_claim($pdo, $open[0], $uid, 'sign-in email matched', $verifiedEmail);
            $_SESSION['first_claim'] = 1;
            $urow['person_id'] = $open[0];
        } elseif (count($open) > 1) {
            $_SESSION['choose_entries'] = $open;
            $steps[] = 'choose_entry.php';
        }
    }
    if (!empty($urow['person_id']) && admin_proposals_for_person($pdo, (int)$urow['person_id'])) $steps[] = 'admin_proposals.php';
    if (empty($urow['person_id']) && feature('find_me', $urow)) $steps[] = 'find_me.php';
    if ($steps) $_SESSION['after_login'] = $steps;
    return $uid;
}

/** People whose main email, or an email on one of their roles, is this address. */
/**
 * Entries this address identifies. An entry's own email always counts (the same email on several entries is
 * usually one person entered twice, so they choose). A role email counts only if no other person has that address:
 * a shared mailbox, for example project@uni.edu on several people's roles, never decides who someone is.
 */
function persons_with_email(PDO $pdo, string $email, bool $includeRoles): array {
    $email = strtolower(trim($email));
    if ($email === '') return [];
    $stmt = $pdo->prepare('SELECT person_id FROM persons WHERE LOWER(TRIM(email)) = ?');
    $stmt->execute([$email]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if ($includeRoles && !email_is_shared_role($pdo, $email)) {
        $stmt = $pdo->prepare('SELECT person_id FROM person_organisation_roles WHERE LOWER(TRIM(email)) = ?
                               UNION SELECT person_id FROM person_project_roles WHERE LOWER(TRIM(email)) = ?');
        $stmt->execute([$email, $email]);
        $ids = array_values(array_unique(array_merge($ids, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)))));
    }
    return $ids;
}

/** True if this address is on the roles of more than one person, or on one person's roles and another person's entry. */
function email_is_shared_role(PDO $pdo, string $email): bool {
    $stmt = $pdo->prepare('SELECT COUNT(DISTINCT person_id) FROM (
                               SELECT person_id FROM person_organisation_roles WHERE LOWER(TRIM(email)) = ?
                               UNION SELECT person_id FROM person_project_roles WHERE LOWER(TRIM(email)) = ?
                               UNION SELECT person_id FROM persons WHERE LOWER(TRIM(email)) = ?) x');
    $stmt->execute([$email, $email, $email]);
    $holders = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM person_organisation_roles WHERE LOWER(TRIM(email)) = ?) + (SELECT COUNT(*) FROM person_project_roles WHERE LOWER(TRIM(email)) = ?)');
    $stmt->execute([$email, $email]);
    return (int)$stmt->fetchColumn() > 0 && $holders > 1;
}

/** Email addresses the sign-in services have confirmed belong to this user. */
function user_verified_emails(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare('SELECT DISTINCT LOWER(TRIM(email)) FROM user_logins WHERE user_id = ? AND email IS NOT NULL AND email <> \'\'');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function after_login_redirect(): void {
    // Agreement, choosing between entries, finding yourself: each page calls this again when done
    if (!empty($_SESSION['after_login'])) {
        $step = array_shift($_SESSION['after_login']);
        header('Location: ' . $step);
        exit;
    }
    if (!empty($_SESSION['first_claim'])) {
        unset($_SESSION['first_claim']);
        set_flash('info', 'This entry is now yours to keep up to date. Other users can send you messages through the database: they never see your email address unless you reply, and you see theirs. You can turn messages off on your account page, but you\'d lose that way of being contacted.');
    }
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

/**
 * Loads email_templates/<name>.md, fills in the {placeholders} and returns [subject, body] ready for send_email().
 * [words](address) in the file become links. Values go in after the links are found, so a value (such as a user's
 * message) can never add a link of its own.
 */
function email_from_template(string $name, array $vars): ?array {
    return template_from_file(__DIR__ . '/../email_templates/' . preg_replace('/[^a-z-]/', '', $name) . '.md', $vars);
}

/** Reads one template file (a Subject line, a blank line, then the text) and fills it in. See email_from_template(). */
function template_from_file(string $file, array $vars): ?array {
    $raw = is_readable($file) ? file_get_contents($file) : false;
    if ($raw === false) { error_log('template missing: ' . $file); return null; }
    $raw = trim(preg_replace('/<!--.*?-->/s', '', str_replace("\r\n", "\n", $raw)));
    $subject = '';
    if (preg_match('/^Subject:[ \t]*(.*)\n?/', $raw, $m)) { $subject = trim($m[1]); $raw = substr($raw, strlen($m[0])); }
    $body = preg_replace('/\[([^\]]+)\]\(([^)\s]+)\)/', '{{$1|$2}}', trim($raw));
    $fill = function (string $t) use ($vars): string {
        return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($vars) {
            return array_key_exists($m[1], $vars) ? str_replace(['{{', '}}'], ['{ {', '} }'], (string)$vars[$m[1]]) : $m[0];
        }, $t);
    };
    return [trim(preg_replace('/[\r\n]+/', ' ', $fill($subject))), $fill($body)];
}

/** The text of a page from page_text/<name>.md, as HTML paragraphs (no subject). Empty string if the file is missing. */
function page_text_html(string $name, array $vars = []): string {
    $t = template_from_file(__DIR__ . '/../page_text/' . preg_replace('/[^a-z-]/', '', $name) . '.md', $vars);
    return $t ? email_render($t[1], true)[1] : '';
}

/** Sends a templated email. False if the template is missing or the send fails. */
function send_templated(string $to, string $template, array $vars, ?string $replyTo = null, ?string $replyName = null): bool {
    $t = email_from_template($template, $vars);
    return $t ? send_email($to, $t[0], $t[1], $replyTo, $replyName) : false;
}

/**
 * Turns the plain text of an email into a tidy plain version and a formatted HTML version.
 * A link is written {{words to show|https://address}}: the HTML shows a proper link on the words, the plain version
 * shows the words then the address. A blank line starts a new paragraph; a line of three dashes is a divider.
 */
function email_render(string $text, bool $bare = false): array {
    $text  = str_replace("\r\n", "\n", $text);
    $parts = preg_split('/\{\{([^|}]+)\|([^}]+)\}\}/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $plain = '';
    $html  = '';
    for ($i = 0; $i < count($parts); $i++) {
        if ($i % 3 === 0) {
            $plain .= $parts[$i];
            $html  .= htmlspecialchars($parts[$i], ENT_QUOTES, 'UTF-8');
        } elseif ($i % 3 === 1) {
            $label = trim($parts[$i]);
            $url   = trim($parts[$i + 1]);
            $plain .= $label . ': ' . $url;
            $html  .= '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="color:#1a5fb4">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
            $i++;
        }
    }
    $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
    $blocks = preg_split('/\n{2,}/', trim($html));
    $out = '';
    foreach ($blocks as $b) {
        $b = trim($b);
        if ($b === '') continue;
        if (preg_match('/^-{3,}$/', $b)) { $out .= '<hr style="border:0;border-top:1px solid #ccc;margin:18px 0">'; continue; }
        $out .= $bare ? '<p>' . nl2br($b, false) . '</p>' : '<p style="margin:0 0 14px 0">' . nl2br($b, false) . '</p>';
    }
    if ($bare) return ['', $out];
    $htmlDoc = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#222;max-width:36em">' . $out . '</div>';
    $plain = preg_replace('/\n{3,}/', "\n\n", trim($plain)) . "\n";
    return [str_replace("\n", "\r\n", $plain), $htmlDoc];
}

function send_email(string $to, string $subject, string $text, ?string $replyTo = null, ?string $replyName = null): bool {
    $subject   = trim(preg_replace('/[\r\n]+/', ' ', $subject));
    $replyName = $replyName ? trim(preg_replace('/[\r\n"<>]+/', ' ', $replyName)) : null;
    [$text, $htmlBody] = email_render($text);
    $m = auth_config()['mail'];
    $mailer = $m['mailer_file'] ?? '';
    $cfgFile = $m['config_file'] ?? '';
    if ($mailer && $cfgFile && is_readable($mailer) && is_readable($cfgFile)) {
        require_once $mailer;
        $cfg = require $cfgFile;
        if (is_array($cfg) && function_exists('sig_send_mail')) {
            if (!empty($m['from_name']))  $cfg['mail']['from_name']  = $m['from_name'];
            if (!empty($m['from_email'])) $cfg['mail']['from_email'] = $m['from_email'];
            $cfg['mail']['reply_to']      = $replyTo ?: '';
            $cfg['mail']['reply_to_name'] = $replyName ?: '';
            $r = sig_send_mail($cfg, $to, $subject, $text, $htmlBody);
            if (!$r['ok']) error_log('send_email: ' . $r['error']);
            return $r['ok'];
        }
    }
    $from = $m['from_email'] ?? 'noreply@logicalmodel.net';
    $hdr = 'From: ' . $from . "\r\nContent-Type: text/plain; charset=UTF-8";
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $hdr .= "\r\nReply-To: " . $replyTo;
    return @mail($to, $subject, $text, $hdr);
}

/* ---------- Admin panels shown on organisation and project pages ---------- */

function all_users(PDO $pdo): array {
    return $pdo->query('SELECT u.user_id, COALESCE(p.full_name, u.display_name, CONCAT("User ", u.user_id)) AS label
                        FROM users u LEFT JOIN persons p ON p.person_id = u.person_id ORDER BY label')->fetchAll(PDO::FETCH_ASSOC);
}

/** Masked email for recognition only: simon@logicalmodel.net shows as s•••••@lo••••••.n•• (fixed dot counts, so the length isn't given away). */
function mask_email(string $email): string {
    $email = trim($email);
    $at = strpos($email, '@');
    if ($at === false || $at < 1) return '•••';
    $domain = substr($email, $at + 1);
    $dot = strrpos($domain, '.');
    $name = $dot === false ? $domain : substr($domain, 0, $dot);
    $ext  = $dot === false ? '' : substr($domain, $dot + 1);
    return mb_substr($email, 0, 1) . '•••••@' . mb_substr($name, 0, 2) . '••••••' . ($ext !== '' ? '.' . mb_substr($ext, 0, 1) . '••' : '');
}

function help_link(string $anchor): string {
    return '<a class="help-link" href="help.php#' . h($anchor) . '" title="Help">?</a>';
}

/** One line for an organisation or project's profile block: who its admins are, with add/remove for admins. $kind is 'organisation' or 'project'. */
function render_admin_line(PDO $pdo, string $kind, int $id): string {
    $isOrg = $kind === 'organisation';
    $table = $isOrg ? 'user_org_admins' : 'user_project_admins';
    $col   = $isOrg ? 'organisation_id' : 'project_id';
    $stmt = $pdo->prepare("SELECT u.user_id, COALESCE(p.full_name, u.display_name) AS label, p.person_id
                           FROM $table a JOIN users u ON u.user_id = a.user_id LEFT JOIN persons p ON p.person_id = u.person_id
                           WHERE a.$col = ? ORDER BY label");
    $stmt->execute([$id]);
    $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $canManage = $isOrg ? is_org_admin($pdo, $id) : is_project_admin($pdo, $id);
    $back = h($_SERVER['REQUEST_URI'] ?? '');
    $hidden = csrf_field() . '<input type="hidden" name="' . $col . '" value="' . $id . '"><input type="hidden" name="back" value="' . $back . '">';

    $out = '<p class="inline-field"><strong>Admins</strong>' . help_link('admins') . ': ';
    if (!$admins) $out .= '<span class="cell-empty">none yet (until there is one, the person who added it and system admins can edit it)</span>';
    $names = [];
    foreach ($admins as $a) {
        $n = $a['person_id'] ? '<a href="person_detail.php?id=' . (int)$a['person_id'] . '">' . h($a['label']) . '</a>' : h($a['label']);
        if ($canManage) {
            $n .= '<form method="POST" action="admin_action.php" class="inline-form">' . $hidden
                . '<input type="hidden" name="action" value="revoke_' . ($isOrg ? 'org' : 'project') . '_admin">'
                . '<input type="hidden" name="user_id" value="' . (int)$a['user_id'] . '">'
                . '<button class="link-button" title="Remove as admin" onclick="return confirm(\'Remove ' . h(addslashes($a['label'])) . ' as admin?\')">×</button></form>';
        }
        $names[] = $n;
    }
    $out .= implode(', ', $names);
    if ($canManage) {
        $out .= ' <form method="POST" action="admin_action.php" class="inline-form">' . $hidden
              . '<input type="hidden" name="action" value="grant_' . ($isOrg ? 'org' : 'project') . '_admin">'
              . '<select name="user_id" required title="Only people who have signed in at least once"><option value="">Add admin…</option>';
        foreach (all_users($pdo) as $u) {
            $out .= '<option value="' . (int)$u['user_id'] . '">' . h($u['label']) . '</option>';
        }
        $out .= '</select> <button class="btn btn-sm btn-secondary">Add</button></form>';
    }
    // Proposed admins who have not yet accepted, and the form to propose one
    $props = admin_proposals_for_scope($pdo, $kind, $id);
    if ($props) {
        $pn = [];
        $meU = current_user();
        foreach ($props as $pr) {
            $x = '<a href="person_detail.php?id=' . (int)$pr['person_id'] . '">' . h($pr['full_name']) . '</a>';
            if ($meU && (is_superadmin($meU) || (int)$pr['raised_by'] === (int)$meU['user_id'])) {
                $x .= '<form method="POST" action="admin_action.php" class="inline-form">' . $hidden
                    . '<input type="hidden" name="action" value="withdraw_proposal"><input type="hidden" name="todo_id" value="' . (int)$pr['todo_id'] . '">'
                    . '<button class="link-button" title="Withdraw this proposal" onclick="return confirm(\'Withdraw the proposal of ' . h(addslashes($pr['full_name'])) . '?\')">×</button></form>';
            }
            $pn[] = $x;
        }
        $out .= '<br><span class="cell-meta" style="display:inline">Proposed, waiting for them to accept: ' . implode(', ', $pn) . '</span>';
    }
    if ($isOrg ? can_edit_org($pdo, $id) : can_edit_project($pdo, $id)) {
        $opts = '';
        foreach ($pdo->query("SELECT full_name FROM persons ORDER BY COALESCE(NULLIF(sort_as, ''), full_name)")->fetchAll(PDO::FETCH_COLUMN) as $n) $opts .= '<option value="' . h($n) . '">';
        $dl = 'dl' . $kind . $id;
        $out .= '<br><form method="POST" action="admin_action.php" class="inline-form">' . $hidden
              . '<input type="hidden" name="action" value="propose_' . ($isOrg ? 'org' : 'project') . '_admin">'
              . '<input type="text" name="person_name" list="' . $dl . '" class="form-control input-inline" placeholder="Propose an admin: start typing a name" autocomplete="off">'
              . '<datalist id="' . $dl . '">' . $opts . '</datalist> <button class="btn btn-sm btn-secondary">Propose</button>';
        $u = current_user();
        if ($u && !empty($u['person_id'])) $out .= ' <button class="btn btn-sm btn-ghost" name="self" value="1" formnovalidate>Propose myself</button>';
        $out .= '</form>';
    }
    return $out . '</p>';
}

/** One line for a person's profile block: sign-in status, and the Claim button. */
function render_person_signin_line(PDO $pdo, int $personId, ?string $email): string {
    $me  = current_user();
    $fix = feature('claim_fixes');
    $out = '<p class="inline-field"><strong>Sign-in</strong>' . help_link('claiming') . ': ';
    $form = function (string $action, string $label, string $confirm = '', string $cls = 'btn-ghost') use ($personId) {
        return '<form method="POST" action="claim_fix.php" class="inline-form">' . csrf_field()
             . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="person_id" value="' . $personId . '">'
             . '<button class="btn btn-sm ' . $cls . '"' . ($confirm ? ' onclick="return confirm(\'' . h(addslashes($confirm)) . '\')"' : '') . '>' . h($label) . '</button></form>';
    };
    if ($me && (int)$me['person_id'] === $personId) return $out . 'this is you; you can edit this entry</p>';
    if (person_is_claimed($pdo, $personId)) {
        $out .= 'looks after their own entry';
        if ($fix && $me)  $out .= ' ' . $form('not_me', 'That\'s me, I didn\'t claim this', 'Tell the admins this entry is you and someone else claimed it?');
        elseif ($fix)     $out .= ' · <a href="login.php?next=' . h(urlencode('/stakeholders/person_detail.php?id=' . $personId)) . '">sign in</a> if this is you and you didn\'t claim it';
        return $out . '</p>';
    }
    // Your proven email is on this entry, and you already have your own entry
    if ($fix && $me && !empty($me['person_id']) && my_emails_on_person($pdo, $personId)) {
        return $out . 'your email is on this entry too ' . $form('merge_mine', 'Merge into my entry', 'Move everything on this entry into yours, and remove this one?', 'btn-secondary')
             . ' ' . $form('not_me_email', 'This isn\'t me', 'Take your email address off this entry?') . '</p>';
    }
    $out .= 'nobody has claimed this entry yet <form method="POST" action="claim_request.php" class="inline-form">' . csrf_field()
          . '<input type="hidden" name="person_id" value="' . $personId . '">';
    if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $out .= '<button class="btn btn-sm btn-secondary">Email claim link to ' . h(mask_email($email)) . '</button></form>';
        if ($fix) $out .= ' · <a href="claim_fix.php?action=email_changed&amp;person_id=' . $personId . '">My email has changed</a>';
        return $out . '</p>';
    }
    $out .= '<input type="email" name="email" required class="form-control input-inline" placeholder="Email to send the claim link to">'
          . ' <button class="btn btn-sm btn-secondary">Claim this entry</button></form>';
    // With an ORCID iD instead: confirms the claim at once
    if (enabled_providers()['orcid'] ?? null) {
        $out .= ' or <form method="POST" action="claim_orcid.php" class="inline-form">' . csrf_field()
              . '<input type="hidden" name="person_id" value="' . $personId . '"><button class="btn btn-sm btn-secondary">Claim with my ORCID iD</button></form>';
    }
    return $out . '</p>';
}

/* ---------- Claims ---------- */

function record_claim(PDO $pdo, int $personId, int $userId, string $method, ?string $email): void {
    $pdo->prepare('INSERT INTO person_claims (person_id, user_id, method, email) VALUES (?,?,?,?)')
        ->execute([$personId, $userId, $method, $email]);
}

/** Who may see a person's contact details: the person, a system admin, the record's creator before it's claimed,
 *  and admins of any organisation or project the person is linked to. */
function can_see_person_contact(PDO $pdo, int $personId): bool {
    $u = current_user();
    if (!$u) return false;
    if (can_edit_person($pdo, $personId)) return true;
    $stmt = $pdo->prepare('SELECT 1 FROM person_organisation_roles r JOIN user_org_admins a ON a.organisation_id = r.organisation_id WHERE r.person_id = ? AND a.user_id = ?
                           UNION SELECT 1 FROM person_project_roles r JOIN user_project_admins a ON a.project_id = r.project_id WHERE r.person_id = ? AND a.user_id = ?');
    $stmt->execute([$personId, $u['user_id'], $personId, $u['user_id']]);
    return (bool)$stmt->fetchColumn();
}

/* ---------- Messaging ---------- */

/** The email a signed-in user's messages reply to: their entry's email, else their most recent sign-in email. */
function sender_email(PDO $pdo, array $u): ?string {
    if (!empty($u['person_id'])) {
        $stmt = $pdo->prepare('SELECT email FROM persons WHERE person_id = ?');
        $stmt->execute([(int)$u['person_id']]);
        $e = trim((string)$stmt->fetchColumn());
        if (filter_var($e, FILTER_VALIDATE_EMAIL)) return $e;
    }
    $stmt = $pdo->prepare('SELECT email FROM user_logins WHERE user_id = ? AND email IS NOT NULL ORDER BY last_used_at DESC LIMIT 1');
    $stmt->execute([(int)$u['user_id']]);
    $e = trim((string)$stmt->fetchColumn());
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
}

/** A person's addresses a sender can choose between: main, and any role addresses. Each: [key, label, email]. */
function person_message_addresses(PDO $pdo, int $personId): array {
    $out = [];
    $stmt = $pdo->prepare('SELECT email FROM persons WHERE person_id = ?');
    $stmt->execute([$personId]);
    $main = trim((string)$stmt->fetchColumn());
    if (filter_var($main, FILTER_VALIDATE_EMAIL)) $out['main:0'] = ['main', 0, 'Main address', $main];
    $stmt = $pdo->prepare('SELECT o.organisation_id, o.name, r.email FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = ? AND r.email IS NOT NULL AND r.email <> \'\'');
    $stmt->execute([$personId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (filter_var($r['email'], FILTER_VALIDATE_EMAIL)) $out['organisation:' . $r['organisation_id']] = ['organisation', (int)$r['organisation_id'], 'Via ' . $r['name'], $r['email']];
    }
    $stmt = $pdo->prepare('SELECT p.project_id, p.name, r.email FROM person_project_roles r JOIN projects p ON p.project_id = r.project_id WHERE r.person_id = ? AND r.email IS NOT NULL AND r.email <> \'\'');
    $stmt->execute([$personId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (filter_var($r['email'], FILTER_VALIDATE_EMAIL)) $out['project:' . $r['project_id']] = ['project', (int)$r['project_id'], 'Via ' . $r['name'], $r['email']];
    }
    return $out;
}

function unsubscribe_link(PDO $pdo, int $personId): string {
    $stmt = $pdo->prepare('SELECT unsubscribe_token FROM persons WHERE person_id = ?');
    $stmt->execute([$personId]);
    $t = (string)$stmt->fetchColumn();
    if ($t === '') {
        $t = bin2hex(random_bytes(16));
        $pdo->prepare('UPDATE persons SET unsubscribe_token = ? WHERE person_id = ?')->execute([$t, $personId]);
    }
    return auth_url('unsubscribe.php?p=' . $personId . '&t=' . $t);
}

function messages_sent_today(PDO $pdo, int $userId, bool $group): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM message_log WHERE sender_user_id = ? AND sent_at >= CURDATE() AND group_type IS ' . ($group ? 'NOT ' : '') . 'NULL');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/** One line for a person's profile block: can you message them, and the button. */
function render_person_message_line(PDO $pdo, array $p): string {
    $pid = (int)$p['person_id'];
    $me  = current_user();
    $out = '<p class="inline-field"><strong>Message</strong>' . help_link('messaging') . ': ';
    if ($me && (int)$me['person_id'] === $pid) {
        return $out . ($p['accept_messages'] ? 'other users can message you' : 'you\'ve turned messages off') . ' · <a href="account.php#messages">change</a></p>';
    }
    if (!$p['accept_messages'])                      return $out . 'doesn\'t accept messages</p>';
    if (!person_message_addresses($pdo, $pid))       return $out . 'can\'t be messaged: we have no email address for them yet</p>';
    if (!$me)                                         return $out . '<a href="login.php?next=' . h(urlencode('/stakeholders/message.php?person=' . $pid)) . '">sign in</a> to send a message</p>';
    return $out . '<a class="btn btn-sm btn-secondary" href="message.php?person=' . $pid . '">Send a message</a></p>';
}

/** For admins on an organisation or project page: message everyone linked to it. */
function render_group_message_line(PDO $pdo, string $kind, int $id): string {
    $isAdmin = $kind === 'organisation' ? is_org_admin($pdo, $id) : is_project_admin($pdo, $id);
    if (!$isAdmin) return '';
    $table = $kind === 'organisation' ? 'person_organisation_roles' : 'person_project_roles';
    $col   = $kind === 'organisation' ? 'organisation_id' : 'project_id';
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT r.person_id) FROM $table r JOIN persons p ON p.person_id = r.person_id
                           WHERE r.$col = ? AND p.accept_messages = 1 AND COALESCE(NULLIF(r.email,''), NULLIF(p.email,'')) IS NOT NULL");
    $stmt->execute([$id]);
    $n = (int)$stmt->fetchColumn();
    $all = $pdo->prepare("SELECT COUNT(DISTINCT person_id) FROM $table WHERE $col = ?");
    $all->execute([$id]);
    $missing = (int)$all->fetchColumn() - $n;
    $note = $missing > 0 ? ' <span class="cell-meta" style="display:inline">' . $missing . ' linked ' . ($missing === 1 ? 'person has' : 'people have') . ' no email address or have turned messages off</span>' : '';
    $out = '<p class="inline-field"><strong>Message everyone</strong>' . help_link('messaging') . ': ';
    if ($n === 0) return $out . '<span class="cell-empty">nobody linked here can be messaged</span>' . $note . '</p>';
    return $out . '<a class="btn btn-sm btn-secondary" href="message.php?group=' . $kind . '&id=' . $id . '">Message ' . $n . ' ' . ($n === 1 ? 'person' : 'people') . '</a>' . $note . '</p>';
}


/* ---------- Hide edit links and buttons the viewer can't use ---------- */

/** Can the current user use this edit page with these parameters? Pages that aren't edit pages are always fine. */
function auth_can_use(PDO $pdo, string $script, array $get, array $post, string $method): bool {
    $c = auth_check_page($pdo, $script, $get, $post, $method);
    return $c === null || $c[0];
}

/** Output filter: removes links to edit pages, and delete forms, that the viewer would be refused. */
function auth_filter_output(string $html): string {
    global $pdo;
    if (!$pdo instanceof PDO || stripos($html, '<html') === false) return $html;
    try {
        $html = preg_replace_callback('#<a\b[^>]*\bhref="(?:/stakeholders/)?([a-z_]+_(?:form|delete)\.php)(?:\?([^"]*))?"[^>]*>.*?</a>#si', function ($m) use ($pdo) {
            parse_str(html_entity_decode($m[2] ?? '', ENT_QUOTES), $q);
            if (auth_can_use($pdo, $m[1], $q, [], 'GET')) return $m[0];
            if (current_user()) return '';
            // Signed out: keep the button, but send the visitor to sign in first, then back to this page.
            $target = '/stakeholders/' . $m[1] . (isset($m[2]) && $m[2] !== '' ? '?' . $m[2] : '');
            return preg_replace('#\bhref="[^"]*"#', 'href="/stakeholders/login.php?next=' . htmlspecialchars(rawurlencode(html_entity_decode($target, ENT_QUOTES)), ENT_QUOTES) . '"', $m[0], 1);
        }, $html);
        $html = preg_replace_callback('#<form\b[^>]*\baction="(?:/stakeholders/)?([a-z_]+_delete\.php)(?:\?[^"]*)?"[^>]*>.*?</form>#si', function ($m) use ($pdo) {
            $post = [];
            if (preg_match_all('#<input\b[^>]*\bname="([^"]+)"[^>]*\bvalue="([^"]*)"#i', $m[0], $ins, PREG_SET_ORDER)) {
                foreach ($ins as $in) $post[$in[1]] = html_entity_decode($in[2], ENT_QUOTES);
            }
            if (auth_can_use($pdo, $m[1], [], $post, 'POST')) return $m[0];
            if (current_user()) return '';
            return '<a class="btn btn-sm btn-danger" href="/stakeholders/login.php?next=' . htmlspecialchars(rawurlencode($_SERVER['REQUEST_URI'] ?? ''), ENT_QUOTES) . '">Sign in to delete</a>';
        }, $html);
    } catch (Throwable $e) {
        error_log('auth_filter_output: ' . $e->getMessage());
    }
    return $html;
}
