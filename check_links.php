<?php // stakeholders/check_links.php — checks every web address in the database and lists the broken ones (superadmins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only superadmins can use this page.'); redirect('index.php'); }

$sources = [
    ['organisations',   'organisation_id',   'name', 'website', 'organisation_detail.php', 'organisation_form.php', 'Organisation'],
    ['projects',        'project_id',        'name', 'url',     'project_detail.php',      'project_form.php',      'Project'],
    ['frameworks',      'framework_id',      'name', 'url',     'framework_detail.php',    'framework_form.php',    'Framework'],
    ['funding_schemes', 'funding_scheme_id', 'name', 'url',     'funding_scheme_detail.php', 'funding_scheme_form.php', 'Funding scheme'],
];
$links = [];
foreach ($sources as [$table, $pk, $nameCol, $urlCol, $detail, $form, $label]) {
    foreach ($pdo->query("SELECT `$pk` AS id, `$nameCol` AS name, `$urlCol` AS url FROM `$table` WHERE `$urlCol` IS NOT NULL AND `$urlCol` <> ''") as $r) {
        $links[] = ['kind' => $label, 'id' => (int)$r['id'], 'name' => $r['name'], 'url' => trim($r['url']), 'detail' => $detail, 'form' => $form];
    }
}

$results = null;
if (!empty($_GET['run'])) {
    @set_time_limit(120);
    $results = [];
    // Check up to 10 at a time; each gets 12 seconds
    foreach (array_chunk($links, 10) as $batch) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($batch as $i => $l) {
            $url = preg_match('#^https?://#i', $l['url']) ? $l['url'] : 'https://' . $l['url'];
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => false, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_RANGE => '0-2047',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SIG-Stakeholder-Database link check)',
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$i] = $ch;
        }
        do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
        foreach ($handles as $i => $ch) {
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err  = curl_error($ch);
            $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            $ok = $code >= 200 && $code < 400;
            // Some sites refuse automatic checks (403, 429) but work in a browser: call those "check by hand"
            $state = $ok ? 'ok' : (in_array($code, [401, 403, 405, 429, 999], true) ? 'manual' : 'broken');
            $why = $ok ? 'Works' : ($code ? 'Answered ' . $code . ($code === 404 ? ' (page not found)' : '') : ($err ?: 'No answer'));
            $results[] = $batch[$i] + ['state' => $state, 'why' => $why, 'final' => $final];
        }
        curl_multi_close($mh);
    }
    $order = ['broken' => 0, 'manual' => 1, 'ok' => 2];
    usort($results, function ($a, $b) use ($order) { return [$order[$a['state']], $a['kind'], $a['name']] <=> [$order[$b['state']], $b['kind'], $b['name']]; });
}

$pageTitle   = 'Check links';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Check links']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Check links</h1>
  <div class="subtitle"><?= count($links) ?> web addresses on organisations, projects, frameworks and funding schemes.</div></div></div>

<?php if ($results === null): ?>
  <p>This visits every address and lists any that don't work. It takes up to a minute.</p>
  <p><a class="btn btn-primary" href="check_links.php?run=1" onclick="this.textContent='Checking, please wait…'">Check them now</a></p>
<?php else:
  $bad = count(array_filter($results, function ($r) { return $r['state'] === 'broken'; }));
  $man = count(array_filter($results, function ($r) { return $r['state'] === 'manual'; })); ?>
  <p><strong><?= $bad ?></strong> broken, <strong><?= $man ?></strong> to check by hand (the site refused an automatic check), <?= count($results) - $bad - $man ?> working.
     <a href="check_links.php?run=1">Check again</a></p>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th></th><th>Record</th><th>Address</th><th>Result</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($results as $r): ?>
      <tr>
        <td class="<?= $r['state'] === 'ok' ? 'link-status-ok' : 'link-status-bad' ?>"><?= $r['state'] === 'ok' ? '✓' : ($r['state'] === 'manual' ? '?' : '✗') ?></td>
        <td><?= h($r['kind']) ?>: <a href="<?= h($r['detail']) ?>?id=<?= $r['id'] ?>"><?= h($r['name']) ?></a></td>
        <td><a href="<?= h($r['url']) ?>" target="_blank" rel="noopener"><?= h($r['url']) ?></a></td>
        <td><?= h($r['why']) ?></td>
        <td><?php if ($r['state'] !== 'ok'): ?><a class="btn btn-sm btn-ghost" href="<?= h($r['form']) ?>?id=<?= $r['id'] ?>">Fix</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
