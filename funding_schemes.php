<?php // stakeholders/funding_schemes.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$search = trim($_GET['q'] ?? '');
$sortBy = trim($_GET['sort'] ?? 'name');
$order  = trim($_GET['order'] ?? 'asc');

$params = [];
$where  = [];

if ($search !== '') {
    $where[]  = '(f.name LIKE ? OR f.description LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$allowedSort = ['name' => 'f.name', 'funder_name' => 'funder_name', 'initiative_count' => 'initiative_count'];
if (!isset($allowedSort[$sortBy])) $sortBy = 'name';
$order = strtolower($order) === 'desc' ? 'DESC' : 'ASC';

$sql = 'SELECT f.funding_scheme_id, f.name, f.description, f.url,
               f.funder_org_id, o.name AS funder_name,
               (SELECT COUNT(*) FROM project_funding pf WHERE pf.funding_scheme_id = f.funding_scheme_id) AS initiative_count
        FROM funding_schemes f
        LEFT JOIN organisations o ON f.funder_org_id = o.organisation_id';

if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY ' . $allowedSort[$sortBy] . ' ' . $order;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$schemes = $stmt->fetchAll();

$pageTitle   = 'Funding Schemes';
$breadcrumbs = [['label' => 'Funding', 'url' => 'funding_schemes.php']];
$showDebugId = isset($_GET['debug']) && $_GET['debug'] === '1';
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Funding Schemes</h1>
    <p class="page-intro">Funding schemes are grant programmes or funding streams (e.g. NIHR, charity grants). Each scheme is linked to a funder organisation. You can record which projects are funded by which scheme (and amounts) so you can see the funding landscape.</p>
    <div class="subtitle"><?= count($schemes) ?> scheme<?= count($schemes) !== 1 ? 's' : '' ?></div>
  </div>
  <a href="funding_scheme_form.php" class="btn btn-primary btn-sm">Add funding scheme</a>
</div>
<?php if ($showDebugId): ?>
<p class="page-intro" style="background:#fff3cd;border:1px solid #ffc107;">Debug: showing <strong>id</strong> for each row. Same name + same funder but different id = data duplicates. Remove <code>?debug=1</code> from the URL to hide.</p>
<?php endif; ?>

<?php $sortParams = array_filter(['q' => $search]); ?>
<form class="search-bar" method="GET">
  <input type="search" name="q" placeholder="Search name or description..." value="<?= h($search) ?>">
  <button type="submit" class="btn btn-secondary btn-sm">Search</button>
  <input type="hidden" name="sort" value="<?= h($sortBy) ?>">
  <input type="hidden" name="order" value="<?= h($order) ?>">
  <?php if ($search): ?>
    <a href="funding_schemes.php" class="btn btn-ghost btn-sm">Clear</a>
  <?php endif; ?>
</form>

<?php if ($schemes): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th><a href="<?= h(sort_url('funding_schemes.php', 'name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'name' ? ' is-active' : '' ?>">Scheme name<?= sort_arrow('name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('funding_schemes.php', 'funder_name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'funder_name' ? ' is-active' : '' ?>">Funder organisation<?= sort_arrow('funder_name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('funding_schemes.php', 'initiative_count', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'initiative_count' ? ' is-active' : '' ?>">Initiatives<?= sort_arrow('initiative_count', $sortBy, $order) ?></a></th>
        <th>URL</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($schemes as $f): ?>
      <tr>
        <td>
          <a href="funding_scheme_detail.php?id=<?= $f['funding_scheme_id'] ?>"><?= h($f['name'] ?? '') ?></a>
          <span class="cell-meta"><?= !empty($f['funder_name']) ? 'Funder: ' . h($f['funder_name']) : 'No funder set' ?></span>
          <?php if ($showDebugId): ?><span class="cell-meta" style="color:orange">id=<?= (int)$f['funding_scheme_id'] ?></span><?php endif; ?>
        </td>
        <td><?php if (!empty($f['funder_org_id']) && !empty($f['funder_name'])): ?><a href="organisation_detail.php?id=<?= (int)$f['funder_org_id'] ?>"><?= h($f['funder_name']) ?></a><?php elseif (!empty($f['funder_name'])): ?><?= h($f['funder_name']) ?><?php else: ?><span class="cell-empty">—</span><?php endif; ?></td>
        <td><?php $n = (int)($f['initiative_count'] ?? 0); echo $n > 0 ? $n : '<span class="cell-empty">0</span>'; ?></td>
        <td><?php if (!empty($f['url'])): ?>
          <a href="<?= h($f['url']) ?>" target="_blank">link</a>
        <?php endif; ?></td>
        <td class="actions">
          <a href="funding_scheme_form.php?id=<?= $f['funding_scheme_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="funding_scheme_delete.php" style="display:inline"
                onsubmit="return confirm('Delete <?= h(addslashes($f['name'] ?? '')) ?>?')">
            <input type="hidden" name="id" value="<?= $f['funding_scheme_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No funding schemes found.</p>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
