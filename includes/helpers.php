<?php // stakeholders/includes/helpers.php
require_once __DIR__ . '/countries.php';

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Build URL for sortable column (toggle asc/desc when same column). */
function sort_url(string $base, string $col, string $currentSort, string $currentOrder, array $params = []): string {
    $params['sort']  = $col;
    $params['order'] = ($currentSort === $col && $currentOrder === 'asc') ? 'desc' : 'asc';
    return $base . '?' . http_build_query(array_filter($params, static function ($v) { return $v !== '' && $v !== null; }));
}

/** Arrow for current sort column (↑ asc, ↓ desc). Returns HTML. */
function sort_arrow(string $col, string $currentSort, string $currentOrder): string {
    if ($currentSort !== $col) return '';
    $arrow = $currentOrder === 'asc' ? '↑' : '↓';
    return '<span class="sort-indicator"> ' . $arrow . '</span>';
}

/**
 * Turn "id:::Name|||id:::Name" (from GROUP_CONCAT) into HTML links.
 * Used for People column (-> person_detail) and Organisations column (-> organisation_detail).
 */
function linked_list_cell(string $encoded, string $base_url, string $id_param = 'id'): string {
    if ($encoded === '' || $encoded === null) return '';
    $out = [];
    foreach (explode('|||', $encoded) as $pair) {
        $parts = explode(':::', $pair, 2);
        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            $out[] = '<a href="' . h($base_url . '?' . $id_param . '=' . (int)$parts[0]) . '">' . h($parts[1]) . '</a>';
        }
    }
    return implode(', ', $out);
}

function flash(string $key): ?string {
    if (!empty($_SESSION[$key])) {
        $msg = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $msg;
    }
    return null;
}

function show_flash(): void {
    // Flash messages may contain user content (e.g. entity names); always escape for HTML output.
    foreach (['success','warning','danger','info','error'] as $type) {
        $msg = flash($type);
        if ($msg) {
            $alertClass = ($type === 'error') ? 'danger' : $type;
            echo '<div class="alert alert-' . $alertClass . '">' . h($msg) . '</div>';
        }
    }
}

function set_flash(string $type, string $msg): void {
    $_SESSION[$type] = $msg;
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

function get_all_organisations(PDO $pdo): array {
    return $pdo->query('
        SELECT organisation_id, name
        FROM organisations
        ORDER BY name ASC
    ')->fetchAll();
}

function get_all_domains(PDO $pdo): array {
    return $pdo->query('
        SELECT domain_id, name
        FROM domains
        ORDER BY name ASC
    ')->fetchAll();
}

function get_all_persons(PDO $pdo): array {
    return $pdo->query('
        SELECT person_id, full_name
        FROM persons
        ORDER BY full_name ASC
    ')->fetchAll();
}

/** Returns one person row or null if not found. */
function get_person_by_id(PDO $pdo, int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM persons WHERE person_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** Returns person row or redirects to $url and exits. Use for detail/edit when id must exist. */
function get_person_or_redirect(PDO $pdo, int $id, string $url = 'persons.php'): array {
    $person = get_person_by_id($pdo, $id);
    if ($person === null) {
        redirect($url);
    }
    return $person;
}

/** Persons list with optional search/country filter and sort; includes GROUP_CONCAT orgs. */
function get_persons_list(PDO $pdo, string $search = '', string $country = '', string $sortBy = 'full_name', string $order = 'asc', int $categoryId = 0): array {
    $params = [];
    $where  = [];
    if ($search !== '') {
        $where[]  = '(p.full_name LIKE ? OR p.title_after LIKE ? OR p.notes LIKE ? OR p.orcid LIKE ? OR p.town LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
    if ($categoryId > 0) {
        $where[]  = 'EXISTS (SELECT 1 FROM person_category_links cl WHERE cl.person_id = p.person_id AND cl.category_id = ?)';
        $params[] = $categoryId;
    }
    if ($country !== '') {
        $where[]  = 'p.country = ?';
        $params[] = $country;
    }
    $allowedSort = ['full_name' => 'COALESCE(NULLIF(p.sort_as, \'\'), p.full_name)', 'preferred_name' => 'p.preferred_name', 'country' => 'p.country', 'town' => 'p.town', 'orgs' => 'orgs'];
    if (!isset($allowedSort[$sortBy])) {
        $sortBy = 'full_name';
    }
    $sortCol = $allowedSort[$sortBy];
    $order   = strtolower($order) === 'desc' ? 'DESC' : 'ASC';
    $sql = 'SELECT p.person_id, p.full_name, p.title_before, p.title_after, p.preferred_name, p.country, p.town, p.orcid, p.photo_file,
                   (SELECT GROUP_CONCAT(CONCAT(c.pin_colour, \'|\', c.name) ORDER BY c.sort_order SEPARATOR \';;\')
                      FROM person_category_links cl JOIN person_categories c ON c.category_id = cl.category_id
                     WHERE cl.person_id = p.person_id) AS cats,
                   GROUP_CONCAT(DISTINCT o.name ORDER BY o.name SEPARATOR \', \') AS orgs,
                   GROUP_CONCAT(DISTINCT CONCAT(o.organisation_id, \':::\', REPLACE(REPLACE(COALESCE(o.name,\'\'), \':::\', \' \'), \'|||\', \' \')) ORDER BY o.name SEPARATOR \'|||\') AS orgs_links
            FROM persons p
            LEFT JOIN person_organisation_roles r ON p.person_id = r.person_id
            LEFT JOIN organisations o ON r.organisation_id = o.organisation_id';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' GROUP BY p.person_id, p.full_name, p.preferred_name, p.sort_as, p.country, p.town, p.orcid, p.photo_file ORDER BY ' . $sortCol . ' ' . $order . ', p.full_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Distinct country values from persons (for dropdowns). */
function get_distinct_countries(PDO $pdo): array {
    $stmt = $pdo->query('
        SELECT DISTINCT country FROM persons
        WHERE country IS NOT NULL AND country <> \'\'
        ORDER BY country
    ');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
}

/** Returns one organisation row or null if not found. */
function get_organisation_by_id(PDO $pdo, int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM organisations WHERE organisation_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** Returns organisation row or redirects to $url and exits. */
function get_organisation_or_redirect(PDO $pdo, int $id, string $url = 'organisations.php'): array {
    $org = get_organisation_by_id($pdo, $id);
    if ($org === null) {
        redirect($url);
    }
    return $org;
}

/** Organisations list with optional search/country filter; includes GROUP_CONCAT people. */
function get_organisations_list(PDO $pdo, string $search = '', string $country = '', string $sortBy = 'name', string $order = 'asc'): array {
    $params = [];
    $where  = [];
    if ($search !== '') {
        $where[]  = '(o.name LIKE ? OR o.notes LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
    if ($country !== '') {
        $where[]  = 'o.country = ?';
        $params[] = $country;
    }
    $sql = 'SELECT o.organisation_id, o.name, o.org_type, o.country,
                   GROUP_CONCAT(DISTINCT p.full_name ORDER BY p.full_name SEPARATOR \', \') AS people,
                   GROUP_CONCAT(DISTINCT CONCAT(p.person_id, \':::\', REPLACE(REPLACE(COALESCE(p.full_name,\'\'), \':::\', \' \'), \'|||\', \' \')) ORDER BY p.full_name SEPARATOR \'|||\') AS people_links
            FROM organisations o
            LEFT JOIN person_organisation_roles r ON o.organisation_id = r.organisation_id
            LEFT JOIN persons p ON r.person_id = p.person_id';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $allowedSort = ['name' => 'o.name', 'org_type' => 'o.org_type', 'country' => 'o.country', 'people' => 'people'];
    if (!isset($allowedSort[$sortBy])) $sortBy = 'name';
    $order = strtolower($order) === 'desc' ? 'DESC' : 'ASC';
    $sql .= ' GROUP BY o.organisation_id, o.name, o.org_type, o.country ORDER BY ' . $allowedSort[$sortBy] . ' ' . $order;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Distinct country values from organisations (for dropdowns). */
function get_distinct_organisation_countries(PDO $pdo): array {
    $stmt = $pdo->query('
        SELECT DISTINCT country FROM organisations
        WHERE country IS NOT NULL AND country <> \'\'
        ORDER BY country
    ');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
}

/** Distinct org_type values from organisations (for dropdowns). */
function get_distinct_org_types(PDO $pdo): array {
    $stmt = $pdo->query('
        SELECT DISTINCT org_type FROM organisations
        WHERE org_type IS NOT NULL AND org_type <> \'\'
        ORDER BY org_type
    ');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
}

/** Returns one project row or null if not found. */
function get_project_by_id(PDO $pdo, int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM projects WHERE project_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** Returns project row with lead org name/id, or null. For detail page. */
function get_project_with_lead_org(PDO $pdo, int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('
        SELECT p.*, o.name AS leadorgname, o.organisation_id AS leadorgid
        FROM projects p
        LEFT JOIN organisations o ON p.lead_org_id = o.organisation_id
        WHERE p.project_id = ?
    ');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** Returns project row (with lead org) or redirects to $url and exits. */
function get_project_or_redirect(PDO $pdo, int $id, string $url = 'projects.php'): array {
    $project = get_project_with_lead_org($pdo, $id);
    if ($project === null) {
        redirect($url);
    }
    return $project;
}

/** Projects list with optional search/type filter; includes lead_org_name. */
function get_projects_list(PDO $pdo, string $search = '', string $type = '', string $sortBy = 'name', string $order = 'asc'): array {
    $params = [];
    $where  = [];
    if ($search !== '') {
        $where[]  = '(p.name LIKE ? OR p.description LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
    if ($type !== '') {
        $where[]  = 'p.project_type = ?';
        $params[] = $type;
    }
    $allowedSort = ['name' => 'p.name', 'acronym' => 'p.acronym', 'project_type' => 'p.project_type', 'lead_org_name' => 'lead_org_name', 'start_year' => 'p.start_year'];
    if (!isset($allowedSort[$sortBy])) $sortBy = 'name';
    $order = strtolower($order) === 'desc' ? 'DESC' : 'ASC';
    $sql = 'SELECT p.project_id, p.name, p.acronym, p.project_type, p.start_year, p.end_year,
                   p.lead_org_id, o.name AS lead_org_name
            FROM projects p
            LEFT JOIN organisations o ON p.lead_org_id = o.organisation_id';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . $allowedSort[$sortBy] . ' ' . $order;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Distinct project_type values from projects (for dropdowns). */
function get_distinct_project_types(PDO $pdo): array {
    $stmt = $pdo->query('
        SELECT DISTINCT project_type FROM projects
        WHERE project_type IS NOT NULL AND project_type <> \'\'
        ORDER BY project_type
    ');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
}

function get_all_projects(PDO $pdo): array {
    return $pdo->query('
        SELECT project_id, name
        FROM projects
        ORDER BY name ASC
    ')->fetchAll();
}

function get_all_funding_schemes(PDO $pdo): array {
    return $pdo->query('
        SELECT funding_scheme_id, name
        FROM funding_schemes
        ORDER BY name ASC
    ')->fetchAll();
}

function entity_domains(PDO $pdo, string $type, int $id): array {
    $stmt = $pdo->prepare('
        SELECT ed.entity_domain_id, d.domain_id, d.name, ed.notes
        FROM entity_domains ed
        JOIN domains d ON ed.domain_id = d.domain_id
        WHERE ed.entity_type = ? AND ed.entity_id = ?
        ORDER BY d.name');
    $stmt->execute([$type, $id]);
    return $stmt->fetchAll();
}

function country_flag(string $country): string { return country_flag_for($country); }

/* ===== ORCID, map locations, categories, photos (added 2026-12-11) ===== */

/** Accepts an iD typed any way (with or without dashes, or as an orcid.org URL); returns 0000-0000-0000-000X or the trimmed input. */
function orcid_normalise(string $s): string {
    $s = strtoupper(trim($s));
    if ($s === '') return '';
    if (preg_match('/(\d{4})-?(\d{4})-?(\d{4})-?(\d{3}[\dX])/', $s, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3] . '-' . $m[4];
    }
    return $s;
}

/** True when the iD has the right shape and its check digit (ISO 7064 11,2) is correct. */
function orcid_valid(string $id): bool {
    if (!preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', $id)) return false;
    $d = str_replace('-', '', $id);
    $total = 0;
    for ($i = 0; $i < 15; $i++) {
        $total = ($total + (int)$d[$i]) * 2;
    }
    $check = (12 - $total % 11) % 11;
    return $d[15] === ($check === 10 ? 'X' : (string)$check);
}

/** GET a URL and decode JSON. Returns null on any failure. */
function http_get_json(string $url, array $headers = [], int $timeout = 6): ?array {
    $headers[] = 'User-Agent: SIG-Stakeholder-Database/1.0 (https://stroke.logicalmodel.net)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) return null;
    } else {
        $ctx  = stream_context_create(['http' => ['timeout' => $timeout, 'header' => implode("\r\n", $headers)]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) return null;
    }
    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

/** Reads a public ORCID record live (nothing is stored). Returns a short summary or null. */
function orcid_public_summary(string $orcid): ?array {
    $rec = http_get_json('https://pub.orcid.org/v3.0/' . rawurlencode($orcid) . '/record', ['Accept: application/json']);
    if (!$rec) return null;
    $person = $rec['person'] ?? [];
    $acts   = $rec['activities-summary'] ?? [];
    $name   = trim(($person['name']['given-names']['value'] ?? '') . ' ' . ($person['name']['family-name']['value'] ?? ''));
    $affs = function (string $section, string $key) use ($acts): array {
        $out = [];
        foreach (($acts[$section]['affiliation-group'] ?? []) as $g) {
            foreach (($g['summaries'] ?? []) as $s) {
                $x = $s[$key] ?? null;
                if (!$x) continue;
                $out[] = [
                    'org'   => $x['organization']['name'] ?? '',
                    'city'  => $x['organization']['address']['city'] ?? '',
                    'role'  => $x['role-title'] ?? '',
                    'dept'  => $x['department-name'] ?? '',
                    'start' => $x['start-date']['year']['value'] ?? '',
                    'end'   => $x['end-date']['year']['value'] ?? '',
                ];
            }
        }
        return $out;
    };
    $works = [];
    foreach (($acts['works']['group'] ?? []) as $g) {
        $w = $g['work-summary'][0] ?? null;
        if (!$w) continue;
        $url = $w['url']['value'] ?? '';
        foreach (($w['external-ids']['external-id'] ?? []) as $e) {
            if (($e['external-id-type'] ?? '') === 'doi') { $url = 'https://doi.org/' . $e['external-id-value']; break; }
        }
        $works[] = [
            'title'   => $w['title']['title']['value'] ?? '',
            'year'    => $w['publication-date']['year']['value'] ?? '',
            'journal' => $w['journal-title']['value'] ?? '',
            'url'     => $url,
        ];
    }
    usort($works, function ($a, $b) { return strcmp((string)$b['year'], (string)$a['year']); });
    return [
        'name'        => $name,
        'bio'         => $person['biography']['content'] ?? '',
        'employments' => $affs('employments', 'employment-summary'),
        'educations'  => $affs('educations', 'education-summary'),
        'works'       => $works,
    ];
}

/** Looks a town up on OpenStreetMap once (when saving). Returns [lat, lon] or null. */
function geocode_town(string $town, string $country = ''): ?array {
    $town = trim($town);
    if ($town === '') return null;
    $vague = ['global', 'world', 'europe', 'international', ''];
    $q = in_array(strtolower(trim($country)), $vague, true) ? $town : $town . ', ' . $country;
    $r = http_get_json('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' . rawurlencode($q), ['Accept-Language: en']);
    if (!$r || empty($r[0]['lat'])) return null;
    return [round((float)$r[0]['lat'], 6), round((float)$r[0]['lon'], 6)];
}

/** Places matching a town name: up to 6, each [label, lat, lon], nearby duplicates dropped. */
function geocode_candidates(string $town, string $country = ''): array {
    $town = trim($town);
    if ($town === '') return [];
    $vague = ['global', 'world', 'europe', 'international', ''];
    $q = in_array(strtolower(trim($country)), $vague, true) ? $town : $town . ', ' . $country;
    $r = http_get_json('https://nominatim.openstreetmap.org/search?format=json&limit=8&featureType=settlement&q=' . rawurlencode($q), ['Accept-Language: en']);
    if (!$r) $r = http_get_json('https://nominatim.openstreetmap.org/search?format=json&limit=8&q=' . rawurlencode($q), ['Accept-Language: en']);
    $out = [];
    foreach ((array)$r as $c) {
        if (empty($c['lat'])) continue;
        $lat = round((float)$c['lat'], 6); $lon = round((float)$c['lon'], 6);
        foreach ($out as $o) if (abs($o[1] - $lat) < 0.2 && abs($o[2] - $lon) < 0.2) continue 2; // same place, another map feature
        $parts = array_map('trim', explode(',', (string)$c['display_name']));
        $label = implode(', ', array_values(array_unique(array_filter([$parts[0] ?? '', $parts[count($parts) - 2] ?? '', end($parts)]))));
        $out[] = [$label, $lat, $lon];
        if (count($out) >= 6) break;
    }
    return $out;
}

/**
 * Works out a record's map position from its town: keeps the old one if the town hasn't changed.
 * $pick: "lat,lon|label" chosen from a list. $choices is filled when several places share the name and the
 * town picker is switched on: the caller then asks which one, and saves nothing yet.
 */
function resolve_location(string &$town, string $country, ?string $oldTown, $oldLat, $oldLon, ?string &$warning, ?string $pick = null, ?array &$choices = null): array {
    $warning = null;
    $choices = null;
    if ($town === '') return [null, null];
    if ($oldTown !== null && $town === $oldTown && $oldLat !== null && $oldLon !== null) return [$oldLat, $oldLon];
    if ($pick && preg_match('/^(-?[\d.]+),(-?[\d.]+)\|(.+)$/s', $pick, $m) && mb_stripos(trim($m[3]), trim(explode(',', $town)[0])) === 0) {
        $town = mb_substr(trim($m[3]), 0, 100);
        return [round((float)$m[1], 6), round((float)$m[2], 6)];
    }
    $cands = geocode_candidates($town, $country);
    if (!$cands) {
        $warning = 'Couldn\'t find "' . $town . '" on the map. The town is saved; check the spelling or add the county or country.';
        return [null, null];
    }
    if (count($cands) > 1 && feature('town_picker')) {
        $choices = $cands;
        return [null, null];
    }
    return [$cands[0][1], $cands[0][2]];
}

/** The list shown when several places share a town's name. */
function render_town_choices(?array $choices): string {
    if (!$choices) return '';
    $out = '<div class="alert alert-warning town-choices"><strong>Several places have that name. Which one?</strong>';
    foreach ($choices as $i => $c) {
        $out .= '<label><input type="radio" name="town_pick" value="' . h($c[1] . ',' . $c[2] . '|' . $c[0]) . '"' . ($i === 0 ? ' checked' : '') . '> ' . h($c[0]) . '</label>';
    }
    return $out . '<span class="field-hint">Then press Save again.</span></div>';
}

function get_person_categories(PDO $pdo): array {
    try {
        return $pdo->query('SELECT category_id, name, pin_colour, self_only FROM person_categories ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return $pdo->query('SELECT category_id, name, pin_colour, 0 AS self_only FROM person_categories ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
    }
}

function get_person_category_ids(PDO $pdo, int $personId): array {
    $stmt = $pdo->prepare('SELECT category_id FROM person_category_links WHERE person_id = ?');
    $stmt->execute([$personId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function person_categories_for(PDO $pdo, int $personId): array {
    $stmt = $pdo->prepare('SELECT c.category_id, c.name, c.pin_colour FROM person_category_links l
                           JOIN person_categories c ON c.category_id = l.category_id
                           WHERE l.person_id = ? ORDER BY c.sort_order, c.name');
    $stmt->execute([$personId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function set_person_categories(PDO $pdo, int $personId, array $ids): void {
    $pdo->prepare('DELETE FROM person_category_links WHERE person_id = ?')->execute([$personId]);
    $ins = $pdo->prepare('INSERT IGNORE INTO person_category_links (person_id, category_id) VALUES (?, ?)');
    foreach (array_unique(array_map('intval', $ids)) as $cid) {
        if ($cid > 0) $ins->execute([$personId, $cid]);
    }
}

/** Small coloured label for a category. */
function category_chip(array $c): string {
    return '<span class="cat-chip"><span class="cat-dot" style="background:' . h($c['pin_colour']) . '"></span>' . h($c['name']) . '</span>';
}

function photo_dir(): string {
    return dirname(__DIR__) . '/uploads/photos';
}

function photo_url(?string $file): ?string {
    if (!$file) return null;
    $path = photo_dir() . '/' . $file;
    $v = is_file($path) ? filemtime($path) : 0;
    return '/stakeholders/photo.php?f=' . rawurlencode($file) . '&v=' . $v;
}

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last  = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

/** Photo if there is one, otherwise initials in a circle. */
function person_avatar(array $p, int $size = 64): string {
    $url = photo_url($p['photo_file'] ?? null);
    $style = 'width:' . $size . 'px;height:' . $size . 'px;font-size:' . round($size * 0.36) . 'px';
    if ($url) {
        return '<img class="avatar" src="' . h($url) . '" alt="" style="' . $style . '">';
    }
    return '<span class="avatar avatar-initials" style="' . $style . '">' . h(initials($p['full_name'] ?? '')) . '</span>';
}

/** Saves an uploaded photo as uploads/photos/person_ID.ext. Returns the file name, or null (with $error set on failure). */
function save_person_photo(int $personId, array $file, ?string &$error): ?string {
    $error = null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK)         { $error = 'The photo didn\'t upload. Try again.'; return null; }
    if ($file['size'] > 5 * 1024 * 1024)          { $error = 'The photo must be under 5 MB.'; return null; }
    $info  = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $ext   = $types[$info[2] ?? 0] ?? null;
    if (!$ext)                                    { $error = 'The photo must be a JPEG, PNG or WebP image.'; return null; }
    $dir = photo_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) { $error = 'Couldn\'t create the photos folder.'; return null; }
    delete_person_photo($personId);
    $name = 'person_' . $personId . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) { $error = 'Couldn\'t save the photo.'; return null; }
    return $name;
}

function delete_person_photo(int $personId): void {
    foreach (glob(photo_dir() . '/person_' . $personId . '.*') ?: [] as $old) {
        @unlink($old);
    }
}

/* ---------- Names: "sort as" ---------- */

/**
 * Best guess at how a name sorts alphabetically. The full name is always kept exactly as written;
 * this is only for ordering, and people can correct it on the entry.
 * For example "Dr Frederike van Wijck" sorts as "Wijck, Frederike van"; "Zhang Wei" stays "Zhang Wei" (family name first).
 */
function name_sort_key(string $full): string {
    $n = trim(preg_replace('/\s+/u', ' ', $full));
    if ($n === '') return '';
    $n = trim(preg_replace('/,.*$/u', '', $n)); // ", PhD" and the like
    $t = explode(' ', $n);
    $titles = ['dr', 'dr.', 'prof', 'prof.', 'professor', 'mr', 'mr.', 'mrs', 'mrs.', 'ms', 'ms.', 'miss', 'mx', 'sir', 'dame', 'rev', 'revd', 'lady', 'lord'];
    while (count($t) > 1 && in_array(mb_strtolower($t[0]), $titles, true)) array_shift($t);
    $post = '/^(phd|md|mbe|obe|cbe|frcp|frcs|mrcp|msc|bsc|ba|ma|rn|frse|fmedsci|dphil|mbbs|mbchb|jr|jr\.|sr|sr\.|ii|iii)$/i';
    while (count($t) > 1 && preg_match($post, end($t))) array_pop($t);
    if (count($t) === 1) return $t[0];
    // Family name first (common Chinese family names, two-part names only)
    $cn = ['zhang','wang','li','liu','chen','yang','huang','zhao','zhou','wu','xu','sun','zhu','hu','guo','he','gao','lin','luo','zheng','liang','xie','song','tang','han','feng','deng','cao','peng','zeng','xiao','tian','dong','pan','yuan','cai','jiang','du','ye','cheng','su','ding','ren','shen','yao'];
    if (count($t) === 2 && in_array(mb_strtolower($t[0]), $cn, true) && !in_array(mb_strtolower($t[1]), $cn, true)) return implode(' ', $t);
    $particles = ['van','von','de','da','di','du','del','della','der','den','la','le','ten','ter','bin','binti','al','el','dos','das','do','af','av'];
    $last  = array_pop($t);
    $parts = [];
    while (count($t) > 1 && in_array(mb_strtolower(end($t)), $particles, true)) array_unshift($parts, array_pop($t));
    return $last . ', ' . implode(' ', array_merge($t, $parts));
}

/** Fills "sort as" for any entry that hasn't got one yet. */
function fill_missing_sort_keys(PDO $pdo): void {
    try {
        $rows = $pdo->query("SELECT person_id, full_name FROM persons WHERE sort_as IS NULL OR sort_as = ''")->fetchAll(PDO::FETCH_ASSOC);
        $up = $pdo->prepare('UPDATE persons SET sort_as = ? WHERE person_id = ?');
        foreach ($rows as $r) $up->execute([name_sort_key((string)$r['full_name']), (int)$r['person_id']]);
    } catch (Throwable $e) { /* column not added yet */ }
}

/* ===== Sign-in and permissions (added 2026-12-12) ===== */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ownership.php';
require_once __DIR__ . '/add_check.php';
require_once __DIR__ . '/sitepass.php';
require_once __DIR__ . '/remember.php';
if (isset($pdo) && $pdo instanceof PDO && !defined('AUTH_NO_GUARD')) {
    remember_restore($pdo);
    site_password_gate();
    auth_guard($pdo);
    // Viewing pages: hide edit links and delete buttons the viewer can't use
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && auth_enforced()) {
        ob_start('auth_filter_output');
    }
}

/* ===== R48: long lists open on the latest 10, with "Show [10] more" (added 2026-12-13) ===== */

/** How many rows list $key shows. Default 10. A submitted "Show [n] more" gives the number already shown plus n; 0 shows all. */
function more_limit(string $key): int {
    $m = isset($_GET[$key . '_more']) ? (int)$_GET[$key . '_more'] : null;
    if ($m === null) return 10;
    if ($m <= 0) return PHP_INT_MAX;
    return max(10, (int)($_GET[$key . '_from'] ?? 10)) + $m;
}

/** The "Show [10] more" control for list $key, which has shown $shown of $total rows. Other lists on the page keep their state. */
function more_form(string $key, int $shown, int $total): string {
    if ($shown >= $total) return '';
    $hid = '';
    foreach ($_GET as $k => $v) if (is_scalar($v) && strpos((string)$k, $key . '_') !== 0) $hid .= '<input type="hidden" name="' . h((string)$k) . '" value="' . h((string)$v) . '">';
    return '<form method="GET" action="#' . h($key) . '" class="inline-form" style="margin-top:.5rem">' . $hid
        . '<input type="hidden" name="' . h($key) . '_from" value="' . $shown . '">Show <input type="number" name="' . h($key) . '_more" value="10" min="0" style="width:4.5rem" title="How many more to show. 0 shows them all."> more '
        . '<button class="btn btn-sm btn-secondary">Show</button> <span class="field-hint">' . $shown . ' of ' . $total . ' shown. 0 shows all.</span></form>';
}

/** The name as people write it: titles before, name, then qualifications and honours after. */
function person_title_name(array $p): string {
    $b = trim((string)($p['title_before'] ?? '')); $a = trim((string)($p['title_after'] ?? ''));
    return trim($b . ' ' . (string)$p['full_name']) . ($a !== '' ? ', ' . $a : '');
}

/** "2021 to 2024", "from 2021", "to 2024", or "" when neither year is known. */
function funding_years($start, $end): string {
    $s = $start ? (string)(int)$start : ''; $e = $end ? (string)(int)$end : '';
    if ($s !== '' && $e !== '') return $s . ' to ' . $e;
    if ($s !== '') return 'from ' . $s;
    return $e !== '' ? 'to ' . $e : '';
}

/** Record how an entry started: finds or creates the source, then links it. */
function add_person_source(PDO $pdo, int $personId, string $citation, string $type, ?string $note = null): void {
    $st = $pdo->prepare('SELECT source_id FROM sources WHERE citation = ? LIMIT 1'); $st->execute([$citation]);
    $sid = (int)$st->fetchColumn();
    if (!$sid) { $pdo->prepare('INSERT INTO sources (citation, source_type) VALUES (?, ?)')->execute([$citation, $type]); $sid = (int)$pdo->lastInsertId(); }
    $pdo->prepare("INSERT INTO entity_sources (entity_type, entity_id, source_id, notes) SELECT 'person', ?, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM entity_sources WHERE entity_type = 'person' AND entity_id = ? AND source_id = ?)")
        ->execute([$personId, $sid, $note, $personId, $sid]);
}
function source_public(): string { return 'Public information found online, such as institution staff pages and published papers'; }
function source_self(): string   { return 'Provided by the person when they signed up'; }

