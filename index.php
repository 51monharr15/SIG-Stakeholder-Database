<?php // stakeholders/index.php
require 'config.php';
session_start();
require 'includes/helpers.php';
$pageTitle   = 'Dashboard';
$breadcrumbs = [['label' => 'Home', 'url' => 'index.php']];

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
    <h1>Stroke Ecosystem — Stakeholder Map</h1>
    <div class="subtitle">Relationship intelligence for the Stroke Improvement Group</div>
  </div>
  <br><a href="https://stroke.logicalmodel.net/flarum" target="_blank" class="btn btn-secondary">&#8599; Visit the SIG Community<hr><br></a>
</div>

<?php show_flash(); ?>

<div class="stats-grid">
  <?php
  $links = [
    'People'               => 'persons.php',
    'Organisations'        => 'organisations.php',
    'Projects'             => 'projects.php',
    'Frameworks'           => 'frameworks.php',
    'Domains'              => 'domains.php',
    'Funding Schemes'      => 'funding_schemes.php',
    'Organisation roles'   => 'person_org_roles.php',
    'Project roles'        => 'person_project_roles.php',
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
        <a href="person_form.php" class="btn btn-sm btn-primary">+ Add Person</a>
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
        <a href="organisation_form.php" class="btn btn-sm btn-primary">+ Add Organisation</a>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><hr><h2>Quick Actions</h2></div>
    <div class="card-body" style="display:flex;flex-wrap:wrap;gap:.5rem;">
      <a href="person_form.php"              class="btn btn-primary btn-sm">+ Person</a>
      <a href="organisation_form.php"        class="btn btn-primary btn-sm">+ Organisation</a>
      <a href="project_form.php"             class="btn btn-primary btn-sm">+ Project</a>
      <a href="framework_form.php"           class="btn btn-primary btn-sm">+ Framework</a>
      <a href="domain_form.php"              class="btn btn-primary btn-sm">+ Domain</a>
      <a href="funding_scheme_form.php"      class="btn btn-primary btn-sm">+ Funding Scheme</a>
      <a href="person_org_role_form.php"     class="btn btn-secondary btn-sm">Add organisation role</a>
      <a href="person_project_role_form.php" class="btn btn-secondary btn-sm">Add project role</a>
      <a href="entity_domain_form.php"       class="btn btn-secondary btn-sm">Tag with domain</a>
      <a href="project_funding_form.php"     class="btn btn-secondary btn-sm">+ Project Funding</a>
    </div>
  </div>

</div>

<?php require 'includes/footer.php'; ?>
