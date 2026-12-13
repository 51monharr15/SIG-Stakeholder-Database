<?php
// stakeholders/person_org_role_form.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id       = isset($_GET['id']) ? (int)$_GET['id'] : 0; // person_org_role_id when editing
$personId = isset($_GET['person_id']) ? (int)$_GET['person_id'] : 0;
$orgId    = isset($_GET['organisation_id']) ? (int)$_GET['organisation_id'] : (isset($_GET['orgid']) ? (int)$_GET['orgid'] : 0);

$editing = false;

$role = [
    'person_id'       => $personId,
    'organisation_id' => $orgId,
    'role_title'      => '',
    'email'           => '',
    'start_year'      => '',
    'end_year'        => '',
    'notes'           => '',
];

// Load existing role if editing
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM person_organisation_roles WHERE person_org_role_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $role     = $row;
        $editing  = true;
        $personId = (int)$role['person_id'];
        $orgId    = (int)$role['organisation_id'];
    } else {
        set_flash('error', 'Person–organisation role not found.');
        redirect('persons.php');
    }
}

// Load people and organisations for dropdowns
$peopleOptions = $pdo->query(
    'SELECT person_id, full_name
     FROM persons
     ORDER BY full_name'
)->fetchAll(PDO::FETCH_ASSOC);

$orgOptions = $pdo->query(
    'SELECT organisation_id, name
     FROM organisations
     ORDER BY name'
)->fetchAll(PDO::FETCH_ASSOC);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role['person_id']       = (int)($_POST['person_id']       ?? 0);
    $role['organisation_id'] = (int)($_POST['organisation_id'] ?? 0);
    $role['role_title']      = trim($_POST['role_title']       ?? '');
    $role['email']           = trim($_POST['email']            ?? '');
    if ($role['email'] !== '' && !filter_var($role['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'That role email address doesn\'t look right.';
    $role['start_year']      = trim($_POST['start_year']       ?? '');
    $role['end_year']        = trim($_POST['end_year']         ?? '');
    $role['notes']           = trim($_POST['notes']            ?? '');

    if ($role['person_id'] <= 0) {
        $errors[] = 'Person is required.';
    }
    if ($role['organisation_id'] <= 0) {
        $errors[] = 'Organisation is required.';
    }

    if ($role['start_year'] !== '' && !ctype_digit($role['start_year'])) {
        $errors[] = 'Start year must be a number.';
    }
    if ($role['end_year'] !== '' && !ctype_digit($role['end_year'])) {
        $errors[] = 'End year must be a number.';
    }

    if (empty($errors)) {
        $startYear = $role['start_year'] !== '' ? (int)$role['start_year'] : null;
        $endYear   = $role['end_year']   !== '' ? (int)$role['end_year']   : null;

        if ($editing) {
            $stmt = $pdo->prepare(
                'UPDATE person_organisation_roles
                 SET person_id = ?, organisation_id = ?, role_title = ?, start_year = ?, end_year = ?, notes = ?, email = ?
                 WHERE person_org_role_id = ?'
            );
            $stmt->execute([
                $role['person_id'],
                $role['organisation_id'],
                $role['role_title'] !== '' ? $role['role_title'] : null,
                $startYear,
                $endYear,
                $role['notes']      !== '' ? $role['notes']      : null,
                $role['email']      !== '' ? $role['email']      : null,
                $id,
            ]);

            set_flash('success', 'Role updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO person_organisation_roles (person_id, organisation_id, role_title, start_year, end_year, notes, email)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $role['person_id'],
                $role['organisation_id'],
                $role['role_title'] !== '' ? $role['role_title'] : null,
                $startYear,
                $endYear,
                $role['notes']      !== '' ? $role['notes']      : null,
                $role['email']      !== '' ? $role['email']      : null,
            ]);

            $id = (int)$pdo->lastInsertId();
            set_flash('success', 'Role added.');
        }

        if ($role['person_id'] > 0) {
            redirect('person_detail.php?id=' . $role['person_id']);
        } else {
            redirect('persons.php');
        }
    }
}

$title = $editing ? 'Edit organisation role' : 'Add organisation role';

$breadcrumbs = [
    ['label' => 'People', 'url' => 'persons.php'],
    $role['person_id'] > 0
        ? ['label' => 'Person', 'url' => 'person_detail.php?id=' . $role['person_id']]
        : ($role['organisation_id'] > 0 ? ['label' => 'Organisation', 'url' => 'organisation_detail.php?id=' . $role['organisation_id']] : ['label' => '', 'url' => '']),
    ['label' => $editing ? 'Edit role' : 'Add role'],
];

require 'includes/header.php';
?>

<div class="container">
    <div class="page-header d-flex justify-content-between align-items-center">
        <h1><?= h($title) ?></h1>
        <a href="<?= $role['person_id'] > 0 ? 'person_detail.php?id='.$role['person_id'] : 'persons.php' ?>"
           class="btn btn-ghost">Cancel</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?= h($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="">
        <div class="form-group">
            <label for="person_id">Person<span class="required">*</span></label>
            <?php if ($personId > 0): ?>
                <?php
                $personName = '';
                foreach ($peopleOptions as $p) {
                    if ((int)$p['person_id'] === $personId) {
                        $personName = $p['full_name'];
                        break;
                    }
                }
                ?>
                <input type="hidden" name="person_id" value="<?= (int)$personId ?>">
                <input type="text"
                       class="form-control"
                       value="<?= h($personName) ?>"
                       disabled>
            <?php else: ?>
                <select name="person_id" id="person_id" class="form-control" required>
                    <option value="">Select a person...</option>
                    <?php foreach ($peopleOptions as $p): ?>
                        <option value="<?= (int)$p['person_id'] ?>"
                            <?= (int)$role['person_id'] === (int)$p['person_id'] ? 'selected' : '' ?>>
                            <?= h($p['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="organisation_id">Organisation<span class="required">*</span></label>
            <?php if ($orgId > 0): ?>
                <?php
                $orgName = '';
                foreach ($orgOptions as $o) {
                    if ((int)$o['organisation_id'] === $orgId) {
                        $orgName = $o['name'];
                        break;
                    }
                }
                ?>
                <input type="hidden" name="organisation_id" value="<?= (int)$orgId ?>">
                <input type="text"
                       class="form-control"
                       value="<?= h($orgName) ?>"
                       disabled>
            <?php else: ?>
                <select name="organisation_id" id="organisation_id" class="form-control" required>
                    <option value="">Select an organisation...</option>
                    <?php foreach ($orgOptions as $o): ?>
                        <option value="<?= (int)$o['organisation_id'] ?>"
                            <?= (int)$role['organisation_id'] === (int)$o['organisation_id'] ? 'selected' : '' ?>>
                            <?= h($o['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="role_title" title="The job title or role, in the person's own words">Role title</label>
            <input type="text"
                   name="role_title"
                   id="role_title"
                   value="<?= h($role['role_title']) ?>"
                   class="form-control">
        </div>

        <div class="form-group">
            <label>Years</label>
            <div class="d-flex" style="gap: 1rem;">
                <div style="flex:1;">
                    <input type="number"
                           name="start_year"
                           id="start_year"
                           placeholder="Start year"
                           value="<?= h($role['start_year']) ?>"
                           class="form-control">
                </div>
                <div style="flex:1;">
                    <input type="number"
                           name="end_year"
                           id="end_year"
                           placeholder="End year"
                           value="<?= h($role['end_year']) ?>"
                           class="form-control">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="email" title="A work address for this role only. Shown only to the person and the organisation's admins">Email for this role</label>
            <input type="email" name="email" id="email" class="form-control input-email" value="<?= h($role['email'] ?? '') ?>" placeholder="Optional, for example a work address">
            <div class="field-hint">Only if it differs from their main email. Seen only by them and this organisation's admins. <a href="help.php#contact-details" target="_blank">Who sees emails</a></div>
        </div>

        <div class="form-group">
            <label for="notes" title="Anything useful about this role">Notes</label>
            <textarea name="notes"
                      id="notes"
                      rows="4"
                      class="form-control"><?= h($role['notes']) ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <?= $editing ? 'Save changes' : 'Save role' ?>
            </button>
            <a href="<?= $role['person_id'] > 0 ? 'person_detail.php?id='.$role['person_id'] : 'persons.php' ?>"
               class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</div>

<?php require 'includes/footer.php'; ?>
