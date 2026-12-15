<?php // stakeholders/index.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';
$pageTitle   = 'Dashboard';
$breadcrumbs = [];

$counts = [];
foreach ([
    'persons'                    => 'People',
    'organisations'              => 'Organisations',
    'projects'                   => 'Projects',
    'frameworks'                 => 'Frameworks',
    'domains'                    => 'Domains',
    'funding_schemes'            => 'Funding Schemes',
    'person_organisation_roles'  => 'Organisation roles',
    'person_project_roles'       => 'Project roles',
    'entity_domains'             => 'Domain Tags',
] as $table => $label) {
    $counts[$label] = $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
}

$topDomains = $pdo->query('
    SELECT d.domain_id, d.name, COUNT(*) AS cnt
    FROM entity_domains ed
    JOIN domains d ON ed.domain_id = d.domain_id
    GROUP BY d.domain_id
    ORDER BY cnt DESC
    LIMIT 10
')->fetchAll();

$recentPersons = $pdo->query('
    SELECT person_id, full_name, country
    FROM persons
    ORDER BY person_id DESC
    LIMIT 8
')->fetchAll();

$recentOrgs = $pdo->query('
    SELECT organisation_id, name, org_type, country
    FROM organisations
    ORDER BY organisation_id DESC
    LIMIT 8
')->fetchAll();

require 'includes/header.php';
?>

<div class="page-header">
  <div>
    <h1>Stroke Stakeholder Ecosystem</h1>
    <div class="subtitle">The Stroke Stakeholder Ecosystem Database is a joint venture between the Stroke Improvement Group (SIG) and the International Stroke Recovery and Rehabilitation Alliance (ISRRA). It aims to be a comprehensive list of the organisations, projects, frameworks and funders in the stroke world, and of the people connected with them. · <a href="start.php"><strong>New here? Getting started</strong></a> · <a href="help.php">How this works</a></div>
  </div>
  <br><a href="https://stroke.logicalmodel.net/flarum" target="_blank" class="btn btn-secondary">Visit the SIG Community<hr><br></a>
</div>

<?php show_flash(); ?>
<?php $bs = is_readable(__DIR__ . '/backup_status.txt') ? explode('|', (string)fgets(fopen(__DIR__ . '/backup_status.txt', 'r')), 3) : []; ?>
<?php if (($bs[0] ?? '') === 'failed'): ?><p style="color:#b00020"><strong><a href="backup_log.php" style="color:#b00020">Backup failed. See the log.</a></strong></p><?php endif; ?>

<div class="stats-grid">
  <?php
  $links = [
    'People'               => 'persons.php',
    'Organisations'        => 'organisations.php',
    'Projects'             => 'projects.php',
    'Frameworks'           => 'frameworks.php',
    'Domains'              => 'domains.php',
    'Funding Schemes'      => 'funding_schemes.php',
    'Organisation roles'   => 'roles.php?kind=organisation',
    'Project roles'        => 'roles.php?kind=project',
    'Domain Tags'          => 'domain_tags.php',
  ];
  foreach ($counts as $label => $n):
    $href = $links[$label] ?? 'index.php';
  ?>
  <a class="stat-card" href="<?= $href ?>">
    <div class="stat-num"><?= $n ?></div>
    <div class="stat-label"><?= h($label) ?></div>
  </a>
  <?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:1rem;">

  <div class="card">
    <div class="card-header">
      <hr><h2>Most Active Domains</h2>
      <a href="domains.php" class="btn btn-sm btn-ghost">View all</a>
    </div>
    <div class="card-body">
      <?php foreach ($topDomains as $d):
        $pct = $topDomains[0]['cnt'] > 0 ? round(($d['cnt'] / $topDomains[0]['cnt']) * 100) : 0;
      ?>
      <div style="margin-bottom:.6rem;">
        <div style="display:flex;justify-content:space-between;font-size:.82rem;margin-bottom:.15rem;">
          <a href="domain_detail.php?id=<?= $d['domain_id'] ?>"
             style="color:var(--accent);text-decoration:none;"><?= h($d['name']) ?></a>
          <span style="color:var(--muted);font-size:.78rem;"><?= $d['cnt'] ?> links</span>
        </div>
        <div style="background:var(--border);border-radius:4px;height:6px;">
          <div style="background:var(--brand);width:<?= $pct ?>%;height:6px;border-radius:4px;"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <hr><h2>Recently Added People</h2>
      <a href="persons.php" class="btn btn-sm btn-ghost">View all</a>
    </div>
    <div class="card-body">
      <?php foreach ($recentPersons as $p): ?>
      <div style="display:flex;justify-content:space-between;padding:.3rem 0;
                  border-bottom:1px solid var(--border);font-size:.88rem;">
        <a href="person_detail.php?id=<?= $p['person_id'] ?>"
           style="color:var(--accent);text-decoration:none;"><?= h($p['full_name']) ?></a>
        <span style="color:var(--muted);font-size:.78rem;"><?= h($p['country'] ?? '') ?></span>
      </div>
      <?php endforeach; ?>
      <div style="margin-top:.75rem;">
        <a href="person_form.php" class="btn btn-sm btn-primary">Add person</a>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <hr><h2>Recently Added Organisations</h2>
      <a href="organisations.php" class="btn btn-sm btn-ghost">View all</a>
    </div>
    <div class="card-body">
      <?php foreach ($recentOrgs as $o): ?>
      <div style="display:flex;justify-content:space-between;padding:.3rem 0;
                  border-bottom:1px solid var(--border);font-size:.88rem;">
        <a href="organisation_detail.php?id=<?= $o['organisation_id'] ?>"
           style="color:var(--accent);text-decoration:none;"><?= h($o['name']) ?></a>
        <span style="color:var(--muted);font-size:.78rem;"><?= h($o['country'] ?? '') ?></span>
      </div>
      <?php endforeach; ?>
      <div style="margin-top:.75rem;">
        <a href="organisation_form.php" class="btn btn-sm btn-primary">Add organisation</a>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><hr><h2>Quick Actions</h2></div>
    <div class="card-body" style="display:flex;flex-wrap:wrap;gap:.5rem;">
      <?php if (!current_user()): ?><p style="width:100%;margin:0 0 .25rem">The buttons below add records. Pressing a button asks you to sign in, then opens the page behind that button.</p><?php endif; ?>
      <a href="person_form.php"              class="btn btn-primary btn-sm">Add person</a>
      <a href="organisation_form.php"        class="btn btn-primary btn-sm">Add organisation</a>
      <a href="project_form.php"             class="btn btn-primary btn-sm">Add project</a>
      <a href="framework_form.php"           class="btn btn-primary btn-sm">Add framework</a>
      <a href="domain_form.php"              class="btn btn-primary btn-sm">Add domain</a>
      <a href="funding_scheme_form.php"      class="btn btn-primary btn-sm">Add funding scheme</a>
      <a href="person_org_role_form.php"     class="btn btn-primary btn-sm">Add organisation role</a>
      <a href="person_project_role_form.php" class="btn btn-primary btn-sm">Add project role</a>
      <a href="entity_domain_form.php"       class="btn btn-primary btn-sm">Add domain tag</a>
      <a href="project_funding_form.php"     class="btn btn-primary btn-sm">Add project funding</a>
    </div>
  </div>

</div>

<?php require 'includes/footer.php'; ?>
