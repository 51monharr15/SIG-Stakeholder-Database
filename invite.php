<?php // stakeholders/invite.php — a claim link: remember it, then sign in
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$token = (string)($_GET['t'] ?? '');
$stmt = $pdo->prepare('SELECT i.person_id, p.full_name FROM user_invites i JOIN persons p ON p.person_id = i.person_id
                       WHERE i.token_hash = ? AND i.used_at IS NULL AND i.expires_at > NOW()');
$stmt->execute([hash('sha256', $token)]);
$inv = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$inv) {
    set_flash('danger', 'That claim link has expired or been used. Press Claim on the entry again for a new one.');
    redirect('login.php');
}
$_SESSION['invite_token'] = $token;
$_SESSION['login_next']   = '/stakeholders/person_detail.php?id=' . (int)$inv['person_id'];
set_flash('info', 'Welcome, ' . $inv['full_name'] . '. Sign in any way you like, and the entry becomes yours.');
redirect('login.php');
