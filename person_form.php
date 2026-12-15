<?php
// stakeholders/person_form.php

require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Adding a person needs a sign-in, and a login at least 72 hours old (superadmins excepted). Adding yourself is "Create my entry".
if (!$id) {
    $me = current_user();
    if (!$me) {
        $_SESSION['login_next'] = '/stakeholders/person_form.php' . (isset($_GET['name']) ? '?name=' . rawurlencode((string)$_GET['name']) : '');
        set_flash('info', 'Sign in to add someone. If you are not in the database yourself yet, sign in and choose Create my entry.');
        redirect('login.php');
    }
    $oldEnough = is_superadmin($me);
    if (!$oldEnough) {
        $st = $pdo->prepare('SELECT TIMESTAMPDIFF(HOUR, created_at, NOW()) FROM users WHERE user_id = ?');
        $st->execute([(int)$me['user_id']]);
        $oldEnough = (int)$st->fetchColumn() >= 72;
    }
    if (!$oldEnough) {
        set_flash('danger', 'You can add other people once your login is 72 hours old. You can add yourself now with Create my entry.');
        redirect($me['person_id'] ? 'persons.php' : 'account.php');
    }
}

$person = [
    'full_name'      => '',
    'title_before'   => '',
    'title_after'    => '',
    'preferred_name' => '',
    'sort_as'        => '',
    'country'        => '',
    'email'          => '',
    'phone'          => '',
    'address'        => '',
    'notes'          => '',
    'orcid'          => '',
    'town'           => '',
    'latitude'       => null,
    'longitude'      => null,
    'photo_file'     => null,
];
$categoryIds = [];
$warnings    = [];

$editing = false;
$errors  = [];

// Load existing record if editing
if (!$id && isset($_GET['name'])) $person['full_name'] = trim((string)$_GET['name']);
if ($id) {
    $row = get_person_by_id($pdo, $id);
    if ($row !== null) {
        $person  = array_merge($person, $row);
        $editing = true;
        $categoryIds = get_person_category_ids($pdo, $id);
    } else {
        set_flash('danger', 'Person not found.');
        redirect('persons.php');
    }
}

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $person['full_name']      = trim($_POST['full_name'] ?? '');
    $person['title_before']   = trim($_POST['title_before'] ?? '');
    $person['title_after']    = trim($_POST['title_after'] ?? '');
    $person['preferred_name'] = trim($_POST['preferred_name'] ?? '');
    $person['sort_as']        = trim($_POST['sort_as'] ?? '');
    // A "sort as" that was only the automatic suggestion follows name changes
    if ($editing && $person['sort_as'] === name_sort_key((string)($row['full_name'] ?? ''))) $person['sort_as'] = '';

    $person['country'] = trim($_POST['country'] ?? '');
    if ($person['country'] !== '' && !country_is_valid($person['country']) && $person['country'] !== (string)($row['country'] ?? '')) {
        $errors[] = 'Please choose the country from the list.';
    }

    $person['email']          = trim($_POST['email'] ?? '');
    $person['phone']          = trim($_POST['phone'] ?? '');
    $person['address']        = trim($_POST['address'] ?? '');
    $person['notes']          = trim($_POST['notes'] ?? '');
    $person['orcid']          = orcid_normalise($_POST['orcid'] ?? '');
    $oldTown                  = $editing ? ($row['town'] ?? null) : null;
    $person['town']           = trim($_POST['town'] ?? '');
    $categoryIds              = array_map('intval', $_POST['categories'] ?? []);
    // Self-declared categories (for example Stroke survivor): only the person can set or clear them
    $isSelf = ($me = current_user()) && $editing && (int)$me['person_id'] === $id;
    $selfOnly = array_map('intval', array_column(array_filter(get_person_categories($pdo), function ($c) { return !empty($c['self_only']); }), 'category_id'));
    $already  = $editing ? get_person_category_ids($pdo, $id) : [];
    if (!$isSelf) {
        $categoryIds = array_values(array_unique(array_merge(array_diff($categoryIds, $selfOnly), array_intersect($already, $selfOnly))));
    }

    $selfEditing = ($cu = current_user()) && $editing && (int)$cu['person_id'] === $id;
    if (!$selfEditing && on_do_not_list($pdo, $person['email'], $person['orcid'])) {
        $errors[] = 'That email address or ORCID iD belongs to someone who asked to be removed from this register, so it can\'t be added.';
    }
    if ($person['full_name'] === '') {
        $errors[] = 'Full name is required.';
    }
    if ($person['orcid'] !== '' && !orcid_valid($person['orcid'])) {
        $errors[] = 'That ORCID iD isn\'t valid. It has four groups of four digits, the last of which can end in X.';
    }
    if ($person['orcid'] !== '') {
        $dup = $pdo->prepare('SELECT person_id, full_name FROM persons WHERE orcid = ? AND person_id <> ?');
        $dup->execute([$person['orcid'], $id]);
        if ($d = $dup->fetch()) {
            $errors[] = 'That ORCID iD is already on ' . $d['full_name'] . '.';
        }
    }

    if (!$errors) {
        $warn = null;
        $townChoices = null;
        [$person['latitude'], $person['longitude']] = resolve_location(
            $person['town'], $person['country'], $oldTown,
            $editing ? $row['latitude'] : null, $editing ? $row['longitude'] : null, $warn, $_POST['town_pick'] ?? null, $townChoices);
        if ($warn) $warnings[] = $warn;
        if ($townChoices) $errors[] = 'Several places are called ' . $person['town'] . '. Pick the right one under Town, then save again.';
    }

    if (!$errors) {
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE persons
                SET full_name = ?, title_before = ?, title_after = ?, preferred_name = ?, sort_as = ?, country = ?, email = ?, phone = ?, address = ?, notes = ?,
                    orcid = ?, town = ?, latitude = ?, longitude = ?
                WHERE person_id = ?
            ');
            $stmt->execute([
                $person['full_name'],
                $person['title_before'] !== '' ? $person['title_before'] : null,
                $person['title_after'] !== '' ? $person['title_after'] : null,
                $person['preferred_name'] !== '' ? $person['preferred_name'] : null,
                $person['sort_as'] !== '' ? $person['sort_as'] : name_sort_key($person['full_name']),
                $person['country']        !== '' ? $person['country']        : null,
                $person['email']          !== '' ? $person['email']          : null,
                $person['phone']          !== '' ? $person['phone']          : null,
                $person['address']        !== '' ? $person['address']        : null,
                $person['notes']          !== '' ? $person['notes']          : null,
                $person['orcid']          !== '' ? $person['orcid']          : null,
                $person['town']           !== '' ? $person['town']           : null,
                $person['latitude'],
                $person['longitude'],
                $id,
            ]);
            $savedId = $id;
            $msg = 'Person updated.';
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO persons (full_name, title_before, title_after, preferred_name, sort_as, country, email, phone, address, notes, orcid, town, latitude, longitude)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ');
            $stmt->execute([
                $person['full_name'],
                $person['title_before'] !== '' ? $person['title_before'] : null,
                $person['title_after'] !== '' ? $person['title_after'] : null,
                $person['preferred_name'] !== '' ? $person['preferred_name'] : null,
                $person['sort_as'] !== '' ? $person['sort_as'] : name_sort_key($person['full_name']),
                $person['country']        !== '' ? $person['country']        : null,
                $person['email']          !== '' ? $person['email']          : null,
                $person['phone']          !== '' ? $person['phone']          : null,
                $person['address']        !== '' ? $person['address']        : null,
                $person['notes']          !== '' ? $person['notes']          : null,
                $person['orcid']          !== '' ? $person['orcid']          : null,
                $person['town']           !== '' ? $person['town']           : null,
                $person['latitude'],
                $person['longitude'],
            ]);
            $savedId = (int)$pdo->lastInsertId();
            add_person_source($pdo, $savedId, source_public(), 'Public sources', current_user() ? 'Added by ' . user_label(current_user()) : null);
            if (trim((string)$person['email']) !== '') { try { send_claim_link($pdo, ['person_id' => $savedId, 'full_name' => $person['full_name']], trim((string)$person['email']), false); } catch (Throwable $e) { /* emailing is best effort */ } }
            $msg = 'Person added.';
        }

        set_person_categories($pdo, $savedId, $categoryIds);

        // "Not listed? Suggest a category": a to-do item for the superadmins
        $suggest = trim((string)($_POST['suggest_category'] ?? ''));
        if ($suggest !== '' && current_user()) {
            $suggest = mb_substr($suggest, 0, 100);
            todo_add($pdo, 'category_request', user_label(current_user()) . ' suggested a new category, "' . $suggest . '", for ' . $person['full_name'] . '.',
                     null, null, $savedId, ['category' => $suggest]);
        }

        if (!empty($_POST['remove_photo'])) {
            delete_person_photo($savedId);
            $pdo->prepare('UPDATE persons SET photo_file = NULL WHERE person_id = ?')->execute([$savedId]);
        }
        $photoError = null;
        $photo = save_person_photo($savedId, $_FILES['photo'] ?? [], $photoError);
        if ($photo !== null) {
            $pdo->prepare('UPDATE persons SET photo_file = ? WHERE person_id = ?')->execute([$photo, $savedId]);
        }
        if ($photoError) $warnings[] = $photoError;

        set_flash($warnings ? 'warning' : 'success', trim($msg . ' ' . implode(' ', $warnings)));
        redirect('person_detail.php?id=' . $savedId);
    }
}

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

  <form method="POST" class="detail-form" enctype="multipart/form-data">
    <div class="form-actions form-actions-top">
      <input type="submit" id="save-button" class="btn btn-primary btn-save" value="<?= $editing ? 'Save' : 'Add person' ?>">
      <a href="<?= $editing ? 'person_detail.php?id=' . (int)$id : 'persons.php' ?>" class="btn btn-ghost">Cancel</a>
    </div>
    <div class="form-group">
      <label for="full_name">Full Name <span class="required">*</span></label>
      <input type="text" id="full_name" name="full_name"
             value="<?= h($person['full_name']) ?>" required
             class="form-control">
      <div class="field-hint">The name only. Titles and qualifications go in the two boxes below.</div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="title_before" title="For example Dr or Professor">Title before the name</label>
        <input type="text" id="title_before" name="title_before" value="<?= h($person['title_before']) ?>" class="form-control" maxlength="100"
               title="For example: Dame Professor, Dr, Rev">
        <div class="field-hint">For example Dame Professor, Dr.</div>
      </div>
      <div class="form-group">
        <label for="title_after" title="For example PhD or OBE">Qualifications and honours after the name</label>
        <input type="text" id="title_after" name="title_after" value="<?= h($person['title_after']) ?>" class="form-control" maxlength="150"
               title="For example: OC, PhD, FRCP">
        <div class="field-hint">For example OC, PhD.</div>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="preferred_name" title="The name this person likes to be called">Preferred name</label>
        <input type="text" id="preferred_name" name="preferred_name"
               value="<?= h($person['preferred_name'] ?? '') ?>"
               class="form-control" placeholder="What they like to be called, for example Fred">
      </div>
      <div class="form-group">
        <label for="sort_as" title="How this person is placed in alphabetical lists, for example Smith, Ann">Sort as <?= help_link('names') ?></label>
        <input type="text" id="sort_as" name="sort_as"
               value="<?= h($person['sort_as'] ?? '') ?>"
               class="form-control" placeholder="<?= h(name_sort_key((string)$person['full_name']) ?: 'For example Wijck, Frederike van') ?>">
        <div class="field-hint">Only used for alphabetical order. Leave blank to use the suggestion shown.</div>
      </div>
    </div>

    <div class="form-group">
      <label for="orcid" title="The researcher identifier from orcid.org: 16 digits in four groups">ORCID iD</label>
      <input type="text" id="orcid" name="orcid"
             value="<?= h($person['orcid'] ?? '') ?>"
             class="form-control input-orcid" placeholder="9999-9999-9999-9999"
             autocomplete="off" spellcheck="false">
      <div class="field-hint" id="orcid_hint">Paste the iD or their orcid.org link. Their public ORCID record then shows on their page. <a href="help.php#orcid" target="_blank">About ORCID</a></div>
    </div>

    <div class="form-group">
      <label>Categories</label>
      <div class="check-row">
        <?php $meNow = current_user(); $selfEdit = $meNow && $editing && (int)$meNow['person_id'] === (int)$id; ?>
        <?php foreach (get_person_categories($pdo) as $c): if (!empty($c['self_only']) && !$selfEdit) continue; ?>
          <label class="check-chip"<?= !empty($c['self_only']) ? ' title="Only you can set this. Ticking it means you agree to us holding it."' : '' ?>>
            <input type="checkbox" name="categories[]" value="<?= (int)$c['category_id'] ?>"
                   <?= in_array((int)$c['category_id'], $categoryIds, true) ? 'checked' : '' ?>>
            <span class="cat-dot" style="background:<?= h($c['pin_colour']) ?>"></span><?= h($c['name']) ?>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="suggest-line"><label>Not listed? Suggest a category: <input type="text" name="suggest_category" class="form-control input-inline" maxlength="100" placeholder="For example Speech therapist"></label></div>
      <div class="field-hint">Tick all that apply. The first ticked, in this order, sets the pin colour on the map. <a href="help.php#map-categories" target="_blank">About categories</a>
        <?php if ($selfEdit && array_filter(get_person_categories($pdo), function ($c) { return !empty($c['self_only']); })): ?>
          <br>Stroke survivor can only be set by you. Ticking it means you agree to us holding that about you; untick it at any time.
        <?php endif; ?></div>
    </div>

    <div class="form-group">
      <label for="country" title="Choose from the list">Country</label>
      <select id="country" name="country" class="form-control"><?= country_options((string)$person['country']) ?></select>
    </div>

    <div class="form-group">
      <label for="town" title="Used to place them on the map. Never a home address">Town</label>
      <input type="text" id="town" name="town"
             value="<?= h($person['town'] ?? '') ?>"
             class="form-control" placeholder="Town, for example London">
      <?= render_town_choices($townChoices ?? null) ?>
      <div class="field-hint">
        Town only, never a home address. Used to place them on the map. <a href="help.php#map" target="_blank">How the map works</a>.
        <?php if (!empty($person['town']) && $person['latitude'] === null): ?>
          <span class="text-warning">Not found on the map yet.</span>
        <?php elseif (empty($person['town'])): ?>
          Left blank, they show at their organisation's town.
        <?php endif; ?>
      </div>
    </div>

    <div class="form-row form-row-email-phone">
      <div class="form-group">
        <label for="email" title="Shown only to the person, admins of their organisations and projects, and superadmins">Email</label>
        <input type="email" id="email" name="email"
               value="<?= h($person['email'] ?? '') ?>"
               class="form-control input-email" placeholder="name@uni.edu">
      </div>
      <div class="form-group">
        <label for="phone" title="Shown only to the person, admins of their organisations and projects, and superadmins">Phone</label>
        <input type="text" id="phone" name="phone"
               value="<?= h($person['phone'] ?? '') ?>"
               class="form-control input-phone" placeholder="+44 …">
      </div>
    </div>

    <div class="form-group">
      <label for="address" title="Shown only to the person, admins of their organisations and projects, and superadmins">Address</label>
      <textarea id="address" name="address" rows="3"
                class="form-control"><?= h($person['address'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label for="photo" title="Only with the person's agreement">Photo</label>
      <div class="photo-row">
        <span id="photo_preview"><?= person_avatar(array_merge($person, ['full_name' => $person['full_name'] !== '' ? $person['full_name'] : '?']), 72) ?></span>
        <div>
          <label for="photo" class="btn btn-ghost btn-sm"><?= !empty($person['photo_file']) ? 'Choose a different photo' : 'Choose a photo' ?></label>
          <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" style="position:absolute;left:-9999px">
          <div id="photo_status" class="field-hint"></div>
          <?php if (!empty($person['photo_file'])): ?>
            <label class="check-inline"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label>
          <?php endif; ?>
          <div class="field-hint">Only with the person's agreement. JPEG, PNG or WebP, under 5 MB. <a href="help.php#photos" target="_blank">About photos</a></div>
        </div>
      </div>
    </div>

    <div class="form-group">
      <label for="notes" title="Anything useful that has no box of its own">Notes</label>
      <textarea id="notes" name="notes" rows="6"
                class="form-control"><?= h($person['notes']) ?></textarea>
    </div>

    <div class="form-actions">
      <input type="submit" class="btn btn-primary btn-save" value="<?= $editing ? 'Save' : 'Add person' ?>">
      <a href="<?= $editing ? 'person_detail.php?id=' . (int)$id : 'persons.php' ?>" class="btn btn-ghost">Cancel</a>
    </div>
  </form>
</div>

<script>
(function () {
  var input = document.getElementById('photo'), box = document.getElementById('photo_preview'), status = document.getElementById('photo_status');
  if (!input) return;
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) { status.textContent = ''; return; }
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { status.textContent = 'That isn\'t a JPEG, PNG or WebP image.'; status.className = 'field-hint text-danger'; return; }
    if (file.size > 5 * 1024 * 1024) { status.textContent = 'That photo is over 5 MB.'; status.className = 'field-hint text-danger'; return; }
    var img = document.createElement('img');
    img.className = 'avatar'; img.style.cssText = 'width:72px;height:72px';
    img.src = URL.createObjectURL(file);
    box.innerHTML = ''; box.appendChild(img);
    status.textContent = 'New photo ready. Press Save to upload it.';
    status.className = 'field-hint text-success';
  });
})();
(function () {
  var f = document.getElementById('orcid'), hint = document.getElementById('orcid_hint');
  if (!f) return;
  var base = hint.textContent;
  function norm(v) { var m = v.toUpperCase().match(/(\d{4})-?(\d{4})-?(\d{4})-?(\d{3}[\dX])/); return m ? m[1]+'-'+m[2]+'-'+m[3]+'-'+m[4] : v.trim(); }
  function ok(id) {
    if (!/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/.test(id)) return false;
    var d = id.replace(/-/g, ''), t = 0;
    for (var i = 0; i < 15; i++) t = (t + +d[i]) * 2;
    var c = (12 - t % 11) % 11;
    return d[15] === (c === 10 ? 'X' : String(c));
  }
  function check() {
    var v = norm(f.value);
    if (v === '') { hint.textContent = base; hint.className = 'field-hint'; return; }
    if (ok(v)) { hint.innerHTML = 'Valid. <a href="https://orcid.org/' + v + '" target="_blank" rel="noopener">Open on orcid.org</a>'; hint.className = 'field-hint text-success'; }
    else { hint.textContent = 'Not a valid ORCID iD yet.'; hint.className = 'field-hint text-danger'; }
  }
  f.addEventListener('input', check);
  f.addEventListener('blur', function () { var v = norm(f.value); if (ok(v)) f.value = v; check(); });
  check();
})();
</script>

<?php require 'includes/footer.php'; ?>
