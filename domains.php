<?php // stakeholders/domains.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$search = trim($_GET['q'] ?? '');

$params = [];
$where  = [];

if ($search !== '') {
    $where[]  = '(d.name LIKE ? OR d.description LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql = 'SELECT d.domain_id, d.name, d.description
        FROM domains d';

if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY d.name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$domains = $stmt->fetchAll();

$pageTitle   = 'Domains';
$breadcrumbs = [['label' => 'Domains', 'url' => 'domains.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Domains</h1>
    <p class="page-intro">Domains of interest are topic areas (e.g. &ldquo;Digital health &amp; telerehab&rdquo;, &ldquo;Life after stroke&rdquo;). People, organisations, and projects can be tagged with one or more domains so you can see who works in which areas and find connections. A diagram showing how domains link to people, organisations and projects can be added here (e.g. as an image in the theme or linked from this page).</p>
    <div class="subtitle"><?= count($domains) ?> domain<?= count($domains) !== 1 ? 's' : '' ?> · <a href="domain_tags.php">View all domain tags</a></div>
  </div>
  <a href="domain_form.php" class="btn btn-primary btn-sm">Add domain</a>
</div>

<form class="search-bar" method="GET">
  <input type="search" name="q" placeholder="Search name or description..." value="<?= h($search) ?>">
  <button type="submit" class="btn btn-secondary btn-sm">Search</button>
  <?php if ($search): ?>
    <a href="domains.php" class="btn btn-ghost btn-sm">Clear</a>
  <?php endif; ?>
</form>

<?php if ($domains): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Domain (Click to See/ Amend Entities Tagged)</th>
        <th>Description</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($domains as $d): ?>
      <tr>
        <td>
          <a href="domain_detail.php?id=<?= $d['domain_id'] ?>"><?= h($d['name'] ?? '') ?></a>
          <?php if (!empty($d['description'])): ?>
          <span class="cell-meta"><?= h(mb_strimwidth($d['description'], 0, 80, '…')) ?></span>
          <?php endif; ?>
        </td>
        <td><?= !empty($d['description']) ? h($d['description']) : '<span class="cell-empty">—</span>' ?></td>
        <td class="actions">
          <a href="domain_form.php?id=<?= $d['domain_id'] ?>" class="btn btn-sm btn-ghost">Edit Domain</a>
          <form method="POST" action="domain_delete.php" style="display:inline"
                onsubmit="return confirm('Delete <?= h(addslashes($d['name'] ?? '')) ?>?')">
            <input type="hidden" name="id" value="<?= $d['domain_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No domains found.</p>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
