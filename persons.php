<?php
// stakeholders/persons.php — canonical filename persons.php (lowercase for Linux)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$search  = trim($_GET['q']       ?? '');
$country = trim($_GET['country'] ?? '');
$sortBy  = trim($_GET['sort']    ?? 'full_name');
$order   = trim($_GET['order']   ?? 'asc');
$cat     = (int)($_GET['cat'] ?? 0);

fill_missing_sort_keys($pdo);
$people     = get_persons_list($pdo, $search, $country, $sortBy, $order, $cat);
$countries  = get_distinct_countries($pdo);
$categories = get_person_categories($pdo);
$sortParams = array_filter(['q' => $search, 'country' => $country, 'cat' => $cat ?: null]);

$pageTitle   = 'People';
$breadcrumbs = [['label' => 'People', 'url' => 'persons.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>People</h1>
    <p class="page-intro">People are individuals in the ecosystem. Each person can be linked to organisations (with roles) and to projects (with roles). You can tag people with domains of interest. See <a href="roles.php">all roles</a>.</p>
    <div class="subtitle">
      <?php $count = is_array($people) ? count($people) : 0; ?>
      <?= $count ?> person<?= $count !== 1 ? 's' : '' ?>
    </div>
  </div>
  <a href="person_form.php" class="btn btn-primary btn-sm">Add person</a>
</div>

<form class="search-bar" method="GET">
  <input type="search" name="q" placeholder="Search name, notes, town or ORCID..." value="<?= h($search) ?>">
  <button type="submit" class="btn btn-secondary btn-sm">Search</button>
  <input type="hidden" name="sort" value="<?= h($sortBy) ?>">
  <input type="hidden" name="order" value="<?= h($order) ?>">
  <select name="country">
    <option value="">All countries</option>
    <?php foreach ($countries as $c): ?>
      <option value="<?= h($c) ?>" <?= $c === $country ? 'selected' : '' ?>><?= h($c) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="cat">
    <option value="">All categories</option>
    <?php foreach ($categories as $c): ?>
      <option value="<?= (int)$c['category_id'] ?>" <?= (int)$c['category_id'] === $cat ? 'selected' : '' ?>><?= h($c['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($search || $country || $cat): ?>
    <a href="persons.php" class="btn btn-ghost btn-sm">Clear</a>
  <?php endif; ?>
  <a id="addtyped" class="btn btn-sm btn-secondary" data-base="person_form.php" href="person_form.php?name=<?= urlencode($search) ?>"<?= $search === '' ? ' hidden' : '' ?> title="Opens the add form with what you typed filled in, which you can edit">Add "<?= h($search) ?>"</a>
</form>

<div id="livelist">
<?php if (!empty($people)): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th><a href="<?= h(sort_url('persons.php', 'full_name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'full_name' ? ' is-active' : '' ?>">Person<?= sort_arrow('full_name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('persons.php', 'preferred_name', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'preferred_name' ? ' is-active' : '' ?>">Preferred name<?= sort_arrow('preferred_name', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('persons.php', 'country', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'country' ? ' is-active' : '' ?>">Country<?= sort_arrow('country', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('persons.php', 'town', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'town' ? ' is-active' : '' ?>">Town<?= sort_arrow('town', $sortBy, $order) ?></a></th>
        <th><a href="<?= h(sort_url('persons.php', 'orgs', $sortBy, $order, $sortParams)) ?>" class="th-sort<?= $sortBy === 'orgs' ? ' is-active' : '' ?>">Organisations<?= sort_arrow('orgs', $sortBy, $order) ?></a></th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($people as $p): ?>
      <tr>
        <td>
          <a href="person_detail.php?id=<?= $p['person_id'] ?>"><?= h(person_title_name($p)) ?></a>
          <?php if (!empty($p['cats'])): foreach (explode(';;', $p['cats']) as $cc): [$col, $nm] = explode('|', $cc, 2); ?>
            <span class="cat-dot" style="background:<?= h($col) ?>" title="<?= h($nm) ?>"></span>
          <?php endforeach; endif; ?>
          <?php if (!empty($p['orcid'])): ?>
            <a class="orcid-badge" href="https://orcid.org/<?= h($p['orcid']) ?>" target="_blank" rel="noopener" title="ORCID <?= h($p['orcid']) ?>"></a>
          <?php endif; ?>
          <span class="cell-meta"><?php
          $parts = [];
          if (!empty($p['preferred_name'])) $parts[] = 'Preferred: ' . $p['preferred_name'];
          if (!empty($p['country'])) $parts[] = $p['country'];
          echo $parts ? h(implode(' · ', $parts)) : '';
        ?></span>
        </td>
        <td><?= !empty($p['preferred_name']) ? h($p['preferred_name']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?= !empty($p['country']) ? h($p['country']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?= !empty($p['town']) ? h($p['town']) : '<span class="cell-empty">—</span>' ?></td>
        <td><?php $links = linked_list_cell($p['orgs_links'] ?? '', 'organisation_detail.php', 'id'); echo $links !== '' ? $links : '<span class="cell-empty">—</span>'; ?></td>
        <td class="actions">
          <a href="person_form.php?id=<?= $p['person_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>

          <a href="person_org_role_form.php?person_id=<?= (int)$p['person_id'] ?>"
             class="btn btn-sm btn-ghost">Add org role</a>

          <form method="POST" action="person_delete.php" style="display:inline"
                onsubmit="return confirm('Delete <?= h(addslashes($p['full_name'] ?? '')) ?>?')">
            <input type="hidden" name="id" value="<?= $p['person_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No people found.</p>
<?php endif; ?>

</div>

<?php require 'includes/footer.php'; ?>
