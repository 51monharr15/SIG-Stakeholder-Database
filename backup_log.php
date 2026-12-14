<?php // stakeholders/backup_log.php — the nightly backup log, newest first
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$lines = @file(__DIR__ . '/backup_status.txt', FILE_IGNORE_NEW_LINES) ?: [];
$head  = explode('|', (string)array_shift($lines), 3);
$lines = array_reverse($lines);

$pageTitle   = 'Backup log';
$breadcrumbs = [['label' => 'Backup log']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Backup log</h1>
  <div class="subtitle"><?= count($head) === 3 ? htmlspecialchars($head[2] . ' · ' . $head[1]) : 'No report yet' ?></div></div></div>
<pre><?php foreach ($lines as $l): ?><?= strpos($l, 'FAILED') !== false ? '<strong style="color:#b00020">' . htmlspecialchars($l) . '</strong>' : htmlspecialchars($l) ?>

<?php endforeach; ?></pre>
<?php require 'includes/footer.php'; ?>
