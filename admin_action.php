<?php // stakeholders/admin_action.php — grant and remove admin rights, make invites (POST only)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
csrf_check();
$me = current_user();
if (!$me) { set_flash('danger', 'Sign in first.'); redirect('login.php'); }

$action = (string)($_POST['action'] ?? '');
$back   = (string)($_POST['back'] ?? 'index.php');
if ($back === '' || strpos($back, '//') === 0 || preg_match('#^[a-z]+:#i', $back)) $back = 'index.php';
$uid    = (int)($_POST['user_id'] ?? 0);
$orgId  = (int)($_POST['organisation_id'] ?? 0);
$projId = (int)($_POST['project_id'] ?? 0);
$pid    = (int)($_POST['person_id'] ?? 0);

$log = function (string $what, ?string $type, int $id, array $detail) use ($pdo, $me) {
    $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, after_json) VALUES (?,?,?,?,?,?)')
        ->execute([(int)$me['user_id'], 'admin_action.php', $type, $id ?: null, $what, json_encode($detail)]);
};
$deny = function (string $msg) use ($back) { set_flash('danger', $msg); redirect($back); };

switch ($action) {
    case 'grant_org_admin':
    case 'revoke_org_admin':
        if (!is_org_admin($pdo, $orgId)) $deny('Only this organisation\'s admins or a system admin can change its admins.');
        if ($action === 'grant_org_admin') {
            $pdo->prepare('INSERT IGNORE INTO user_org_admins (user_id, organisation_id, granted_by) VALUES (?,?,?)')->execute([$uid, $orgId, $me['user_id']]);
        } else {
            $pdo->prepare('DELETE FROM user_org_admins WHERE user_id = ? AND organisation_id = ?')->execute([$uid, $orgId]);
        }
        $log($action, 'organisation', $orgId, ['user_id' => $uid]);
        set_flash('success', $action === 'grant_org_admin' ? 'Admin added.' : 'Admin removed.');
        break;

    case 'grant_project_admin':
    case 'revoke_project_admin':
        if (!is_project_admin($pdo, $projId)) $deny('Only this project\'s admins or a system admin can change its admins.');
        if ($action === 'grant_project_admin') {
            $pdo->prepare('INSERT IGNORE INTO user_project_admins (user_id, project_id, granted_by) VALUES (?,?,?)')->execute([$uid, $projId, $me['user_id']]);
        } else {
            $pdo->prepare('DELETE FROM user_project_admins WHERE user_id = ? AND project_id = ?')->execute([$uid, $projId]);
        }
        $log($action, 'project', $projId, ['user_id' => $uid]);
        set_flash('success', $action === 'grant_project_admin' ? 'Admin added.' : 'Admin removed.');
        break;

    case 'propose_org_admin':
    case 'propose_project_admin':
        $kind = $action === 'propose_org_admin' ? 'organisation' : 'project';
        $sid  = $kind === 'organisation' ? $orgId : $projId;
        if (!($kind === 'organisation' ? can_edit_org($pdo, $sid) : can_edit_project($pdo, $sid))) $deny('Only this ' . $kind . '\'s admins, a system admin, or its creator until it has an admin, can propose an admin.');
        if (!empty($_POST['self'])) {
            if (!$me['person_id']) $deny('You need an entry of your own first.');
            $proposed = (int)$me['person_id'];
        } else {
            [$proposed, $why] = person_by_exact_name($pdo, (string)($_POST['person_name'] ?? ''));
            if (!$proposed) $deny($why);
        }
        [$ok, $msg] = admin_propose($pdo, $kind, $sid, $proposed);
        $log('propose_admin', $kind, $sid, ['person_id' => $proposed]);
        set_flash($ok ? 'success' : 'warning', $msg);
        break;

    case 'withdraw_proposal':
        [$ok, $msg] = admin_proposal_withdraw_one($pdo, (int)($_POST['todo_id'] ?? 0));
        $log('withdraw_proposal', null, 0, ['todo_id' => (int)($_POST['todo_id'] ?? 0)]);
        set_flash($ok ? 'success' : 'warning', $msg);
        break;

    case 'grant_super':
    case 'revoke_super':
        if (!is_superadmin($me)) $deny('Only a system admin can do that.');
        if ($action === 'revoke_super') {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_superadmin = 1')->fetchColumn();
            if ($n <= 1) $deny('That\'s the last system admin. Make someone else system admin first.');
        }
        $pdo->prepare('UPDATE users SET is_superadmin = ? WHERE user_id = ?')->execute([$action === 'grant_super' ? 1 : 0, $uid]);
        $log($action, 'user', $uid, []);
        set_flash('success', $action === 'grant_super' ? 'System admin added.' : 'System admin removed.');
        break;

    case 'set_accept_messages':
        if (!$me['person_id']) $deny('You need an entry first.');
        $on = !empty($_POST['accept_messages']) ? 1 : 0;
        $pdo->prepare('UPDATE persons SET accept_messages = ? WHERE person_id = ?')->execute([$on, $me['person_id']]);
        $log('set_accept_messages', 'person', (int)$me['person_id'], ['accept_messages' => $on]);
        set_flash('success', $on ? 'Other users can now message you.' : 'Messages from other users are now off.');
        break;

    case 'notify_listed':
        if (!is_superadmin($me)) $deny('Only system admins can do that.');
        $ids = array_map('intval', (array)($_POST['tell'] ?? []));
        if (!$ids) $deny('Tick the people to send to first.');
        $n = tell_people_listed($pdo, $ids);
        $log('notify_listed', null, 0, ['sent' => $n]);
        set_flash('success', 'Sent to ' . $n . ' ' . ($n === 1 ? 'person' : 'people') . '. ' . people_not_told($pdo) . ' still not told.');
        break;

    case 'withdraw_agreement':
        $pdo->prepare('UPDATE users SET agreed_at = NULL WHERE user_id = ?')->execute([(int)$me['user_id']]);
        $log('withdraw_agreement', 'user', (int)$me['user_id'], []);
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('info', 'Your sign-up agreement is withdrawn and you are signed out. Your entry stays as it is. If you sign in again you will be asked to agree first.');
        $back = 'login.php';
        break;

    case 'create_my_entry':
        if ($me['person_id']) $deny('You already have an entry.');
        $name = trim((string)($_POST['full_name'] ?? '')) ?: (string)$me['display_name'];
        if ($name === '') $deny('Enter your name.');
        // Fill in what the sign-in services have confirmed: ORCID iD (if nobody else has it) and email address
        $st = $pdo->prepare("SELECT provider_subject FROM user_logins WHERE user_id = ? AND provider = 'orcid' LIMIT 1");
        $st->execute([$me['user_id']]);
        $myOrcid = (string)$st->fetchColumn();
        if ($myOrcid !== '') { $st = $pdo->prepare('SELECT 1 FROM persons WHERE orcid = ?'); $st->execute([$myOrcid]); if ($st->fetchColumn()) $myOrcid = ''; }
        $myEmail = user_verified_emails($pdo, (int)$me['user_id'])[0] ?? null;
        $pdo->prepare('INSERT INTO persons (full_name, sort_as, orcid, email, created_by_user_id) VALUES (?, ?, ?, ?, ?)')
            ->execute([$name, name_sort_key($name), $myOrcid ?: null, $myEmail, $me['user_id']]);
        $newPid = (int)$pdo->lastInsertId();
        add_person_source($pdo, $newPid, source_self(), 'Signed up');
        $pdo->prepare('UPDATE persons SET informed_at = NOW() WHERE person_id = ?')->execute([$newPid]);
        $pdo->prepare('UPDATE users SET person_id = ? WHERE user_id = ?')->execute([$newPid, $me['user_id']]);
        record_claim($pdo, $newPid, (int)$me['user_id'], 'created own entry', sender_email($pdo, $me));
        $log('create_my_entry', 'person', $newPid, ['full_name' => $name]);
        set_flash('success', 'Your entry is created. Add your details below.');
        redirect('person_form.php?id=' . $newPid);

    case 'set_tester':
        if (!is_superadmin($me)) $deny('Only a system admin can do that.');
        $on = !empty($_POST['is_tester']) ? 1 : 0;
        $pdo->prepare('UPDATE users SET is_tester = ? WHERE user_id = ?')->execute([$on, $uid]);
        $log('set_tester', 'user', $uid, ['is_tester' => $on]);
        set_flash('success', $on ? 'Now a tester.' : 'No longer a tester.');
        break;

    case 'set_switch':
        if (!is_superadmin($me)) $deny('Only a system admin can do that.');
        $f = (string)($_POST['feature'] ?? '');
        if (!isset(feature_list()[$f])) $deny('Unknown feature.');
        $v = (string)($_POST['value'] ?? '');
        if (!isset(feature_levels()[$v])) $deny('Unknown setting.');
        $pdo->prepare('INSERT INTO app_settings (name, value, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)')
            ->execute(['feature.' . $f, $v, $me['user_id']]);
        $log('set_switch', null, 0, ['feature' => $f, 'value' => $v]);
        set_flash('success', 'Saved: ' . feature_list()[$f] . ': enabled for ' . feature_label($v) . '.');
        break;

    default:
        $deny('Unknown action.');
}
redirect($back);
