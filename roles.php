<?php // stakeholders/roles.php — every role: people in organisations and on projects, with filters
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$kind     = in_array($_GET['kind'] ?? '', ['organisation', 'project'], true) ? $_GET['kind'] : '';
$personQ  = trim((string)($_GET['person'] ?? ''));
$roleQ    = trim((string)($_GET['role'] ?? ''));
$whereQ   = trim((string)($_GET['in'] ?? ''));
$personId = (int)($_GET['person_id'] ?? 0);

fill_missing_sort_keys($pdo);
$rows = $pdo->query("
    SELECT 'organisation' AS kind, r.person_org_role_id AS role_id, r.role_title, r.start_year, r.end_year,
           p.person_id, p.full_name, COALESCE(NULLIF(p.sort_as, ''), p.full_name) AS sort_name, o.organisation_id AS target_id, o.name AS target_name
    FROM person_organisation_roles r JOIN persons p ON p.person_id = r.person_id JOIN organisations o ON o.organisation_id = r.organisation_id
    UNION ALL
    SELECT 'project', r.person_project_role_id, r.role_title, NULL, NULL,
           p.person_id, p.full_name, COALESCE(NULLIF(p.sort_as, ''), p.full_name), j.project_id, COALESCE(NULLIF(j.acronym, ''), j.name)
    FROM person_project_roles r JOIN persons p ON p.person_id = r.person_id JOIN projects j ON j.project_id = r.project_id
    ORDER BY sort_name, kind, target_name
")->fetchAll(PDO::FETCH_ASSOC);

/** Loose match: every word typed must be found in the text, allowing small spelling differences. */
$loose = function (string $text, string $query): bool {
    if ($query === '') return true;
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    foreach (preg_split('/\s+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) as $q) {
        $hit = false;
        foreach ($words as $w) {
            if (strpos($w, $q) !== false || (mb_strlen($q) >= 4 && levenshtein(substr($w, 0, strlen($q) + 1), $q) <= 1)
                || (mb_strlen($q) >= 4 && metaphone($w) === metaphone($q))) { $hit = true; break; }
        }
        if (!$hit) return false;
    }
    return true;
};

$rows = array_values(array_filter($rows, function ($r) use ($kind, $personQ, $roleQ, $whereQ, $personId, $loose) {
    if ($kind && $r['kind'] !== $kind) return false;
    if ($personId && (int)$r['person_id'] !== $personId) return false;
    if (!$loose($r['full_name'], $personQ)) return false;
    if (!$loose((string)$r['role_title'], $roleQ)) return false;
    if (!$loose($r['target_name'], $whereQ)) return false;
    return true;
}));
$filtered = $kind || $personQ || $roleQ || $whereQ || $personId;

$group = ($_GET['group'] ?? '') === '1';

function role_row(array $r): void {
    $isOrg = $r['kind'] === 'organisation';
    $form  = $isOrg ? 'person_org_role_form.php' : 'person_project_role_form.php';
    $del   = $isOrg ? 'person_org_role_delete.php' : 'person_project_role_delete.php'; ?>
    <tr>
      <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a>
          <a class="cell-meta" style="display:inline" href="roles.php?person_id=<?= (int)$r['person_id'] ?>" title="All of this person's roles">all roles</a></td>
      <td><?= $r['role_title'] !== null && $r['role_title'] !== '' ? h($r['role_title']) : '<span class="cell-empty">—</span>' ?></td>
      <td><a href="<?= $isOrg ? 'organisation_detail.php' : 'project_detail.php' ?>?id=<?= (int)$r['target_id'] ?>"><?= h($r['target_name']) ?></a>
          <span class="cell-meta" style="display:inline"><?= $isOrg ? 'organisation' : 'project' ?></span></td>
      <td><?php $y = array_filter([$r['start_year'], $r['end_year']]); echo $y ? h(implode('–', $y)) : '<span class="cell-empty">—</span>'; ?></td>
      <td class="actions">
        <a href="<?= $form ?>?id=<?= (int)$r['role_id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
        <form method="POST" action="<?= $del ?>" style="display:inline" onsubmit="return confirm('Remove this role?');">
          <input type="hidden" name="id" value="<?= (int)$r['role_id'] ?>">
          <button type="submit" class="btn btn-sm btn-danger">Del</button>
        </form>
      </td>
    </tr>
<?php }

/** Group roles by the key words in their titles. A role appears under every key word it contains; similar spellings share a group. */
function role_groups(array $rows): array {
    $stop = ['of','and','the','for','in','to','a','an','at','on','with','or','as','by','from','&','-','–'];
    $norm = function (string $w): string { return (mb_strlen($w) > 3 && substr($w, -1) === 's' && substr($w, -2) !== 'ss') ? mb_substr($w, 0, -1) : $w; };
    $perRow = []; $freq = []; $shown = [];
    foreach ($rows as $i => $r) {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$r['role_title']), -1, PREG_SPLIT_NO_EMPTY);
        $keys = [];
        foreach ($words as $w) { if (in_array($w, $stop, true) || mb_strlen($w) < 2) continue; $k = $norm($w); $keys[$k] = true; $freq[$k] = ($freq[$k] ?? 0) + 1; $shown[$k][$w] = ($shown[$k][$w] ?? 0) + 1; }
        $perRow[$i] = array_keys($keys);
    }
    arsort($freq);
    $canon = []; $map = [];
    foreach (array_keys($freq) as $k) {
        $hit = null;
        foreach ($canon as $c) { if ($c === $k || (mb_strlen($k) >= 5 && mb_strlen($c) >= 5 && levenshtein($k, $c) <= 1)) { $hit = $c; break; } }
        if ($hit === null) { $canon[] = $k; $hit = $k; }
        $map[$k] = $hit;
    }
    $groups = [];
    foreach ($rows as $i => $r) {
        if (!$perRow[$i]) { $groups['(no title)'][] = $r; continue; }
        $seen = [];
        foreach ($perRow[$i] as $k) {
            $c = $map[$k];
            if (isset($seen[$c])) continue; $seen[$c] = true;
            $s = $shown[$c] ?? [$c => 1]; arsort($s);
            $groups[ucfirst((string)array_key_first($s))][] = $r;
        }
    }
    uksort($groups, function ($a, $b) use ($groups) { return count($groups[$b]) <=> count($groups[$a]) ?: strcasecmp($a, $b); });
    return $groups;
}

$pageTitle   = 'Roles';
$breadcrumbs = [['label' => 'Roles']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Roles</h1>
  <div class="subtitle">Who does what, in organisations and on projects. <?= count($rows) ?> role<?= count($rows) === 1 ? '' : 's' ?><?= $filtered ? ' match' : '' ?>. <?php $q = $_GET; unset($q['group']); if (!$group) $q['group'] = '1'; ?><a href="roles.php<?= $q ? '?' . h(http_build_query($q)) : '' ?>"><?= $group ? 'Show as one list' : 'Group by key words in the title' ?></a></div></div></div>

<form method="GET" class="search-panel">
  <input type="search" name="person" class="form-control input-inline" value="<?= h($personQ) ?>" placeholder="Person, for example Ann">
  <input type="search" name="role" class="form-control input-inline" value="<?= h($roleQ) ?>" placeholder="Role, for example nurse">
  <input type="search" name="in" class="form-control input-inline" value="<?= h($whereQ) ?>" placeholder="Organisation or project">
  <select name="kind">
    <option value="">Organisations and projects</option>
    <option value="organisation" <?= $kind === 'organisation' ? 'selected' : '' ?>>Organisations only</option>
    <option value="project" <?= $kind === 'project' ? 'selected' : '' ?>>Projects only</option>
  </select>
  <?php if ($group): ?><input type="hidden" name="group" value="1"><?php endif; ?>
  <?php if ($personId): ?><input type="hidden" name="person_id" value="<?= $personId ?>"><?php endif; ?>
  <button class="btn btn-secondary btn-sm">Search</button>
  <?php if ($filtered): ?><a href="roles.php" class="btn btn-ghost btn-sm">Clear</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <p class="table-empty">No roles match.</p>
<?php else: ?>
<?php if ($group): foreach (role_groups($rows) as $gname => $grows): ?>
<h3 style="margin:1.2rem 0 .3rem"><?= h($gname) ?> <span class="cell-meta" style="display:inline">(<?= count($grows) ?>)</span></h3>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th>Person</th><th>Role</th><th>In</th><th>Years</th><th></th></tr></thead>
  <tbody><?php foreach ($grows as $r) role_row($r); ?></tbody>
</table></div>
<?php endforeach; else: ?>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th>Person</th><th>Role</th><th>In</th><th>Years</th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $r) role_row($r); ?></tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
