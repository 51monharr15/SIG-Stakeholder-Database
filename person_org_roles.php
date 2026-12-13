<?php // stakeholders/person_org_roles.php — list all person–organisation roles
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$roles = $pdo->query('
    SELECT r.person_org_role_id, r.role_title, r.notes, r.start_year, r.end_year,
           p.person_id, p.full_name,
           o.organisation_id, o.name AS org_name
    FROM person_organisation_roles r
    JOIN persons p ON r.person_id = p.person_id
    JOIN organisations o ON r.organisation_id = o.organisation_id
    ORDER BY p.full_name, o.name
')->fetchAll();

$pageTitle   = 'Organisation roles';
$breadcrumbs = [['label' => 'Home', 'url' => 'index.php'], ['label' => 'Organisation roles', 'url' => 'person_org_roles.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Organisation roles</h1>
    <p class="page-intro">People linked to organisations with a role (e.g. Chair, Lead, Director). Edit or remove roles from the person or organisation detail pages.</p>
    <div class="subtitle"><?= count($roles) ?> role<?= count($roles) !== 1 ? 's' : '' ?></div>
  </div>
  <a href="person_org_role_form.php" class="btn btn-primary btn-sm">Add organisation role</a>
</div>

<?php if ($roles): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Person</th>
        <th>Role</th>
        <th>Organisation</th>
        <th>Years</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($roles as $r): ?>
      <tr>
        <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a></td>
        <td><?= h($r['role_title'] ?? '—') ?></td>
        <td><a href="organisation_detail.php?id=<?= (int)$r['organisation_id'] ?>"><?= h($r['org_name']) ?></a></td>
        <td><?php
          $y = [];
          if (!empty($r['start_year'])) $y[] = $r['start_year'];
          if (!empty($r['end_year'])) $y[] = $r['end_year'];
          echo $y ? h(implode('–', $y)) : '<span class="cell-empty">—</span>';
        ?></td>
        <td class="actions">
          <a href="person_org_role_form.php?id=<?= (int)$r['person_org_role_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="person_org_role_delete.php" style="display:inline"
                onsubmit="return confirm('Remove this role link?');">
            <input type="hidden" name="id" value="<?= (int)$r['person_org_role_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No organisation roles yet. <a href="person_org_role_form.php">Add one</a>.</p>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
