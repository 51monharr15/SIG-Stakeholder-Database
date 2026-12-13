<?php // stakeholders/framework_detail.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: frameworks.php'); exit; }

$stmt = $pdo->prepare('
    SELECT f.*, o.name AS ownername, o.organisation_id AS ownerid
    FROM frameworks f
    LEFT JOIN organisations o ON f.owner_org_id = o.organisation_id
    WHERE f.framework_id = ?');
$stmt->execute([$id]);
$f = $stmt->fetch();
if (!$f) { header('Location: frameworks.php'); exit; }

$domains = entity_domains($pdo, 'framework', $id);

$stmt = $pdo->prepare('
    SELECT DISTINCT pe.person_id, pe.full_name, pe.country,
                    d.domain_id, d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = "person"
    JOIN persons pe ON ed2.entity_id = pe.person_id
    JOIN domains d  ON ed1.domain_id = d.domain_id
    WHERE ed1.entity_type = "framework" AND ed1.entity_id = ?
    ORDER BY pe.full_name');
$stmt->execute([$id]);
$domainpeers = $stmt->fetchAll();

$stmt = $pdo->prepare('
    SELECT DISTINCT o.organisation_id, o.name AS orgname, o.org_type, o.country,
                    d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = "organisation"
    JOIN organisations o ON ed2.entity_id = o.organisation_id
    JOIN domains d       ON ed1.domain_id = d.domain_id
    WHERE ed1.entity_type = "framework" AND ed1.entity_id = ?
    ORDER BY o.name');
$stmt->execute([$id]);
$domainorgs = $stmt->fetchAll();

$pageTitle   = $f['name'];
$breadcrumbs = [
    ['label' => 'Frameworks', 'url' => 'frameworks.php'],
    ['label' => $f['name']]
];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1><?= h($f['name']) ?>
      <?php if ($f['abbreviation']): ?>
        <small style="font-size:.65em;color:var(--muted)">(<?= h($f['abbreviation']) ?>)</small>
      <?php endif; ?>
    </h1>
    <?php if ($f['scope']): ?>
      <div class="subtitle">Scope: <?= h($f['scope']) ?></div>
    <?php endif; ?>
  </div>
  <div class="action-bar">
    <a href="framework_form.php?id=<?= $id ?>" class="btn btn-ghost">Edit</a>
    <form method="post" action="framework_delete.php" style="display:inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Delete this framework and all its links?')">Delete</button>
    </form>
  </div>
</div>

<?php show_flash(); ?>

<div class="card">
  <div class="card-header">Profile</div>
  <div class="card-body">
    <?php if ($f['ownerid']): ?>
      <p><strong>Owner:</strong>
        <a href="organisation_detail.php?id=<?= $f['ownerid'] ?>"><?= h($f['ownername']) ?></a>
      </p>
    <?php endif; ?>
    <?php if ($f['scope']): ?>
      <p><strong>Scope:</strong> <?= h($f['scope']) ?></p>
    <?php endif; ?>
    <?php if (!empty($f['url'])): ?>
      <p><strong>Web address:</strong> <a href="<?= h($f['url']) ?>" target="_blank" rel="noopener"><?= h(preg_replace('#^https?://(www\.)?#', '', $f['url'])) ?></a></p>
    <?php endif; ?>
    <?php if ($f['description']): ?>
      <p><strong>Description:</strong><br><?= nl2br(h($f['description'])) ?></p>
    <?php endif; ?>
  </div>
</div>

<div class="rel-section">
  <h2>Domains <span class="rel-count"><?= count($domains) ?></span></h2>
  <?php if ($domains): ?>
    <div class="tag-list">
      <?php foreach ($domains as $d): ?>
        <a href="domain_detail.php?id=<?= $d['domain_id'] ?>" class="tag domain"><?= h($d['name']) ?></a>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:.6rem;">
      <a href="entity_domain_form.php?entitytype=framework&entityid=<?= $id ?>"
         class="btn btn-sm btn-ghost">+ Add domain tag</a>
    </div>
  <?php else: ?>
    <div class="empty">No domains tagged.
      <a href="entity_domain_form.php?entitytype=framework&entityid=<?= $id ?>">Add one</a>
    </div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>People in same domains
    <span class="rel-count"><?= count(array_unique(array_column($domainpeers,'person_id'))) ?></span>
  </h2>
  <?php if ($domainpeers): ?>
  <div class="chain-grid">
    <?php
    $byPerson = [];
    foreach ($domainpeers as $row) {
        $byPerson[$row['person_id']]['name']      = $row['full_name'];
        $byPerson[$row['person_id']]['country']   = $row['country'];
        $byPerson[$row['person_id']]['domains'][] = [
            'id'   => $row['domain_id'],
            'name' => $row['domainname']
        ];
    }
    foreach ($byPerson as $pid => $data):
    ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="person_detail.php?id=<?= $pid ?>"><?= h($data['name']) ?></a>
      </div>
      <div class="chain-meta">
        <?= country_flag($data['country'] ?? '') ?> <?= h($data['country'] ?? '') ?>
      </div>
      <div class="tag-list" style="margin-top:.35rem;">
        <?php foreach ($data['domains'] as $dom): ?>
          <a href="domain_detail.php?id=<?= $dom['id'] ?>"
             class="tag domain"><?= h($dom['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No people found in same domains.</div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>Organisations in same domains
    <span class="rel-count"><?= count(array_unique(array_column($domainorgs,'organisation_id'))) ?></span>
  </h2>
  <?php if ($domainorgs): ?>
  <div class="chain-grid">
    <?php
    $byOrg = [];
    foreach ($domainorgs as $row) {
        $byOrg[$row['organisation_id']]['name']      = $row['orgname'];
        $byOrg[$row['organisation_id']]['type']      = $row['org_type'];
        $byOrg[$row['organisation_id']]['country']   = $row['country'];
        $byOrg[$row['organisation_id']]['domains'][] = $row['domainname'];
    }
    foreach ($byOrg as $oid => $data):
    ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="organisation_detail.php?id=<?= $oid ?>"><?= h($data['name']) ?></a>
      </div>
      <div class="chain-meta">
        <?= country_flag($data['country'] ?? '') ?> <?= h($data['country'] ?? '') ?>
        &mdash; <?= h($data['type'] ?? '') ?>
      </div>
      <div class="tag-list" style="margin-top:.35rem;">
        <?php foreach (array_unique($data['domains']) as $dn): ?>
          <span class="tag domain"><?= h($dn) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else:  ?>
    <div class="empty">No organisations found in same domains.</div>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
