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

/** Who can fix a record: its admins, or "no admin". */
$adminsOf = function (string $kind, int $id) use ($pdo): string {
    if ($kind === 'Organisation') { $sql = 'SELECT COALESCE(p.full_name, u.display_name) FROM user_org_admins a JOIN users u ON u.user_id = a.user_id LEFT JOIN persons p ON p.person_id = u.person_id WHERE a.organisation_id = ?'; }
    elseif ($kind === 'Project')  { $sql = 'SELECT COALESCE(p.full_name, u.display_name) FROM user_project_admins a JOIN users u ON u.user_id = a.user_id LEFT JOIN persons p ON p.person_id = u.person_id WHERE a.project_id = ?'; }
    else return 'superadmins';
    $st = $pdo->prepare($sql); $st->execute([$id]);
    $n = $st->fetchAll(PDO::FETCH_COLUMN);
    return $n ? implode(', ', $n) : 'no admin';
};

// The page asks for a few links at a time, so it never waits long enough to time out
if (isset($_GET['batch'])) {
    $from  = max(0, (int)$_GET['batch']);
    $batch = array_slice($links, $from, 5);
    $mh = curl_multi_init(); $handles = [];
    foreach ($batch as $i => $l) {
        $url = preg_match('#^https?://#i', $l['url']) ? $l['url'] : 'https://' . $l['url'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_RANGE => '0-2047',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SIG-Stakeholder-Database link check)']);
        curl_multi_add_handle($mh, $ch); $handles[$i] = $ch;
    }
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
    $out = [];
    foreach ($handles as $i => $ch) {
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch);
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
        if ($code >= 200 && $code < 400) continue; // working: not shown
        $l = $batch[$i];
        $manual = in_array($code, [401, 403, 405, 429, 999], true);
        $out[] = ['kind' => $l['kind'], 'name' => $l['name'], 'url' => $l['url'],
                  'detail' => $l['detail'] . '?id=' . $l['id'], 'form' => $l['form'] . '?id=' . $l['id'],
                  'admins' => $adminsOf($l['kind'], $l['id']), 'manual' => $manual,
                  'why' => $code ? ($code === 404 ? 'page not found' : 'answered ' . $code) : ($err ? 'no answer' : 'no answer')];
    }
    curl_multi_close($mh);
    header('Content-Type: application/json');
    echo json_encode(['next' => $from + 5 < count($links) ? $from + 5 : null, 'problems' => $out]);
    exit;
}

$pageTitle   = 'Check links';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Check links']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Check links</h1>
  <div class="subtitle">Web addresses on organisations, projects, frameworks and funding schemes that don't work.</div></div></div>

<p id="lc-status">Checking<span id="lc-progress"></span>…</p>
<div class="table-wrap"><table class="data-table" id="lc-table" hidden>
  <thead><tr><th>Record</th><th>Who can fix it</th><th>Address</th><th>Problem</th><th></th></tr></thead>
  <tbody></tbody>
</table></div>
<script>
(function () {
  var total = <?= count($links) ?>, found = 0, tbody = document.querySelector('#lc-table tbody');
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  function step(from) {
    document.getElementById('lc-progress').textContent = ' ' + Math.min(from, total) + ' of ' + total;
    fetch('check_links.php?batch=' + from, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      j.problems.forEach(function (p) {
        found++;
        document.getElementById('lc-table').hidden = false;
        var tr = document.createElement('tr');
        tr.innerHTML = '<td>' + esc(p.kind) + ': <a href="' + esc(p.detail) + '">' + esc(p.name) + '</a></td>' +
          '<td>' + esc(p.admins) + '</td>' +
          '<td><a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.url) + '</a></td>' +
          '<td>' + esc(p.manual ? 'site refused an automatic check: try it yourself' : p.why) + '</td>' +
          '<td><a class="btn btn-sm btn-secondary" href="' + esc(p.form) + '">Fix</a></td>';
        tbody.appendChild(tr);
      });
      if (j.next !== null) step(j.next);
      else document.getElementById('lc-status').textContent = found ? found + ' link' + (found === 1 ? ' needs' : 's need') + ' fixing. Working links aren\'t listed.' : 'All ' + total + ' links work.';
    }).catch(function () { document.getElementById('lc-status').textContent = 'The check stopped part way. Reload the page to try again.'; });
  }
  step(0);
})();
</script>
<?php require 'includes/footer.php'; ?>
