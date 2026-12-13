<?php
// stakeholders/organisations.php — canonical filename organisations.php (lowercase for Linux)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$search  = trim($_GET['q']       ?? '');
$country = trim($_GET['country'] ?? '');
$sortBy  = trim($_GET['sort']    ?? 'name');
$order   = trim($_GET['order']   ?? 'asc');

$orgs      = get_organisations_list($pdo, $search, $country, $sortBy, $order);
$countries = get_distinct_organisation_countries($pdo);

$pageTitle   = 'Organisations';
$breadcrumbs = [['label' => 'Organisations', 'url' => 'organisations.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Organisations</h1>
    <p class="page-intro">Organisations are institutions or groups (e.g. universities, NHS trusts, charities). They can employ or partner with people, run or lead projects, own frameworks, and act as funders for funding schemes.</p>
    <div class="subtitle">
      <?php $count = is_array($orgs) ? count($orgs) : 0; ?>
      <?= $count ?> organisation<?= $count !== 1 ? 's' : '' ?> · <a href="roles.php?kind=organisation">Organisation roles</a>
    </div>
  </div>
  <a href="organisation_form.php" class="btn btn-primary btn-sm">Add organisation</a>
</div>

<?php $sortParams = array_filter(['q' => $search, 'country' => $country]); ?>
<form class="search-bar" method="GET">
  <input type="search" name="q" placeholder="Search name or notes..." value="<?= h($search) ?>">
  <button type="submit" class="btn btn-secondary btn-sm">Search</button>
  <input type="hidden" name="sort" value="<?= h($sortBy) ?>">
  <input type="hidden" name="order" value="<?= h($order) ?>">
  <select name="country">
    <option value="">All countries</option>
    <?php foreach ($countries as $c): ?>
      <option value="<?= h($c) ?>" <?= $c === $country ? 'selected' : '' ?>><?= h($c) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($search || $country): ?>
    <a href="organisations.php" class="btn btn-ghost btn-sm">Clear</a>
  <?php endif; ?>
  <a id="addtyped" class="btn btn-sm btn-secondary" data-base="organisation_form.php" href="organisation_form.php?name=<?= urlencode($search) ?>"<?= $search === '' ? ' hidden' : '' ?> title="Opens the add form with what you typed filled in, which you can edit">Add "<?= h($search) ?>"</a>
</form>

<div id="livelist">
<?php if (!empty($orgs)): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th><a href="<?= h(sort_url('organisations.php', 'name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'name' ? ' is-active' : '' ?>">Organisation name<?= sort_arrow('name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('organisations.php', 'org_type', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'org_type' ? ' is-active' : '' ?>">Type<?= sort_arrow('org_type', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('organisations.php', 'country', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'country' ? ' is-active' : '' ?>">Country<?= sort_arrow('country', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('organisations.php', 'people', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'people' ? ' is-active' : '' ?>">People<?= sort_arrow('people', $sortBy, $order) ?></a></th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($orgs as $o): ?>
      <tr>
        <td>
          <a href="organisation_detail.php?id=<?= $o['organisation_id'] ?>"><?= h($o['name']) ?></a>
          <span class="cell-meta"><?php
          $parts = array_filter([$o['org_type'] ?? '', $o['country'] ?? '']);
          echo $parts ? h(implode(' · ', $parts)) : '';
        ?></span>
        </td>
        <td><?= !empty($o['org_type']) ? h($o['org_type']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?= !empty($o['country']) ? h($o['country']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?php $links = linked_list_cell($o['people_links'] ?? '', 'person_detail.php'); echo $links !== '' ? $links : '<span class="cell-empty">—</span>'; ?></td>
        <td class="actions">
          <a href="organisation_form.php?id=<?= $o['organisation_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>

          <a href="person_org_role_form.php?organisation_id=<?= (int)$o['organisation_id'] ?>"
             class="btn btn-sm btn-ghost">Add person</a>

          <form method="POST" action="organisation_delete.php" style="display:inline"
                onsubmit="return confirm('Delete <?= h(addslashes($o['name'] ?? '')) ?>?')">
            <input type="hidden" name="id" value="<?= $o['organisation_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No organisations found.</p>
<?php endif; ?>

</div>

<?php require 'includes/footer.php'; ?>
