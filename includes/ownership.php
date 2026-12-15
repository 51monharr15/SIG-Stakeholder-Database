<?php
// stakeholders/includes/ownership.php — who may add, who may edit while a record has no owner, and admin proposals.
//
// Rules (agreed 15 Dec 2026):
//  * To add another person, organisation or project you must be signed in with a login at least 72 hours old, and not
//    on probation after claiming an entry with a typed-in email address. System admins are exempt.
//  * A record has an owner once it is claimed (person) or has an admin (organisation, project).
//  * Until it has an owner, the person who created it can edit and delete it. A blank creator means "system".
//  * The creator may propose admins. A proposal is one row per person per organisation or project, kept in admin_todos but
//    never shown on the to-do list (nobody there has anything to do). The proposed person accepts or declines it after
//    claiming their own entry, and becomes admin on accepting. The proposer or a system admin can withdraw it.

/* ---------- Who may add ---------- */

/** [true, ''] if the signed-in user may add another person, organisation or project, else [false, why]. */
function user_may_add(PDO $pdo, ?array $u = null): array {
    $u = $u ?? current_user();
    if (!$u) return [false, 'Sign in first.'];
    if (is_superadmin($u)) return [true, ''];
    $st = $pdo->prepare('SELECT TIMESTAMPDIFF(HOUR, created_at, NOW()) FROM users WHERE user_id = ?');
    $st->execute([(int)$u['user_id']]);
    if ((int)$st->fetchColumn() < 72) {
        return [false, 'You can add other people, organisations and projects once your login is 72 hours old. You can add yourself now with Create my entry.'];
    }
    try {
        $st = $pdo->prepare('SELECT trusted_from FROM users WHERE user_id = ? AND trusted_from > NOW()');
        $st->execute([(int)$u['user_id']]);
        $tf = $st->fetchColumn();
        if ($tf) return [false, 'You can add other people, organisations and projects from ' . date('j M Y, H:i', strtotime((string)$tf)) . ', 72 hours after you claimed your entry using an email address.'];
    } catch (Throwable $e) { /* column not there yet */ }
    return [true, ''];
}

/** Sends the visitor away with the reason if they may not add. Call at the top of an Add form. */
function require_may_add(PDO $pdo, string $kind, string $nextUrl): void {
    $me = current_user();
    if (!$me) {
        $_SESSION['login_next'] = $nextUrl;
        set_flash('info', 'Sign in to add ' . ($kind === 'person' ? 'someone' : 'an ' . $kind) . '.');
        redirect('login.php');
    }
    [$ok, $why] = user_may_add($pdo, $me);
    if (!$ok) {
        set_flash('danger', $why);
        redirect(!empty($me['person_id']) ? ($kind === 'person' ? 'persons.php' : ($kind === 'organisation' ? 'organisations.php' : 'projects.php')) : 'account.php');
    }
}

/* ---------- Owners and creators ---------- */

function admin_scope_info(string $kind): array {
    return $kind === 'organisation'
        ? ['table' => 'user_org_admins',     'col' => 'organisation_id', 'rec' => 'organisations', 'label' => 'organisation']
        : ['table' => 'user_project_admins', 'col' => 'project_id',      'rec' => 'projects',      'label' => 'project'];
}

function scope_has_admin(PDO $pdo, string $kind, int $id): bool {
    $i = admin_scope_info($kind);
    $st = $pdo->prepare("SELECT 1 FROM {$i['table']} WHERE {$i['col']} = ? LIMIT 1");
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

/** The current user created this organisation or project and it has no admin yet. */
function creator_holds_rights(PDO $pdo, string $kind, int $id): bool {
    $u = current_user();
    if (!$u || $id <= 0) return false;
    $i = admin_scope_info($kind);
    try {
        $st = $pdo->prepare("SELECT created_by_user_id FROM {$i['rec']} WHERE {$i['col']} = ?");
        $st->execute([$id]);
        $creator = (int)$st->fetchColumn();
    } catch (Throwable $e) { return false; }
    return $creator > 0 && $creator === (int)$u['user_id'] && !scope_has_admin($pdo, $kind, $id);
}

/** Edit (and link people to) an organisation: its admins, system admins, or its creator while it has no admin. */
function can_edit_org(PDO $pdo, int $id): bool     { return is_org_admin($pdo, $id) || creator_holds_rights($pdo, 'organisation', $id); }
function can_edit_project(PDO $pdo, int $id): bool { return is_project_admin($pdo, $id) || creator_holds_rights($pdo, 'project', $id); }

/** Delete: system admins, or the creator while the record has no admin. Admins of the record cannot delete it. */
function can_delete_org(PDO $pdo, int $id): bool     { return is_superadmin() || creator_holds_rights($pdo, 'organisation', $id); }
function can_delete_project(PDO $pdo, int $id): bool { return is_superadmin() || creator_holds_rights($pdo, 'project', $id); }

/** Records the creator on a new organisation or project (blank stays "system"). */
function record_creator(PDO $pdo, string $kind, int $id): void {
    $u = current_user();
    if (!$u || $id <= 0) return;
    $i = admin_scope_info($kind);
    try {
        $pdo->prepare("UPDATE {$i['rec']} SET created_by_user_id = ? WHERE {$i['col']} = ? AND created_by_user_id IS NULL")->execute([(int)$u['user_id'], $id]);
    } catch (Throwable $e) { error_log('record_creator: ' . $e->getMessage()); }
}

/* ---------- Admin proposals ---------- */

function scope_name(PDO $pdo, string $kind, int $id): string {
    $i = admin_scope_info($kind);
    $st = $pdo->prepare("SELECT name FROM {$i['rec']} WHERE {$i['col']} = ?");
    $st->execute([$id]);
    return (string)$st->fetchColumn();
}

function admin_assign(PDO $pdo, string $kind, int $scopeId, int $userId, ?int $grantedBy): void {
    $i = admin_scope_info($kind);
    $pdo->prepare("INSERT IGNORE INTO {$i['table']} (user_id, {$i['col']}, granted_by) VALUES (?,?,?)")->execute([$userId, $scopeId, $grantedBy]);
}

/** Proposes a person as admin. A creator proposing themselves counts as agreed. Returns [ok, message]. */
function admin_propose(PDO $pdo, string $kind, int $scopeId, int $personId): array {
    $me = current_user();
    if (!$me) return [false, 'Sign in first.'];
    $name  = scope_name($pdo, $kind, $scopeId);
    $label = admin_scope_info($kind)['label'];
    $st = $pdo->prepare('SELECT full_name FROM persons WHERE person_id = ?');
    $st->execute([$personId]);
    $pname = (string)$st->fetchColumn();
    if ($name === '' || $pname === '') return [false, 'That person or ' . $label . ' was not found.'];

    $st = $pdo->prepare('SELECT user_id FROM users WHERE person_id = ?');
    $st->execute([$personId]);
    $theirUser = (int)$st->fetchColumn();
    if ($theirUser) {
        $i = admin_scope_info($kind);
        $st = $pdo->prepare("SELECT 1 FROM {$i['table']} WHERE user_id = ? AND {$i['col']} = ?");
        $st->execute([$theirUser, $scopeId]);
        if ($st->fetchColumn()) return [false, $pname . ' is already an admin of ' . $name . '.'];
    }
    $st = $pdo->prepare("SELECT 1 FROM admin_todos WHERE kind = 'admin_proposal' AND done_at IS NULL AND scope_type = ? AND scope_id = ? AND person_id = ?");
    $st->execute([$kind, $scopeId, $personId]);
    if ($st->fetchColumn()) return [false, $pname . ' is already proposed as admin of ' . $name . '.'];

    // Proposing yourself counts as agreeing
    if ($theirUser && $theirUser === (int)$me['user_id']) {
        admin_assign($pdo, $kind, $scopeId, $theirUser, (int)$me['user_id']);
        $pdo->prepare("INSERT INTO admin_todos (kind, scope_type, scope_id, person_id, raised_by, summary, done_at, done_by, outcome) VALUES ('admin_proposal', ?, ?, ?, ?, ?, NOW(), ?, 'Accepted: proposed by themselves')")
            ->execute([$kind, $scopeId, $personId, (int)$me['user_id'], mb_substr($pname . ' is admin of the ' . $label . ' ' . $name, 0, 500), (int)$me['user_id']]);
        return [true, 'You are now an admin of ' . $name . '.'];
    }

    $proposer = user_label($me);
    todo_add($pdo, 'admin_proposal', $pname . ' is proposed as admin of the ' . $label . ' ' . $name . ' (proposed by ' . $proposer . ')', $kind, $scopeId, $personId, ['proposed_by' => (int)$me['user_id']]);

    // Already signed up: tell them now. Not yet: they are asked as soon as they have claimed their entry.
    $note = ' They are asked when they claim their own entry.';
    if ($theirUser) {
        $st = $pdo->prepare('SELECT email FROM persons WHERE person_id = ?');
        $st->execute([$personId]);
        $to = trim((string)$st->fetchColumn());
        $sent = false;
        if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $sent = send_templated($to, 'admin-proposed', ['name' => $pname, 'proposer' => $proposer, 'kind' => $label, 'scope_name' => $name,
                'link' => auth_url('admin_proposals.php'), 'group_full' => group_full()]);
        }
        $note = $sent ? ' They have been emailed, and the proposal is on their account page.' : ' The proposal is on their account page.';
    }
    return [true, $pname . ' is proposed as admin of ' . $name . '.' . $note];
}

/** Open proposals waiting for this person to answer. */
function admin_proposals_for_person(PDO $pdo, int $personId): array {
    if ($personId <= 0) return [];
    try {
        $st = $pdo->prepare("SELECT t.todo_id, t.scope_type, t.scope_id, t.created_at, COALESCE(o.name, pj.name) AS scope_name
                             FROM admin_todos t
                             LEFT JOIN organisations o ON t.scope_type = 'organisation' AND o.organisation_id = t.scope_id
                             LEFT JOIN projects pj ON t.scope_type = 'project' AND pj.project_id = t.scope_id
                             WHERE t.kind = 'admin_proposal' AND t.done_at IS NULL AND t.person_id = ? ORDER BY t.todo_id");
        $st->execute([$personId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/** Open proposals for an organisation or project, with the proposed people's names. */
function admin_proposals_for_scope(PDO $pdo, string $kind, int $scopeId): array {
    try {
        $st = $pdo->prepare("SELECT t.todo_id, t.raised_by, p.person_id, p.full_name FROM admin_todos t JOIN persons p ON p.person_id = t.person_id
                             WHERE t.kind = 'admin_proposal' AND t.done_at IS NULL AND t.scope_type = ? AND t.scope_id = ? ORDER BY t.todo_id");
        $st->execute([$kind, $scopeId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/** The proposed person answers: accepted ones make them admin, the rest are declined. */
function admin_proposals_answer(PDO $pdo, array $me, array $acceptIds): void {
    $pid = (int)($me['person_id'] ?? 0);
    $who = user_label($me);
    foreach (admin_proposals_for_person($pdo, $pid) as $t) {
        $yes = in_array((int)$t['todo_id'], $acceptIds, true);
        if ($yes) admin_assign($pdo, (string)$t['scope_type'], (int)$t['scope_id'], (int)$me['user_id'], (int)$me['user_id']);
        $pdo->prepare('UPDATE admin_todos SET done_at = NOW(), done_by = ?, outcome = ? WHERE todo_id = ?')
            ->execute([(int)$me['user_id'], ($yes ? 'Accepted' : 'Declined') . ' by ' . $who, (int)$t['todo_id']]);
        try {
            $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, after_json) VALUES (?,?,?,?,?,?)')
                ->execute([(int)$me['user_id'], 'admin_proposals.php', (string)$t['scope_type'], (int)$t['scope_id'], $yes ? 'accept_admin' : 'decline_admin', json_encode(['todo_id' => (int)$t['todo_id'], 'user_id' => (int)$me['user_id']])]);
        } catch (Throwable $e) { /* log only */ }
    }
}

/** The proposer or a system admin withdraws an open proposal. Returns [ok, message]. */
function admin_proposal_withdraw_one(PDO $pdo, int $todoId): array {
    $me = current_user();
    if (!$me) return [false, 'Sign in first.'];
    $st = $pdo->prepare("SELECT * FROM admin_todos WHERE todo_id = ? AND kind = 'admin_proposal' AND done_at IS NULL");
    $st->execute([$todoId]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t) return [false, 'That proposal has already been answered or withdrawn.'];
    if (!is_superadmin($me) && (int)$t['raised_by'] !== (int)$me['user_id']) return [false, 'Only whoever made the proposal, or a superadmin, can withdraw it.'];
    $pdo->prepare('UPDATE admin_todos SET done_at = NOW(), done_by = ?, outcome = ? WHERE todo_id = ?')->execute([(int)$me['user_id'], 'Withdrawn by ' . user_label($me), $todoId]);
    return [true, 'Proposal withdrawn.'];
}

/** An organisation or project is being deleted: close its open proposals. */
function admin_proposals_withdraw(PDO $pdo, string $kind, int $scopeId): void {
    try {
        $pdo->prepare("UPDATE admin_todos SET done_at = NOW(), outcome = 'Withdrawn: the record was deleted' WHERE kind = 'admin_proposal' AND done_at IS NULL AND scope_type = ? AND scope_id = ?")
            ->execute([$kind, $scopeId]);
    } catch (Throwable $e) { error_log('withdraw proposals: ' . $e->getMessage()); }
}

/** The person whose full name is exactly this (case ignored). [id, ''] or [0, why]. */
function person_by_exact_name(PDO $pdo, string $name): array {
    $name = trim($name);
    if ($name === '') return [0, 'Type the name of the person.'];
    $st = $pdo->prepare('SELECT person_id FROM persons WHERE LOWER(full_name) = LOWER(?)');
    $st->execute([$name]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return [0, 'Nobody called "' . $name . '" is in the database. Add them first, then propose them.'];
    if (count($ids) > 1) return [0, 'More than one person is called "' . $name . '". Open the one you mean and use the link there instead.'];
    return [(int)$ids[0], ''];
}

/** Proposals made on an Add organisation / Add project form, after the record is saved. Returns messages. */
function admin_proposals_from_form(PDO $pdo, string $kind, int $scopeId): array {
    $msgs = [];
    $me = current_user();
    if (!empty($_POST['admin_self']) && $me && !empty($me['person_id'])) {
        [$ok, $m] = admin_propose($pdo, $kind, $scopeId, (int)$me['person_id']);
        $msgs[] = $m;
    }
    $typed = trim((string)($_POST['admin_person'] ?? ''));
    if ($typed !== '') {
        [$pid, $why] = person_by_exact_name($pdo, $typed);
        if ($pid) { [$ok, $m] = admin_propose($pdo, $kind, $scopeId, $pid); $msgs[] = $m; }
        else $msgs[] = $why;
    }
    return $msgs;
}

/** Fields for proposing admins on an Add organisation / Add project form. */
function render_admin_proposal_fields(PDO $pdo, string $kind): string {
    $me = current_user();
    $list = '';
    foreach ($pdo->query("SELECT full_name FROM persons ORDER BY COALESCE(NULLIF(sort_as, ''), full_name)")->fetchAll(PDO::FETCH_COLUMN) as $n) $list .= '<option value="' . h($n) . '">';
    $label = admin_scope_info($kind)['label'];
    $out = '<div class="form-group"><label for="admin_person">Who should administer this ' . $label . '? <span class="field-hint-inline">(optional)</span></label>';
    if ($me && !empty($me['person_id'])) {
        $out .= '<label class="check-inline"><input type="checkbox" name="admin_self" value="1"> I will administer it</label><br>';
    }
    $out .= '<input type="text" id="admin_person" name="admin_person" list="admin_people" class="form-control" placeholder="Another person already in the database: start typing their name" autocomplete="off">'
          . '<datalist id="admin_people">' . $list . '</datalist>'
          . '<p class="field-hint">You are not made admin automatically. Each person you propose is asked to accept when they have claimed their own entry. Until someone is admin, only you and system admins can edit this ' . $label . '.</p></div>';
    return $out;
}
