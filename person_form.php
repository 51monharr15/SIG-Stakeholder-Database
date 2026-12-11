<?php
// stakeholders/person_form.php

require 'config.php';
session_start();
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$person = [
    'full_name'      => '',
    'preferred_name' => '',
    'country'        => '',
    'email'          => '',
    'phone'          => '',
    'address'        => '',
    'notes'          => '',
];

$editing = false;
$errors  = [];

// Load existing record if editing
if ($id) {
    $row = get_person_by_id($pdo, $id);
    if ($row !== null) {
        $person  = $row;
        $editing = true;
    } else {
        set_flash('danger', 'Person not found.');
        redirect('persons.php');
    }
}

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $person['full_name']      = trim($_POST['full_name'] ?? '');
    $person['preferred_name'] = trim($_POST['preferred_name'] ?? '');

    $country_select = trim($_POST['country'] ?? '');
    $country_other  = trim($_POST['country_other'] ?? '');

    if ($country_select === '__other__') {
        $person['country'] = $country_other;
    } else {
        $person['country'] = $country_select;
    }


    $person['email']          = trim($_POST['email'] ?? '');
    $person['phone']          = trim($_POST['phone'] ?? '');
    $person['address']        = trim($_POST['address'] ?? '');
    $person['notes']          = trim($_POST['notes'] ?? '');

    if ($person['full_name'] === '') {
        $errors[] = 'Full name is required.';
    }

    if (!$errors) {
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE persons
                SET full_name = ?, preferred_name = ?, country = ?, email = ?, phone = ?, address = ?, notes = ?
                WHERE person_id = ?
            ');
            $stmt->execute([
                $person['full_name'],
                $person['preferred_name'] !== '' ? $person['preferred_name'] : null,
                $person['country']        !== '' ? $person['country']        : null,
                $person['email']          !== '' ? $person['email']          : null,
                $person['phone']          !== '' ? $person['phone']          : null,
                $person['address']        !== '' ? $person['address']        : null,
                $person['notes']          !== '' ? $person['notes']          : null,
                $id,
            ]);
            set_flash('success', 'Person updated.');
            redirect('person_detail.php?id=' . $id);
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO persons (full_name, preferred_name, country, email, phone, address, notes)
                VALUES (?,?,?,?,?,?,?)
            ');
            $stmt->execute([
                $person['full_name'],
                $person['preferred_name'] !== '' ? $person['preferred_name'] : null,
                $person['country']        !== '' ? $person['country']        : null,
                $person['email']          !== '' ? $person['email']          : null,
                $person['phone']          !== '' ? $person['phone']          : null,
                $person['address']        !== '' ? $person['address']        : null,
                $person['notes']          !== '' ? $person['notes']          : null,
            ]);
            $newid = (int)$pdo->lastInsertId();
            set_flash('success', 'Person added.');
            redirect('person_detail.php?id=' . $newid);
        }
    }
}

$countries = get_distinct_countries($pdo);

$pageTitle = $editing ? 'Edit Person' : 'Add Person';

$breadcrumbs = [
    ['label' => 'People', 'url' => 'persons.php'],
];

if ($editing) {
    $breadcrumbs[] = ['label' => $person['full_name'], 'url' => 'person_detail.php?id=' . (int)$id];
    $breadcrumbs[] = ['label' => 'Edit'];
} else {
    $breadcrumbs[] = ['label' => 'Add Person'];
}

require 'includes/header.php';
?>
<div class="container">
  <div class="page-header">
    <h1><?= h($pageTitle) ?></h1>
    <a href="<?= $editing ? 'person_detail.php?id=' . (int)$id : 'persons.php' ?>" class="btn btn-ghost">Cancel</a>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?>
        <p><?= h($e) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" class="detail-form">
    <div class="form-actions form-actions-top">
      <input type="submit" id="save-button" class="btn btn-primary btn-save" value="<?= $editing ? 'Save' : 'Add person' ?>">
      <a href="<?= $editing ? 'person_detail.php?id=' . (int)$id : 'persons.php' ?>" class="btn btn-ghost">Cancel</a>
    </div>
    <div class="form-group">
      <label for="full_name">Full Name <span class="required">*</span></label>
      <input type="text" id="full_name" name="full_name"
             value="<?= h($person['full_name']) ?>" required
             class="form-control">
    </div>

    <div class="form-group">
      <label for="preferred_name">Preferred Name</label>
      <input type="text" id="preferred_name" name="preferred_name"
             value="<?= h($person['preferred_name']) ?>"
             class="form-control">
    </div>

    <div class="form-group">
      <label for="country">Country</label>
      <select id="country" name="country" class="form-control" onchange="if(this.value==='__other__'){document.getElementById('country_other_wrap').style.display='block';document.getElementById('country_other').focus();}else{document.getElementById('country_other_wrap').style.display='none';}">
        <option value="">Select country…</option>
        <?php foreach ($countries as $c): ?>
          <option value="<?= h($c) ?>" <?= ($person['country'] === $c) ? 'selected' : '' ?>>
            <?= h($c) ?>
          </option>
        <?php endforeach; ?>
        <option value="__other__">+ Add new country…</option>
      </select>

      <div id="country_other_wrap" style="display:none; margin-top:0.5rem;">
        <input type="text"
               id="country_other"
               name="country_other"
               class="form-control"
               placeholder="Type new country…">
      </div>
    </div>

    <div class="form-row form-row-email-phone">
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email"
               value="<?= h($person['email'] ?? '') ?>"
               class="form-control input-email" placeholder="email@example.org">
      </div>
      <div class="form-group">
        <label for="phone">Phone</label>
        <input type="text" id="phone" name="phone"
               value="<?= h($person['phone'] ?? '') ?>"
               class="form-control input-phone" placeholder="+44 …">
      </div>
    </div>

    <div class="form-group">
      <label for="address">Address</label>
      <textarea id="address" name="address" rows="3"
                class="form-control"><?= h($person['address'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label for="notes">Notes</label>
      <textarea id="notes" name="notes" rows="6"
                class="form-control"><?= h($person['notes']) ?></textarea>
    </div>

    <div class="form-actions">
      <input type="submit" class="btn btn-primary btn-save" value="<?= $editing ? 'Save' : 'Add person' ?>">
      <a href="<?= $editing ? 'person_detail.php?id=' . (int)$id : 'persons.php' ?>" class="btn btn-ghost">Cancel</a>
    </div>
  </form>
</div>

<?php require 'includes/footer.php'; ?>
