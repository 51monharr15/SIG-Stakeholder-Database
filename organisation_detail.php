<?php // stakeholders/organisation_detail.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$o  = get_organisation_or_redirect($pdo, $id);

// People with roles here
$stmt = $pdo->prepare('
    SELECT r.person_org_role_id,
           p.person_id, p.full_name, p.country,
           r.role_title, r.start_year, r.end_year, r.notes
    FROM person_organisation_roles r
    JOIN persons p ON r.person_id = p.person_id
    WHERE r.organisation_id = ?
    ORDER BY p.full_name, r.start_year');
$stmt->execute([$id]);
$peopleroles = $stmt->fetchAll();

// Projects led by this org
$stmt = $pdo->prepare('
    SELECT project_id, name, acronym, project_type, start_year, end_year
    FROM projects WHERE lead_org_id = ? ORDER BY name');
$stmt->execute([$id]);
$leadprojects = $stmt->fetchAll();

// Funding schemes this org provides
$stmt = $pdo->prepare('
    SELECT funding_scheme_id, name, url
    FROM funding_schemes WHERE funder_org_id = ? ORDER BY name');
$stmt->execute([$id]);
$schemes = $stmt->fetchAll();

// Frameworks owned by this org
$stmt = $pdo->prepare('
    SELECT framework_id, name, abbreviation, scope
    FROM frameworks WHERE owner_org_id = ? ORDER BY name');
$stmt->execute([$id]);
$frameworks = $stmt->fetchAll();

// Domains
$domains = entity_domains($pdo, 'organisation', $id);

// Orgs sharing same domains
$stmt = $pdo->prepare('
    SELECT DISTINCT o2.organisation_id, o2.name AS orgname, o2.org_type, o2.country,
                    d.domain_id, d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = ?
        AND ed2.entity_id  != ?
    JOIN organisations o2 ON ed2.entity_id  = o2.organisation_id
    JOIN domains d        ON ed1.domain_id  = d.domain_id
    WHERE ed1.entity_type = ? AND ed1.entity_id = ?
    ORDER BY o2.name');
$stmt->execute(['organisation', $id, 'organisation', $id]);
$domainorgs = $stmt->fetchAll();

// Potential people via shared domains
$stmt = $pdo->prepare('
    SELECT DISTINCT p.person_id, p.full_name, p.country,
                    o2.organisation_id, o2.name AS orgname,
                    r2.role_title, d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = ?
        AND ed2.entity_id  != ?
    JOIN organisations o2             ON ed2.entity_id      = o2.organisation_id
    JOIN person_organisation_roles r2 ON r2.organisation_id = o2.organisation_id
    JOIN persons p                    ON r2.person_id       = p.person_id
    JOIN domains d                    ON ed1.domain_id      = d.domain_id
    WHERE ed1.entity_type = ? AND ed1.entity_id = ?
      AND p.person_id NOT IN (
          SELECT person_id FROM person_organisation_roles WHERE organisation_id = ?
      )
    ORDER BY p.full_name');
$stmt->execute(['organisation', $id, 'organisation', $id, $id]);
$potentialpeople = $stmt->fetchAll();

$pageTitle   = $o['name'];
$breadcrumbs = [
    ['label' => 'Organisations', 'url' => 'organisations.php'],
    ['label' => $o['name']]
];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1><?= h($o['name']) ?></h1>
    <?php if ($o['org_type']): ?>
      <div class="subtitle">
        <?= h($o['org_type']) ?>
        <?= $o['country'] ? ' &mdash; ' . country_flag($o['country']) . ' ' . h($o['country']) : '' ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="action-bar">
    <?php if ($o['website']): ?>
      <a href="<?= h($o['website']) ?>" target="_blank" class="btn btn-secondary">&#8599; Website</a>
    <?php endif; ?>
    <a href="organisation_form.php?id=<?= $id ?>" class="btn btn-ghost">Edit</a>
    <form method="post" action="organisation_delete.php" style="display:inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Delete this organisation and all its links?')">Delete</button>
    </form>
  </div>
</div>

<?php show_flash(); ?>

<div class="card">
  <div class="card-header">Profile</div>
  <div class="card-body">
    <?php if ($o['org_type']): ?>
      <p><strong>Type:</strong> <?= h($o['org_type']) ?></p>
    <?php endif; ?>
    <?php if ($o['country']): ?>
      <p><strong>Country:</strong> <?= country_flag($o['country']) ?> <?= h($o['country']) ?></p>
    <?php endif; ?>
    <p><strong>Town:</strong>
      <?php if (!empty($o['town'])): ?><?= h($o['town']) ?><?php if ($o['latitude'] === null): ?> <span class="text-warning">(not found on the map)</span><?php endif; ?>
      <?php else: ?><span class="cell-empty">not set; not on the map</span><?php endif; ?>
      · <a href="map.php?org=<?= (int)$o['organisation_id'] ?>">View on map</a>
    </p>
    <?= render_admin_line($pdo, 'organisation', (int)$o['organisation_id']) ?>
    <?= render_group_message_line($pdo, 'organisation', (int)$o['organisation_id']) ?>
    <?php if (!empty($o['email']) || !empty($o['phone'])): ?>
    <div class="profile-contact-row">
      <p class="profile-email"><strong>Email:</strong> <?php if (!empty($o['email'])): ?><a href="mailto:<?= h($o['email']) ?>"><?= h($o['email']) ?></a><?php else: ?><span class="cell-empty">—</span><?php endif; ?></p>
      <p class="profile-phone"><strong>Phone:</strong> <?= !empty($o['phone']) ? h($o['phone']) : '<span class="cell-empty">—</span>' ?></p>
    </div>
    <?php endif; ?>
    <?php if (!empty($o['address'])): ?>
      <p><strong>Address:</strong><br><?= nl2br(h($o['address'])) ?></p>
    <?php endif; ?>
    <?php if ($o['website']): ?>
      <p><strong>Website:</strong>
        <a href="<?= h($o['website']) ?>" target="_blank"><?= h($o['website']) ?></a>
      </p>
    <?php endif; ?>
    <?php if ($o['notes']): ?>
      <p><strong>Notes:</strong><br><?= nl2br(h($o['notes'])) ?></p>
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
      <a href="entity_domain_form.php?entitytype=organisation&entityid=<?= $id ?>"
         class="btn btn-sm btn-ghost">+ Add domain tag</a>
    </div>
  <?php else: ?>
    <div class="empty">No domains tagged.
      <a href="entity_domain_form.php?entitytype=organisation&entityid=<?= $id ?>">Add one</a>
    </div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>People <span class="rel-count"><?= count($peopleroles) ?></span></h2>
  <?php if ($peopleroles): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Person name</th><th>Country</th><th>Role</th>
          <th>Years</th><th>Notes</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($peopleroles as $r): ?>
        <tr>
          <td><a href="person_detail.php?id=<?= $r['person_id'] ?>"><?= h($r['full_name']) ?></a></td>
          <td><?= country_flag($r['country'] ?? '') ?> <?= h($r['country'] ?? '') ?></td>
          <td><?= h($r['role_title'] ?? '') ?></td>
          <td><?= h($r['start_year'] ?? '') ?><?= $r['end_year'] ? '–'.h($r['end_year']) : '' ?></td>
          <td style="font-size:.82rem;color:var(--muted)"><?= h($r['notes'] ?? '') ?></td>
          <td class="actions">
            <a href="person_org_role_form.php?id=<?= $r['person_org_role_id'] ?>&organisation_id=<?= $id ?>"
               class="btn btn-sm btn-ghost">Edit</a>
            <form method="post" action="person_org_role_delete.php" style="display:inline">
              <input type="hidden" name="id"    value="<?= $r['person_org_role_id'] ?>">
              <input type="hidden" name="orgid" value="<?= $id ?>">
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
    <div class="empty">No people recorded at this organisation.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <?php $picker = render_link_person_picker($pdo, 'organisation', (int)$id); echo $picker; ?>
    <?php if (!$picker): ?><a href="person_org_role_form.php?organisation_id=<?= $id ?>" class="btn btn-sm btn-ghost">Add person to this organisation</a><?php endif; ?>
  </div>
</div>

<div class="rel-section">
  <h2>Projects Led <span class="rel-count"><?= count($leadprojects) ?></span></h2>
  <?php if ($leadprojects): ?>
  <div class="chain-grid">
    <?php foreach ($leadprojects as $pr): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="project_detail.php?id=<?= $pr['project_id'] ?>"><?= h($pr['name']) ?></a>
      </div>
      <?php if ($pr['acronym']): ?>
        <div class="chain-meta"><?= h($pr['acronym']) ?></div>
      <?php endif; ?>
      <div class="chain-role">
        <?= h($pr['project_type'] ?? '') ?>
        <?= $pr['start_year'] ? ' &mdash; ' . h($pr['start_year']) : '' ?>
        <?= $pr['end_year']   ? '–' . h($pr['end_year']) : '' ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No projects led by this organisation.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <a href="project_form.php?lead_org_id=<?= $id ?>" class="btn btn-sm btn-ghost">Add project (with this org as lead)</a>
  </div>
</div>

<div class="rel-section">
  <h2>Funding Schemes Provided <span class="rel-count"><?= count($schemes) ?></span></h2>
  <?php if ($schemes): ?>
  <div class="chain-grid">
    <?php foreach ($schemes as $s): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="funding_scheme_detail.php?id=<?= $s['funding_scheme_id'] ?>"><?= h($s['name']) ?></a>
      </div>
      <?php if ($s['url']): ?>
        <div class="chain-meta">
          <a href="<?= h($s['url']) ?>" target="_blank">&#8599; scheme link</a>
        </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No funding schemes recorded.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <a href="funding_scheme_form.php?funder_org_id=<?= $id ?>" class="btn btn-sm btn-ghost">Add funding scheme (this org as funder)</a>
  </div>
</div>

<div class="rel-section">
  <h2>Frameworks Owned <span class="rel-count"><?= count($frameworks) ?></span></h2>
  <?php if ($frameworks): ?>
  <div class="chain-grid">
    <?php foreach ($frameworks as $f): ?>
    <div class="chain-card">
      <div class="chain-name">
        <a href="framework_detail.php?id=<?= $f['framework_id'] ?>"><?= h($f['name']) ?></a>
      </div>
      <div class="chain-meta">
        <?= $f['abbreviation'] ? h($f['abbreviation']) . ' &mdash; ' : '' ?>
        <?= h($f['scope'] ?? '') ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No frameworks owned by this organisation.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <a href="framework_form.php?owner_org_id=<?= $id ?>" class="btn btn-sm btn-ghost">Add framework (this org as owner)</a>
  </div>
</div>
<div class="rel-section">
  <h2>Organisations sharing same domains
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
  <?php else: ?>
    <div class="empty">No organisations share the same domains.</div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>Potential connections via shared domains
    <span class="rel-count"><?= count(array_unique(array_column($potentialpeople,'person_id'))) ?></span>
  </h2>
  <p style="font-size:.82rem;color:var(--muted);margin-bottom:.65rem;">
    People active in the same domains as this organisation but not yet directly linked —
    potential collaborators for SIG engagement.
  </p>
  <?php if ($potentialpeople): ?>
  <div class="chain-grid">
    <?php
    $byPerson = [];
    foreach ($potentialpeople as $row) {
        $byPerson[$row['person_id']]['name']    = $row['full_name'];
        $byPerson[$row['person_id']]['country'] = $row['country'];
        $byPerson[$row['person_id']]['links'][] = [
            'orgname'    => $row['orgname'],
            'orgid'      => $row['organisation_id'],
            'role'       => $row['role_title'],
            'domainname' => $row['domainname'],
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
      <?php foreach ($data['links'] as $lnk): ?>
        <div class="chain-role">
          <a href="organisation_detail.php?id=<?= $lnk['orgid'] ?>"><?= h($lnk['orgname']) ?></a>
          <?php if ($lnk['role']): ?> &mdash; <?= h($lnk['role']) ?><?php endif; ?>
          <span class="tag domain" style="margin-left:.3rem;"><?= h($lnk['domainname']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No potential connections identified via shared domains.</div>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
