<?php // stakeholders/frameworks.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$search = trim($_GET['q'] ?? '');

$params = [];
$where  = [];

if ($search !== '') {
    $where[]  = '(f.name LIKE ? OR f.description LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql = 'SELECT f.framework_id, f.name, f.abbreviation, f.scope,
               f.owner_org_id, o.name AS owner_name
        FROM frameworks f
        LEFT JOIN organisations o ON f.owner_org_id = o.organisation_id';

if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY f.name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$frameworks = $stmt->fetchAll();

$pageTitle   = 'Frameworks';
$breadcrumbs = [['label' => 'Frameworks', 'url' => 'frameworks.php']];
$showDebugId = isset($_GET['debug']) && $_GET['debug'] === '1';
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Frameworks</h1>
    <p class="page-intro">Frameworks are standards, taxonomies, or reference models (e.g. ICF, outcome frameworks). Each can be linked to an owner organisation and to projects that use them.</p>
    <div class="subtitle"><?= count($frameworks) ?> framework<?= count($frameworks) !== 1 ? 's' : '' ?></div>
  </div>
  <a href="framework_form.php" class="btn btn-primary btn-sm">Add framework</a>
</div>
<?php if ($showDebugId): ?>
<p class="page-intro" style="background:#fff3cd;border:1px solid #ffc107;">Debug: showing <strong>id</strong> for each row. Same name + same owner but different id = duplicate data. Remove <code>?debug=1</code> from the URL to hide.</p>
<?php endif; ?>

<form class="search-bar" method="GET">
  <input type="search" name="q" placeholder="Search name or description..." value="<?= h($search) ?>">
  <button type="submit" class="btn btn-secondary btn-sm">Search</button>
  <?php if ($search): ?>
    <a href="frameworks.php" class="btn btn-ghost btn-sm">Clear</a>
  <?php endif; ?>
</form>

<?php if ($frameworks): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Framework name</th>
        <th>Abbreviation</th>
        <th>Scope</th>
        <th>Owner organisation</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($frameworks as $f): ?>
      <tr>
        <td>
          <a href="framework_detail.php?id=<?= $f['framework_id'] ?>"><?= h($f['name'] ?? '') ?></a>
          <span class="cell-meta"><?= !empty($f['owner_name']) ? 'Owner: ' . h($f['owner_name']) : (!empty($f['abbreviation']) ? 'Abbr: ' . h($f['abbreviation']) : '') ?></span>
          <?php if ($showDebugId): ?><span class="cell-meta" style="color:orange">id=<?= (int)$f['framework_id'] ?></span><?php endif; ?>
        </td>
        <td><?= !empty($f['abbreviation']) ? h($f['abbreviation']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?= !empty($f['scope']) ? h($f['scope']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?php if (!empty($f['owner_org_id']) && !empty($f['owner_name'])): ?><a href="organisation_detail.php?id=<?= (int)$f['owner_org_id'] ?>"><?= h($f['owner_name']) ?></a><?php elseif (!empty($f['owner_name'])): ?><?= h($f['owner_name']) ?><?php else: ?><span class="cell-empty">—</span><?php endif; ?></td>
        <td class="actions">
          <a href="framework_form.php?id=<?= $f['framework_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="framework_delete.php" style="display:inline"
                onsubmit="return confirm('Delete <?= h(addslashes($f['name'] ?? '')) ?>?')">
            <input type="hidden" name="id" value="<?= $f['framework_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No frameworks found.</p>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
