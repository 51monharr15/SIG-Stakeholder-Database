<?php
// stakeholders/organisation_form.php

require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$editing = false;

// Adding needs a sign-in and a login old enough; every Add goes through the same search-first step
if ($id <= 0) {
    require_may_add($pdo, 'organisation', '/stakeholders/organisation_form.php' . (isset($_GET['name']) ? '?name=' . rawurlencode((string)$_GET['name']) : ''));
    if (add_check_needed()) { $addKind = 'organisation'; include __DIR__ . '/includes/add_check_page.php'; exit; }
}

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

if ($id <= 0 && isset($_GET['name'])) $organisation['name'] = trim((string)$_GET['name']);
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

    // Country: chosen from the fixed list only (a value already on the entry that is not on the list may stay until changed)
    $organisation['country'] = $country_select;
    if ($country_select !== '' && !country_is_valid($country_select) && $country_select !== (string)($row['country'] ?? '')) {
        $errors[] = 'Please choose the country from the list.';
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
            record_creator($pdo, 'organisation', $newId);
            $warnings = array_merge($warnings, admin_proposals_from_form($pdo, 'organisation', $newId));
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
    <p class="field-hint"><span class="required">*</span> means required. Everything else is optional.</p>
    <div class="form-group">
      <label for="name">Name <span class="required">*</span></label>
      <input type="text" id="name" name="name"
             value="<?= h($organisation['name']) ?>"
             class="form-control" required>
    </div>

    <div class="form-group">
      <label for="org_type" title="What kind of organisation it is, for example university, charity or company">Organisation Type</label>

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
      <label for="country" title="Choose from the list">Country</label>

  <select id="country" name="country" class="form-control"><?= country_options((string)$organisation['country']) ?></select>
    </div>

    <div class="form-group">
      <label for="town" title="Used to place it on the map">Town</label>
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
        <label for="email" title="A general address for the organisation">Email</label>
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
      <label for="website" title="The organisation's main web address">Website</label>
      <input type="url" id="website" name="website"
             value="<?= h($organisation['website']) ?>"
             class="form-control" placeholder="https://www.inst.ac.uk">
    </div>

    <div class="form-group">
      <label for="notes" title="Anything useful that has no box of its own">Notes</label>
      <textarea id="notes" name="notes" rows="6"
                class="form-control"><?= h($organisation['notes']) ?></textarea>
      <div class="field-hint">Shown on the public record of this organisation. Say what it does, or anything else useful that has no box of its own.</div>
    </div>

    <?php if (!$editing) echo render_admin_proposal_fields($pdo, 'organisation'); ?>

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
