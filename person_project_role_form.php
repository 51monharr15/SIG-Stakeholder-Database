<?php
// stakeholders/person_project_role_form.php

require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

// IDs from query string (for pre-select/lock)
$person_id  = isset($_GET['person_id']) ? (int)$_GET['person_id'] : 0;
$project_id = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
$id         = isset($_GET['id']) ? (int)$_GET['id'] : 0; // person_project_role_id when editing

$editing = false;

$role = [
    'person_project_role_id' => $id,
    'person_id'              => $person_id,
    'project_id'             => $project_id,
    'role_title'             => '',
    'email'                  => '',
    'notes'                  => '',
];

// Load existing record if editing
if ($id) {
    $stmt = $pdo->prepare('
        SELECT person_project_role_id, person_id, project_id, role_title, notes, email
        FROM person_project_roles
        WHERE person_project_role_id = ?
    ');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $role       = $row;
        $editing    = true;
        $person_id  = (int)$row['person_id'];
        $project_id = (int)$row['project_id'];
    } else {
        set_flash('error', 'Project role link not found.');
        redirect('persons.php');
    }
}

// People and projects for dropdowns
$people = $pdo->query('
    SELECT person_id, full_name
    FROM persons
    ORDER BY full_name
')->fetchAll(PDO::FETCH_ASSOC);

$projects = $pdo->query('
    SELECT project_id, name
    FROM projects
    ORDER BY name
')->fetchAll(PDO::FETCH_ASSOC);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role['person_id']  = isset($_POST['person_id']) ? (int)$_POST['person_id'] : 0;
    $role['project_id'] = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
    $role['role_title'] = trim($_POST['role_title'] ?? '');
    $role['email']      = trim($_POST['email'] ?? '');
    if ($role['email'] !== '' && !filter_var($role['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'That role email address doesn\'t look right.';
    $role['notes']      = trim($_POST['notes'] ?? '');

    if (!$role['person_id']) {
        $errors[] = 'Person is required.';
    }
    if (!$role['project_id']) {
        $errors[] = 'Project is required.';
    }

    if (!$errors) {
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE person_project_roles
                SET person_id = ?, project_id = ?, role_title = ?, notes = ?, email = ?
                WHERE person_project_role_id = ?
            ');
            $stmt->execute([
                $role['person_id'],
                $role['project_id'],
                $role['role_title'] !== '' ? $role['role_title'] : null,
                $role['notes']      !== '' ? $role['notes']      : null,
                $role['email']      !== '' ? $role['email']      : null,
                $id,
            ]);
            set_flash('success', 'Project role updated.');
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO person_project_roles (person_id, project_id, role_title, notes, email)
                VALUES (?,?,?,?,?)
            ');
            $stmt->execute([
                $role['person_id'],
                $role['project_id'],
                $role['role_title'] !== '' ? $role['role_title'] : null,
                $role['notes']      !== '' ? $role['notes']      : null,
                $role['email']      !== '' ? $role['email']      : null,
            ]);
            $id = (int)$pdo->lastInsertId();
            set_flash('success', 'Project role added.');
        }

        if ($role['person_id']) {
            redirect('person_detail.php?id=' . $role['person_id']);
        } elseif ($role['project_id']) {
            redirect('project_detail.php?id=' . $role['project_id']);
        } else {
            redirect('persons.php');
        }
    }
}

$pageTitle = $editing ? 'Edit project role' : 'Add project role';
require 'includes/header.php';
?>
<div class="container">
  <div class="page-header">
    <h1><?= h($pageTitle) ?></h1>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?>
        <p><?= h($e) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" class="detail-form">
    <div class="form-group">
      <label for="person_id">Person</label>
      <?php if ($person_id): ?>
        <select id="person_id" name="person_id" class="form-control" readonly onfocus="this.blur()">
          <?php foreach ($people as $p): ?>
            <option value="<?= (int)$p['person_id'] ?>"
              <?= (int)$p['person_id'] === ($role['person_id'] ?: $person_id) ? 'selected' : '' ?>>
              <?= h($p['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="person_id" value="<?= (int)($role['person_id'] ?: $person_id) ?>">
      <?php else: ?>
        <select id="person_id" name="person_id" class="form-control" required>
          <option value="">Select person…</option>
          <?php foreach ($people as $p): ?>
            <option value="<?= (int)$p['person_id'] ?>"
              <?= (int)$p['person_id'] === (int)$role['person_id'] ? 'selected' : '' ?>>
              <?= h($p['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="project_id">Project</label>
      <?php if ($project_id): ?>
        <select id="project_id" name="project_id" class="form-control" readonly onfocus="this.blur()">
          <?php foreach ($projects as $pr): ?>
            <option value="<?= (int)$pr['project_id'] ?>"
              <?= (int)$pr['project_id'] === ($role['project_id'] ?: $project_id) ? 'selected' : '' ?>>
              <?= h($pr['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="project_id" value="<?= (int)($role['project_id'] ?: $project_id) ?>">
      <?php else: ?>
        <select id="project_id" name="project_id" class="form-control" required>
          <option value="">Select project…</option>
          <?php foreach ($projects as $pr): ?>
            <option value="<?= (int)$pr['project_id'] ?>"
              <?= (int)$pr['project_id'] === (int)$role['project_id'] ? 'selected' : '' ?>>
              <?= h($pr['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="role_title" title="The role on the project, in the person's own words">Role title</label>
      <input type="text" id="role_title" name="role_title"
             class="form-control"
             value="<?= h($role['role_title'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="email" title="A work address for this role only. Shown only to the person and the project's admins">Email for this role</label>
      <input type="email" id="email" name="email" class="form-control input-email" value="<?= h($role['email'] ?? '') ?>" placeholder="Optional, for example a work address">
      <div class="field-hint">Only if it differs from their main email. Seen only by them and this project's admins. <a href="help.php#contact-details" target="_blank">Who sees emails</a></div>
    </div>

    <div class="form-group">
      <label for="notes" title="Anything useful about this role">Notes</label>
      <textarea id="notes" name="notes" rows="4" class="form-control"><?= h($role['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $editing ? 'Save changes' : 'Add role' ?>
      </button>
      <?php if ($role['person_id']): ?>
        <a href="person_detail.php?id=<?= (int)$role['person_id'] ?>" class="btn btn-ghost">Cancel</a>
      <?php elseif ($role['project_id']): ?>
        <a href="project_detail.php?id=<?= (int)$role['project_id'] ?>" class="btn btn-ghost">Cancel</a>
      <?php else: ?>
        <a href="persons.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<?php require 'includes/footer.php'; ?>
