<?php // stakeholders/duplicates.php — people with more than one entry, and tidying them (system admins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only system admins can use this page.'); redirect('index.php'); }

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
    $orgsDone = 0; $orgEntries = 0;
    foreach (find_org_clusters($pdo) as $c) {
        try { $r = clear_org_cluster($pdo, (int)$c['keep']['organisation_id'], array_column($c['others'], 'organisation_id'), false); }
        catch (Throwable $e) { error_log('duplicates clear orgs: ' . $e->getMessage()); $failed++; continue; }
        if ($r['merged']) { $orgsDone++; $orgEntries += $r['merged']; }
        if ($r['left']) $left[] = (string)$c['keep']['name'];
    }
    $entries += $orgEntries;
    if ($entries) set_flash('success', 'Tidied ' . $entries . ' duplicate ' . ($entries == 1 ? 'entry' : 'entries') . ' for ' . $people . ' ' . ($people == 1 ? 'person' : 'people') . ($orgsDone ? ' and ' . $orgsDone . ' ' . ($orgsDone == 1 ? 'organisation' : 'organisations') : '') . '. They are listed below under Tidied in the last 24 hours.' . ($left ? ' ' . count($left) . ' still ' . (count($left) == 1 ? 'needs' : 'need') . ' your decision.' : ''));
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

$orgClusters = find_org_clusters($pdo);
$orgClearable = 0; $orgClearableEntries = 0;
foreach ($orgClusters as $i => $c) {
    try { $t = clear_org_cluster($pdo, (int)$c['keep']['organisation_id'], array_column($c['others'], 'organisation_id'), true); }
    catch (Throwable $e) { $t = ['merged' => 0, 'left' => array_column($c['others'], 'organisation_id')]; }
    $orgClusters[$i]['trial'] = $t;
    if ($t['merged']) { $orgClearable++; $orgClearableEntries += $t['merged']; }
}
$allClearable = $clearable + $orgClearable; $allClearableEntries = $clearableEntries + $orgClearableEntries;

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
  <?php if ($allClearable): ?>
    <form method="POST" style="margin-bottom:.75rem"><?= csrf_field() ?>
      <button class="btn btn-sm btn-secondary" title="Merges every duplicate that needs no decision, people and organisations. Anything that clashes is left for you.">Tidy all (<?= $allClearableEntries ?> <?= $allClearableEntries == 1 ? 'entry' : 'entries' ?>)</button>
    </form>
  <?php elseif ($clusters || $orgClusters): ?>
    <p>Nothing here can be cleared without a decision from you.</p>
  <?php endif; ?>
  <div class="table-wrap"><table class="data-table" style="width:auto;max-width:100%">
    <tbody>
    <?php foreach ($clusters as $c): $keep = $c['keep']; $t = $c['trial']; $leftIds = array_map('intval', $t['left']); ?>
      <tr class="group-head"><td colspan="2"><strong><?= h($keep['full_name']) ?></strong>
        <span class="cell-meta" style="display:inline"> · <?= h($c['why']) ?> ·
          <?php if (!$leftIds): ?>Tidy all will merge these<?php elseif ($t['merged']): ?>Tidy all will merge some; the rest need your decision<?php else: ?>needs your decision<?php endif; ?></span></td></tr>
      <?php foreach (array_merge([$keep], $c['others']) as $i => $r): ?>
      <tr>
        <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a>
          <span class="cell-meta"><?= h(implode(' · ', array_filter([(string)$r['org_name'], (string)$r['town']]))) ?>
            <?= (!empty($r['org_name']) || !empty($r['town'])) ? ' · ' : '' ?><span class="nowrap"><?= (int)$r['links'] ?> link<?= $r['links'] == 1 ? '' : 's' ?></span><?= $r['claimed'] ? ' · claimed' : '' ?></span></td>
        <td class="nowrap"><?php if ($i === 0): ?><strong>Kept</strong>
            <?php elseif (in_array((int)$r['person_id'], $leftIds, true)): ?>Differences to decide
              <a class="btn btn-sm btn-secondary" title="Open the two entries side by side and choose what to keep" href="merge.php?keep=<?= (int)$keep['person_id'] ?>&amp;remove=<?= (int)$r['person_id'] ?>">Decide the differences</a>
            <?php else: ?>Will be merged or deleted<?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">Entries with different ORCID iDs are never listed together: they are different people. Nothing changes until you press a button.</p>
</div>

<?php
$done = $pdo->query("SELECT changed_at, entity_type, before_json FROM edit_log WHERE entity_type IN ('person', 'organisation') AND action = 'merge' AND changed_at >= NOW() - INTERVAL 1 DAY ORDER BY log_id DESC")->fetchAll(PDO::FETCH_ASSOC);
if ($done): ?>
<div class="rel-section">
  <h2><span>Tidied in the last 24 hours</span> <span class="rel-count"><?= count($done) ?></span></h2>
  <div class="table-wrap"><table class="data-table"><tbody>
  <?php foreach ($done as $d): $j = json_decode((string)$d['before_json'], true) ?: []; ?>
    <tr><td class="nowrap"><?= h(substr((string)$d['changed_at'], 0, 16)) ?></td>
        <?php $isOrg = $d['entity_type'] === 'organisation'; $nm = $isOrg ? 'name' : 'full_name'; $idk = $isOrg ? 'organisation_id' : 'person_id'; ?>
        <td><?= h((string)($j['removed'][$nm] ?? '')) ?> (entry <?= (int)($j['removed'][$idk] ?? 0) ?>) was merged into <a href="<?= $isOrg ? 'organisation_detail.php' : 'person_detail.php' ?>?id=<?= (int)($j['kept'][$idk] ?? 0) ?>"><?= h((string)($j['kept'][$nm] ?? '')) ?></a></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <p class="field-hint">Older ones drop off this list. The change log keeps a full copy of every removed entry.</p>
</div>
<?php endif; ?>

<div class="rel-section">
  <h2><span>Organisations</span> <span class="rel-count"><?= count($orgClusters) ?></span></h2>
  <?php if (!$orgClusters): ?><p class="cell-empty">None found.</p><?php else: ?>
  <div class="table-wrap"><table class="data-table" style="width:auto;max-width:100%">
    <tbody>
    <?php foreach ($orgClusters as $c): $keep = $c['keep']; $t = $c['trial']; $leftIds = array_map('intval', $t['left']); ?>
      <tr class="group-head"><td colspan="2"><strong><?= h($keep['name']) ?></strong>
        <span class="cell-meta" style="display:inline"> · <?= h($c['why']) ?> ·
          <?php if (!$leftIds): ?>Tidy all will merge these<?php elseif ($t['merged']): ?>Tidy all will merge some; the rest need your decision<?php else: ?>needs your decision<?php endif; ?></span></td></tr>
      <?php foreach (array_merge([$keep], $c['others']) as $i => $o): ?>
      <tr>
        <td><a href="organisation_detail.php?id=<?= (int)$o['organisation_id'] ?>"><?= h($o['name']) ?></a>
          <span class="cell-meta"><?= h(implode(' · ', array_filter([(string)$o['town'], (string)$o['country']]))) ?>
            <?= (!empty($o['town']) || !empty($o['country'])) ? ' · ' : '' ?><span class="nowrap"><?= (int)$o['links'] ?> link<?= $o['links'] == 1 ? '' : 's' ?></span></span></td>
        <td class="nowrap"><?php if ($i === 0): ?><strong>Kept</strong>
            <?php elseif (in_array((int)$o['organisation_id'], $leftIds, true)): ?>Differences to decide
              <a class="btn btn-sm btn-secondary" title="Open the two entries side by side and choose what to keep" href="org_merge.php?keep=<?= (int)$keep['organisation_id'] ?>&amp;remove=<?= (int)$o['organisation_id'] ?>">Decide the differences</a>
            <?php else: ?>Will be merged or deleted<?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
