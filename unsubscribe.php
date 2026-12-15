<?php // stakeholders/unsubscribe.php — the "stop messages" link at the foot of every message
// Opening the link changes nothing. The page says whether messages are on or off, what pressing the button does, and
// the button to go back. This works from the emailed link alone: no sign-in needed.
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$pid = (int)($_REQUEST['p'] ?? 0);
$t   = (string)($_REQUEST['t'] ?? '');
$stmt = $pdo->prepare('SELECT unsubscribe_token, full_name, accept_messages FROM persons WHERE person_id = ?');
$stmt->execute([$pid]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$ok = $row && $row['unsubscribe_token'] && hash_equals($row['unsubscribe_token'], $t);

$changed = null;
if ($ok && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $want = ($_POST['action'] ?? '') === 'start' ? 1 : (($_POST['action'] ?? '') === 'stop' ? 0 : null);
    if ($want !== null && (int)$row['accept_messages'] !== $want) {
        $pdo->prepare('UPDATE persons SET accept_messages = ? WHERE person_id = ?')->execute([$want, $pid]);
        $row['accept_messages'] = $want;
        $changed = $want;
    } elseif ($want !== null) {
        $changed = $want;
    }
}
$on = $ok && (int)$row['accept_messages'] === 1;

$pageTitle = 'Messages';
require 'includes/header.php';
?>
<div class="page-header"><h1>Messages from database users</h1></div>
<?php if (!$ok): ?>
  <div class="alert alert-warning">That link isn't valid. Use the link from your most recent message.</div>
<?php else: ?>
  <?php if ($changed === 1): ?>
    <div class="alert alert-success">Messages are now <strong>on</strong> again for <?= h($row['full_name']) ?>.</div>
  <?php elseif ($changed === 0): ?>
    <div class="alert alert-success">Messages are now <strong>off</strong> for <?= h($row['full_name']) ?>.</div>
  <?php endif; ?>
  <p>Messages to <strong><?= h($row['full_name']) ?></strong> are currently <strong><?= $on ? 'on' : 'off' ?></strong>.</p>
  <?php if ($on): ?>
    <p>Other users of the database can send you a message. It arrives as an email, and they never see your email address unless you reply. If you press the button below, nobody can message you through the database. Nothing else about your entry changes.</p>
    <form method="POST">
      <input type="hidden" name="p" value="<?= (int)$pid ?>"><input type="hidden" name="t" value="<?= h($t) ?>"><input type="hidden" name="action" value="stop">
      <button class="btn btn-primary">Stop messages</button>
    </form>
  <?php else: ?>
    <p>Nobody can message you through the database. If you press the button below, other users can send you messages again, as emails, and they never see your email address unless you reply.</p>
    <form method="POST">
      <input type="hidden" name="p" value="<?= (int)$pid ?>"><input type="hidden" name="t" value="<?= h($t) ?>"><input type="hidden" name="action" value="start">
      <button class="btn btn-primary">Turn messages back on</button>
    </form>
  <?php endif; ?>
  <p class="text-muted">This changes only the entry for <?= h($row['full_name']) ?>. You can also change it at any time on <a href="account.php#messages">your account</a> after signing in.</p>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
