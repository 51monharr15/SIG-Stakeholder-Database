<?php // stakeholders/includes/helpers.php

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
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
    foreach (['success','danger','info','error'] as $type) {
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
function get_persons_list(PDO $pdo, string $search = '', string $country = '', string $sortBy = 'full_name', string $order = 'asc'): array {
    $params = [];
    $where  = [];
    if ($search !== '') {
        $where[]  = '(p.full_name LIKE ? OR p.notes LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
    if ($country !== '') {
        $where[]  = 'p.country = ?';
        $params[] = $country;
    }
    $allowedSort = ['full_name' => 'p.full_name', 'preferred_name' => 'p.preferred_name', 'country' => 'p.country', 'orgs' => 'orgs'];
    if (!isset($allowedSort[$sortBy])) {
        $sortBy = 'full_name';
    }
    $sortCol = $allowedSort[$sortBy];
    $order   = strtolower($order) === 'desc' ? 'DESC' : 'ASC';
    $sql = 'SELECT p.person_id, p.full_name, p.preferred_name, p.country,
                   GROUP_CONCAT(DISTINCT o.name ORDER BY o.name SEPARATOR \', \') AS orgs,
                   GROUP_CONCAT(DISTINCT CONCAT(o.organisation_id, \':::\', REPLACE(REPLACE(COALESCE(o.name,\'\'), \':::\', \' \'), \'|||\', \' \')) ORDER BY o.name SEPARATOR \'|||\') AS orgs_links
            FROM persons p
            LEFT JOIN person_organisation_roles r ON p.person_id = r.person_id
            LEFT JOIN organisations o ON r.organisation_id = o.organisation_id';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' GROUP BY p.person_id, p.full_name, p.preferred_name, p.country ORDER BY ' . $sortCol . ' ' . $order;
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

function country_flag(string $country): string {
    $map = [
        'Scotland'         => '🏴󠁧󠁢󠁳󠁣󠁴󠁿',
        'England'          => '🏴󠁧󠁢󠁥󠁮󠁧󠁿',
        'United Kingdom'   => '🇬🇧',
        'Australia'        => '🇦🇺',
        'United States'    => '🇺🇸',
        'Canada'           => '🇨🇦',
        'Ireland'          => '🇮🇪',
        'Sweden'           => '🇸🇪',
        'Norway'           => '🇳🇴',
        'Denmark'          => '🇩🇰',
        'Estonia'          => '🇪🇪',
        'Cyprus'           => '🇨🇾',
        'Global'           => '🌍',
        'Europe'           => '🇪🇺',
        'Northern Ireland' => '🇬🇧',
        'Switzerland'      => '🇨🇭',
        'North Macedonia'  => '🇲🇰',
        'New Zealand'      => '🇳🇿',
    ];
    return $map[$country] ?? '🌐';
}
