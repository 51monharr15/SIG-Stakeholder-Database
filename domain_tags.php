<?php // stakeholders/domain_tags.php — list all entity–domain tag assignments
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$tags = $pdo->query('
    SELECT ed.entity_domain_id, ed.entity_type, ed.entity_id, ed.notes,
           d.domain_id, d.name AS domain_name
    FROM entity_domains ed
    JOIN domains d ON ed.domain_id = d.domain_id
    ORDER BY d.name, ed.entity_type, ed.entity_id
')->fetchAll();

// Resolve entity names in bulk
$person_ids = $org_ids = $project_ids = $framework_ids = [];
foreach ($tags as $t) {
    switch ($t['entity_type']) {
        case 'person':   $person_ids[$t['entity_id']] = true; break;
        case 'organisation': $org_ids[$t['entity_id']] = true; break;
        case 'project':  $project_ids[$t['entity_id']] = true; break;
        case 'framework': $framework_ids[$t['entity_id']] = true; break;
    }
}
$names = [];
if ($person_ids) {
    $ids = array_keys($person_ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT person_id, full_name FROM persons WHERE person_id IN ($placeholders)");
    $stmt->execute($ids);
    while ($row = $stmt->fetch()) $names['person'][$row['person_id']] = $row['full_name'];
}
if ($org_ids) {
    $ids = array_keys($org_ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT organisation_id, name FROM organisations WHERE organisation_id IN ($placeholders)");
    $stmt->execute($ids);
    while ($row = $stmt->fetch()) $names['organisation'][$row['organisation_id']] = $row['name'];
}
if ($project_ids) {
    $ids = array_keys($project_ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT project_id, name FROM projects WHERE project_id IN ($placeholders)");
    $stmt->execute($ids);
    while ($row = $stmt->fetch()) $names['project'][$row['project_id']] = $row['name'];
}
if ($framework_ids) {
    $ids = array_keys($framework_ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT framework_id, name FROM frameworks WHERE framework_id IN ($placeholders)");
    $stmt->execute($ids);
    while ($row = $stmt->fetch()) $names['framework'][$row['framework_id']] = $row['name'];
}

function entity_url(string $type, int $id): string {
    $pages = ['person' => 'person_detail', 'organisation' => 'organisation_detail', 'project' => 'project_detail', 'framework' => 'framework_detail'];
    return ($pages[$type] ?? 'index') . '.php?id=' . $id;
}

$pageTitle   = 'Domain tags';
$breadcrumbs = [['label' => 'Home', 'url' => 'index.php'], ['label' => 'Domain tags', 'url' => 'domain_tags.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Domain tags</h1>
    <p class="page-intro">People, organisations, projects and frameworks tagged with domains of interest. Click a domain to see all entities with that tag; click an entity to edit tags on its detail page.</p>
    <div class="subtitle"><?= count($tags) ?> tag<?= count($tags) !== 1 ? 's' : '' ?></div>
  </div>
  <a href="entity_domain_form.php" class="btn btn-primary btn-sm">Add domain tag</a>
</div>

<?php if ($tags): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Domain</th>
        <th>Entity type</th>
        <th>Entity</th>
        <th>Notes</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($tags as $t):
        $entityName = $names[$t['entity_type']][$t['entity_id']] ?? '(deleted)';
        $detailUrl = entity_url($t['entity_type'], (int)$t['entity_id']);
      ?>
      <tr>
        <td><a href="domain_detail.php?id=<?= (int)$t['domain_id'] ?>"><?= h($t['domain_name']) ?></a></td>
        <td><?= h(ucfirst($t['entity_type'])) ?></td>
        <td><a href="<?= h($detailUrl) ?>"><?= h($entityName) ?></a></td>
        <td><?= !empty($t['notes']) ? h(mb_strimwidth($t['notes'], 0, 60, '…')) : '<span class="cell-empty">—</span>' ?></td>
        <td class="actions">
          <a href="entity_domain_form.php?id=<?= (int)$t['entity_domain_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="entity_domain_delete.php" style="display:inline"
                onsubmit="return confirm('Remove this tag?');">
            <input type="hidden" name="id" value="<?= (int)$t['entity_domain_id'] ?>">
            <input type="hidden" name="domainid" value="<?= (int)$t['domain_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No domain tags yet. <a href="entity_domain_form.php">Add one</a> or tag entities from their detail pages.</p>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
