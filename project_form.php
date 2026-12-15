<?php
// stakeholders/project_form.php

require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Adding needs a sign-in and a login old enough; every Add goes through the same search-first step
if ($id <= 0) {
    require_may_add($pdo, 'project', '/stakeholders/project_form.php' . (isset($_GET['name']) ? '?name=' . rawurlencode((string)$_GET['name']) : ''));
    if (add_check_needed()) { $addKind = 'project'; include __DIR__ . '/includes/add_check_page.php'; exit; }
}

$project = [
    'name'         => '',
    'acronym'      => '',
    'project_type' => '',
    'lead_org_id'  => '',
    'email'        => '',
    'phone'        => '',
    'address'      => '',
    'start_year'   => '',
    'end_year'     => '',
    'description'  => '',
    'url'          => '',
];

$editing = false;

if ($id <= 0 && isset($_GET['name'])) $project['name'] = trim((string)$_GET['name']);
if ($id > 0) {
    $row = get_project_by_id($pdo, $id);
    if ($row !== null) {
        $project = $row;
        $editing = true;
    } else {
        set_flash('error', 'Project not found.');
        redirect('projects.php');
    }
}

// Pre-fill lead org when adding from organisation detail
if (!$editing && isset($_GET['lead_org_id'])) {
    $project['lead_org_id'] = (int)$_GET['lead_org_id'];
}

// For new records, default URL to https://
if (!$editing && $project['url'] === '') {
    $project['url'] = 'https://';
}

$errors = [];

$orgs = get_all_organisations($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $project['name']         = trim($_POST['name'] ?? '');
    $project['acronym']      = trim($_POST['acronym'] ?? '');
    $project['project_type'] = trim($_POST['project_type'] ?? '');
    $project['lead_org_id']  = trim($_POST['lead_org_id'] ?? '');
    $project['email']        = trim($_POST['email'] ?? '');
    $project['phone']        = trim($_POST['phone'] ?? '');
    $project['address']      = trim($_POST['address'] ?? '');
    $project['start_year']   = trim($_POST['start_year'] ?? '');
    $project['end_year']     = trim($_POST['end_year'] ?? '');
    $project['description']  = trim($_POST['description'] ?? '');
    $project['url']          = trim($_POST['url'] ?? '');

    if ($project['name'] === '') {
        $errors[] = 'Name is required.';
    }

    if ($project['start_year'] !== '' && !ctype_digit($project['start_year'])) {
        $errors[] = 'Start year must be a number.';
    }
    if ($project['end_year'] !== '' && !ctype_digit($project['end_year'])) {
        $errors[] = 'End year must be a number.';
    }

    if (empty($errors)) {
        $leadOrgId = $project['lead_org_id'] !== '' ? (int)$project['lead_org_id'] : null;
        $startYear = $project['start_year']   !== '' ? (int)$project['start_year']   : null;
        $endYear   = $project['end_year']     !== '' ? (int)$project['end_year']     : null;

        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE projects
                SET name = ?, acronym = ?, project_type = ?, lead_org_id = ?, email = ?, phone = ?, address = ?, start_year = ?, end_year = ?, description = ?, url = ?
                WHERE project_id = ?
            ');
            $stmt->execute([
                $project['name'],
                $project['acronym']      !== '' ? $project['acronym']      : null,
                $project['project_type'] !== '' ? $project['project_type'] : null,
                $leadOrgId,
                $project['email']        !== '' ? $project['email']        : null,
                $project['phone']        !== '' ? $project['phone']        : null,
                $project['address']      !== '' ? $project['address']      : null,
                $startYear,
                $endYear,
                $project['description'] !== '' ? $project['description']  : null,
                $project['url']          !== '' ? $project['url']          : null,
                $id,
            ]);
            set_flash('success', 'Project updated.');
            redirect('project_detail.php?id=' . $id);
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO projects (name, acronym, project_type, lead_org_id, email, phone, address, start_year, end_year, description, url)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $project['name'],
                $project['acronym']      !== '' ? $project['acronym']      : null,
                $project['project_type'] !== '' ? $project['project_type'] : null,
                $leadOrgId,
                $project['email']        !== '' ? $project['email']        : null,
                $project['phone']        !== '' ? $project['phone']        : null,
                $project['address']      !== '' ? $project['address']      : null,
                $startYear,
                $endYear,
                $project['description']  !== '' ? $project['description']  : null,
                $project['url']          !== '' ? $project['url']          : null,
            ]);
            $newId = (int)$pdo->lastInsertId();
            record_creator($pdo, 'project', $newId);
            $proposalNotes = admin_proposals_from_form($pdo, 'project', $newId);
            set_flash($proposalNotes ? 'warning' : 'success', trim('Project added. ' . implode(' ', $proposalNotes)));
            redirect('project_detail.php?id=' . $newId);
        }
    }
}

$title = $editing ? 'Edit Project' : 'Add Project';

$breadcrumbs = [
    ['label' => 'Projects', 'url' => 'projects.php'],
];

if ($editing) {
    $breadcrumbs[] = ['label' => $project['name'], 'url' => 'project_detail.php?id=' . (int)$id];
    $breadcrumbs[] = ['label' => 'Edit'];
} else {
    $breadcrumbs[] = ['label' => 'Add Project'];
}

require 'includes/header.php';
?>
<div class="container">
  <div class="page-header">
    <h1><?= h($title) ?></h1>
    <a href="<?= $editing ? 'project_detail.php?id=' . (int)$id : 'projects.php' ?>" class="btn btn-ghost">Cancel</a>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?>
        <p><?= h($e) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" class="detail-form">
    <p class="field-hint"><span class="required">*</span> means required. Everything else is optional.</p>
    <div class="form-group">
      <label for="name">Name <span class="required">*</span></label>
      <input type="text" id="name" name="name"
             value="<?= h($project['name']) ?>"
             class="form-control" required>
    </div>

    <div class="form-group">
      <label for="acronym" title="The short name the project is known by, if it has one">Acronym</label>
      <input type="text" id="acronym" name="acronym"
             value="<?= h($project['acronym']) ?>"
             class="form-control">
    </div>

    <div class="form-group">
      <label for="project_type" title="What kind of project it is, for example research study or service">Project Type</label>
      <input type="text" id="project_type" name="project_type"
             value="<?= h($project['project_type']) ?>"
             class="form-control">
    </div>

    <div class="form-group">
      <label for="lead_org_id" title="The organisation that leads this project">Lead Organisation</label>
      <select id="lead_org_id" name="lead_org_id" class="form-control">
        <option value="">Select organisation…</option>
        <?php foreach ($orgs as $o): ?>
          <option value="<?= (int)$o['organisation_id'] ?>"
            <?= (string)$project['lead_org_id'] === (string)$o['organisation_id'] ? 'selected' : '' ?>>
            <?= h($o['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-row form-row-email-phone">
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email"
               value="<?= h($project['email'] ?? '') ?>"
               class="form-control input-email" placeholder="project@uni.edu">
      </div>
      <div class="form-group">
        <label for="phone">Phone</label>
        <input type="text" id="phone" name="phone"
               value="<?= h($project['phone'] ?? '') ?>"
               class="form-control input-phone" placeholder="+44 …">
      </div>
    </div>

    <div class="form-group">
      <label for="address">Address</label>
      <textarea id="address" name="address" rows="3"
                class="form-control"><?= h($project['address'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label for="start_year" title="Leave blank if not known">Start Year</label>
      <input type="text" id="start_year" name="start_year"
             value="<?= h($project['start_year']) ?>"
             class="form-control" placeholder="e.g. 2020">
    </div>

    <div class="form-group">
      <label for="end_year" title="Leave blank if not known or still running">End Year</label>
      <input type="text" id="end_year" name="end_year"
             value="<?= h($project['end_year']) ?>"
             class="form-control" placeholder="e.g. 2024">
    </div>

    <div class="form-group">
      <label for="url" title="The project's own web address">Website URL</label>
      <input type="url" id="url" name="url"
             value="<?= h($project['url']) ?>"
             class="form-control" placeholder="https://www.uni.edu/project">
    </div>

    <div class="form-group">
      <label for="description" title="What the project does, in a sentence or two">Description</label>
      <textarea id="description" name="description" rows="6"
                class="form-control"><?= h($project['description']) ?></textarea>
      <div class="field-hint">Shown on the public record of this project.</div>
    </div>

    <?php if (!$editing) echo render_admin_proposal_fields($pdo, 'project'); ?>

    <div class="form-actions">
      <button type="submit" id="save-button" class="btn btn-primary btn-save" name="save">
        <?= $editing ? 'Save' : 'Add project' ?>
      </button>
      <a href="<?= $editing ? 'project_detail.php?id=' . (int)$id : 'projects.php' ?>" class="btn btn-ghost">Cancel</a>
    </div>
  </form>
</div>

<?php require 'includes/footer.php'; ?>
