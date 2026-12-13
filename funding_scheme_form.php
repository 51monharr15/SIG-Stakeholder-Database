<?php // stakeholders/funding_scheme_form.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id      = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$scheme  = [
    'name'             => '',
    'funder_org_id'    => '',
    'description'      => '',
    'url'              => '',
];
$editing = false;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM funding_schemes WHERE funding_scheme_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) { $scheme = $row; $editing = true; }
}
if (!$editing && isset($_GET['funder_org_id'])) {
    $scheme['funder_org_id'] = (int)$_GET['funder_org_id'];
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name          = trim($_POST['name']          ?? '');
    $funder_org_id = (int)($_POST['funder_org_id'] ?? 0);
    $description   = trim($_POST['description']   ?? '');
    $url           = trim($_POST['url']           ?? '');

    if ($name === '')    $errors[] = 'Scheme name is required.';
    if (!$funder_org_id) $errors[] = 'Please select a funder organisation.';

    if (!$errors) {
        $vals = [
            $name,
            $funder_org_id,
            $description ?: null,
            $url         ?: null,
        ];
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE funding_schemes
                SET name=?, funder_org_id=?, description=?, url=?
                WHERE funding_scheme_id=?');
            $stmt->execute([...$vals, $id]);
            set_flash('success', 'Funding scheme updated.');
            redirect("funding_scheme_detail.php?id=$id");
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO funding_schemes
                    (name, funder_org_id, description, url)
                VALUES (?,?,?,?)');
            $stmt->execute($vals);
            $newid = $pdo->lastInsertId();
            set_flash('success', 'Funding scheme added.');
            redirect("funding_scheme_detail.php?id=$newid");
        }
    }
    $scheme = compact('name','funder_org_id','description','url');
}

$orgs = get_all_organisations($pdo);

$pageTitle   = $editing ? 'Edit Funding Scheme' : 'Add Funding Scheme';
$breadcrumbs = [
    ['label' => 'Funding Schemes', 'url' => 'funding_schemes.php'],
    ['label' => $editing ? h($scheme['name']) : 'Add Scheme',
     'url'   => $editing ? "funding_scheme_detail.php?id=$id" : ''],
    ['label' => $editing ? 'Edit' : ''],
];
require 'includes/header.php';
?>

<div class="page-header">
  <h1><?= $editing ? 'Edit Funding Scheme' : 'Add Funding Scheme' ?></h1>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><?= implode('<br>', array_map('h', $errors)) ?></div>
<?php endif; ?>

<div class="form-card">
  <form method="post">

    <div class="form-group">
     <label>Scheme Name <span class="req">*</span></label>
      <input type="text" name="name"
             value="<?= h($scheme['name']) ?>" required>
    </div>

    <div class="form-group">
     <label>Funder Organisation <span class="req">*</span></label>
      <select name="funder_org_id" required>
        <option value="">— select funder —</option>
        <?php foreach ($orgs as $o): ?>
          <option value="<?= $o['organisation_id'] ?>"
            <?= ($scheme['funder_org_id'] ?? '') == $o['organisation_id'] ? 'selected' : '' ?>>
            <?= h($o['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
     <label>URL</label>
      <input type="url" name="url"
             value="<?= h($scheme['url'] ?? '') ?>"
             placeholder="https://…">
    </div>

    <div class="form-group">
     <label>Description</label>
      <textarea name="description" rows="6"><?= h($scheme['description'] ?? '') ?></textarea>
      <div class="hint">What this scheme funds, eligibility, relevance to SIG projects</div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $editing ? 'Save Changes' : 'Add Scheme' ?>
      </button>
      <?php if ($editing): ?>
        <a href="funding_scheme_detail.php?id=<?= $id ?>" class="btn btn-ghost">Cancel</a>
      <?php else: ?>
        <a href="funding_schemes.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>

  </form>
</div>

<?php require 'includes/footer.php'; ?>
