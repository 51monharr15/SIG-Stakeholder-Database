<?php // stakeholders/project_funding_form.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id        = isset($_GET['id'])        ? (int)$_GET['id']        : 0;
$projectid = isset($_GET['projectid']) ? (int)$_GET['projectid'] : 0;
$schemeid  = isset($_GET['schemeid'])  ? (int)$_GET['schemeid']  : (isset($_GET['scheme_id']) ? (int)$_GET['scheme_id'] : 0);

$record  = [
    'project_id'       => $projectid,
    'funding_scheme_id'=> $schemeid,
    'amount_currency'  => 'GBP',
    'amount_value'     => '',
    'start_year'       => '',
    'end_year'         => '',
    'notes'            => '',
];
$editing = false;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM project_funding WHERE project_funding_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $record    = $row;
        $editing   = true;
        $projectid = $row['project_id'];
        $schemeid  = $row['funding_scheme_id'];
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $project_id        = (int)trim($_POST['project_id']        ?? 0);
    $funding_scheme_id = (int)trim($_POST['funding_scheme_id'] ?? 0);
    $amount_currency   = trim($_POST['amount_currency']        ?? '');
    $amount_value      = trim($_POST['amount_value']           ?? '');
    $notes             = trim($_POST['notes']                  ?? '');
    $start_year        = trim($_POST['start_year']             ?? '');
    $end_year          = trim($_POST['end_year']               ?? '');
    foreach (['start_year' => 'Start year', 'end_year' => 'End year'] as $k => $lbl) {
        $v = $$k;
        if ($v !== '' && (!ctype_digit($v) || (int)$v < 1900 || (int)$v > 2100)) $errors[] = $lbl . ' should be a year such as 2024, or left blank.';
    }
    if ($start_year !== '' && $end_year !== '' && (int)$end_year < (int)$start_year) $errors[] = 'The end year is before the start year.';

    if (!$project_id)        $errors[] = 'Please select a project.';
    if (!$funding_scheme_id) $errors[] = 'Please select a funding scheme.';

    if (!$errors) {
        $vals = [
            $project_id,
            $funding_scheme_id,
            $amount_currency                    ?: null,
            $amount_value !== '' ? (float)$amount_value : null,
            $notes                              ?: null,
            $start_year !== '' ? (int)$start_year : null,
            $end_year   !== '' ? (int)$end_year   : null,
        ];
        if ($editing) {
            $stmt = $pdo->prepare('
                UPDATE project_funding
                SET project_id=?, funding_scheme_id=?,
                    amount_currency=?, amount_value=?, notes=?, start_year=?, end_year=?
                WHERE project_funding_id=?');
            $stmt->execute([...$vals, $id]);
            set_flash('success', 'Funding record updated.');
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO project_funding
                    (project_id, funding_scheme_id,
                     amount_currency, amount_value, notes, start_year, end_year)
                VALUES (?,?,?,?,?,?,?)');
            $stmt->execute($vals);
            set_flash('success', 'Funding record added.');
        }
        $from_scheme = isset($_POST['from_scheme']) ? (int)$_POST['from_scheme'] : 0;
        if ($from_scheme) {
            redirect('funding_scheme_detail.php?id=' . $from_scheme);
        }
        if ($project_id) {
            redirect('project_detail.php?id=' . $project_id);
        }
        redirect('funding_scheme_detail.php?id=' . $funding_scheme_id);
    }
    $record = compact(
        'project_id','funding_scheme_id',
        'amount_currency','amount_value','notes','start_year','end_year'
    );
}

$projects = get_all_projects($pdo);
$schemes  = $pdo->query('
    SELECT fs.funding_scheme_id, fs.name, o.name AS fundername
    FROM funding_schemes fs
    JOIN organisations o ON fs.funder_org_id = o.organisation_id
    ORDER BY o.name, fs.name
')->fetchAll();

$pid = $projectid ?: ($record['project_id'] ?? 0);
$availableSchemes = $schemes;
if ($pid) {
    $stmt = $pdo->prepare('SELECT funding_scheme_id FROM project_funding WHERE project_id=?');
    $stmt->execute([$pid]);
    $linkedIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if ($editing && !empty($record['funding_scheme_id'])) {
        $linkedIds = array_diff($linkedIds, [$record['funding_scheme_id']]);
    }
    $availableSchemes = array_values(array_filter($schemes, function ($s) use ($linkedIds) {
        return !in_array($s['funding_scheme_id'], $linkedIds);
    }));
}

$pageTitle   = $editing ? 'Edit Funding Record' : 'Add Funding Record';
$breadcrumbs = [
    ['label' => 'Funding Schemes', 'url' => 'funding_schemes.php'],
    ['label' => $pageTitle],
];
require 'includes/header.php';
?>

<div class="page-header">
  <h1><?= $editing ? 'Edit Funding Record' : 'Add Funding Record' ?></h1>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><?= implode('<br>', array_map('h', $errors)) ?></div>
<?php endif; ?>

<div class="form-card">
  <form method="post">
    <?php if ($schemeid): ?>
      <input type="hidden" name="from_scheme" value="<?= (int)$schemeid ?>">
    <?php endif; ?>

    <div class="form-group">
     <label>Project <span class="req">*</span></label>
      <select name="project_id" <?= $editing ? 'disabled' : '' ?>>
        <option value="">— select project —</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= $p['project_id'] ?>"
            <?= ($record['project_id'] ?? 0) == $p['project_id'] ? 'selected' : '' ?>>
            <?= h($p['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if ($editing): ?>
        <input type="hidden" name="project_id" value="<?= $record['project_id'] ?>">
      <?php endif; ?>
    </div>

    <div class="form-group">
     <label>Funding Scheme <span class="req">*</span></label>
      <?php if ($schemeid && !$editing): ?>
        <?php
        $schemeName = '';
        foreach ($schemes as $s) {
            if ((int)$s['funding_scheme_id'] === (int)$schemeid) {
                $schemeName = h($s['fundername']) . ' — ' . h($s['name']);
                break;
            }
        }
        ?>
        <input type="hidden" name="funding_scheme_id" value="<?= (int)$schemeid ?>">
        <input type="text" class="form-control" value="<?= $schemeName ?>" disabled>
      <?php else: ?>
        <select name="funding_scheme_id" <?= $editing ? 'disabled' : '' ?>>
          <option value="">— select scheme —</option>
          <?php foreach ($availableSchemes as $s): ?>
            <option value="<?= $s['funding_scheme_id'] ?>"
              <?= ($record['funding_scheme_id'] ?? 0) == $s['funding_scheme_id'] ? 'selected' : '' ?>>
              <?= h($s['fundername']) ?> — <?= h($s['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (empty($availableSchemes) && $pid): ?>
          <p class="hint">This project already has all funding schemes linked. Edit or remove an existing funding record to add another.</p>
        <?php endif; ?>
        <?php if ($editing): ?>
          <input type="hidden" name="funding_scheme_id" value="<?= $record['funding_scheme_id'] ?>">
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="form-row">
      <div class="form-group">
       <label>Currency</label>
        <select name="amount_currency">
          <?php foreach (['GBP','USD','EUR','CAD','AUD'] as $cur): ?>
            <option value="<?= $cur ?>"
              <?= ($record['amount_currency'] ?? 'GBP') === $cur ? 'selected' : '' ?>>
              <?= $cur ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
       <label>Amount</label>
        <input type="number" name="amount_value"
               value="<?= h($record['amount_value'] ?? '') ?>"
               min="0" step="0.01"
               placeholder="leave blank if unknown">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
       <label for="start_year" title="Optional. The first year the funding applies">Start year</label>
        <input type="number" id="start_year" name="start_year" value="<?= h($record['start_year'] ?? '') ?>" min="1900" max="2100" placeholder="leave blank if unknown" title="The year the funding began. Optional.">
      </div>
      <div class="form-group">
       <label for="end_year" title="Optional. The last year the funding applies">End year</label>
        <input type="number" id="end_year" name="end_year" value="<?= h($record['end_year'] ?? '') ?>" min="1900" max="2100" placeholder="leave blank if unknown or continuing" title="The year the funding ended. Optional.">
      </div>
    </div>

    <div class="form-group">
     <label>Notes</label>
      <textarea name="notes" rows="4"><?= h($record['notes'] ?? '') ?></textarea>
      <div class="hint">Grant reference, conditions, relevance to SIG</div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $editing ? 'Save Changes' : 'Add Funding Record' ?>
      </button>
      <?php if ($projectid): ?>
        <a href="project_detail.php?id=<?= $projectid ?>" class="btn btn-ghost">Cancel</a>
      <?php elseif ($schemeid): ?>
        <a href="funding_scheme_detail.php?id=<?= $schemeid ?>" class="btn btn-ghost">Cancel</a>
      <?php else: ?>
        <a href="funding_schemes.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>

  </form>
</div>

<?php require 'includes/footer.php'; ?>
