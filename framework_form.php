<?php // stakeholders/framework_form.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id        = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$framework = [
    'name'         => '',
    'abbreviation' => '',
    'owner_org_id' => '',
    'scope'        => '',
    'url'          => '',
    'description'  => '',
];
$editing = false;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM frameworks WHERE framework_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) { $framework = $row; $editing = true; }
}
if (!$editing && isset($_GET['owner_org_id'])) {
    $framework['owner_org_id'] = (int)$_GET['owner_org_id'];
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name         = trim($_POST['name']         ?? '');
    $abbreviation = trim($_POST['abbreviation'] ?? '');
    $owner_org_id = (int)($_POST['owner_org_id'] ?? 0);
    $scope        = trim($_POST['scope']        ?? '');
    $url          = trim($_POST['url']          ?? '');
    if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) $errors[] = 'That web address doesn\'t look right.';
    $description  = trim($_POST['description']  ?? '');

    if ($name === '') $errors[] = 'Framework name is required.';

    if (!$errors) {
        $vals = [
            $name,
            $abbreviation ?: null,
            $owner_org_id ?: null,
            $scope        ?: null,
            $url          ?: null,
            $description  ?: null,
        ];
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE frameworks
                SET name=?, abbreviation=?, owner_org_id=?, scope=?, url=?, description=?
                WHERE framework_id=?');
            $stmt->execute([...$vals, $id]);
            set_flash('success', 'Framework updated.');
            redirect("framework_detail.php?id=$id");
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO frameworks
                    (name, abbreviation, owner_org_id, scope, url, description)
                VALUES (?,?,?,?,?,?)');
            $stmt->execute($vals);
            $newid = $pdo->lastInsertId();
            set_flash('success', 'Framework added.');
            redirect("framework_detail.php?id=$newid");
        }
    }
    $framework = compact('name','abbreviation','owner_org_id','scope','url','description');
}

$orgs   = get_all_organisations($pdo);
$scopes = $pdo->query('
    SELECT DISTINCT scope FROM frameworks
    WHERE scope IS NOT NULL ORDER BY scope
')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle   = $editing ? 'Edit Framework' : 'Add Framework';
$breadcrumbs = [
    ['label' => 'Frameworks', 'url' => 'frameworks.php'],
    ['label' => $editing ? h($framework['name']) : 'Add Framework',
     'url'   => $editing ? "framework_detail.php?id=$id" : ''],
    ['label' => $editing ? 'Edit' : ''],
];
require 'includes/header.php';
?>

<div class="page-header">
  <h1><?= $editing ? 'Edit Framework' : 'Add Framework' ?></h1>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><?= implode('<br>', array_map('h', $errors)) ?></div>
<?php endif; ?>

<div class="form-card">
  <form method="post">

    <div class="form-group">
     <label>Name <span class="req">*</span></label>
      <input type="text" name="name"
             value="<?= h($framework['name']) ?>" required>
    </div>

    <div class="form-row">
      <div class="form-group">
       <label>Abbreviation</label>
        <input type="text" name="abbreviation"
               value="<?= h($framework['abbreviation'] ?? '') ?>"
               placeholder="e.g. SSEF">
      </div>
      <div class="form-group">
       <label>Scope</label>
        <input type="text" name="scope"
               value="<?= h($framework['scope'] ?? '') ?>"
               list="scope-list"
               placeholder="e.g. Scotland, United Kingdom, Global">
        <datalist id="scope-list">
          <?php foreach ($scopes as $s): ?>
            <option value="<?= h($s) ?>">
          <?php endforeach; ?>
        </datalist>
      </div>
    </div>

    <div class="form-group">
      <label>Web address</label>
      <input type="url" name="url" value="<?= h($framework['url'] ?? '') ?>" class="form-control" placeholder="https://www.inst.ac.uk/framework">
    </div>

    <div class="form-group">
     <label>Owner Organisation</label>
      <select name="owner_org_id">
        <option value="">— none —</option>
        <?php foreach ($orgs as $o): ?>
          <option value="<?= $o['organisation_id'] ?>"
            <?= ($framework['owner_org_id'] ?? '') == $o['organisation_id'] ? 'selected' : '' ?>>
            <?= h($o['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
     <label>Description</label>
      <textarea name="description" rows="6"><?= h($framework['description'] ?? '') ?></textarea>
      <div class="hint">Purpose, coverage, relevance to SIG</div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $editing ? 'Save Changes' : 'Add Framework' ?>
      </button>
      <?php if ($editing): ?>
        <a href="framework_detail.php?id=<?= $id ?>" class="btn btn-ghost">Cancel</a>
      <?php else: ?>
        <a href="frameworks.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>

  </form>
</div>

<?php require 'includes/footer.php'; ?>
