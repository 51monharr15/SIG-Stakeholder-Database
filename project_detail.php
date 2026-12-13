<?php // stakeholders/project_detail.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$p  = get_project_or_redirect($pdo, $id);

// People roles
$stmt = $pdo->prepare('
    SELECT r.person_project_role_id,
           pe.person_id, pe.full_name, pe.country,
           r.role_title, r.notes
    FROM person_project_roles r
    JOIN persons pe ON r.person_id = pe.person_id
    WHERE r.project_id = ?
    ORDER BY pe.full_name');
$stmt->execute([$id]);
$peopleroles = $stmt->fetchAll();

// Funding
$stmt = $pdo->prepare('
    SELECT pf.project_funding_id,
           fs.funding_scheme_id, fs.name AS schemename, fs.url,
           pf.amount_currency, pf.amount_value, pf.notes, pf.start_year, pf.end_year,
           o.name AS fundername, o.organisation_id AS funderid
    FROM project_funding pf
    JOIN funding_schemes fs ON pf.funding_scheme_id = fs.funding_scheme_id
    JOIN organisations o    ON fs.funder_org_id     = o.organisation_id
    WHERE pf.project_id = ?
    ORDER BY fs.name');
$stmt->execute([$id]);
$funding = $stmt->fetchAll();

// Domains
$domains = entity_domains($pdo, 'project', $id);

// People sharing same domains not on this project
$stmt = $pdo->prepare('
    SELECT DISTINCT pe.person_id, pe.full_name, pe.country,
                    d.domain_id, d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = ?
    JOIN persons pe ON ed2.entity_id = pe.person_id
    JOIN domains d  ON ed1.domain_id = d.domain_id
    WHERE ed1.entity_type = ? AND ed1.entity_id = ?
      AND pe.person_id NOT IN (
          SELECT person_id FROM person_project_roles WHERE project_id = ?
      )
    ORDER BY pe.full_name');
$stmt->execute(['person', 'project', $id, $id]);
$domainpeers = $stmt->fetchAll();

// Orgs sharing same domains
$stmt = $pdo->prepare('
    SELECT DISTINCT o.organisation_id, o.name AS orgname, o.org_type, o.country,
                    d.name AS domainname
    FROM entity_domains ed1
    JOIN entity_domains ed2
         ON ed1.domain_id   = ed2.domain_id
        AND ed2.entity_type = ?
    JOIN organisations o ON ed2.entity_id = o.organisation_id
    JOIN domains d       ON ed1.domain_id = d.domain_id
    WHERE ed1.entity_type = ? AND ed1.entity_id = ?
    ORDER BY o.name');
$stmt->execute(['organisation', 'project', $id]);
$domainorgs = $stmt->fetchAll();

$pageTitle   = $p['name'];
$breadcrumbs = [
    ['label' => 'Projects', 'url' => 'projects.php'],
    ['label' => $p['name']]
];
require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1><?= h($p['name']) ?>
      <?php if ($p['acronym']): ?>
        <small style="font-size:.65em;color:var(--muted)">(<?= h($p['acronym']) ?>)</small>
      <?php endif; ?>
    </h1>
    <?php if ($p['project_type']): ?>
      <div class="subtitle"><?= h($p['project_type']) ?></div>
    <?php endif; ?>
  </div>
  <div class="action-bar">
    <?php if ($p['url']): ?>
      <a href="<?= h($p['url']) ?>" target="_blank" class="btn btn-secondary">Website</a>
    <?php endif; ?>
    <a href="project_form.php?id=<?= $id ?>" class="btn btn-ghost">Edit</a>
    <form method="post" action="project_delete.php" style="display:inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Delete this project and all its links?')">Delete</button>
    </form>
  </div>
</div>

<?php show_flash(); ?>

<div class="card">
  <div class="card-header">Profile</div>
  <div class="card-body">
    <?= render_admin_line($pdo, 'project', (int)$id) ?>
    <?= render_group_message_line($pdo, 'project', (int)$id) ?>
    <?php if ($p['leadorgid']): ?>
      <p><strong>Lead Organisation:</strong>
        <a href="organisation_detail.php?id=<?= $p['leadorgid'] ?>"><?= h($p['leadorgname']) ?></a>
      </p>
    <?php endif; ?>
    <?php if (!empty($p['email']) || !empty($p['phone'])): ?>
    <div class="profile-contact-row">
      <p class="profile-email"><strong>Email:</strong> <?php if (!empty($p['email'])): ?><a href="mailto:<?= h($p['email']) ?>"><?= h($p['email']) ?></a><?php else: ?><span class="cell-empty">—</span><?php endif; ?></p>
      <p class="profile-phone"><strong>Phone:</strong> <?= !empty($p['phone']) ? h($p['phone']) : '<span class="cell-empty">—</span>' ?></p>
    </div>
    <?php endif; ?>
    <?php if (!empty($p['address'])): ?>
      <p><strong>Address:</strong><br><?= nl2br(h($p['address'])) ?></p>
    <?php endif; ?>
    <?php if ($p['start_year'] || $p['end_year']): ?>
      <p><strong>Years:</strong>
        <?= h($p['start_year'] ?? '') ?><?= $p['end_year'] ? '–'.h($p['end_year']) : '–present' ?>
      </p>
    <?php endif; ?>
    <?php if ($p['url']): ?>
      <p><strong>URL:</strong>
        <a href="<?= h($p['url']) ?>" target="_blank"><?= h($p['url']) ?></a>
      </p>
    <?php endif; ?>
    <?php if ($p['description']): ?>
      <p><strong>Description:</strong><br><?= nl2br(h($p['description'])) ?></p>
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
      <a href="entity_domain_form.php?entitytype=project&entityid=<?= $id ?>"
         class="btn btn-sm btn-ghost">Add domain tag</a>
    </div>
  <?php else: ?>
    <div class="empty">No domains tagged.
      <a href="entity_domain_form.php?entitytype=project&entityid=<?= $id ?>">Add one</a>
    </div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>People Involved <span class="rel-count"><?= count($peopleroles) ?></span></h2>
  <?php if ($peopleroles): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Person name</th><th>Country</th><th>Role</th><th>Notes</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($peopleroles as $r): ?>
        <tr>
          <td><a href="person_detail.php?id=<?= $r['person_id'] ?>"><?= h($r['full_name']) ?></a></td>
          <td><?= country_flag($r['country'] ?? '') ?> <?= h($r['country'] ?? '') ?></td>
          <td><?= h($r['role_title'] ?? '') ?></td>
          <td style="font-size:.82rem;color:var(--muted)"><?= h($r['notes'] ?? '') ?></td>
          <td class="actions">
<a href="person_project_role_form.php?id=<?= $r['person_project_role_id'] ?>&project_id=<?= (int)$id ?>"
   class="btn btn-sm btn-ghost">Edit</a>
            <form method="post" action="person_project_role_delete.php" style="display:inline">
              <input type="hidden" name="id"        value="<?= $r['person_project_role_id'] ?>">
              <input type="hidden" name="projectid" value="<?= $id ?>">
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
    <div class="empty">No people recorded on this project.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
<?php $picker = render_link_person_picker($pdo, 'project', (int)$id); echo $picker; ?>
<?php if (!$picker): ?><a href="person_project_role_form.php?project_id=<?= (int)$id ?>" class="btn btn-sm btn-ghost">Add person to this project</a><?php endif; ?>
  </div>
</div>

<div class="rel-section">
  <h2>Funding sources for this project <span class="rel-count"><?= count($funding) ?></span></h2>
  <?php if ($funding): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Funding scheme</th><th>Funder organisation</th><th>Amount</th><th>Notes</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($funding as $f): ?>
        <tr>
          <td>
            <a href="funding_scheme_detail.php?id=<?= $f['funding_scheme_id'] ?>"><?= h($f['schemename']) ?></a>
            <?php if ($f['url']): ?>
              <br><a href="<?= h($f['url']) ?>" target="_blank" style="font-size:.78rem;">link</a>
            <?php endif; ?>
          </td>
          <td><a href="organisation_detail.php?id=<?= $f['funderid'] ?>"><?= h($f['fundername']) ?></a></td>
          <td>
            <?php if ($f['amount_value']): ?>
              <?= h($f['amount_currency'] ?? '') ?> <?= number_format($f['amount_value'], 0) ?>
            <?php elseif (funding_years($f['start_year'] ?? null, $f['end_year'] ?? null) === ''): ?>
              <span class="cell-empty">—</span>
            <?php endif; ?>
            <?php $fy = funding_years($f['start_year'] ?? null, $f['end_year'] ?? null); if ($fy !== ''): ?><br><small style="color:var(--muted)"><?= h($fy) ?></small><?php endif; ?>
          </td>
          <td style="font-size:.82rem;color:var(--muted)"><?= h($f['notes'] ?? '') ?></td>
          <td class="actions">
            <a href="project_funding_form.php?id=<?= $f['project_funding_id'] ?>&projectid=<?= $id ?>"
               class="btn btn-sm btn-ghost">Edit</a>
            <form method="post" action="project_funding_delete.php" style="display:inline">
              <input type="hidden" name="id"        value="<?= $f['project_funding_id'] ?>">
              <input type="hidden" name="projectid" value="<?= $id ?>">
              <button type="submit" class="btn btn-sm btn-danger"
                onclick="return confirm('Remove funding record?')">Del</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty">No funding sources for this project.</div>
  <?php endif; ?>
  <div style="margin-top:.6rem;">
    <a href="project_funding_form.php?projectid=<?= $id ?>" class="btn btn-sm btn-ghost">Add a Funding Source</a>
  </div>
</div>
<div class="rel-section">
  <h2>People in same domains not yet on project
    <span class="rel-count"><?= count(array_unique(array_column($domainpeers,'person_id'))) ?></span>
  </h2>
  <p style="font-size:.82rem;color:var(--muted);margin-bottom:.65rem;">
    People tagged to the same domains as this project but not yet recorded as involved —
    potential collaborators.
  </p>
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
          <a href="domain_detail.php?id=<?= $dom['id'] ?>" class="tag domain"><?= h($dom['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty">No domain peers found outside this project.</div>
  <?php endif; ?>
</div>

<div class="rel-section">
  <h2>Organisations in same domains
    <span class="rel-count"><?= count(array_unique(array_column($domainorgs,'organisation_id'))) ?></span>
  </h2>
  <p style="font-size:.82rem;color:var(--muted);margin-bottom:.65rem;">
    Organisations tagged to the same domains — potential partners or funders to engage.
  </p>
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
    <div class="empty">No matching organisations found.</div>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
