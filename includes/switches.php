<?php // stakeholders/includes/switches.php — release switches and the admin to-do list
//
// Release switches for experimental features. Each is enabled for None, System admins, Admins, Testers or All; each level
// includes the ones before it (system admins and admins are always testers). "All" is still experimental: it can be turned off.
// When a feature is declared live, its line here and its feature() checks are removed from the code, so it simply becomes
// part of the database and leaves the list. A feature with no setting yet is for System admins.

function feature_list(): array {
    // Empty: every feature built so far has been declared live (14 Dec 2026, before any rollout). Add a line here for each new experimental feature.
    return [];
}

function feature_setting(string $name): string {
    global $pdo;
    static $all = null;
    if ($all === null) {
        $all = [];
        try {
            foreach ($pdo->query('SELECT name, value FROM app_settings') as $r) $all[$r['name']] = (string)$r['value'];
        } catch (Throwable $e) { /* table not created yet */ }
    }
    if (!isset(feature_list()[$name])) return 'everyone'; // declared live
    return $all['feature.' . $name] ?? 'superadmins';
}

/** Is this feature switched on for the current user? */
function feature(string $name, ?array $u = null): bool {
    $v = feature_setting($name);
    if ($v === 'everyone') return true;
    if ($v === 'off')      return false;
    $u = $u ?? current_user();
    if (!$u) return false;
    if (is_superadmin($u)) return true;
    if ($v === 'testers' && !empty($u['is_tester'])) return true;
    if ($v === 'admins' || $v === 'testers') {
        // Admins are always testers too
        global $pdo;
        $st = $pdo->prepare('SELECT (SELECT COUNT(*) FROM user_org_admins WHERE user_id = ?) + (SELECT COUNT(*) FROM user_project_admins WHERE user_id = ?)');
        $st->execute([(int)$u['user_id'], (int)$u['user_id']]);
        return (int)$st->fetchColumn() > 0;
    }
    return false;
}

/** The choices, as shown on the Admins page: "Feature enabled for …" */
function feature_levels(): array {
    return ['off' => 'None', 'superadmins' => 'System admins', 'admins' => 'Admins', 'testers' => 'Testers', 'everyone' => 'All'];
}

function feature_label(string $v): string {
    return feature_levels()[$v] ?? 'System admins';
}

/* ---------- Admin to-do list ---------- */

/** Adds an item. $scopeType 'organisation' or 'project' sends it to that record's admins (and system admins); null to system admins only. */
function todo_add(PDO $pdo, string $kind, string $summary, ?string $scopeType = null, ?int $scopeId = null, ?int $personId = null, array $data = []): void {
    $u = current_user();
    $pdo->prepare('INSERT INTO admin_todos (kind, scope_type, scope_id, person_id, raised_by, summary, data_json) VALUES (?,?,?,?,?,?,?)')
        ->execute([$kind, $scopeType, $scopeId, $personId, $u ? (int)$u['user_id'] : null, mb_substr($summary, 0, 500), $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null]);
    try {
        $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, after_json) VALUES (?,?,?,?,?,?)')
            ->execute([$u ? (int)$u['user_id'] : null, basename($_SERVER['SCRIPT_NAME'] ?? ''), 'person', $personId, 'todo raised',
                       json_encode(['kind' => $kind, 'summary' => $summary, 'data' => $data], JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {
        error_log('todo_add log: ' . $e->getMessage());
    }
}

/** SQL condition (and parameters) for the to-do items the current user may see. */
function todo_visible_where(): array {
    $u = current_user();
    if (!$u) return ['1 = 0', []];
    if (is_superadmin($u)) return ['1 = 1', []];
    $uid = (int)$u['user_id'];
    return ['((t.scope_type = "organisation" AND t.scope_id IN (SELECT organisation_id FROM user_org_admins WHERE user_id = ?))
           OR (t.scope_type = "project" AND t.scope_id IN (SELECT project_id FROM user_project_admins WHERE user_id = ?)))', [$uid, $uid]];
}

function todo_open_count(PDO $pdo): int {
    if (!feature('todo')) return 0;
    try {
        [$where, $args] = todo_visible_where();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM admin_todos t WHERE t.done_at IS NULL AND t.progress_by IS NULL AND t.kind <> 'admin_proposal' AND $where");
        $stmt->execute($args);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function todo_can_handle(PDO $pdo, array $t): bool {
    if ($t['kind'] === 'admin_proposal') return false;   // answered by the proposed person, not by an admin
    if (is_superadmin()) return true;
    if ($t['scope_type'] === 'organisation') return is_org_admin($pdo, (int)$t['scope_id']);
    if ($t['scope_type'] === 'project')      return is_project_admin($pdo, (int)$t['scope_id']);
    return false;
}

/** The names the database can send as: [['short' => 'SIG', 'full' => 'Stroke Improvement Group'], ...]. System admins keep the list on the Sender names page. */
function group_names(): array {
    global $pdo;
    static $list = null;
    if ($list === null) {
        $list = [];
        try {
            $v = $pdo->query("SELECT value FROM app_settings WHERE name = 'group_names'")->fetchColumn();
            $d = $v ? json_decode((string)$v, true) : null;
            if (is_array($d)) foreach ($d as $r) if (!empty($r['short']) && !empty($r['full'])) $list[] = ['short' => (string)$r['short'], 'full' => (string)$r['full']];
        } catch (Throwable $e) { /* table not there yet */ }
        if (!$list) $list = [['short' => 'SIG', 'full' => 'Stroke Improvement Group']];
    }
    return $list;
}

/** Index in group_names() of the name currently in use (the choice stays until someone chooses another). */
function group_name_index(): int {
    global $pdo;
    $i = 0;
    try { $v = $pdo->query("SELECT value FROM app_settings WHERE name = 'group_name_current'")->fetchColumn(); if ($v !== false) $i = (int)$v; } catch (Throwable $e) {}
    return isset(group_names()[$i]) ? $i : 0;
}

function group_full(): string  { return group_names()[group_name_index()]['full']; }
function group_short(): string { return group_names()[group_name_index()]['short']; }
