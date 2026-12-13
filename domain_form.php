<?php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$domain = ['name'=>'','description'=>''];
$editing = false;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM domains WHERE domain_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) { $domain = $row; $editing = true; }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['name']        ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($name === '') $errors[] = 'Domain name is required.';

    if (!$errors) {
        if ($editing) {
            $stmt = $pdo->prepare('UPDATE domains SET name=?, description=? WHERE domain_id=?');
            $stmt->execute([$name, $description ?: null, $id]);
            set_flash('success', 'Domain updated.');
            redirect("domain_detail.php?id=$id");
        } else {
            $stmt = $pdo->prepare('INSERT INTO domains (name, description) VALUES (?,?)');
            $stmt->execute([$name, $description ?: null]);
            $newid = $pdo->lastInsertId();
            set_flash('success', 'Domain added.');
            redirect("domain_detail.php?id=$newid");
        }
    }
    $domain = compact('name','description');
}

$pageTitle   = $editing ? 'Edit Domain' : 'Add Domain';
$breadcrumbs = [
    ['label'=>'Domains','url'=>'domains.php'],
    ['label'=> $editing ? h($domain['name']) : 'Add Domain', 'url'=> $editing ? "domain_detail.php?id=$id" : ''],
    ['label'=> $editing ? 'Edit' : ''],
];
require 'includes/header.php';
?>

<div class="page-header">
  <h1><?= $editing ? 'Edit Domain' : 'Add Domain' ?></h1>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><?= implode('<br>', array_map('h', $errors)) ?></div>
<?php endif; ?>

<div class="form-card">
  <form method="post">

    <div class="form-group">
     <label>Domain Name <span class="req">*</span></label>
      <input type="text" name="name" value="<?= h($domain['name']) ?>" required>
    </div>

    <div class="form-group">
     <label>Description</label>
      <textarea name="description"><?= h($domain['description'] ?? '') ?></textarea>
      <div class="hint">What this domain covers in the stroke ecosystem</div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= $editing ? 'Save Changes' : 'Add Domain' ?></button>
      <?php if ($editing): ?>
        <a href="domain_detail.php?id=<?= $id ?>" class="btn btn-ghost">Cancel</a>
      <?php else: ?>
        <a href="domains.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>

  </form>
</div>

<?php require 'includes/footer.php'; ?>
