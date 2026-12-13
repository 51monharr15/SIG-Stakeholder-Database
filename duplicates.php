<?php // stakeholders/duplicates.php — people with more than one entry, and tidying them (superadmins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only superadmins can use this page.'); redirect('index.php'); }

/** Lower case, accents and punctuation removed (for organisation names). */
$norm = function (string $s): string {
    $s = mb_strtolower(trim($s));
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if ($t !== false && $t !== '') $s = $t;
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
};

// Clear: merge everything that needs no decision, one person (keep=ID) or everyone
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $only = (int)($_POST['keep'] ?? 0);
    $people = 0; $entries = 0; $failed = 0; $done = []; $left = [];
    foreach (find_person_clusters($pdo) as $c) {
        if ($only && (int)$c['keep']['person_id'] !== $only) continue;
        $name = (string)$c['keep']['full_name'];
        try {
            $r = clear_person_cluster($pdo, (int)$c['keep']['person_id'], array_column($c['others'], 'person_id'), false);
        } catch (Throwable $e) { error_log('duplicates clear: ' . $e->getMessage()); $failed++; continue; }
        if ($r['merged']) { $people++; $entries += $r['merged']; $done[] = $name . ($r['merged'] > 1 ? ' (' . $r['merged'] . ')' : ''); }
        if ($r['left']) $left[] = $name;
    }
    if ($entries) set_flash('success', 'Tidied ' . $entries . ' duplicate ' . ($entries == 1 ? 'entry' : 'entries') . ' for ' . $people . ' ' . ($people == 1 ? 'person' : 'people') . '. They are listed under Recently tidied below.' . ($left ? ' ' . count($left) . ' still ' . (count($left) == 1 ? 'needs' : 'need') . ' your decision.' : ''));
    elseif (!$failed) set_flash('info', $left ? 'Nothing could be tidied without a decision from you.' : 'There was nothing left to tidy.');
    if ($failed) set_flash('danger', $failed . ' could not be tidied and was left as it was. The reason is in the server error log.');
    redirect('duplicates.php');
}

// Each person with more than one entry, and what clearing them would do (tried, then undone)
$clusters = find_person_clusters($pdo);
$clearable = 0; $clearableEntries = 0;
foreach ($clusters as $i => $c) {
    try { $t = clear_person_cluster($pdo, (int)$c['keep']['person_id'], array_column($c['others'], 'person_id'), true); }
    catch (Throwable $e) { $t = ['merged' => 0, 'left' => array_column($c['others'], 'person_id')]; }
    $clusters[$i]['trial'] = $t;
    if ($t['merged']) { $clearable++; $clearableEntries += $t['merged']; }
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
  <div class="subtitle"><?= help_link('merging') ?> <?= count($clusters) ?> <?= count($clusters) == 1 ? 'person has' : 'people have' ?> more than one entry. The first entry listed for each person is the one kept: claimed, or with the most links.</div></div></div>
<?php show_flash(); ?>

<div class="rel-section">
  <h2><span>People</span> <span class="rel-count"><?= count($clusters) ?></span></h2>
  <?php if (!$clusters): ?><p class="cell-empty">None found.</p><?php endif; ?>
  <?php if ($clearable): ?>
    <form method="POST" style="margin-bottom:.75rem"><?= csrf_field() ?>
      <button class="btn btn-sm btn-secondary">Tidy all (<?= $clearableEntries ?> <?= $clearableEntries == 1 ? 'entry' : 'entries' ?>, <?= $clearable ?> <?= $clearable == 1 ? 'person' : 'people' ?>)</button>
    </form>
  <?php elseif ($clusters): ?>
    <p>Nothing here can be cleared without a decision from you.</p>
  <?php endif; ?>
  <div class="table-wrap"><table class="data-table">
    <tbody>
    <?php foreach ($clusters as $c): $keep = $c['keep']; $t = $c['trial']; $leftIds = array_map('intval', $t['left']); ?>
      <tr class="group-head"><td colspan="3"><strong><?= h($keep['full_name']) ?></strong>
        <span class="cell-meta" style="display:inline"> · <?= h($c['why']) ?> ·
          <?php if (!$leftIds): ?>Tidy all will merge these<?php elseif ($t['merged']): ?>Tidy all will merge some; the rest need your decision<?php else: ?>needs your decision<?php endif; ?></span></td></tr>
      <?php foreach (array_merge([$keep], $c['others']) as $i => $r): ?>
      <tr>
        <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a>
          <span class="cell-meta"><?= h(implode(' · ', array_filter([(string)$r['org_name'], (string)$r['town']]))) ?>
            <?= (!empty($r['org_name']) || !empty($r['town'])) ? ' · ' : '' ?><span class="nowrap"><?= (int)$r['links'] ?> link<?= $r['links'] == 1 ? '' : 's' ?></span><?= $r['claimed'] ? ' · claimed' : '' ?></span></td>
        <td><?php if ($i === 0): ?><strong>Kept</strong>
            <?php elseif (in_array((int)$r['person_id'], $leftIds, true)): ?>Differences to decide
            <?php else: ?>Will be merged into the kept entry, or deleted if it adds nothing<?php endif; ?></td>
        <td><?php if ($i > 0 && in_array((int)$r['person_id'], $leftIds, true)): ?>
            <a class="btn btn-sm btn-secondary" href="merge.php?keep=<?= (int)$keep['person_id'] ?>&amp;remove=<?= (int)$r['person_id'] ?>">Decide the differences</a><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">Entries with different ORCID iDs are never listed together: they are different people. Nothing changes until you press a button.</p>
</div>

<?php
$totalDone = (int)$pdo->query("SELECT COUNT(*) FROM edit_log WHERE entity_type = 'person' AND action = 'merge'")->fetchColumn();
$show = isset($_GET['more']) ? max(0, (int)$_GET['more']) : 0;      // "Show [n] more": 0 means all
$limit = isset($_GET['more']) ? ($show === 0 ? $totalDone : 10 + $show) : 10;
$done = $totalDone ? $pdo->query("SELECT changed_at, before_json FROM edit_log WHERE entity_type = 'person' AND action = 'merge' ORDER BY log_id DESC LIMIT " . max(1, $limit))->fetchAll(PDO::FETCH_ASSOC) : [];
if ($done): ?>
<div class="rel-section">
  <h2><span>Recently tidied</span> <span class="rel-count"><?= count($done) ?> of <?= $totalDone ?></span></h2>
  <div class="table-wrap"><table class="data-table"><tbody>
  <?php foreach ($done as $d): $j = json_decode((string)$d['before_json'], true) ?: []; ?>
    <tr><td class="nowrap"><?= h(substr((string)$d['changed_at'], 0, 16)) ?></td>
        <td><?= h((string)($j['removed']['full_name'] ?? '')) ?> (entry <?= (int)($j['removed']['person_id'] ?? 0) ?>) was merged into <a href="person_detail.php?id=<?= (int)($j['kept']['person_id'] ?? 0) ?>"><?= h((string)($j['kept']['full_name'] ?? '')) ?></a></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if (count($done) < $totalDone): ?>
  <form method="GET" class="inline-form" style="margin-top:.5rem">Show <input type="number" name="more" value="10" min="0" style="width:4.5rem"> more <button class="btn btn-sm btn-secondary">Show</button> <span class="field-hint">0 shows all</span></form>
  <?php endif; ?>
  <p class="field-hint">The change log keeps a full copy of each removed entry.</p>
</div>
<?php endif; ?>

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
