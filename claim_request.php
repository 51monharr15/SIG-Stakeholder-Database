<?php // stakeholders/claim_request.php — the Claim button: emails a claim link for an unclaimed entry
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
csrf_check();
$pid  = (int)($_POST['person_id'] ?? 0);
$back = 'person_detail.php?id=' . $pid;

$stmt = $pdo->prepare('SELECT person_id, full_name, email FROM persons WHERE person_id = ?');
$stmt->execute([$pid]);
$p = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$p) redirect('persons.php');
if (person_is_claimed($pdo, $pid)) { set_flash('info', 'This entry has already been claimed.'); redirect($back); }

// Send to the email on the entry; only if there isn't one, to the address typed in
$recorded = trim((string)$p['email']);
$typed    = false;
if (filter_var($recorded, FILTER_VALIDATE_EMAIL)) {
    $to = $recorded;
} else {
    $to = strtolower(trim((string)($_POST['email'] ?? '')));
    $typed = true;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { set_flash('danger', 'Enter the email address to send the claim link to.'); redirect($back); }
}

// Keep it from being used to flood anyone: 3 claim emails per entry per day, 10 per visitor per day
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM user_invites WHERE person_id = ? AND created_at >= NOW() - INTERVAL 1 DAY),
                              (SELECT COUNT(*) FROM email_login_tokens WHERE requested_ip = ? AND created_at >= NOW() - INTERVAL 1 DAY)');
$stmt->execute([$pid, 'claim:' . $ip]);
[$perEntry, $perIp] = $stmt->fetch(PDO::FETCH_NUM);
if ($perEntry >= 3 || $perIp >= 10) { set_flash('warning', 'Several claim emails have already been sent for this today. Check the inbox, or try again tomorrow.'); redirect($back); }

$ok = send_claim_link($pdo, $p, $to, $typed);
// Count this visitor's requests in the same place as email sign-in requests
$pdo->prepare('INSERT INTO email_login_tokens (token_hash, email, requested_ip, expires_at, used_at) VALUES (?,?,?, NOW(), NOW())')
    ->execute([hash('sha256', random_token()), $to, 'claim:' . $ip]);
set_flash($ok ? 'success' : 'danger', $ok ? 'Claim link sent to ' . mask_email($to) . '.' : 'The email couldn\'t be sent. Try again in a minute.');
redirect($back);
