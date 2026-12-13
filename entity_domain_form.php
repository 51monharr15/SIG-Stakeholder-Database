<?php // stakeholders/entity_domain_form.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

// Can be called three ways:
// 1. From entity page: ?entitytype=person&entityid=5
// 2. From domain page: ?domainid=3
// 3. Editing existing: ?id=12

$id         = isset($_GET['id'])       ? (int)$_GET['id']       : 0;
$entitytype = trim($_GET['entitytype'] ?? '');
$entityid   = isset($_GET['entityid']) ? (int)$_GET['entityid'] : 0;
$domainid   = isset($_GET['domainid']) ? (int)$_GET['domainid'] : 0;

$record  = [
    'entity_type' => $entitytype,
    'entity_id'   => $entityid,
    'domain_id'   => $domainid,
    'notes'       => '',
];
$editing     = false;
$validTypes  = ['person','organisation','project','framework'];

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM entity_domains WHERE entity_domain_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $record     = $row;
        $editing    = true;
        $entitytype = $row['entity_type'];
        $entityid   = $row['entity_id'];
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entity_type = trim($_POST['entity_type'] ?? '');
    $entity_id   = (int)($_POST['entity_id']  ?? 0);
    $domain_id   = (int)($_POST['domain_id']  ?? 0);
    $notes       = trim($_POST['notes']       ?? '');

    if (!in_array($entity_type, $validTypes)) $errors[] = 'Please select a valid entity type.';
    if (!$entity_id) $errors[] = 'Please select an entity.';
    if (!$domain_id) $errors[] = 'Please select a domain.';

    if (!$errors) {
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE entity_domains
                SET entity_type=?, entity_id=?, domain_id=?, notes=?
                WHERE entity_domain_id=?');
            $stmt->execute([$entity_type, $entity_id, $domain_id, $notes ?: null, $id]);
            set_flash('success', 'Domain tag updated.');
        } else {
            // Prevent duplicate
            $chk = $pdo->prepare('
                SELECT entity_domain_id FROM entity_domains
                WHERE entity_type=? AND entity_id=? AND domain_id=?');
            $chk->execute([$entity_type, $entity_id, $domain_id]);
            if ($chk->fetch()) {
                $errors[] = 'This entity is already tagged to that domain.';
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO entity_domains (entity_type, entity_id, domain_id, notes)
                    VALUES (?,?,?,?)');
                $stmt->execute([$entity_type, $entity_id, $domain_id, $notes ?: null]);
                set_flash('success', 'Domain tag added.');
            }
        }
        if (!$errors) {
            switch ($entity_type) {
                case 'person':       redirect("person_detail.php?id=$entity_id");       break;
                case 'organisation': redirect("organisation_detail.php?id=$entity_id"); break;
                case 'project':      redirect("project_detail.php?id=$entity_id");      break;
                case 'framework':    redirect("framework_detail.php?id=$entity_id");    break;
                default:             redirect("domains.php");
            }
        }
    }
    $record = [
        'entity_type' => $entity_type,
        'entity_id'   => $entity_id,
        'domain_id'   => $domain_id,
        'notes'       => $notes,
    ];
}

// Fetch lists for selects
$domains  = get_all_domains($pdo);
$et = $entitytype ?: ($record['entity_type'] ?? '');
$eid = $entityid ?: ($record['entity_id'] ?? 0);
$availableDomains = $domains;
if ($et && $eid) {
    $stmt = $pdo->prepare('SELECT domain_id FROM entity_domains WHERE entity_type=? AND entity_id=?');
    $stmt->execute([$et, $eid]);
    $linkedIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if ($editing && !empty($record['domain_id'])) {
        $linkedIds = array_diff($linkedIds, [$record['domain_id']]);
    }
    $availableDomains = array_values(array_filter($domains, function ($d) use ($linkedIds) {
        return !in_array($d['domain_id'], $linkedIds);
    }));
}
$persons  = get_all_persons($pdo);
$orgs     = get_all_organisations($pdo);
$projects = get_all_projects($pdo);
$fworks   = $pdo->query('
    SELECT framework_id AS id, name FROM frameworks ORDER BY name
')->fetchAll();

$pageTitle   = $editing ? 'Edit Domain Tag' : 'Tag Entity to Domain';
$breadcrumbs = [
    ['label' => 'Domains', 'url' => 'domains.php'],
    ['label' => $pageTitle],
];
require 'includes/header.php';
?>

<div class="page-header">
  <h1><?= $editing ? 'Edit Domain Tag' : 'Tag Entity to Domain' ?></h1>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><?= implode('<br>', array_map('h', $errors)) ?></div>
<?php endif; ?>

<div class="form-card">
  <form method="post" id="edform">

    <div class="form-group">
     <label>Entity Type <span class="req">*</span></label>

<select name="entity_type" id="entity_type"
        onchange="updateEntityList()"
        <?= ($editing || $entitytype) ? 'disabled' : '' ?>>


        <option value="">— select type —</option>
        <?php foreach ($validTypes as $vt): ?>
          <option value="<?= $vt ?>"
            <?= ($record['entity_type'] ?? '') === $vt ? 'selected' : '' ?>>
            <?= ucfirst($vt) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if ($editing || $entitytype): ?>
        <input type="hidden" name="entity_type" value="<?= h($record['entity_type'] ?: $entitytype) ?>">
      <?php endif; ?>
    </div>

    <div class="form-group">
     <label>Entity <span class="req">*</span></label>

      <?php
      // If we already know the entity (coming from detail page), show as read-only label + hidden input
      if ($entitytype && $entityid):
          $entityLabel = '';
          if ($entitytype === 'person') {
              foreach ($persons as $p) {
                  if ((int)$p['person_id'] === $entityid) { $entityLabel = $p['full_name']; break; }
              }
          } elseif ($entitytype === 'organisation') {
              foreach ($orgs as $o) {
                  if ((int)$o['organisation_id'] === $entityid) { $entityLabel = $o['name']; break; }
              }
          } elseif ($entitytype === 'project') {
              foreach ($projects as $p) {
                  if ((int)$p['project_id'] === $entityid) { $entityLabel = $p['name']; break; }
              }
          } elseif ($entitytype === 'framework') {
              foreach ($fworks as $f) {
                  if ((int)$f['id'] === $entityid) { $entityLabel = $f['name']; break; }
              }
          }
      ?>
        <div><strong><?= ucfirst($entitytype) ?>:</strong> <?= h($entityLabel) ?></div>
        <input type="hidden" name="entity_id" value="<?= (int)$entityid ?>">
      <?php else: ?>

      <select name="entity_id" id="sel-person"
              style="<?= ($record['entity_type'] ?? '') === 'person' ? '' : 'display:none' ?>">
        <option value="">— select person —</option>
        <?php foreach ($persons as $p): ?>
          <option value="<?= $p['person_id'] ?>"
            <?= (($record['entity_type'] ?? '') === 'person'
                && ($record['entity_id'] ?? 0) == $p['person_id']) ? 'selected' : '' ?>>
            <?= h($p['full_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="entity_id" id="sel-organisation"
              style="<?= ($record['entity_type'] ?? '') === 'organisation' ? '' : 'display:none' ?>">
        <option value="">— select organisation —</option>
        <?php foreach ($orgs as $o): ?>
          <option value="<?= $o['organisation_id'] ?>"
            <?= (($record['entity_type'] ?? '') === 'organisation'
                && ($record['entity_id'] ?? 0) == $o['organisation_id']) ? 'selected' : '' ?>>
            <?= h($o['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="entity_id" id="sel-project"
              style="<?= ($record['entity_type'] ?? '') === 'project' ? '' : 'display:none' ?>">
        <option value="">— select project —</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= $p['project_id'] ?>"
            <?= (($record['entity_type'] ?? '') === 'project'
                && ($record['entity_id'] ?? 0) == $p['project_id']) ? 'selected' : '' ?>>
            <?= h($p['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="entity_id" id="sel-framework"
              style="<?= ($record['entity_type'] ?? '') === 'framework' ? '' : 'display:none' ?>">
        <option value="">— select framework —</option>
        <?php foreach ($fworks as $f): ?>
          <option value="<?= $f['id'] ?>"
            <?= (($record['entity_type'] ?? '') === 'framework'
                && ($record['entity_id'] ?? 0) == $f['id']) ? 'selected' : '' ?>>
            <?= h($f['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <div class="hint">Choose entity type first, then select the specific entity</div>
      <?php endif; ?>
    </div>




    <div class="form-group">
     <label>Domain <span class="req">*</span></label>
      <?php if (empty($availableDomains) && $et && $eid): ?>
        <p class="hint">This entity is already tagged to all domains. <a href="domains.php">View domains</a> to amend an existing tag.</p>
        <input type="hidden" name="domain_id" value="">
      <?php else: ?>
        <select name="domain_id">
          <option value="">— select domain —</option>
          <?php foreach ($availableDomains as $d): ?>
            <option value="<?= $d['domain_id'] ?>"
              <?= ($record['domain_id'] ?? 0) == $d['domain_id'] ? 'selected' : '' ?>>
              <?= h($d['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>

    <div class="form-group">
     <label>Notes</label>
      <textarea name="notes" rows="4"><?= h($record['notes'] ?? '') ?></textarea>
      <div class="hint">Specific context for why this entity is tagged to this domain</div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $editing ? 'Save Changes' : 'Add Tag' ?>
      </button>
      <?php if ($entityid && $entitytype): ?>
        <?php switch($entitytype):
            case 'person': ?>
              <a href="person_detail.php?id=<?= $entityid ?>" class="btn btn-ghost">Cancel</a>
              <?php break; case 'organisation': ?>
              <a href="organisation_detail.php?id=<?= $entityid ?>" class="btn btn-ghost">Cancel</a>
              <?php break; case 'project': ?>
              <a href="project_detail.php?id=<?= $entityid ?>" class="btn btn-ghost">Cancel</a>
              <?php break; case 'framework': ?>
              <a href="framework_detail.php?id=<?= $entityid ?>" class="btn btn-ghost">Cancel</a>
              <?php break; default: ?>
              <a href="domains.php" class="btn btn-ghost">Cancel</a>
        <?php endswitch; ?>
      <?php else: ?>
        <a href="domains.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>

  </form>
</div>

<script>
function updateEntityList() {
    const type  = document.getElementById('entity_type').value;
    const types = ['person','organisation','project','framework'];
    types.forEach(t => {
        const el = document.getElementById('sel-' + t);
        if (el) {
            el.style.display = (t === type) ? '' : 'none';
            el.disabled      = (t !== type);
        }
    });
}
// Init on load
updateEntityList();
</script>

<?php require 'includes/footer.php'; ?>
