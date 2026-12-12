<?php // stakeholders/admin_action.php — grant and remove admin rights, make invites (POST only)
require 'config.php';
session_start();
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
        if (!is_org_admin($pdo, $orgId)) $deny('Only this organisation\'s admins or a superadmin can change its admins.');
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
        if (!is_project_admin($pdo, $projId)) $deny('Only this project\'s admins or a superadmin can change its admins.');
        if ($action === 'grant_project_admin') {
            $pdo->prepare('INSERT IGNORE INTO user_project_admins (user_id, project_id, granted_by) VALUES (?,?,?)')->execute([$uid, $projId, $me['user_id']]);
        } else {
            $pdo->prepare('DELETE FROM user_project_admins WHERE user_id = ? AND project_id = ?')->execute([$uid, $projId]);
        }
        $log($action, 'project', $projId, ['user_id' => $uid]);
        set_flash('success', $action === 'grant_project_admin' ? 'Admin added.' : 'Admin removed.');
        break;

    case 'grant_super':
    case 'revoke_super':
        if (!is_superadmin($me)) $deny('Only a superadmin can do that.');
        if ($action === 'revoke_super') {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_superadmin = 1')->fetchColumn();
            if ($n <= 1) $deny('That\'s the last superadmin. Make someone else superadmin first.');
        }
        $pdo->prepare('UPDATE users SET is_superadmin = ? WHERE user_id = ?')->execute([$action === 'grant_super' ? 1 : 0, $uid]);
        $log($action, 'user', $uid, []);
        set_flash('success', $action === 'grant_super' ? 'Superadmin added.' : 'Superadmin removed.');
        break;

    case 'create_invite':
        $linked = $pdo->prepare('SELECT 1 FROM person_organisation_roles r JOIN user_org_admins a ON a.organisation_id = r.organisation_id WHERE r.person_id = ? AND a.user_id = ?
                                 UNION SELECT 1 FROM person_project_roles r JOIN user_project_admins a ON a.project_id = r.project_id WHERE r.person_id = ? AND a.user_id = ?');
        $linked->execute([$pid, $me['user_id'], $pid, $me['user_id']]);
        if (!can_edit_person($pdo, $pid) && !$linked->fetchColumn()) $deny('You can only invite people you created or who are linked to something you admin.');
        if (person_is_claimed($pdo, $pid)) $deny('This person already has a sign-in.');
        $token = random_token();
        $pdo->prepare('INSERT INTO user_invites (token_hash, person_id, created_by, expires_at) VALUES (?,?,?, NOW() + INTERVAL 30 DAY)')
            ->execute([hash('sha256', $token), $pid, $me['user_id']]);
        $_SESSION['new_invite'] = ['person_id' => $pid, 'link' => auth_url('invite.php?t=' . $token)];
        $log('create_invite', 'person', $pid, []);
        if (!empty($_POST['send_email'])) {
            $stmt = $pdo->prepare('SELECT full_name, email FROM persons WHERE person_id = ?');
            $stmt->execute([$pid]);
            $p = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($p && filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
                $text = "Hello " . $p['full_name'] . ",\n\n" . user_label($me) . " has invited you to look after your own entry in the Stroke Ecosystem stakeholder database.\n\n"
                      . "Open this link and sign in any way you like (email, ORCID, Google or LinkedIn where available):\n\n" . $_SESSION['new_invite']['link'] . "\n\nThe link lasts 30 days and works once.\n";
                $ok = send_email($p['email'], 'Your invitation to the stakeholder database', $text);
                set_flash($ok ? 'success' : 'warning', $ok ? 'Invite emailed to ' . $p['email'] . '.' : 'The invite email couldn\'t be sent. Copy the link below instead.');
            } else {
                set_flash('warning', 'This person has no email address on their entry. Copy the link below and send it yourself.');
            }
        } else {
            set_flash('success', 'Invite link created. Copy it below.');
        }
        break;

    case 'create_my_entry':
        if ($me['person_id']) $deny('You already have an entry.');
        $name = trim((string)($_POST['full_name'] ?? '')) ?: (string)$me['display_name'];
        if ($name === '') $deny('Enter your name.');
        $pdo->prepare('INSERT INTO persons (full_name, created_by_user_id) VALUES (?, ?)')->execute([$name, $me['user_id']]);
        $newPid = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE users SET person_id = ? WHERE user_id = ?')->execute([$newPid, $me['user_id']]);
        $log('create_my_entry', 'person', $newPid, ['full_name' => $name]);
        set_flash('success', 'Your entry is created. Add your details below.');
        redirect('person_form.php?id=' . $newPid);

    default:
        $deny('Unknown action.');
}
redirect($back);
