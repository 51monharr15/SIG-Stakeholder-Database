<?php
// stakeholders/organisation_form.php

require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$editing = false;

$organisation = [
    'name'     => '',
    'org_type' => '',
    'country'  => '',
    'email'    => '',
    'phone'    => '',
    'address'  => '',
    'website'  => '',
    'notes'    => '',
    'town'     => '',
    'latitude' => null,
    'longitude'=> null,
];
$warnings = [];

if ($id > 0) {
    $row = get_organisation_by_id($pdo, $id);
    if ($row !== null) {
        $organisation = array_merge($organisation, $row);
        $editing = true;
    } else {
        set_flash('error', 'Organisation not found.');
        redirect('organisations.php');
    }
}

// For new records, default website to https://
if (!$editing && $organisation['website'] === '') {
    $organisation['website'] = 'https://';
}

$orgTypes  = get_distinct_org_types($pdo);
$countries = get_distinct_organisation_countries($pdo);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $organisation['name']     = trim($_POST['name'] ?? '');
    $org_type_select          = trim($_POST['org_type'] ?? '');
    $org_type_other           = trim($_POST['org_type_other'] ?? '');
    $country_select           = trim($_POST['country'] ?? '');
    $country_other            = trim($_POST['country_other'] ?? '');
    $organisation['email']    = trim($_POST['email'] ?? '');
    $organisation['phone']    = trim($_POST['phone'] ?? '');
    $organisation['address'] = trim($_POST['address'] ?? '');
    $organisation['website'] = trim($_POST['website'] ?? '');
    $organisation['notes']    = trim($_POST['notes'] ?? '');

    // Org type resolution
    if ($org_type_select === '__other__') {
        $organisation['org_type'] = $org_type_other;
    } else {
        $organisation['org_type'] = $org_type_select;
    }

    // Country resolution (capitalise new entry)
    if ($country_select === '__other__') {
        $c = $country_other;
        // Simple capitalisation: lower then ucwords
        $c = ucwords(strtolower($c));
        $organisation['country'] = $c;
    } else {
        $organisation['country'] = $country_select;
    }

    if ($organisation['name'] === '') {
        $errors[] = 'Name is required.';
    }

    $oldTown = $editing ? ($row['town'] ?? null) : null;
    $organisation['town'] = trim($_POST['town'] ?? '');
    if (empty($errors)) {
        $warn = null;
        $townChoices = null;
        [$organisation['latitude'], $organisation['longitude']] = resolve_location(
            $organisation['town'], (string)$organisation['country'], $oldTown,
            $editing ? $row['latitude'] : null, $editing ? $row['longitude'] : null, $warn, $_POST['town_pick'] ?? null, $townChoices);
        if ($warn) $warnings[] = $warn;
        if ($townChoices) $errors[] = 'Several places are called ' . $organisation['town'] . '. Pick the right one under Town, then save again.';
    }

    if (empty($errors)) {
        if ($editing) {
            $stmt = $pdo->prepare("
                UPDATE organisations
                SET name = ?, org_type = ?, country = ?, email = ?, phone = ?, address = ?, website = ?, notes = ?,
                    town = ?, latitude = ?, longitude = ?
                WHERE organisation_id = ?
            ");
            $stmt->execute([
                $organisation['name'],
                $organisation['org_type'] !== '' ? $organisation['org_type'] : null,
                $organisation['country']  !== '' ? $organisation['country']  : null,
                $organisation['email']   !== '' ? $organisation['email']   : null,
                $organisation['phone']   !== '' ? $organisation['phone']   : null,
                $organisation['address'] !== '' ? $organisation['address'] : null,
                $organisation['website'] !== '' ? $organisation['website'] : null,
                $organisation['notes']   !== '' ? $organisation['notes']   : null,
                $organisation['town']    !== '' ? $organisation['town']    : null,
                $organisation['latitude'],
                $organisation['longitude'],
                $id,
            ]);
            set_flash($warnings ? 'warning' : 'success', trim('Organisation updated. ' . implode(' ', $warnings)));
            redirect('organisation_detail.php?id=' . $id);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO organisations (name, org_type, country, email, phone, address, website, notes, town, latitude, longitude)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $organisation['name'],
                $organisation['org_type'] !== '' ? $organisation['org_type'] : null,
                $organisation['country']  !== '' ? $organisation['country']  : null,
                $organisation['email']    !== '' ? $organisation['email']    : null,
                $organisation['phone']    !== '' ? $organisation['phone']    : null,
                $organisation['address']  !== '' ? $organisation['address']  : null,
                $organisation['website'] !== '' ? $organisation['website']  : null,
                $organisation['notes']    !== '' ? $organisation['notes']    : null,
                $organisation['town']     !== '' ? $organisation['town']     : null,
                $organisation['latitude'],
                $organisation['longitude'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            set_flash($warnings ? 'warning' : 'success', trim('Organisation added. ' . implode(' ', $warnings)));
            redirect('organisation_detail.php?id=' . $newId);
        }
    }
}

$title = $editing ? 'Edit Organisation' : 'Add Organisation';

$breadcrumbs = [
    ['label' => 'Organisations', 'url' => 'organisations.php'],
];

if ($editing) {
    $breadcrumbs[] = [
        'label' => $organisation['name'],
        'url'   => 'organisation_detail.php?id=' . $id,
    ];
    $breadcrumbs[] = ['label' => 'Edit'];
} else {
    $breadcrumbs[] = ['label' => 'Add Organisation'];
}

require 'includes/header.php';
?>
<div class="container">
  <div class="page-header">
    <h1><?= h($title) ?></h1>
    <div class="page-header-actions">
      <a href="<?= $editing ? 'organisation_detail.php?id=' . (int)$id : 'organisations.php' ?>"
         class="btn btn-ghost">Cancel</a>
    </div>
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
      <label for="name">Name <span class="required">*</span></label>
      <input type="text" id="name" name="name"
             value="<?= h($organisation['name']) ?>"
             class="form-control" required>
    </div>

    <div class="form-group">
      <label for="org_type">Organisation Type</label>

      <select id="org_type" name="org_type" class="form-control"
              onchange="if(this.value==='__other__'){document.getElementById('org_type_other_wrap').style.display='block';document.getElementById('org_type_other').focus();}else{document.getElementById('org_type_other_wrap').style.display='none';}">
        <option value="">Select type…</option>
        <option value="__other__">+ Add new type…</option>
        <?php foreach ($orgTypes as $t): ?>
          <option value="<?= h($t) ?>" <?= ($organisation['org_type'] === $t) ? 'selected' : '' ?>>
            <?= h($t) ?>
          </option>
        <?php endforeach; ?>
      </select>


      <div id="org_type_other_wrap" style="display:none; margin-top:0.5rem;">
        <input type="text" id="org_type_other" name="org_type_other"
               class="form-control" placeholder="Type new organisation type…">
      </div>
    </div>

    <div class="form-group">
      <label for="country">Country</label>

  <select id="country" name="country" class="form-control"
    onchange="if(this.value==='__other__'){document.getElementById('country_other_wrap').style.display='block';document.getElementById('country_other').focus();}else{document.getElementById('country_other_wrap').style.display='none';}">
        <option value="">Select country…</option>
        <option value="__other__">+ Add new country…</option>
        <?php foreach ($countries as $c): ?>
          <option value="<?= h($c) ?>" <?= ($organisation['country'] === $c) ? 'selected' : '' ?>>
            <?= h($c) ?>
          </option>
        <?php endforeach; ?>
      </select>


      <div id="country_other_wrap" style="display:none; margin-top:0.5rem;">
        <input type="text" id="country_other" name="country_other"
               class="form-control" placeholder="Type new country…">
      </div>
    </div>

    <div class="form-group">
      <label for="town">Town</label>
      <input type="text" id="town" name="town"
             value="<?= h($organisation['town'] ?? '') ?>"
             class="form-control" placeholder="Town, for example London">
      <?= render_town_choices($townChoices ?? null) ?>
      <div class="field-hint">Main office town. Used to place it, and its people without their own town, on the map. <a href="help.php#map" target="_blank">How the map works</a>.
        <?php if (!empty($organisation['town']) && $organisation['latitude'] === null): ?><span class="text-warning">Not found on the map yet.</span><?php endif; ?>
      </div>
    </div>

    <div class="form-row form-row-email-phone">
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email"
               value="<?= h($organisation['email'] ?? '') ?>"
               class="form-control input-email" placeholder="contact@inst.ac.uk">
      </div>
      <div class="form-group">
        <label for="phone">Phone</label>
        <input type="text" id="phone" name="phone"
               value="<?= h($organisation['phone'] ?? '') ?>"
               class="form-control input-phone" placeholder="+44 …">
      </div>
    </div>

    <div class="form-group">
      <label for="address">Address</label>
      <textarea id="address" name="address" rows="3"
                class="form-control"><?= h($organisation['address'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label for="website">Website</label>
      <input type="url" id="website" name="website"
             value="<?= h($organisation['website']) ?>"
             class="form-control" placeholder="https://www.inst.ac.uk">
    </div>

    <div class="form-group">
      <label for="notes">Notes</label>
      <textarea id="notes" name="notes" rows="6"
                class="form-control"><?= h($organisation['notes']) ?></textarea>
    </div>

    <div class="form-actions">
      <button type="submit" id="save-button" class="btn btn-primary btn-save" name="save">
        <?= $editing ? 'Save' : 'Add organisation' ?>
      </button>
      <a href="<?= $editing ? 'organisation_detail.php?id=' . (int)$id : 'organisations.php' ?>"
         class="btn btn-ghost">Cancel</a>
    </div>
  </form>
</div>

<?php require 'includes/footer.php'; ?>
