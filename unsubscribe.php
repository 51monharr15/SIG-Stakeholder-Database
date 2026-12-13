<?php // stakeholders/unsubscribe.php — "stop messages" link at the foot of every message
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$pid = (int)($_GET['p'] ?? 0);
$t   = (string)($_GET['t'] ?? '');
$stmt = $pdo->prepare('SELECT unsubscribe_token, full_name FROM persons WHERE person_id = ?');
$stmt->execute([$pid]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$ok = $row && $row['unsubscribe_token'] && hash_equals($row['unsubscribe_token'], $t);
if ($ok) $pdo->prepare('UPDATE persons SET accept_messages = 0 WHERE person_id = ?')->execute([$pid]);

$pageTitle = 'Messages';
require 'includes/header.php';
?>
<div class="page-header"><h1>Messages</h1></div>
<?php if ($ok): ?>
  <div class="alert alert-success">Done. You won't receive messages from users of the stakeholder database any more.</div>
  <p>To turn them back on, sign in and change the setting on <a href="account.php#messages">your account</a>.</p>
<?php else: ?>
  <div class="alert alert-warning">That link isn't valid. Use the link from your most recent message.</div>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
