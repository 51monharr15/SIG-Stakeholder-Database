<?php // stakeholders/funding_scheme_detail.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: funding_schemes.php'); exit; }

$stmt = $pdo->prepare('
    SELECT fs.*, o.name AS fundername, o.organisation_id AS funderid
    FROM funding_schemes fs
    JOIN organisations o ON fs.funder_org_id = o.organisation_id
    WHERE fs.funding_scheme_id = ?');
$stmt->execute([$id]);
$fs = $stmt->fetch();
if (!$fs) { header('Location: funding_schemes.php'); exit; }

$stmt = $pdo->prepare('
    SELECT pf.project_funding_id,
           p.project_id, p.name AS projname, p.project_type,
           p.start_year, p.end_year, p.acronym,
           pf.amount_currency, pf.amount_value, pf.notes, pf.start_year AS f_start, pf.end_year AS f_end
    FROM project_funding pf
    JOIN projects p ON pf.project_id = p.project_id
    WHERE pf.funding_scheme_id = ?
    ORDER BY p.name');
$stmt->execute([$id]);
$projects = $stmt->fetchAll();

$pageTitle   = $fs['name'];
$breadcrumbs = [
    ['label' => 'Funding Schemes', 'url' => 'funding_schemes.php'],
    ['label' => $fs['name']]
];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1><?= h($fs['name']) ?></h1>
    <div class="subtitle">
      Funder: <a href="organisation_detail.php?id=<?= $fs['funderid'] ?>"><?= h($fs['fundername']) ?></a>
    </div>
  </div>
  <div class="action-bar">
    <?php if ($fs['url']): ?>
      <a href="<?= h($fs['url']) ?>" target="_blank" class="btn btn-secondary">Scheme website</a>
    <?php endif; ?>
    <a href="funding_scheme_form.php?id=<?= $id ?>" class="btn btn-ghost">Edit</a>
    <form method="post" action="funding_scheme_delete.php" style="display:inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Delete this funding scheme?')">Delete</button>
    </form>
  </div>
</div>

<?php show_flash(); ?>

<div class="card">
  <div class="card-header">Profile</div>
  <div class="card-body">
    <p><strong>Funder:</strong>
      <a href="organisation_detail.php?id=<?= $fs['funderid'] ?>"><?= h($fs['fundername']) ?></a>
    </p>
    <?php if ($fs['url']): ?>
      <p><strong>URL:</strong>
        <a href="<?= h($fs['url']) ?>" target="_blank"><?= h($fs['url']) ?></a>
      </p>
    <?php endif; ?>
    <?php if ($fs['description']): ?>
      <p><strong>Description:</strong><br><?= nl2br(h($fs['description'])) ?></p>
    <?php endif; ?>
  </div>
</div>

<div class="rel-section">
  <h2>Projects Funded <span class="rel-count"><?= count($projects) ?></span></h2>
  <?php if ($projects): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Project name</th><th>Type</th><th>Years</th>
          <th>Amount</th><th>Notes</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($projects as $p): ?>
        <tr>
          <td>
            <a href="project_detail.php?id=<?= $p['project_id'] ?>"><?= h($p['projname']) ?></a>
            <?php if ($p['acronym']): ?>
              <br><small style="color:var(--muted)"><?= h($p['acronym']) ?></small>
            <?php endif; ?>
          </td>
          <td><?= h($p['project_type'] ?? '') ?></td>
          <td>
            <?= h($p['start_year'] ?? '') ?>
            <?= $p['end_year'] ? '–'.h($p['end_year']) : '' ?>
          </td>
          <td>
            <?php if ($p['amount_value']): ?>
              <?= h($p['amount_currency'] ?? '') ?> <?= number_format($p['amount_value'], 0) ?>
            <?php else: ?>
              <span style="color:var(--muted)">not recorded</span>
            <?php endif; ?>
            <?php $fy = funding_years($p['f_start'] ?? null, $p['f_end'] ?? null); if ($fy !== ''): ?><br><small style="color:var(--muted)">Funded <?= h($fy) ?></small><?php endif; ?>
          </td>
          <td style="font-size:.82rem;color:var(--muted)"><?= h($p['notes'] ?? '') ?></td>
          <td class="actions">
            <a href="project_funding_form.php?id=<?= $p['project_funding_id'] ?>&schemeid=<?= $id ?>"
               class="btn btn-sm btn-ghost">Edit</a>
            <form method="post" action="project_funding_delete.php" style="display:inline">
              <input type="hidden" name="id"       value="<?= $p['project_funding_id'] ?>">
              <input type="hidden" name="schemeid" value="<?= $id ?>">
              <button type="submit" class="btn btn-sm btn-danger"
                onclick="return confirm('Remove this funding record?')">Del</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty">No projects recorded as funded by this scheme.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <a href="project_funding_form.php?schemeid=<?= $id ?>" class="btn btn-sm btn-ghost">Add funded project</a>
  </div>
</div>

<?php require 'includes/footer.php'; ?>
