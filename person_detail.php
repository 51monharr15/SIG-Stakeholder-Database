<?php // stakeholders/person_detail.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$p  = get_person_or_redirect($pdo, $id);

// Org roles
$stmt = $pdo->prepare('
    SELECT r.person_org_role_id,
           o.organisation_id, o.name AS orgname, o.org_type, o.country AS orgcountry, o.town AS orgtown, r.email AS roleemail,
           r.role_title, r.start_year, r.end_year, r.notes
    FROM person_organisation_roles r
    JOIN organisations o ON r.organisation_id = o.organisation_id
    WHERE r.person_id = ?
    ORDER BY r.start_year DESC, o.name');
$stmt->execute([$id]);
$orgroles = $stmt->fetchAll();

// Project roles
$stmt = $pdo->prepare('
    SELECT r.person_project_role_id,
           pr.project_id, pr.name AS projname, pr.project_type, pr.acronym,
           r.role_title, r.notes, r.email AS roleemail
    FROM person_project_roles r
    JOIN projects pr ON r.project_id = pr.project_id
    WHERE r.person_id = ?
    ORDER BY pr.name');
$stmt->execute([$id]);
$projroles = $stmt->fetchAll();

// Domains
$domains = entity_domains($pdo, 'person', $id);

// Categories, and the public ORCID record read live (not stored)
$categories = person_categories_for($pdo, $id);
$orcidData  = !empty($p['orcid']) ? orcid_public_summary($p['orcid']) : null;

// Where they show on the map: their own town, else their first organisation that has one
$mapTown = null;
if (empty($p['town'])) {
    foreach ($orgroles as $r) {
        if (!empty($r['orgtown'])) { $mapTown = $r['orgtown'] . ' (via ' . $r['orgname'] . ')'; break; }
    }
}

// Colleagues via shared orgs
$stmt = $pdo->prepare('
    SELECT DISTINCT pe.person_id, pe.full_name, pe.country,
                    o.organisation_id, o.name AS orgname,
                    r2.role_title
    FROM person_organisation_roles r1
    JOIN person_organisation_roles r2
         ON r1.organisation_id = r2.organisation_id AND r2.person_id != ?
    JOIN persons pe      ON r2.person_id       = pe.person_id
    JOIN organisations o ON r1.organisation_id = o.organisation_id
    WHERE r1.person_id = ?
    ORDER BY pe.full_name');
$stmt->execute([$id, $id]);
$colleagues = $stmt->fetchAll();

// Co-contributors via shared projects
$stmt = $pdo->prepare('
    SELECT DISTINCT pe.person_id, pe.full_name, pe.country,
                    pr.project_id, pr.name AS projname,
                    r2.role_title
    FROM person_project_roles r1
    JOIN person_project_roles r2
         ON r1.project_id = r2.project_id AND r2.person_id != ?
    JOIN persons pe  ON r2.person_id  = pe.person_id
    JOIN projects pr ON r1.project_id = pr.project_id
    WHERE r1.person_id = ?
    ORDER BY pe.full_name');
$stmt->execute([$id, $id]);
$coprojectors = $stmt->fetchAll();

// People sharing same domains
$stmt = $pdo->prepare('
    SELECT DISTINCT pe.person_id, pe.full_name, pe.country,
                    d.domain_id, d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = ?
        AND ed2.entity_id  != ?
    JOIN persons pe ON ed2.entity_id = pe.person_id
    JOIN domains d  ON ed1.domain_id = d.domain_id
    WHERE ed1.entity_type = ? AND ed1.entity_id = ?
    ORDER BY pe.full_name');
$stmt->execute(['person', $id, 'person', $id]);
$domainpeers = $stmt->fetchAll();

// Orgs sharing same domains
$stmt = $pdo->prepare('
    SELECT DISTINCT o.organisation_id, o.name AS orgname, o.org_type, o.country,
                    d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = "organisation"
    JOIN organisations o ON ed2.entity_id = o.organisation_id
    JOIN domains d       ON ed1.domain_id = d.domain_id
    WHERE ed1.entity_type = "person" AND ed1.entity_id = ?
    ORDER BY o.name');
$stmt->execute([$id]);
$domainorgs = $stmt->fetchAll();

$pageTitle   = $p['full_name'];
$breadcrumbs = [
    ['label' => 'People', 'url' => 'persons.php'],
    ['label' => $p['full_name']]
];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1><?= h(person_title_name($p)) ?></h1>
    <?php if ($p['preferred_name']): ?>
      <div class="subtitle">Known as: <?= h($p['preferred_name']) ?></div>
    <?php endif; ?>
  </div>
  <div class="action-bar">
    <a href="person_form.php?id=<?= $id ?>" class="btn btn-ghost">Edit</a>
    <form method="post" action="person_delete.php" style="display:inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Delete this person and all their links?')">Delete</button>
    </form>
  </div>
</div>

<?php show_flash(); ?>

<div class="card">
  <div class="card-header">Profile</div>
  <div class="card-body">
    <div class="profile-head">
      <?= person_avatar($p, 72) ?>
      <div>
        <?php if ($categories): ?>
          <div><?php foreach ($categories as $c) echo category_chip($c); ?></div>
        <?php endif; ?>
        <?php if (!empty($p['orcid'])): ?>
          <p><a class="orcid-badge" href="https://orcid.org/<?= h($p['orcid']) ?>" target="_blank" rel="noopener">https://orcid.org/<?= h($p['orcid']) ?></a></p>
        <?php endif; ?>
        <p><strong>Town:</strong>
          <?php if (!empty($p['town'])): ?>
            <?= h($p['town']) ?><?php if ($p['latitude'] === null): ?> <span class="text-warning">(not found on the map)</span><?php endif; ?>
          <?php elseif ($mapTown): ?>
            <span class="cell-empty">not set; shown on the map at <?= h($mapTown) ?></span>
          <?php else: ?>
            <span class="cell-empty">not set; not on the map</span>
          <?php endif; ?>
          · <a href="map.php?person=<?= $id ?>">View on map</a>
        </p>
        <?= render_person_signin_line($pdo, $id, $p['email'] ?? null) ?>
        <?= render_person_message_line($pdo, $p) ?>
      </div>
    </div>
    <?php if ($p['country']): ?>
      <p><strong>Country:</strong> <?= country_flag($p['country']) ?> <?= h($p['country']) ?></p>
    <?php endif; ?>
    <?php $seeContact = can_see_person_contact($pdo, $id); ?>
    <?php if (!$seeContact && (!empty($p['email']) || !empty($p['phone']) || !empty($p['address']))): ?>
      <p class="inline-field"><strong>Contact details</strong><?= help_link('contact-details') ?>: recorded, shown to this person and the admins of their organisations and projects</p>
    <?php endif; ?>
    <?php if ($seeContact && (!empty($p['email']) || !empty($p['phone']))): ?>
    <div class="profile-contact-row">
      <p class="profile-email"><strong>Email:</strong> <?php if (!empty($p['email'])): ?><a href="mailto:<?= h($p['email']) ?>"><?= h($p['email']) ?></a><?php else: ?><span class="cell-empty">—</span><?php endif; ?></p>
      <p class="profile-phone"><strong>Phone:</strong> <?= !empty($p['phone']) ? h($p['phone']) : '<span class="cell-empty">—</span>' ?></p>
    </div>
    <?php endif; ?>
    <?php if ($seeContact && !empty($p['address'])): ?>
      <p><strong>Address:</strong><br><?= nl2br(h($p['address'])) ?></p>
    <?php endif; ?>
    <?php if ($p['notes']): ?>
      <p><strong>Notes:</strong><br><?= nl2br(h($p['notes'])) ?></p>
    <?php endif; ?>
    <?php $srcSt = $pdo->prepare("SELECT s.citation, es.notes FROM entity_sources es JOIN sources s ON s.source_id = es.source_id WHERE es.entity_type = 'person' AND es.entity_id = ? ORDER BY es.entity_source_id"); $srcSt->execute([$id]);
          $srcRows = $srcSt->fetchAll(PDO::FETCH_ASSOC); ?>
    <?php if ($srcRows): ?>
      <p><strong>How this entry started:</strong> <?= h(implode('; ', array_map(fn($r) => $r['citation'] . ($r['notes'] ? ' (' . $r['notes'] . ')' : ''), $srcRows))) ?></p>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($p['orcid'])): ?>
<div class="card">
  <div class="card-header">From ORCID</div>
  <div class="card-body">
    <?php if ($orcidData === null): ?>
      <p class="cell-empty">ORCID didn't respond just now. <a href="https://orcid.org/<?= h($p['orcid']) ?>" target="_blank" rel="noopener">Open their record on orcid.org</a>.</p>
    <?php else: ?>
      <?php if ($orcidData['name'] !== ''): ?><p><strong>Name on ORCID:</strong> <?= h($orcidData['name']) ?></p><?php endif; ?>
      <?php if ($orcidData['bio'] !== ''): ?><p><?= nl2br(h($orcidData['bio'])) ?></p><?php endif; ?>

      <?php foreach (['employments' => 'Employment', 'educations' => 'Education'] as $key => $label): ?>
        <?php if (!empty($orcidData[$key])): ?>
          <p><strong><?= $label ?></strong></p>
          <ul class="orcid-list">
            <?php foreach ($orcidData[$key] as $a): ?>
              <li><?= h($a['org']) ?><?= $a['city'] !== '' ? ', ' . h($a['city']) : '' ?><?php
                $bits = array_filter([$a['role'], $a['dept']]);
                echo $bits ? ' · ' . h(implode(', ', $bits)) : '';
                if ($a['start'] !== '' || $a['end'] !== '') echo ' <span class="cell-meta">(' . h($a['start']) . '–' . h($a['end'] !== '' ? $a['end'] : 'now') . ')</span>';
              ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php endforeach; ?>

      <?php if (!empty($orcidData['works'])): ?>
        <p><strong>Works</strong> <span class="cell-meta">(<?= count($orcidData['works']) ?>, newest first)</span></p>
        <ul class="orcid-list">
          <?php foreach (array_slice($orcidData['works'], 0, 10) as $w): ?>
            <li><?php if ($w['url'] !== ''): ?><a href="<?= h($w['url']) ?>" target="_blank" rel="noopener"><?= h($w['title']) ?></a><?php else: ?><?= h($w['title']) ?><?php endif; ?>
              <span class="cell-meta"><?= h(implode(' · ', array_filter([$w['journal'], $w['year']]))) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php if (count($orcidData['works']) > 10): ?>
          <p><a href="https://orcid.org/<?= h($p['orcid']) ?>" target="_blank" rel="noopener">All <?= count($orcidData['works']) ?> works on orcid.org</a></p>
        <?php endif; ?>
      <?php endif; ?>
      <p class="orcid-source">Read live from their public ORCID record each time this page opens. Nothing is stored here. <a href="help.php#orcid">About ORCID</a></p>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="rel-section">
  <h2>Domains <span class="rel-count"><?= count($domains) ?></span></h2>
  <?php if ($domains): ?>
    <div class="tag-list">
      <?php foreach ($domains as $d): ?>
        <a href="domain_detail.php?id=<?= $d['domain_id'] ?>" class="tag domain"><?= h($d['name']) ?></a>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:.6rem;">
      <a href="entity_domain_form.php?entitytype=person&entityid=<?= $id ?>"
         class="btn btn-sm btn-ghost">Add domain tag</a>
    </div>
  <?php else: ?>
    <div class="empty">No domains tagged.
      <a href="entity_domain_form.php?entitytype=person&entityid=<?= $id ?>">Add one</a>
    </div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>Organisation Roles <span class="rel-count"><?= count($orgroles) ?></span></h2>
  <?php if ($orgroles): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Organisation name</th><th>Type</th><th>Role</th>
          <th>Years</th><th>Notes</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orgroles as $r): ?>
        <tr>
          <td>
            <a href="organisation_detail.php?id=<?= $r['organisation_id'] ?>"><?= h($r['orgname']) ?></a>
            <br><small style="color:var(--muted)"><?= h($r['orgcountry'] ?? '') ?></small>
          </td>
          <td><?= h($r['org_type'] ?? '') ?></td>
          <td><?= h($r['role_title'] ?? '') ?><?php if (!empty($r['roleemail']) && ($seeContact && (can_edit_person($pdo, $id) || is_org_admin($pdo, (int)$r['organisation_id'])))): ?><span class="cell-meta"><?= h($r['roleemail']) ?></span><?php endif; ?></td>
          <td><?= h($r['start_year'] ?? '') ?><?= $r['end_year'] ? '–'.h($r['end_year']) : '' ?></td>
          <td style="font-size:.82rem;color:var(--muted)"><?= h($r['notes'] ?? '') ?></td>
          <td class="actions">
            <a href="person_org_role_form.php?id=<?= $r['person_org_role_id'] ?>&personid=<?= $id ?>"
               class="btn btn-sm btn-ghost">Edit</a>
            <form method="post" action="person_org_role_delete.php" style="display:inline">
              <input type="hidden" name="id"       value="<?= $r['person_org_role_id'] ?>">
              <input type="hidden" name="personid" value="<?= $id ?>">
              <button type="submit" class="btn btn-sm btn-danger"
                onclick="return confirm('Remove this role?')">Del</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty">No organisation roles recorded.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <a href="person_org_role_form.php?person_id=<?= (int)$p['person_id'] ?>"
   class="btn btn-sm btn-ghost">Add org role</a>

  </div>
</div>

<div class="rel-section">
  <h2>Project Roles <span class="rel-count"><?= count($projroles) ?></span></h2>
  <?php if ($projroles): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Project name</th><th>Type</th><th>Role</th><th>Notes</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($projroles as $r): ?>
        <tr>
          <td>
            <a href="project_detail.php?id=<?= $r['project_id'] ?>"><?= h($r['projname']) ?></a>
            <?php if ($r['acronym']): ?>
              <br><small style="color:var(--muted)"><?= h($r['acronym']) ?></small>
            <?php endif; ?>
          </td>
          <td><?= h($r['project_type'] ?? '') ?></td>
          <td><?= h($r['role_title'] ?? '') ?><?php if (!empty($r['roleemail']) && ($seeContact && (can_edit_person($pdo, $id) || is_project_admin($pdo, (int)$r['project_id'])))): ?><span class="cell-meta"><?= h($r['roleemail']) ?></span><?php endif; ?></td>
          <td style="font-size:.82rem;color:var(--muted)"><?= h($r['notes'] ?? '') ?></td>
          <td class="actions">

<a href="person_project_role_form.php?id=<?= $r['person_project_role_id'] ?>&person_id=<?= (int)$id ?>"
   class="btn btn-sm btn-ghost">Edit</a>

            <form method="post" action="person_project_role_delete.php" style="display:inline">
              <input type="hidden" name="id"       value="<?= $r['person_project_role_id'] ?>">
              <input type="hidden" name="personid" value="<?= $id ?>">
              <button type="submit" class="btn btn-sm btn-danger"
                onclick="return confirm('Remove this role?')">Del</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty">No project roles recorded.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">

<a href="person_project_role_form.php?person_id=<?= (int)$id ?>"
   class="btn btn-sm btn-ghost">Add project role</a>


  </div>
</div>
<div class="rel-section">
  <h2>Colleagues via shared organisations
    <span class="rel-count"><?= count(array_unique(array_column($colleagues,'person_id'))) ?></span>
  </h2>
  <?php if ($colleagues): ?>
  <div class="chain-grid">
    <?php
    $byPerson = [];
    foreach ($colleagues as $c) {
        $byPerson[$c['person_id']]['name']    = $c['full_name'];
        $byPerson[$c['person_id']]['country'] = $c['country'];
        $byPerson[$c['person_id']]['orgs'][]  = [
            'id'   => $c['organisation_id'],
            'name' => $c['orgname'],
            'role' => $c['role_title']
        ];
    }
    foreach ($byPerson as $pid => $data):
    ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="person_detail.php?id=<?= $pid ?>"><?= h($data['name']) ?></a>
      </div>
      <div class="chain-meta"><?= country_flag($data['country'] ?? '') ?> <?= h($data['country'] ?? '') ?></div>
      <?php foreach ($data['orgs'] as $org): ?>
        <div class="chain-role">
          via <a href="organisation_detail.php?id=<?= $org['id'] ?>"><?= h($org['name']) ?></a>
          <?php if ($org['role']): ?> &mdash; <?= h($org['role']) ?><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No colleagues found via shared organisations.</div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>Co-contributors via shared projects
    <span class="rel-count"><?= count(array_unique(array_column($coprojectors,'person_id'))) ?></span>
  </h2>
  <?php if ($coprojectors): ?>
  <div class="chain-grid">
    <?php
    $byPerson2 = [];
    foreach ($coprojectors as $c) {
        $byPerson2[$c['person_id']]['name']    = $c['full_name'];
        $byPerson2[$c['person_id']]['country'] = $c['country'];
        $byPerson2[$c['person_id']]['projs'][] = [
            'id'   => $c['project_id'],
            'name' => $c['projname'],
            'role' => $c['role_title']
        ];
    }
    foreach ($byPerson2 as $pid => $data):
    ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="person_detail.php?id=<?= $pid ?>"><?= h($data['name']) ?></a>
      </div>
      <div class="chain-meta"><?= country_flag($data['country'] ?? '') ?> <?= h($data['country'] ?? '') ?></div>
      <?php foreach ($data['projs'] as $proj): ?>
        <div class="chain-role">
          via <a href="project_detail.php?id=<?= $proj['id'] ?>"><?= h($proj['name']) ?></a>
          <?php if ($proj['role']): ?> &mdash; <?= h($proj['role']) ?><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No co-contributors found via shared projects.</div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>People sharing same domains
    <span class="rel-count"><?= count(array_unique(array_column($domainpeers,'person_id'))) ?></span>
  </h2>
  <?php if ($domainpeers): ?>
  <div class="chain-grid">
    <?php
    $byPerson3 = [];
    foreach ($domainpeers as $c) {
        $byPerson3[$c['person_id']]['name']      = $c['full_name'];
        $byPerson3[$c['person_id']]['country']   = $c['country'];
        $byPerson3[$c['person_id']]['domains'][] = [
            'id'   => $c['domain_id'],
            'name' => $c['domainname']
        ];
    }
    foreach ($byPerson3 as $pid => $data):
    ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="person_detail.php?id=<?= $pid ?>"><?= h($data['name']) ?></a>
      </div>
      <div class="chain-meta"><?= country_flag($data['country'] ?? '') ?> <?= h($data['country'] ?? '') ?></div>
      <div class="tag-list" style="margin-top:.35rem;">
        <?php foreach ($data['domains'] as $dom): ?>
          <a href="domain_detail.php?id=<?= $dom['id'] ?>" class="tag domain"><?= h($dom['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No domain peers found.</div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>Organisations sharing same domains
    <span class="rel-count"><?= count(array_unique(array_column($domainorgs,'organisation_id'))) ?></span>
  </h2>
  <?php if ($domainorgs): ?>
  <div class="chain-grid">
    <?php
    $byOrg = [];
    foreach ($domainorgs as $o) {
        $byOrg[$o['organisation_id']]['name']      = $o['orgname'];
        $byOrg[$o['organisation_id']]['type']      = $o['org_type'];
        $byOrg[$o['organisation_id']]['country']   = $o['country'];
        $byOrg[$o['organisation_id']]['domains'][] = $o['domainname'];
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
  <?php else: ?>
    <div class="empty">No matching organisations found.</div>
  <?php endif; ?>
</div>

<p class="field-hint"><a href="forget.php?person_id=<?= (int)$p['person_id'] ?>">Remove <?= h(trim(($p['title_before'] ? $p['title_before'] . ' ' : '') . $p['full_name'])) ?> from this register</a> <?= help_link('removal') ?></p>
<?php require 'includes/footer.php'; ?>
