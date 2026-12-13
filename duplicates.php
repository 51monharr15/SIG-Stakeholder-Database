<?php // stakeholders/duplicates.php — likely duplicate people and organisations, for cleaning the data (superadmins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only superadmins can use this page.'); redirect('index.php'); }

/** Lower case, accents and punctuation removed. */
$norm = function (string $s): string {
    $s = mb_strtolower(trim($s));
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if ($t !== false && $t !== '') $s = $t;
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
};

$people = $pdo->query("SELECT p.person_id, p.full_name, p.orcid, LOWER(TRIM(p.email)) AS email, p.town,
        (SELECT COUNT(*) FROM person_organisation_roles r WHERE r.person_id = p.person_id) +
        (SELECT COUNT(*) FROM person_project_roles r WHERE r.person_id = p.person_id) AS links,
        (SELECT COUNT(*) FROM users u WHERE u.person_id = p.person_id) AS claimed
    FROM persons p ORDER BY p.person_id")->fetchAll(PDO::FETCH_ASSOC);

// Same name (titles and letters after the name ignored), same ORCID iD, or same email
$groups = [];
foreach ($people as $p) {
    $sk = $norm(name_sort_key((string)$p['full_name']));
    $groups['Same name|' . $sk][] = $p;
    if ($p['orcid']) $groups['Same ORCID iD|' . $p['orcid']][] = $p;
    if ($p['email']) $groups['Same email|' . $p['email']][] = $p;
}
// Possible: same family name and first initial, not already grouped by name
$seen = [];
foreach ($groups as $k => $g) if (count($g) > 1) foreach ($g as $p) $seen[$p['person_id']] = 1;
foreach ($people as $p) {
    if (isset($seen[$p['person_id']])) continue;
    $sk = $norm(name_sort_key((string)$p['full_name']));
    $parts = explode(' ', $sk);
    if (count($parts) < 2) continue;
    $groups['Possibly the same|' . $parts[0] . ' ' . substr($parts[1], 0, 1)][] = $p;
}
$peopleGroups = [];
foreach ($groups as $k => $g) {
    $ids = array_unique(array_column($g, 'person_id'));
    if (count($ids) < 2) continue;
    $sig = implode(',', $ids);
    if (isset($peopleGroups[$sig])) continue; // same set already listed under another reason
    // Suggest keeping the claimed entry, else the one with most links, else the oldest
    usort($g, function ($a, $b) { return [$b['claimed'], $b['links'], -$a['person_id']] <=> [$a['claimed'], $a['links'], -$b['person_id']]; });
    $peopleGroups[$sig] = ['why' => explode('|', $k)[0], 'rows' => $g];
}
uasort($peopleGroups, function ($a, $b) { return [$a['why'] === 'Possibly the same', $a['rows'][0]['full_name']] <=> [$b['why'] === 'Possibly the same', $b['rows'][0]['full_name']]; });

$orgs = $pdo->query("SELECT o.organisation_id, o.name, o.town,
        (SELECT COUNT(*) FROM person_organisation_roles r WHERE r.organisation_id = o.organisation_id) AS people
    FROM organisations o ORDER BY o.organisation_id")->fetchAll(PDO::FETCH_ASSOC);
$og = [];
foreach ($orgs as $o) {
    $k = preg_replace('/\b(the|of|and|ltd|limited|plc|inc|uk)\b/', '', $norm($o['name']));
    $og[trim(preg_replace('/\s+/', ' ', $k))][] = $o;
}
$og = array_filter($og, function ($g) { return count($g) > 1; });

$pageTitle   = 'Possible duplicates';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Possible duplicates']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Possible duplicates</h1>
  <div class="subtitle"><?= help_link('merging') ?> <?= count($peopleGroups) ?> groups of people and <?= count($og) ?> of organisations that may be the same. The first in each group is the suggested one to keep: claimed, or with the most links.</div></div></div>
<?php show_flash(); ?>

<div class="rel-section">
  <h2><span>People</span> <span class="rel-count"><?= count($peopleGroups) ?></span></h2>
  <?php if (!$peopleGroups): ?><p class="cell-empty">None found.</p><?php endif; ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Why</th><th>Entries</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($peopleGroups as $grp): $keep = $grp['rows'][0]; ?>
      <tr>
        <td><?= h($grp['why']) ?></td>
        <td>
          <?php foreach ($grp['rows'] as $i => $r): ?>
            <div><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a>
              <span class="cell-meta" style="display:inline">entry <?= (int)$r['person_id'] ?> · <?= (int)$r['links'] ?> link<?= $r['links'] == 1 ? '' : 's' ?><?= $r['claimed'] ? ' · claimed' : '' ?><?= $r['town'] ? ' · ' . h($r['town']) : '' ?><?= $i === 0 ? ' · keep' : '' ?></span></div>
          <?php endforeach; ?>
        </td>
        <td>
          <?php foreach (array_slice($grp['rows'], 1) as $r): ?>
            <div><a class="btn btn-sm btn-secondary" href="merge.php?keep=<?= (int)$keep['person_id'] ?>&amp;remove=<?= (int)$r['person_id'] ?>">Compare <?= (int)$r['person_id'] ?> with <?= (int)$keep['person_id'] ?></a></div>
          <?php endforeach; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">"Compare" opens Merge entries with both side by side. Nothing changes until you press Merge there.</p>
</div>

<div class="rel-section">
  <h2><span>Organisations</span> <span class="rel-count"><?= count($og) ?></span></h2>
  <?php if (!$og): ?><p class="cell-empty">None found.</p><?php else: ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Entries</th></tr></thead>
    <tbody>
    <?php foreach ($og as $g): ?>
      <tr><td><?php foreach ($g as $o): ?>
        <div><a href="organisation_detail.php?id=<?= (int)$o['organisation_id'] ?>"><?= h($o['name']) ?></a>
          <span class="cell-meta" style="display:inline">entry <?= (int)$o['organisation_id'] ?> · <?= (int)$o['people'] ?> people<?= $o['town'] ? ' · ' . h($o['town']) : '' ?></span></div>
      <?php endforeach; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">There's no merge tool for organisations yet.</p>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
