<?php // stakeholders/org_merge.php — merge two entries for the same organisation (system admins). Opened from Possible duplicates.
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only system admins can merge entries.'); redirect('index.php'); }

$keep   = (int)($_REQUEST['keep'] ?? 0);
$remove = (int)($_REQUEST['remove'] ?? 0);
$back   = 'duplicates.php';

try { $plan = plan_org_merge($pdo, $keep, $remove); }
catch (Throwable $e) { set_flash('warning', 'One of those entries had already been merged or deleted, so the list has been brought up to date.'); redirect($back); }
$k = $plan['k']; $r = $plan['r'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['confirm'])) {
    csrf_check();
    if (org_merge_missing($plan, $_POST)) {
        $error = 'Please choose one answer for each difference.';
    } else {
        $name = (string)$k['name'];
        try {
            apply_org_merge($pdo, $keep, $remove, $_POST, 'org_merge.php');
            set_flash('success', 'Merged: ' . $name . ' is now one entry.');
            redirect($back);
        } catch (Throwable $e) {
            error_log('org merge: ' . $e->getMessage());
            $error = 'The merge didn\'t complete, and nothing was changed. (' . $e->getMessage() . ')';
        }
    }
}

$pageTitle   = 'Merge organisations';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Possible duplicates', 'url' => $back], ['label' => 'Merge organisations']];
require 'includes/header.php';

$val = function ($v) { return merge_blank($v) ? '<span class="cell-empty">blank</span>' : h((string)$v); };
$posted = function (string $name) { return h((string)($_POST[$name] ?? '')); };
$checked = function (string $name, string $v) { return (($_POST[$name] ?? '') === $v) ? ' checked' : ''; };
?>
<div class="page-header"><div><h1>Merge organisations</h1>
  <div class="subtitle"><?= help_link('merging') ?> Two entries for the same organisation. The first is kept and the second is deleted. Anything the second holds that the first lacks is added to the first.</div></div></div>
<?php show_flash(); ?>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<form method="POST">
<?= csrf_field() ?>
<input type="hidden" name="keep" value="<?= $keep ?>"><input type="hidden" name="remove" value="<?= $remove ?>"><input type="hidden" name="confirm" value="1">

<?php if ($plan['status'] === 'identical'): ?>
  <div class="alert alert-info">These two entries say the same thing. Nothing needs bringing across, so merging just deletes the second.</div>
<?php elseif ($plan['status'] === 'auto'): ?>
  <div class="alert alert-info">Nothing clashes. Everything the second entry holds that the first lacks will be added to the first.</div>
<?php else: ?>
  <div class="alert alert-warning">Some things differ. Choose what to keep for each one marked below.</div>
<?php endif; ?>

<div class="table-wrap"><table class="data-table">
  <thead><tr><th></th><th>Keep: <a href="organisation_detail.php?id=<?= $keep ?>"><?= h($k['name']) ?></a></th><th>Delete: <a href="organisation_detail.php?id=<?= $remove ?>"><?= h($r['name']) ?></a></th><th>What happens</th></tr></thead>
  <tbody>
  <?php foreach ($plan['fields'] as $key => $f):
      if ($f['state'] === 'same' && merge_blank($f['k']) && merge_blank($f['r'])) continue; ?>
    <tr>
      <td><strong><?= h($f['label']) ?></strong></td>
      <td><?= $val($f['k']) ?></td><td><?= $val($f['r']) ?></td>
      <td>
      <?php if ($f['state'] === 'clash'): ?>
        <label class="checkbox-line"><input type="radio" name="f_<?= h($key) ?>" value="keep" required<?= $checked('f_' . $key, 'keep') ?>> Use the first</label>
        <label class="checkbox-line"><input type="radio" name="f_<?= h($key) ?>" value="remove"<?= $checked('f_' . $key, 'remove') ?>> Use the second</label>
        <?php if ($f['own']): ?>
          <label class="checkbox-line"><input type="radio" name="f_<?= h($key) ?>" value="own"<?= $checked('f_' . $key, 'own') ?>> Type my own</label>
          <input type="text" name="own_<?= h($key) ?>" class="form-control" value="<?= isset($_POST['own_' . $key]) ? $posted('own_' . $key) : h(trim((string)$f['k'] . ' / ' . (string)$f['r'], ' /')) ?>">
        <?php endif; ?>
      <?php elseif ($f['state'] === 'fill'): ?>Added from the second
      <?php elseif ($f['state'] === 'join'): ?>Both kept, one after the other
      <?php else: ?>The same, kept once<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<?php if ($plan['roles']): ?>
<h2>People linked to the second entry</h2>
<div class="table-wrap"><table class="data-table"><tbody>
  <?php foreach ($plan['roles'] as $x): ?>
    <tr><td><?= h($x['text']) ?></td><td><?= $x['state'] === 'move' ? 'Moves to the first entry' : 'Already on the first entry, kept once' ?></td></tr>
  <?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<p class="field-hint">Projects it leads, frameworks it owns, funding schemes it funds, topic tags, sources and admin rights all move to the first entry. The change log keeps a copy of both entries as they were.</p>
<p><button class="btn btn-danger btn-danger-solid" onclick="return confirm('Merge these two entries and delete the second?')"><?= $plan['status'] === 'identical' ? 'Delete the second entry' : 'Merge and delete the second entry' ?></button>
   <a class="btn btn-secondary" href="<?= $back ?>">Back to the list</a></p>
</form>
<?php require 'includes/footer.php'; ?>
