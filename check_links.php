<?php // stakeholders/check_links.php — checks every web address in the database and lists the broken ones (system admins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only system admins can use this page.'); redirect('index.php'); }
$me = current_user();

$sources = [
    'organisation'   => ['organisations',   'organisation_id',   'name', 'website', 'organisation_detail.php',   'organisation_form.php',   'Organisation'],
    'project'        => ['projects',        'project_id',        'name', 'url',     'project_detail.php',        'project_form.php',        'Project'],
    'framework'      => ['frameworks',      'framework_id',      'name', 'url',     'framework_detail.php',      'framework_form.php',      'Framework'],
    'funding_scheme' => ['funding_schemes', 'funding_scheme_id', 'name', 'url',     'funding_scheme_detail.php', 'funding_scheme_form.php', 'Funding scheme'],
];

// Row buttons: "It works", "Use the home page instead", "Remove the link"
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $src = $sources[(string)($_POST['src'] ?? '')] ?? null;
    $id  = (int)($_POST['id'] ?? 0);
    $do  = (string)($_POST['do'] ?? '');
    if ($src && $id) {
        [$table, $pk, , $urlCol] = $src;
        $st = $pdo->prepare("SELECT `$urlCol` FROM `$table` WHERE `$pk` = ?");
        $st->execute([$id]);
        $url = trim((string)$st->fetchColumn());
        $new = null; $msg = '';
        if ($do === 'ok' && $url !== '') {
            $pdo->prepare('INSERT INTO link_checks_ok (url_hash, checked_by) VALUES (?, ?) ON DUPLICATE KEY UPDATE checked_by = VALUES(checked_by), checked_at = NOW()')
                ->execute([hash('sha256', $url), (int)$me['user_id']]);
            $msg = 'Marked as working. It won\'t be listed again unless the address changes.';
        } elseif ($do === 'home') {
            $new = (string)($_POST['home'] ?? '');
            if (!filter_var($new, FILTER_VALIDATE_URL)) $new = null; else $msg = 'Changed to the home page.';
        } elseif ($do === 'remove') {
            $new = '';
            $msg = 'Link removed.';
        }
        if ($new !== null) {
            $pdo->prepare("UPDATE `$table` SET `$urlCol` = ? WHERE `$pk` = ?")->execute([$new === '' ? null : $new, $id]);
            $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, before_json, after_json) VALUES (?,?,?,?,?,?,?)')
                ->execute([(int)$me['user_id'], 'check_links.php', (string)$_POST['src'], $id, 'update', json_encode([$urlCol => $url]), json_encode([$urlCol => $new])]);
        }
        if ($msg) set_flash('success', $msg);
    }
    redirect('check_links.php');
}

$okHashes = [];
try { $okHashes = array_flip($pdo->query('SELECT url_hash FROM link_checks_ok')->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $e) {}
$links = [];
foreach ($sources as $key => [$table, $pk, $nameCol, $urlCol, $detail, $form, $label]) {
    foreach ($pdo->query("SELECT `$pk` AS id, `$nameCol` AS name, `$urlCol` AS url FROM `$table` WHERE `$urlCol` IS NOT NULL AND `$urlCol` <> ''") as $r) {
        if (isset($okHashes[hash('sha256', trim($r['url']))])) continue; // checked by hand and found working
        $links[] = ['src' => $key, 'kind' => $label, 'id' => (int)$r['id'], 'name' => $r['name'], 'url' => trim($r['url']), 'detail' => $detail, 'form' => $form];
    }
}

/** Who can fix a record: its admins, or system admins when it has none of its own. */
$adminsOf = function (string $kind, int $id) use ($pdo): string {
    if ($kind === 'Organisation') { $sql = 'SELECT COALESCE(p.full_name, u.display_name) FROM user_org_admins a JOIN users u ON u.user_id = a.user_id LEFT JOIN persons p ON p.person_id = u.person_id WHERE a.organisation_id = ?'; }
    elseif ($kind === 'Project')  { $sql = 'SELECT COALESCE(p.full_name, u.display_name) FROM user_project_admins a JOIN users u ON u.user_id = a.user_id LEFT JOIN persons p ON p.person_id = u.person_id WHERE a.project_id = ?'; }
    else return 'System admins';
    $st = $pdo->prepare($sql); $st->execute([$id]);
    $n = $st->fetchAll(PDO::FETCH_COLUMN);
    return $n ? implode(', ', $n) : 'System admins (no admin of its own)';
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
    $codes = [];
    foreach ($handles as $i => $ch) { $codes[$i] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    foreach ($batch as $i => $l) {
        $code = $codes[$i] ?? 0;
        if ($code >= 200 && $code < 400) continue; // working: not shown
        if ($code === 404 || $code === 410)                        $why = 'Page not found';
        elseif (in_array($code, [401, 403, 405, 429, 999], true))  $why = 'The site blocks automatic checks: try it yourself';
        elseif ($code >= 500)                                       $why = 'That website had a fault when checked: try again later';
        elseif ($code === 0)                                        $why = 'No answer from the website';
        else                                                        $why = 'Didn\'t work (reply ' . $code . ')';
        // Does the website's home page work? Then offer it instead.
        $home = null;
        $u = parse_url(preg_match('#^https?://#i', $l['url']) ? $l['url'] : 'https://' . $l['url']);
        if (!empty($u['host']) && trim((string)($u['path'] ?? ''), '/') !== '') {
            $hu = ($u['scheme'] ?? 'https') . '://' . $u['host'] . '/';
            $hc = curl_init($hu);
            curl_setopt_array($hc, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_RANGE => '0-2047',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SIG-Stakeholder-Database link check)']);
            curl_exec($hc);
            $hcode = (int)curl_getinfo($hc, CURLINFO_RESPONSE_CODE);
            curl_close($hc);
            if ($hcode >= 200 && $hcode < 400) $home = $hu;
        }
        $words = trim(preg_replace('/[^a-z0-9]+/i', ' ', basename((string)($u['path'] ?? ''))));
        $out[] = ['src' => $l['src'], 'id' => $l['id'], 'kind' => $l['kind'], 'name' => $l['name'], 'url' => $l['url'],
                  'detail' => $l['detail'] . '?id=' . $l['id'], 'form' => $l['form'] . '?id=' . $l['id'],
                  'admins' => $adminsOf($l['kind'], $l['id']), 'why' => $why, 'home' => $home,
                  'search' => 'https://www.google.com/search?q=' . rawurlencode(trim($l['name'] . ' ' . $words))];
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
  <div class="subtitle">Web addresses on organisations, projects, frameworks and funding schemes that don't work. Addresses you mark "It works" aren't checked again unless they change.</div></div></div>
<?php show_flash(); ?>

<p id="lc-status">Checking<span id="lc-progress"></span>…</p>
<div class="table-wrap"><table class="data-table" id="lc-table" hidden>
  <thead><tr><th>Record</th><th>Who can fix it</th><th>Address and problem</th><th>What to do</th></tr></thead>
  <tbody></tbody>
</table></div>
<form method="POST" id="lc-form" hidden><?= csrf_field() ?><input name="src"><input name="id"><input name="do"><input name="home"></form>
<script>
(function () {
  var total = <?= count($links) ?>, found = 0, tbody = document.querySelector('#lc-table tbody'), form = document.getElementById('lc-form');
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  window.lcDo = function (btn, what, ask) {
    if (ask && !confirm(ask)) return;
    form.src.value = btn.dataset.src; form.id.value = btn.dataset.id; form.do.value = what; form.home.value = btn.dataset.home || ''; form.submit();
  };
  function step(from) {
    document.getElementById('lc-progress').textContent = ' ' + Math.min(from, total) + ' of ' + total;
    fetch('check_links.php?batch=' + from, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      j.problems.forEach(function (p) {
        found++;
        document.getElementById('lc-table').hidden = false;
        var tr = document.createElement('tr');
        tr.innerHTML = '<td>' + esc(p.kind) + ': <a href="' + esc(p.detail) + '">' + esc(p.name) + '</a></td>' +
          '<td>' + esc(p.admins) + '</td>' +
          '<td><a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.url) + '</a><br><span class="cell-meta" style="display:inline">' + esc(p.why) + '</span></td>' +
          '<td class="lc-actions">' +
            '<button type="button" class="btn btn-sm btn-secondary" data-src="' + esc(p.src) + '" data-id="' + p.id + '" title="You tried it and it works: stop listing it" onclick="lcDo(this, \'ok\')">It works</button> ' +
            (p.home ? '<button type="button" class="btn btn-sm btn-secondary" data-src="' + esc(p.src) + '" data-id="' + p.id + '" data-home="' + esc(p.home) + '" title="Change the address to ' + esc(p.home) + '" onclick="lcDo(this, \'home\', \'Use the home page instead?\')">Use the home page instead</button> ' : '') +
            '<a class="btn btn-sm btn-ghost" href="' + esc(p.search) + '" target="_blank" rel="noopener" title="Search the web for the right page">Search for it</a> ' +
            '<a class="btn btn-sm btn-ghost" href="' + esc(p.form) + '" title="Open the record to paste in a new address">Fix</a> ' +
            '<button type="button" class="btn btn-sm btn-danger" data-src="' + esc(p.src) + '" data-id="' + p.id + '" title="Blank this address on the record" onclick="lcDo(this, \'remove\', \'Remove this link from the record?\')">Remove the link</button>' +
          '</td>';
        tbody.appendChild(tr);
      });
      if (j.next !== null) step(j.next);
      else document.getElementById('lc-status').textContent = found ? found + ' link' + (found === 1 ? ' needs' : 's need') + ' attention. Working links aren\'t listed.' : 'All ' + total + ' links work.';
    }).catch(function () { document.getElementById('lc-status').textContent = 'The check stopped part way. Reload the page to try again.'; });
  }
  step(0);
})();
</script>
<?php require 'includes/footer.php'; ?>
