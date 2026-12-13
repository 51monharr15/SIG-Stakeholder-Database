<?php // stakeholders/person_project_roles.php — list all person–project roles
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$roles = $pdo->query('
    SELECT r.person_project_role_id, r.role_title, r.notes,
           p.person_id, p.full_name,
           pr.project_id, pr.name AS project_name
    FROM person_project_roles r
    JOIN persons p ON r.person_id = p.person_id
    JOIN projects pr ON r.project_id = pr.project_id
    ORDER BY p.full_name, pr.name
')->fetchAll();

$pageTitle   = 'Project roles';
$breadcrumbs = [['label' => 'Home', 'url' => 'index.php'], ['label' => 'Project roles', 'url' => 'person_project_roles.php']];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Project roles</h1>
    <p class="page-intro">People linked to projects with a role (e.g. Chief Investigator, Lead, Participant). Edit or remove roles from the person or project detail pages.</p>
    <div class="subtitle"><?= count($roles) ?> role<?= count($roles) !== 1 ? 's' : '' ?></div>
  </div>
  <a href="person_project_role_form.php" class="btn btn-primary btn-sm">Add project role</a>
</div>

<?php if ($roles): ?>
<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Person</th>
        <th>Role</th>
        <th>Project</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($roles as $r): ?>
      <tr>
        <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a></td>
        <td><?= h($r['role_title'] ?? '—') ?></td>
        <td><a href="project_detail.php?id=<?= (int)$r['project_id'] ?>"><?= h($r['project_name']) ?></a></td>
        <td class="actions">
          <a href="person_project_role_form.php?id=<?= (int)$r['person_project_role_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="person_project_role_delete.php" style="display:inline"
                onsubmit="return confirm('Remove this role link?');">
            <input type="hidden" name="id" value="<?= (int)$r['person_project_role_id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
  <p class="table-empty">No project roles yet. <a href="person_project_role_form.php">Add one</a>.</p>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
