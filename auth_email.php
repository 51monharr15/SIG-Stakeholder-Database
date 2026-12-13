<?php // stakeholders/auth_email.php — follows an emailed sign-in link
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$token = (string)($_GET['t'] ?? '');
$stmt = $pdo->prepare('SELECT token_id, email FROM email_login_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
$stmt->execute([hash('sha256', $token)]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    set_flash('danger', 'That sign-in link has expired or been used. Ask for a new one.');
    redirect('login.php');
}
$_SESSION['shared_pending'] = !empty($_GET['s']) ? 1 : 0;
$pdo->prepare('UPDATE email_login_tokens SET used_at = NOW() WHERE token_id = ?')->execute([$row['token_id']]);
finish_login($pdo, 'email', $row['email'], $row['email'], null);
after_login_redirect();
