<?php // stakeholders/map.php — people and organisations on an OpenStreetMap map
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

// People: own town if set, otherwise their first organisation that has a map position,
// otherwise the lead organisation of their first project that has one
$people = $pdo->query("
    SELECT p.person_id, p.full_name, p.town, p.orcid, p.photo_file,
           p.latitude AS plat, p.longitude AS plon,
           (SELECT o.latitude  FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id
             WHERE r.person_id = p.person_id AND o.latitude IS NOT NULL ORDER BY r.person_org_role_id LIMIT 1) AS olat,
           (SELECT o.longitude FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id
             WHERE r.person_id = p.person_id AND o.latitude IS NOT NULL ORDER BY r.person_org_role_id LIMIT 1) AS olon,
           (SELECT CONCAT(o.town, ' (via ', o.name, ')') FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id
             WHERE r.person_id = p.person_id AND o.latitude IS NOT NULL ORDER BY r.person_org_role_id LIMIT 1) AS otown,
           (SELECT CONCAT(o.latitude, ',', o.longitude, ',', o.town, ' (via ', j.name, ')') FROM person_project_roles r JOIN projects j ON j.project_id = r.project_id
             JOIN organisations o ON o.organisation_id = j.lead_org_id
             WHERE r.person_id = p.person_id AND o.latitude IS NOT NULL ORDER BY r.person_project_role_id LIMIT 1) AS jpos,
           (SELECT GROUP_CONCAT(DISTINCT r.organisation_id) FROM person_organisation_roles r WHERE r.person_id = p.person_id) AS org_ids,
           (SELECT GROUP_CONCAT(DISTINCT o.name ORDER BY o.name SEPARATOR ', ') FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = p.person_id) AS org_names,
           (SELECT GROUP_CONCAT(DISTINCT r.project_id) FROM person_project_roles r WHERE r.person_id = p.person_id) AS project_ids,
           (SELECT GROUP_CONCAT(cl.category_id ORDER BY c.sort_order) FROM person_category_links cl JOIN person_categories c ON c.category_id = cl.category_id WHERE cl.person_id = p.person_id) AS cat_ids
    FROM persons p
")->fetchAll(PDO::FETCH_ASSOC);

$orgs = $pdo->query("
    SELECT o.organisation_id, o.name, o.org_type, o.town, o.latitude, o.longitude,
           (SELECT COUNT(DISTINCT r.person_id) FROM person_organisation_roles r WHERE r.organisation_id = o.organisation_id) AS people,
           (SELECT GROUP_CONCAT(DISTINCT pr.project_id) FROM projects pr WHERE pr.lead_org_id = o.organisation_id) AS project_ids
    FROM organisations o
")->fetchAll(PDO::FETCH_ASSOC);

$categories = get_person_categories($pdo);
$projects   = $pdo->query('SELECT project_id, name, acronym FROM projects ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

$ids = function ($s) { return $s ? array_map('intval', explode(',', $s)) : []; };

$peopleOut = [];
$unplacedPeople = 0;
foreach ($people as $p) {
    $own   = $p['plat'] !== null;
    $lat   = $own ? $p['plat'] : $p['olat'];
    $lon   = $own ? $p['plon'] : $p['olon'];
    $where = $own ? $p['town'] : $p['otown'];
    if ($lat === null && $p['jpos']) {
        [$lat, $lon, $where] = explode(',', $p['jpos'], 3);
    }
    if ($lat === null) { $unplacedPeople++; continue; }
    $peopleOut[] = [
        'id'    => (int)$p['person_id'],
        'name'  => $p['full_name'],
        'ini'   => initials($p['full_name']),
        'lat'   => (float)$lat,
        'lon'   => (float)$lon,
        'where' => $where,
        'own'   => $own,
        'orcid' => $p['orcid'],
        'photo' => photo_url($p['photo_file']),
        'orgs'  => $ids($p['org_ids']),
        'orgNames' => $p['org_names'],
        'projects' => $ids($p['project_ids']),
        'cats'  => $ids($p['cat_ids']),
    ];
}

$orgsOut = [];
$unplacedOrgs = 0;
foreach ($orgs as $o) {
    if ($o['latitude'] === null) { $unplacedOrgs++; continue; }
    $orgsOut[] = [
        'id'     => (int)$o['organisation_id'],
        'name'   => $o['name'],
        'type'   => $o['org_type'],
        'town'   => $o['town'],
        'lat'    => (float)$o['latitude'],
        'lon'    => (float)$o['longitude'],
        'people' => (int)$o['people'],
        'projects' => $ids($o['project_ids']),
    ];
}

$catsOut = [];
foreach ($categories as $c) {
    $catsOut[] = ['id' => (int)$c['category_id'], 'name' => $c['name'], 'colour' => $c['pin_colour']];
}

$focusPerson = (int)($_GET['person'] ?? 0);
$focusOrg    = (int)($_GET['org'] ?? 0);

$pageTitle   = 'Map';
$breadcrumbs = [['label' => 'Map']];
require 'includes/header.php';
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.Default.css">

<div class="page-header">
  <div>
    <h1>Map</h1>
    <div class="subtitle">
      <?= count($peopleOut) ?> people and <?= count($orgsOut) ?> organisations placed.
      <?= $unplacedPeople ?> people and <?= $unplacedOrgs ?> organisations have no town yet.
      <a href="help.php#map">How the map works</a>
    </div>
  </div>
</div>

<?php
$tick = function (string $id, string $label, array $items, array $checked = []) {
    $out = '<details class="tick-filter" id="' . $id . '"><summary>' . h($label) . ' <span class="tick-count"></span></summary><div class="tick-list">';
    if (count($items) > 12) $out .= '<input type="search" class="form-control tick-search" placeholder="Type to narrow the list">';
    foreach ($items as $v => $t) {
        $out .= '<label><input type="checkbox" value="' . h((string)$v) . '"' . (in_array((string)$v, $checked, true) ? ' checked' : '') . '> ' . h($t) . '</label>';
    }
    return $out . '</div></details>';
};
$projItems = []; foreach ($projects as $pr) $projItems[(int)$pr['project_id']] = $pr['acronym'] ? $pr['acronym'] . ' — ' . $pr['name'] : $pr['name'];
$orgItems  = []; foreach ($orgs as $o) $orgItems[(int)$o['organisation_id']] = $o['name'];
asort($orgItems, SORT_NATURAL | SORT_FLAG_CASE);
$catItems  = []; foreach ($categories as $c) $catItems[(int)$c['category_id']] = $c['name'];
$catItems['none'] = 'No category yet';
?>
<div class="search-panel map-filters">
  <?= $tick('f-project', 'Projects', $projItems) ?>
  <?= $tick('f-org', 'Organisations', $orgItems, $focusOrg ? [(string)$focusOrg] : []) ?>
  <?= $tick('f-cat', 'Categories', $catItems) ?>
  <label class="check-inline"><input type="checkbox" id="f-people" checked> People</label>
  <label class="check-inline"><input type="checkbox" id="f-orgs" checked> Organisations</label>
  <button type="button" id="f-reset" class="btn btn-primary btn-sm" style="display:none">Show everything</button>
  <span id="f-count" class="cell-meta"></span>
</div>

<div class="map-legend">
  <?php foreach ($categories as $c): ?><?= category_chip($c) ?><?php endforeach; ?>
  <span class="cat-chip"><span class="cat-dot" style="background:#878787"></span>No category</span>
  <span class="cat-chip"><span class="cat-dot" style="background:#444;border-radius:2px"></span>Organisation</span>
</div>

<div id="map"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/leaflet.markercluster.js"></script>
<script>
(function () {
  var PEOPLE = <?= json_encode($peopleOut, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var ORGS   = <?= json_encode($orgsOut,   JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var CATS   = <?= json_encode($catsOut,   JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var FOCUS_PERSON = <?= $focusPerson ?>, FOCUS_ORG = <?= $focusOrg ?>;

  var colourOf = {}; CATS.forEach(function (c) { colourOf[c.id] = c.colour; });
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

  var map = L.map('map', { zoomSnap: 0.25, zoomDelta: 0.5, wheelPxPerZoomLevel: 240, wheelDebounceTime: 80 }).setView([54.5, -3], 5);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 18,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
  }).addTo(map);

  var cluster = L.markerClusterGroup({ showCoverageOnHover: false, maxClusterRadius: 45, spiderfyOnMaxZoom: true });
  map.addLayer(cluster);

  function personMarker(p) {
    var col = p.cats.length ? colourOf[p.cats[0]] : '#878787';
    var inner = p.photo ? '' : esc(p.ini);
    var bg = p.photo ? 'background-image:url(' + encodeURI(p.photo) + ');' : '';
    var icon = L.divIcon({ className: '', iconSize: [36, 36], iconAnchor: [18, 18],
      html: '<div class="pin" style="width:36px;height:36px;border-color:' + col + ';' + bg + '">' + inner + '</div>' });
    var cats = p.cats.map(function (id) {
      var c = CATS.filter(function (x) { return x.id === id; })[0];
      return c ? '<span class="cat-chip"><span class="cat-dot" style="background:' + c.colour + '"></span>' + esc(c.name) + '</span>' : '';
    }).join('');
    var html = '<div class="map-popup"><h4><a href="person_detail.php?id=' + p.id + '">' + esc(p.name) + '</a></h4>' +
      (cats ? '<div>' + cats + '</div>' : '') +
      (p.orgNames ? '<p>' + esc(p.orgNames) + '</p>' : '') +
      '<p>' + esc(p.where) + '</p>' +
      (p.orcid ? '<p><a class="orcid-badge" href="https://orcid.org/' + esc(p.orcid) + '" target="_blank" rel="noopener">' + esc(p.orcid) + '</a></p>' : '') +
      '</div>';
    var m = L.marker([p.lat, p.lon], { icon: icon, title: p.name });
    m.bindPopup(html);
    m._rec = p;
    return m;
  }

  function orgMarker(o) {
    var abbr = o.name.replace(/\(.*?\)/g, '').split(/\s+/).filter(function (w) { return /^[A-Z]/.test(w); }).map(function (w) { return w[0]; }).join('').slice(0, 3) || o.name.slice(0, 2);
    var icon = L.divIcon({ className: '', iconSize: [30, 22], iconAnchor: [15, 11],
      html: '<div class="pin-org" style="width:30px;height:22px">' + esc(abbr) + '</div>' });
    var html = '<div class="map-popup"><h4><a href="organisation_detail.php?id=' + o.id + '">' + esc(o.name) + '</a></h4>' +
      (o.type ? '<p>' + esc(o.type) + '</p>' : '') +
      '<p>' + esc(o.town) + ' · ' + o.people + ' ' + (o.people === 1 ? 'person' : 'people') + '</p>' +
      '<p><a href="#" data-org="' + o.id + '" class="show-org-people">Show only this organisation</a></p></div>';
    var m = L.marker([o.lat, o.lon], { icon: icon, title: o.name, zIndexOffset: 500 });
    m.bindPopup(html);
    m._rec = o;
    return m;
  }

  var personMarkers = PEOPLE.map(personMarker);
  var orgMarkers = ORGS.map(orgMarker);

  var fProject = document.getElementById('f-project'), fOrg = document.getElementById('f-org'),
      fCat = document.getElementById('f-cat'), fPeople = document.getElementById('f-people'),
      fOrgs = document.getElementById('f-orgs'), fCount = document.getElementById('f-count'),
      fReset = document.getElementById('f-reset');
  function ticked(box) { return Array.prototype.slice.call(box.querySelectorAll('.tick-list input[type=checkbox]:checked')); }
  function values(box) { return ticked(box).map(function (i) { return i.value; }); }
  function names(box) { return ticked(box).map(function (i) { return i.parentNode.textContent.trim(); }); }
  function setCount(box) { var n = ticked(box).length; box.querySelector('.tick-count').textContent = n ? '(' + n + ')' : ''; }
  function any(list, wanted) { for (var i = 0; i < list.length; i++) if (wanted[list[i]]) return true; return false; }
  function asSet(arr) { var s = {}; arr.forEach(function (v) { s[v] = 1; }); return s; }

  fReset.addEventListener('click', function () {
    [fProject, fOrg, fCat].forEach(function (b) { ticked(b).forEach(function (i) { i.checked = false; }); b.open = false; });
    fPeople.checked = true; fOrgs.checked = true;
    map.closePopup(); apply(false); map.setView([54.5, -3], 5);
  });

  // Either within one filter, all across filters
  function apply(fit) {
    var proj = values(fProject), org = values(fOrg), cat = values(fCat);
    var projS = asSet(proj.map(Number)), orgS = asSet(org.map(Number)), catS = asSet(cat.filter(function (c) { return c !== 'none'; }).map(Number));
    var wantNone = cat.indexOf('none') >= 0;
    var showP = fPeople.checked, showO = fOrgs.checked;
    [fProject, fOrg, fCat].forEach(setCount);
    var keepP = personMarkers.filter(function (m) {
      var p = m._rec;
      if (!showP) return false;
      if (proj.length && !any(p.projects, projS)) return false;
      if (org.length && !any(p.orgs, orgS)) return false;
      if (cat.length && !(any(p.cats, catS) || (wantNone && !p.cats.length))) return false;
      return true;
    });
    var orgsOfPeople = {};
    keepP.forEach(function (m) { m._rec.orgs.forEach(function (id) { orgsOfPeople[id] = 1; }); });
    var keepO = orgMarkers.filter(function (m) {
      var o = m._rec;
      if (!showO) return false;
      if (org.length) return !!orgS[o.id];
      if (proj.length) return any(o.projects, projS) || orgsOfPeople[o.id];
      if (cat.length) return orgsOfPeople[o.id];
      return true;
    });
    cluster.clearLayers();
    cluster.addLayers(keepP.concat(keepO));
    var filtered = proj.length || org.length || cat.length || !showP || !showO;
    fReset.style.display = filtered ? '' : 'none';
    var what = [];
    if (org.length)  what.push(names(fOrg).join(' or '));
    if (proj.length) what.push(names(fProject).join(' or '));
    if (cat.length)  what.push(names(fCat).join(' or '));
    fCount.textContent = (what.length ? 'Showing ' + what.join(', and ') + ': ' : '') +
      keepP.length + ' people, ' + keepO.length + ' organisations';
    if (fit && keepP.length + keepO.length) {
      map.fitBounds(L.featureGroup(keepP.concat(keepO)).getBounds().pad(0.2), { maxZoom: 12 });
    }
  }

  [fProject, fOrg, fCat].forEach(function (box) {
    box.addEventListener('change', function () { apply(true); });
    var q = box.querySelector('.tick-search');
    if (q) q.addEventListener('input', function () {
      var t = q.value.toLowerCase();
      box.querySelectorAll('.tick-list label').forEach(function (l) { l.hidden = t && l.textContent.toLowerCase().indexOf(t) < 0; });
    });
  });
  [fPeople, fOrgs].forEach(function (el) { el.addEventListener('change', function () { apply(true); }); });
  // Close an open filter list when clicking elsewhere
  document.addEventListener('click', function (e) {
    [fProject, fOrg, fCat].forEach(function (b) { if (b.open && !b.contains(e.target)) b.open = false; });
  });

  map.on('popupopen', function (e) {
    var a = e.popup.getElement().querySelector('.show-org-people');
    if (a) a.addEventListener('click', function (ev) {
      ev.preventDefault();
      var id = a.getAttribute('data-org');
      fOrg.querySelectorAll('.tick-list input').forEach(function (i) { i.checked = i.value === id; });
      map.closePopup(); apply(true);
    });
  });

  apply(!!FOCUS_ORG);

  if (FOCUS_PERSON) {
    var pm = personMarkers.filter(function (m) { return m._rec.id === FOCUS_PERSON; })[0];
    if (pm) { cluster.zoomToShowLayer(pm, function () { pm.openPopup(); }); }
  }
})();
</script>

<?php require 'includes/footer.php'; ?>
