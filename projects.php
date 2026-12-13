<?php
// stakeholders/projects.php — canonical filename projects.php (lowercase for Linux)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$search = trim($_GET['q']    ?? '');
$type   = trim($_GET['type'] ?? '');
$sortBy = trim($_GET['sort'] ?? 'name');
$order  = trim($_GET['order'] ?? 'asc');

$projects = get_projects_list($pdo, $search, $type, $sortBy, $order);
$types    = get_distinct_project_types($pdo);

$pageTitle   = 'Projects';
$breadcrumbs = [['label' => 'Projects', 'url' => 'projects.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Projects</h1>
    <p class="page-intro">Projects are initiatives or research programmes. Each project has a lead organisation and can be linked to people (with roles), funding schemes, domains, and frameworks.</p>
    <div class="subtitle"><?= count($projects) ?> project<?= count($projects) !== 1 ? 's' : '' ?> · <a href="roles.php?kind=project">Project roles</a></div>
  </div>
  <a href="project_form.php" class="btn btn-primary btn-sm">Add project</a>
</div>

<?php $sortParams = array_filter(['q' => $search, 'type' => $type]); ?>
<form class="search-bar" method="GET">
  <input type="search" name="q" placeholder="Search name or description..." value="<?= h($search) ?>">
  <button type="submit" class="btn btn-secondary btn-sm">Search</button>
  <input type="hidden" name="sort" value="<?= h($sortBy) ?>">
  <input type="hidden" name="order" value="<?= h($order) ?>">
  <select name="type">
    <option value="">All types</option>
    <?php foreach ($types as $t): ?>
      <option value="<?= h($t) ?>" <?= $t === $type ? 'selected' : '' ?>><?= h($t) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($search || $type): ?>
    <a href="projects.php" class="btn btn-ghost btn-sm">Clear</a>
  <?php endif; ?>
  <a id="addtyped" class="btn btn-sm btn-secondary" data-base="project_form.php" href="project_form.php?name=<?= urlencode($search) ?>"<?= $search === '' ? ' hidden' : '' ?> title="Opens the add form with what you typed filled in, which you can edit">Add "<?= h($search) ?>"</a>
</form>

<div id="livelist">
<?php if ($projects): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th><a href="<?= h(sort_url('projects.php', 'name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'name' ? ' is-active' : '' ?>">Project name<?= sort_arrow('name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('projects.php', 'acronym', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'acronym' ? ' is-active' : '' ?>">Acronym<?= sort_arrow('acronym', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('projects.php', 'project_type', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'project_type' ? ' is-active' : '' ?>">Type<?= sort_arrow('project_type', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('projects.php', 'lead_org_name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'lead_org_name' ? ' is-active' : '' ?>">Lead organisation<?= sort_arrow('lead_org_name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('projects.php', 'start_year', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'start_year' ? ' is-active' : '' ?>">Years<?= sort_arrow('start_year', $sortBy, $order) ?></a></th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($projects as $p): ?>
      <tr>
        <td>
          <a href="project_detail.php?id=<?= $p['project_id'] ?>"><?= h($p['name'] ?? '') ?></a>
          <span class="cell-meta"><?= !empty($p['lead_org_name']) ? 'Lead: ' . h($p['lead_org_name']) : (!empty($p['acronym']) ? 'Acronym: ' . h($p['acronym']) : '') ?></span>
        </td>
        <td><?= !empty($p['acronym']) ? h($p['acronym']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?= !empty($p['project_type']) ? h($p['project_type']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?php if (!empty($p['lead_org_id']) && !empty($p['lead_org_name'])): ?><a href="organisation_detail.php?id=<?= (int)$p['lead_org_id'] ?>"><?= h($p['lead_org_name']) ?></a><?php elseif (!empty($p['lead_org_name'])): ?><?= h($p['lead_org_name']) ?><?php else: ?><span class="cell-empty">—</span><?php endif; ?></td>
        <td><?= !empty($p['start_year']) || !empty($p['end_year']) ? h($p['start_year'] ?? '') . (!empty($p['end_year']) ? ' – ' . h($p['end_year']) : '') : '<span class="cell-empty">—</span>' ?></td>
        <td class="actions">
          <a href="project_form.php?id=<?= $p['project_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="project_delete.php" style="display:inline-flex"
                onsubmit="return confirm('Delete <?= h(addslashes($p['name'] ?? '')) ?>?')">
            <input type="hidden" name="id" value="<?= $p['project_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No projects found.</p>
<?php endif; ?>

</div>

<?php require 'includes/footer.php'; ?>
