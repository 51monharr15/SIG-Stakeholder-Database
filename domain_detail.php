<?php // stakeholders/domain_detail.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: domains.php'); exit; }

$stmt = $pdo->prepare('SELECT * FROM domains WHERE domain_id = ?');
$stmt->execute([$id]);
$d = $stmt->fetch();
if (!$d) { header('Location: domains.php'); exit; }

// All entities tagged to this domain
$stmt = $pdo->prepare('
    SELECT entity_domain_id, entity_type, entity_id, notes
    FROM entity_domains
    WHERE domain_id = ?
    ORDER BY entity_type, entity_id');
$stmt->execute([$id]);
$tagged = $stmt->fetchAll();

// Split by type and fetch names
$people = $orgs = $projects = $frameworks = [];

foreach ($tagged as $t) {
    switch ($t['entity_type']) {
        case 'person':
            $s = $pdo->prepare('
                SELECT person_id, full_name, country
                FROM persons WHERE person_id = ?');
            $s->execute([$t['entity_id']]);
            $row = $s->fetch();
            if ($row) $people[] = array_merge($row, [
                'entity_domain_id' => $t['entity_domain_id'],
                'notes'            => $t['notes']
            ]);
            break;

        case 'organisation':
            $s = $pdo->prepare('
                SELECT organisation_id, name, org_type, country
                FROM organisations WHERE organisation_id = ?');
            $s->execute([$t['entity_id']]);
            $row = $s->fetch();
            if ($row) $orgs[] = array_merge($row, [
                'entity_domain_id' => $t['entity_domain_id'],
                'notes'            => $t['notes']
            ]);
            break;

        case 'project':
            $s = $pdo->prepare('
                SELECT project_id, name, project_type
                FROM projects WHERE project_id = ?');
            $s->execute([$t['entity_id']]);
            $row = $s->fetch();
            if ($row) $projects[] = array_merge($row, [
                'entity_domain_id' => $t['entity_domain_id'],
                'notes'            => $t['notes']
            ]);
            break;

        case 'framework':
            $s = $pdo->prepare('
                SELECT framework_id, name, abbreviation
                FROM frameworks WHERE framework_id = ?');
            $s->execute([$t['entity_id']]);
            $row = $s->fetch();
            if ($row) $frameworks[] = array_merge($row, [
                'entity_domain_id' => $t['entity_domain_id'],
                'notes'            => $t['notes']
            ]);
            break;
    }
}

$pageTitle   = $d['name'];
$breadcrumbs = [
    ['label' => 'Domains', 'url' => 'domains.php'],
    ['label' => $d['name']]
];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1><?= h($d['name']) ?></h1>
    <?php if ($d['description']): ?>
      <div class="subtitle"><?= h($d['description']) ?></div>
    <?php endif; ?>
  </div>
  <div class="action-bar">
    <a href="domain_form.php?id=<?= $id ?>" class="btn btn-ghost">Edit Domain</a>
    <form method="post" action="domain_delete.php" style="display:inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Delete this domain and all its tags?')">Delete</button>
    </form>
  </div>
</div>

<?php show_flash(); ?>

<div class="card">
  <div class="card-header">About this domain</div>
  <div class="card-body">
    <?php if ($d['description']): ?>
      <p><?= nl2br(h($d['description'])) ?></p>
    <?php else: ?>
      <p style="color:var(--muted);font-style:italic">No description recorded.</p>
    <?php endif; ?>
    <p style="margin-top:.5rem;">
      <strong>Total tagged entities:</strong> <?= count($tagged) ?>
      &mdash;
      <?= count($people) ?> people,
      <?= count($orgs) ?> organisations,
      <?= count($projects) ?> projects,
      <?= count($frameworks) ?> frameworks
    </p>
  </div>
</div>

<!-- People -->
<div class="rel-section">
  <h2>People <span class="rel-count"><?= count($people) ?></span></h2>
  <?php if ($people): ?>
  <div class="chain-grid">
    <?php foreach ($people as $p): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="person_detail.php?id=<?= $p['person_id'] ?>"><?= h($p['full_name']) ?></a>
      </div>
      <div class="chain-meta">
        <?= country_flag($p['country'] ?? '') ?> <?= h($p['country'] ?? '') ?>
      </div>
      <?php if ($p['notes']): ?>
        <div class="chain-role" style="color:var(--muted)"><?= h($p['notes']) ?></div>
      <?php endif; ?>
      <div style="margin-top:.4rem;">
        <a href="entity_domain_delete.php?id=<?= $p['entity_domain_id'] ?>&domainid=<?= $id ?>"
           class="btn btn-sm btn-danger"
           onclick="return confirm('Remove this tag?')">Remove tag</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No people tagged to this domain.</div>
  <?php endif; ?>
</div>

<!-- Organisations -->
<div class="rel-section">
  <h2>Organisations <span class="rel-count"><?= count($orgs) ?></span></h2>
  <?php if ($orgs): ?>
  <div class="chain-grid">
    <?php foreach ($orgs as $o): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="organisation_detail.php?id=<?= $o['organisation_id'] ?>"><?= h($o['name']) ?></a>
      </div>
      <div class="chain-meta">
        <?= h($o['org_type'] ?? '') ?>
        &mdash; <?= country_flag($o['country'] ?? '') ?> <?= h($o['country'] ?? '') ?>
      </div>
      <?php if ($o['notes']): ?>
        <div class="chain-role" style="color:var(--muted)"><?= h($o['notes']) ?></div>
      <?php endif; ?>
      <div style="margin-top:.4rem;">
        <a href="entity_domain_delete.php?id=<?= $o['entity_domain_id'] ?>&domainid=<?= $id ?>"
           class="btn btn-sm btn-danger"
           onclick="return confirm('Remove this tag?')">Remove tag</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No organisations tagged to this domain.</div>
  <?php endif; ?>
</div>

<!-- Projects -->
<div class="rel-section">
  <h2>Projects <span class="rel-count"><?= count($projects) ?></span></h2>
  <?php if ($projects): ?>
  <div class="chain-grid">
    <?php foreach ($projects as $p): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="project_detail.php?id=<?= $p['project_id'] ?>"><?= h($p['name']) ?></a>
      </div>
      <div class="chain-meta"><?= h($p['project_type'] ?? '') ?></div>
      <?php if ($p['notes']): ?>
        <div class="chain-role" style="color:var(--muted)"><?= h($p['notes']) ?></div>
      <?php endif; ?>
      <div style="margin-top:.4rem;">
        <a href="entity_domain_delete.php?id=<?= $p['entity_domain_id'] ?>&domainid=<?= $id ?>"
           class="btn btn-sm btn-danger"
           onclick="return confirm('Remove this tag?')">Remove tag</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No projects tagged to this domain.</div>
  <?php endif; ?>
</div>

<!-- Frameworks -->
<div class="rel-section">
  <h2>Frameworks <span class="rel-count"><?= count($frameworks) ?></span></h2>
  <?php if ($frameworks): ?>
  <div class="chain-grid">
    <?php foreach ($frameworks as $f): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="framework_detail.php?id=<?= $f['framework_id'] ?>"><?= h($f['name']) ?></a>
      </div>
      <?php if ($f['abbreviation']): ?>
        <div class="chain-meta"><?= h($f['abbreviation']) ?></div>
      <?php endif; ?>
      <?php if ($f['notes']): ?>
        <div class="chain-role" style="color:var(--muted)"><?= h($f['notes']) ?></div>
      <?php endif; ?>
      <div style="margin-top:.4rem;">
        <a href="entity_domain_delete.php?id=<?= $f['entity_domain_id'] ?>&domainid=<?= $id ?>"
           class="btn btn-sm btn-danger"
           onclick="return confirm('Remove this tag?')">Remove tag</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No frameworks tagged to this domain.</div>
  <?php endif; ?>
</div>

<div class="action-bar">
  <a href="entity_domain_form.php?domainid=<?= $id ?>"
     class="btn btn-ghost">+ Tag an entity to this domain</a>
</div>

<?php require 'includes/footer.php'; ?>
