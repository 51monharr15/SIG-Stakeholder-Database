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
        (SELECT o.name FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = p.person_id ORDER BY r.person_org_role_id LIMIT 1) AS org_name,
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
    // Entries with a different ORCID iD from the one kept are different people: never offered
    $g = array_values(array_filter($g, function ($p) use ($g) { return empty($p['orcid']) || empty($g[0]['orcid']) || $p['orcid'] === $g[0]['orcid']; }));
    if (count($g) < 2) continue;
    $peopleGroups[$sig] = ['why' => explode('|', $k)[0], 'rows' => $g];
}
uasort($peopleGroups, function ($a, $b) { return [$a['why'] === 'Possibly the same', $a['rows'][0]['full_name']] <=> [$b['why'] === 'Possibly the same', $b['rows'][0]['full_name']]; });

// What would happen to each entry that isn't the one kept
foreach ($peopleGroups as $sig => $grp) {
    foreach ($grp['rows'] as $i => $row) {
        if ($i === 0) continue;
        try { $peopleGroups[$sig]['rows'][$i]['status'] = plan_person_merge($pdo, (int)$grp['rows'][0]['person_id'], (int)$row['person_id'])['status']; }
        catch (Throwable $e) { $peopleGroups[$sig]['rows'][$i]['status'] = 'clash'; }
    }
}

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
    <tbody>
    <?php foreach ($peopleGroups as $grp): $keep = $grp['rows'][0]; ?>
      <tr class="group-head"><td colspan="3"><strong><?= h($grp['why']) ?></strong></td></tr>
      <?php foreach ($grp['rows'] as $i => $r): ?>
      <tr>
        <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a>
          <span class="cell-meta"><?= h(implode(' · ', array_filter([(string)$r['org_name'], (string)$r['town']]))) ?>
            <?= (!empty($r['org_name']) || !empty($r['town'])) ? ' · ' : '' ?><span class="nowrap"><?= (int)$r['links'] ?> link<?= $r['links'] == 1 ? '' : 's' ?></span><?= $r['claimed'] ? ' · claimed' : '' ?></span></td>
        <td><?php if ($i === 0): ?><strong>Keep</strong>
            <?php elseif ($r['status'] === 'identical'): ?>Identical: delete, nothing to merge
            <?php elseif ($r['status'] === 'auto'): ?>Merge and delete
            <?php else: ?>Differences to decide<?php endif; ?></td>
        <td>
          <?php if ($i > 0 && ($r['status'] === 'identical' || $r['status'] === 'auto')): ?>
            <form method="POST" action="merge.php"><?= csrf_field() ?>
              <input type="hidden" name="keep" value="<?= (int)$keep['person_id'] ?>"><input type="hidden" name="remove" value="<?= (int)$r['person_id'] ?>"><input type="hidden" name="confirm" value="1">
              <button class="btn btn-sm btn-danger" onclick="return confirm('<?= $r['status'] === 'identical' ? 'Delete this entry? It says the same as the one kept.' : 'Merge this entry into the one kept, then delete it?' ?>')"><?= $r['status'] === 'identical' ? 'Delete' : 'Merge and delete' ?></button>
            </form>
          <?php elseif ($i > 0): ?>
            <a class="btn btn-sm btn-secondary" href="merge.php?keep=<?= (int)$keep['person_id'] ?>&amp;remove=<?= (int)$r['person_id'] ?>">Decide the differences</a>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">Entries with different ORCID iDs are never listed together: they are different people. Nothing changes until you press a button.</p>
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
          <span class="cell-meta" style="display:inline"><span class="nowrap"><?= (int)$o['people'] ?> people</span><?= $o['town'] ? ' · ' . h($o['town']) : '' ?></span></div>
      <?php endforeach; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">There's no merge tool for organisations yet.</p>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
