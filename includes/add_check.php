<?php
// stakeholders/includes/add_check.php — the one search-first step used by every Add button (person, organisation, project).
//
// You type the name, matching entries are listed, and only if the one you want is not there do you carry on to the form.
// Names are matched with the same rules as the Possible duplicates page, plus "contains what you typed".

function add_norm(string $s): string {
    $s = mb_strtolower(trim($s));
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if ($t !== false && $t !== '') $s = $t;
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
}

/** Is typed name $a possibly the same person as $b? Uses the duplicates rules on names that have a family name and given name. */
function add_person_name_matches(string $typed, string $other, string $preferred = ''): bool {
    $nt = add_norm($typed);
    $no = add_norm($other);
    if ($nt === '' || $no === '') return false;
    if ($nt === $no) return true;
    if (mb_strlen($nt) >= 3 && (strpos($no, $nt) !== false || ($preferred !== '' && strpos(add_norm($preferred), $nt) !== false))) return true;
    $ka = add_norm(name_sort_key($typed));
    $kb = add_norm(name_sort_key($other));
    if ($ka !== '' && $ka === $kb) return true;
    $pa = explode(' ', $ka);
    $pb = explode(' ', $kb);
    if (count($pa) >= 2 && count($pb) >= 2 && $pa[0] === $pb[0] && $pa[1][0] === $pb[1][0]) return true;   // same family name and first initial
    // Family names up to two letters apart, same first letter, given names that start alike
    $sa = name_sort_key($typed); $sb = name_sort_key($other);
    if (strpos($sa, ',') !== false && strpos($sb, ',') !== false) {
        [$fa, $ga] = array_map('add_norm', explode(',', $sa, 2));
        [$fb, $gb] = array_map('add_norm', explode(',', $sb, 2));
        $fa = str_replace(' ', '', $fa); $fb = str_replace(' ', '', $fb);
        $ga = preg_replace('/\s.*$/', '', $ga); $gb = preg_replace('/\s.*$/', '', $gb);
        if (strlen($fa) >= 5 && strlen($fb) >= 5 && $ga !== '' && $gb !== '' && $fa[0] === $fb[0] && levenshtein($fa, $fb) <= 2 && substr($ga, 0, 3) === substr($gb, 0, 3)) return true;
    }
    return false;
}

/** Entries that may be the one being typed. Each: [url, label, detail]. At most 12. */
function add_matches(PDO $pdo, string $kind, string $typed): array {
    $typed = trim($typed);
    if (mb_strlen($typed) < 2) return [];
    $nt = add_norm($typed);
    $out = [];
    if ($kind === 'person') {
        $rows = $pdo->query("SELECT p.person_id, p.full_name, p.preferred_name, p.town,
                (SELECT o.name FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = p.person_id ORDER BY r.person_org_role_id LIMIT 1) AS org_name
                FROM persons p ORDER BY COALESCE(NULLIF(p.sort_as, ''), p.full_name)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            if (!add_person_name_matches($typed, (string)$r['full_name'], (string)($r['preferred_name'] ?? ''))) continue;
            $out[] = ['person_detail.php?id=' . (int)$r['person_id'], (string)$r['full_name'], trim(implode(' · ', array_filter([(string)$r['org_name'], (string)$r['town']])))];
        }
    } else {
        $isOrg = $kind === 'organisation';
        $sql = $isOrg
            ? 'SELECT organisation_id AS id, name, NULL AS alt, CONCAT_WS(" · ", org_type, country) AS detail FROM organisations ORDER BY name'
            : 'SELECT project_id AS id, name, acronym AS alt, CONCAT_WS(" · ", project_type) AS detail FROM projects ORDER BY name';
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $names = array_filter([add_norm((string)$r['name']), add_norm((string)($r['alt'] ?? ''))]);
            $hit = false;
            foreach ($names as $n) {
                if ($n === $nt || (mb_strlen($nt) >= 3 && strpos($n, $nt) !== false) || (mb_strlen($nt) >= 5 && strpos($nt, $n) !== false && mb_strlen($n) >= 5)
                    || (strlen($n) >= 5 && strlen($nt) >= 5 && levenshtein($n, $nt) <= 2)) { $hit = true; break; }
            }
            if ($hit) $out[] = [($isOrg ? 'organisation_detail.php?id=' : 'project_detail.php?id=') . (int)$r['id'], (string)$r['name'], (string)($r['detail'] ?? '')];
        }
    }
    // Exact name first
    usort($out, function ($a, $b) use ($nt) { return [add_norm($a[1]) === $nt ? 0 : 1] <=> [add_norm($b[1]) === $nt ? 0 : 1]; });
    return array_slice($out, 0, 12);
}

function add_kind_words(string $kind): array {
    return ['person' => ['person', 'people', 'person_form.php', 'Add a person'],
            'organisation' => ['organisation', 'organisations', 'organisation_form.php', 'Add an organisation'],
            'project' => ['project', 'projects', 'project_form.php', 'Add a project']][$kind];
}

/** The list of matches and the carry-on button, as one block of HTML. */
function add_matches_html(PDO $pdo, string $kind, string $typed): string {
    [$one, $many, $form] = add_kind_words($kind);
    $typed = trim($typed);
    if ($typed === '') return '<p class="field-hint">Type the name. Entries already in the database that could be the same appear here.</p>';
    $m = add_matches($pdo, $kind, $typed);
    $out = '';
    if ($m) {
        $out .= '<p><strong>Already in the database</strong> (open one if it is the ' . $one . ' you mean):</p><ul class="add-matches">';
        foreach ($m as $r) $out .= '<li><a href="' . h($r[0]) . '">' . h($r[1]) . '</a>' . ($r[2] !== '' ? ' <span class="cell-meta" style="display:inline">' . h($r[2]) . '</span>' : '') . '</li>';
        $out .= '</ul>';
    } else {
        $out .= '<p>Nothing like that is in the database yet.</p>';
    }
    $out .= '<p><a class="btn btn-primary" href="' . h($form . '?checked=1&name=' . rawurlencode($typed)) . '">' . ($m ? 'None of these: add ' : 'Add ') . '&ldquo;' . h($typed) . '&rdquo;</a></p>';
    return $out;
}

/** True when an Add form has been opened without going through the search step. */
function add_check_needed(): bool {
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_GET['checked']);
}
