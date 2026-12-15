<?php // stakeholders/admin_proposals.php — someone has proposed you as admin of an organisation or project: tick the ones you accept
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
if (!$me) redirect('login.php?next=' . urlencode('/stakeholders/admin_proposals.php'));
$pid = (int)($me['person_id'] ?? 0);
$proposals = admin_proposals_for_person($pdo, $pid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_POST['later'])) { if (!empty($_SESSION['after_login']) || !empty($_SESSION['first_claim'])) after_login_redirect(); redirect('account.php'); }
    $accept = array_map('intval', (array)($_POST['accept'] ?? []));
    admin_proposals_answer($pdo, $me, $accept);
    $n = count(array_intersect($accept, array_column($proposals, 'todo_id')));
    set_flash('success', $n ? 'You are now an admin of ' . $n . ($n === 1 ? ' record.' : ' records.') : 'No admin rights added.');
    if (!empty($_SESSION['after_login']) || !empty($_SESSION['first_claim'])) after_login_redirect();
    redirect('account.php');
}

$pageTitle   = 'Admin proposals';
$breadcrumbs = [['label' => 'Your account', 'url' => 'account.php'], ['label' => 'Admin proposals']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Admin proposals</h1></div></div>
<?php show_flash(); ?>
<?php if (!$pid): ?>
  <p>You have no entry of your own yet. Proposals made for you appear here once you have claimed your entry.</p>
<?php elseif (!$proposals): ?>
  <p class="cell-empty">Nothing is waiting for you.</p>
<?php else: ?>
  <p>You have been proposed as admin of these. Tick the ones you accept. Anything you leave unticked is declined.</p>
  <form method="POST"><?= csrf_field() ?>
    <ul class="admin-list">
    <?php foreach ($proposals as $t): $url = $t['scope_type'] === 'organisation' ? 'organisation_detail.php' : 'project_detail.php'; ?>
      <li><label class="check-inline"><input type="checkbox" name="accept[]" value="<?= (int)$t['todo_id'] ?>">
        Admin of the <?= h($t['scope_type']) ?> <a href="<?= $url ?>?id=<?= (int)$t['scope_id'] ?>" target="_blank"><?= h($t['scope_name'] ?? '') ?></a></label></li>
    <?php endforeach; ?>
    </ul>
    <p><button class="btn btn-primary">Confirm</button> <button class="btn btn-ghost" name="later" value="1" formnovalidate>Decide later</button></p>
  </form>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
