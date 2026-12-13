<?php // stakeholders/merge.php — merge duplicate person entries (superadmins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only superadmins can merge entries.'); redirect('index.php'); }

$keep   = (int)($_REQUEST['keep'] ?? 0);
$remove = (int)($_REQUEST['remove'] ?? 0);
$error  = '';

$load = function (int $id) use ($pdo): ?array {
    if ($id <= 0) return null;
    $stmt = $pdo->prepare('SELECT * FROM persons WHERE person_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
};
$counts = function (int $id) use ($pdo): array {
    $q = function (string $sql) use ($pdo, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return (int)$s->fetchColumn(); };
    return [
        'organisation roles' => $q('SELECT COUNT(*) FROM person_organisation_roles WHERE person_id = ?'),
        'project roles'      => $q('SELECT COUNT(*) FROM person_project_roles WHERE person_id = ?'),
        'domain tags'        => $q("SELECT COUNT(*) FROM entity_domains WHERE entity_type = 'person' AND entity_id = ?"),
        'sources'            => $q("SELECT COUNT(*) FROM entity_sources WHERE entity_type = 'person' AND entity_id = ?"),
        'categories'         => $q('SELECT COUNT(*) FROM person_category_links WHERE person_id = ?'),
        'sign-in'            => $q('SELECT COUNT(*) FROM users WHERE person_id = ?'),
    ];
};

$k = $load($keep);
$r = $load($remove);
if ($keep && $remove) {
    if (!$k || !$r)          $error = 'One of those entry numbers doesn\'t exist.';
    elseif ($keep === $remove) $error = 'Those are the same entry.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error && $k && $r && !empty($_POST['confirm'])) {
    csrf_check();
    try {
        merge_persons($pdo, $keep, $remove, 'merge.php');
        set_flash('success', "Merged: entry $remove is now part of entry $keep, and has been removed.");
        redirect('person_detail.php?id=' . $keep);
    } catch (Throwable $e) {
        error_log('merge: ' . $e->getMessage());
        $error = 'The merge didn\'t complete, and nothing was changed. (' . $e->getMessage() . ')';
    }
}

$pageTitle   = 'Merge entries';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Merge entries']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Merge entries</h1>
  <div class="subtitle"><?= help_link('merging') ?> For a person entered twice: everything linked to the entry you remove moves to the entry you keep, then the removed entry is deleted.</div></div></div>
<?php show_flash(); ?>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<form method="GET" class="search-bar">
  <label>Keep entry <input type="number" name="keep" class="form-control input-inline" value="<?= $keep ?: '' ?>" required></label>
  <label>Remove entry <input type="number" name="remove" class="form-control input-inline" value="<?= $remove ?: '' ?>" required></label>
  <button class="btn btn-secondary btn-sm">Compare</button>
</form>
<p class="field-hint">The entry number is the <code>id=</code> at the end of a person page's address.</p>

<?php if ($k && $r && !$error): ?>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th></th><th>Keep: <a href="person_detail.php?id=<?= $keep ?>"><?= $keep ?></a></th><th>Remove: <a href="person_detail.php?id=<?= $remove ?>"><?= $remove ?></a></th></tr></thead>
  <tbody>
  <?php foreach (['full_name' => 'Name', 'preferred_name' => 'Preferred name', 'country' => 'Country', 'town' => 'Town', 'email' => 'Email', 'phone' => 'Phone', 'orcid' => 'ORCID', 'notes' => 'Notes'] as $f => $label): ?>
    <tr><td><strong><?= $label ?></strong></td><td><?= h((string)($k[$f] ?? '')) ?></td><td><?= h((string)($r[$f] ?? '')) ?></td></tr>
  <?php endforeach; ?>
  <?php $ck = $counts($keep); $cr = $counts($remove); foreach ($ck as $label => $n): ?>
    <tr><td><strong><?= h(ucfirst($label)) ?></strong></td><td><?= $n ?></td><td><?= $cr[$label] ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p>After merging, entry <?= $keep ?> keeps its own details, takes any details it's missing from entry <?= $remove ?>, adds entry <?= $remove ?>'s notes, and gains all its links. Entry <?= $remove ?> is deleted. The change log keeps a copy of both entries as they were.</p>
<form method="POST">
  <?= csrf_field() ?>
  <input type="hidden" name="keep" value="<?= $keep ?>"><input type="hidden" name="remove" value="<?= $remove ?>"><input type="hidden" name="confirm" value="1">
  <button class="btn btn-danger btn-danger-solid" onclick="return confirm('Merge entry <?= $remove ?> into <?= $keep ?> and delete <?= $remove ?>?')">Merge <?= $remove ?> into <?= $keep ?></button>
</form>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
