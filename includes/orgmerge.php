<?php // stakeholders/includes/orgmerge.php — merging two entries for the same organisation (added 2026-12-13). Built like the people merge in claims.php.

function org_merge_fields(): array {
    return ['name' => 'Name', 'org_type' => 'Type', 'country' => 'Country', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address', 'website' => 'Website'];
}
function org_row(PDO $pdo, int $id): ?array {
    if ($id <= 0) return null;
    $s = $pdo->prepare('SELECT * FROM organisations WHERE organisation_id = ?'); $s->execute([$id]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** What merging organisation $remove into $keep would do. status: identical, auto or clash. */
function plan_org_merge(PDO $pdo, int $keep, int $remove): array {
    $k = org_row($pdo, $keep); $r = org_row($pdo, $remove);
    if (!$k || !$r || $keep === $remove) throw new RuntimeException('Those entries can\'t be merged.');
    $plan = ['k' => $k, 'r' => $r, 'fields' => [], 'roles' => [], 'clashes' => 0, 'something' => false];
    $state = function ($kv, $rv): string {
        if (merge_blank($kv) && merge_blank($rv)) return 'same';
        if (merge_blank($kv)) return 'fill';
        if (merge_blank($rv)) return 'same';
        return merge_same($kv, $rv) ? 'same' : 'clash';
    };
    $add = function (string $key, string $label, $kv, $rv, string $st, bool $own) use (&$plan) {
        $plan['fields'][$key] = ['label' => $label, 'k' => $kv, 'r' => $rv, 'state' => $st, 'own' => $own];
        if ($st === 'clash') $plan['clashes']++;
        if ($st === 'fill' || $st === 'join') $plan['something'] = true;
    };
    foreach (org_merge_fields() as $f => $label) $add($f, $label, $k[$f], $r[$f], $state($k[$f], $r[$f]), true);
    $add('town', 'Town', $k['town'], $r['town'], $state($k['town'], $r['town']), false);
    $kn = trim((string)$k['notes']); $rn = trim((string)$r['notes']);
    $nst = 'same'; $joined = $kn;
    if ($rn !== '' && $kn === '') { $nst = 'fill'; $joined = $rn; }
    elseif ($rn !== '' && !merge_same($kn, $rn) && mb_stripos($kn, $rn) === false) { $nst = 'join'; $joined = (mb_stripos($rn, $kn) !== false) ? $rn : $kn . "\n\n" . $rn; }
    $plan['notes'] = $joined;
    $add('notes', 'Notes', $kn, $rn, $nst, false);

    // People linked to it: the same person with the same role is kept once; anything else moves across
    $kr = $pdo->prepare('SELECT * FROM person_organisation_roles WHERE organisation_id = ?'); $kr->execute([$keep]); $kroles = $kr->fetchAll(PDO::FETCH_ASSOC);
    $rr = $pdo->prepare('SELECT r.*, p.full_name FROM person_organisation_roles r JOIN persons p ON p.person_id = r.person_id WHERE r.organisation_id = ?'); $rr->execute([$remove]);
    foreach ($rr->fetchAll(PDO::FETCH_ASSOC) as $role) {
        $match = null;
        foreach ($kroles as $kx) if ((int)$kx['person_id'] === (int)$role['person_id'] && merge_same($kx['role_title'], $role['role_title'])) { $match = $kx; break; }
        if ($match) $st = 'drop'; else { $st = 'move'; $plan['something'] = true; }
        $plan['roles'][] = ['id' => (int)$role['person_org_role_id'], 'kid' => $match ? (int)$match['person_org_role_id'] : null, 'state' => $st,
                            'text' => $role['full_name'] . (merge_blank($role['role_title']) ? '' : ', ' . $role['role_title'])];
    }
    $q = function (string $sql, array $a) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($a); return (int)$s->fetchColumn(); };
    foreach ([['projects', 'lead_org_id'], ['frameworks', 'owner_org_id'], ['funding_schemes', 'funder_org_id']] as [$t, $c]) if ($q("SELECT COUNT(*) FROM $t WHERE $c = ?", [$remove])) $plan['something'] = true;
    if ($q("SELECT COUNT(*) FROM entity_domains WHERE entity_type = 'organisation' AND entity_id = ?", [$remove])) $plan['something'] = true;
    if ($q("SELECT COUNT(*) FROM entity_sources WHERE entity_type = 'organisation' AND entity_id = ?", [$remove])) $plan['something'] = true;
    if ($q('SELECT COUNT(*) FROM user_org_admins WHERE organisation_id = ?', [$remove])) $plan['something'] = true;
    $plan['status'] = $plan['clashes'] ? 'clash' : ($plan['something'] ? 'auto' : 'identical');
    return $plan;
}

function org_merge_missing(array $plan, array $choices): array {
    $missing = [];
    foreach ($plan['fields'] as $key => $f) {
        if ($f['state'] !== 'clash') continue;
        $c = $choices['f_' . $key] ?? '';
        if (!in_array($c, ['keep', 'remove'], true) && !($c === 'own' && $f['own'])) $missing[] = $key;
    }
    return $missing;
}

/** Merges $remove into $keep, moves every link, logs both as they were, deletes $remove. Throws on failure (nothing changes). */
function apply_org_merge(PDO $pdo, int $keep, int $remove, array $choices, string $page): void {
    $plan = plan_org_merge($pdo, $keep, $remove);
    $k = $plan['k']; $r = $plan['r'];
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    try {
        $set = []; $vals = [];
        foreach ($plan['fields'] as $key => $f) {
            if ($key === 'notes') continue;
            $take = null; $ownText = null;
            if ($f['state'] === 'fill') $take = 'remove';
            elseif ($f['state'] === 'clash') { $c = $choices['f_' . $key] ?? 'keep'; if ($c === 'remove') $take = 'remove'; elseif ($c === 'own' && $f['own']) { $take = 'own'; $ownText = trim((string)($choices['own_' . $key] ?? '')); } }
            if ($take === null) continue;
            if ($key === 'town') {
                $set[] = 'town = ?'; $vals[] = merge_blank($r['town']) ? null : $r['town'];
                $set[] = 'latitude = ?'; $vals[] = merge_blank($r['town']) ? null : $r['latitude'];
                $set[] = 'longitude = ?'; $vals[] = merge_blank($r['town']) ? null : $r['longitude'];
                continue;
            }
            $newVal = $take === 'own' ? $ownText : $r[$key];
            if ($key === 'name' && merge_blank($newVal)) continue;
            $set[] = "`$key` = ?"; $vals[] = merge_blank($newVal) ? null : $newVal;
        }
        if (!merge_blank($k['town']) && $k['latitude'] === null && merge_same($k['town'], $r['town']) && $r['latitude'] !== null) {
            $set[] = 'latitude = ?'; $vals[] = $r['latitude']; $set[] = 'longitude = ?'; $vals[] = $r['longitude'];
        }
        $set[] = 'notes = ?'; $vals[] = $plan['notes'] === '' ? null : $plan['notes'];
        $vals[] = $keep;
        $pdo->prepare('UPDATE organisations SET ' . implode(', ', $set) . ' WHERE organisation_id = ?')->execute($vals);

        foreach ($plan['roles'] as $x) {
            if ($x['state'] === 'drop') {
                $pdo->prepare('UPDATE person_organisation_roles k JOIN person_organisation_roles r ON r.person_org_role_id = ? SET k.start_year = COALESCE(k.start_year, r.start_year), k.end_year = COALESCE(k.end_year, r.end_year), k.email = COALESCE(NULLIF(k.email, \'\'), r.email), k.notes = COALESCE(NULLIF(k.notes, \'\'), r.notes) WHERE k.person_org_role_id = ?')->execute([$x['id'], $x['kid']]);
                $pdo->prepare('DELETE FROM person_organisation_roles WHERE person_org_role_id = ?')->execute([$x['id']]);
            } else {
                $pdo->prepare('UPDATE person_organisation_roles SET organisation_id = ? WHERE person_org_role_id = ?')->execute([$keep, $x['id']]);
            }
        }
        $pdo->prepare('UPDATE projects SET lead_org_id = ? WHERE lead_org_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE frameworks SET owner_org_id = ? WHERE owner_org_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE funding_schemes SET funder_org_id = ? WHERE funder_org_id = ?')->execute([$keep, $remove]);
        $pdo->prepare("UPDATE IGNORE entity_domains SET entity_id = ? WHERE entity_type = 'organisation' AND entity_id = ?")->execute([$keep, $remove]);
        $pdo->prepare("DELETE FROM entity_domains WHERE entity_type = 'organisation' AND entity_id = ?")->execute([$remove]);
        $pdo->prepare("UPDATE IGNORE entity_sources SET entity_id = ? WHERE entity_type = 'organisation' AND entity_id = ?")->execute([$keep, $remove]);
        $pdo->prepare("DELETE FROM entity_sources WHERE entity_type = 'organisation' AND entity_id = ?")->execute([$remove]);
        $pdo->prepare('INSERT IGNORE INTO user_org_admins (user_id, organisation_id, granted_by) SELECT user_id, ?, granted_by FROM user_org_admins WHERE organisation_id = ?')->execute([$keep, $remove]);
        $pdo->prepare("UPDATE message_log SET group_id = ? WHERE group_type = 'organisation' AND group_id = ?")->execute([$keep, $remove]);
        $pdo->prepare("UPDATE admin_todos SET scope_id = ? WHERE scope_type = 'organisation' AND scope_id = ?")->execute([$keep, $remove]);

        $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, before_json, after_json) VALUES (?,?,?,?,?,?,?)')
            ->execute([current_user_id() ?: null, $page, 'organisation', $keep, 'merge', json_encode(['kept' => $k, 'removed' => $r], JSON_UNESCAPED_UNICODE), json_encode(org_row($pdo, $keep), JSON_UNESCAPED_UNICODE)]);
        $pdo->prepare('DELETE FROM organisations WHERE organisation_id = ?')->execute([$remove]);
        if ($ownTx) $pdo->commit();
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Organisations with more than one entry. Same shape as find_person_clusters(). */
function find_org_clusters(PDO $pdo): array {
    $norm = function (string $s): string {
        $s = mb_strtolower(trim($s));
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') $s = $t;
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    };
    $rows = $pdo->query('SELECT o.organisation_id, o.name, o.town, o.country,
            (SELECT COUNT(*) FROM person_organisation_roles r WHERE r.organisation_id = o.organisation_id) + (SELECT COUNT(*) FROM projects p WHERE p.lead_org_id = o.organisation_id) AS links
        FROM organisations o ORDER BY o.organisation_id')->fetchAll(PDO::FETCH_ASSOC);
    $groups = [];
    foreach ($rows as $o) {
        $key = trim(preg_replace('/\s+/', ' ', preg_replace('/\b(the|of|and|ltd|limited|plc|inc|uk)\b/', '', $norm((string)$o['name']))));
        if ($key !== '') $groups[$key][] = $o;
    }
    $out = [];
    foreach ($groups as $g) {
        if (count($g) < 2) continue;
        usort($g, function ($a, $b) { return [$b['links'], (int)$a['organisation_id']] <=> [$a['links'], (int)$b['organisation_id']]; });
        $out[] = ['keep' => $g[0], 'others' => array_slice($g, 1), 'why' => 'Same name'];
    }
    usort($out, function ($a, $b) { return mb_strtolower($a['keep']['name']) <=> mb_strtolower($b['keep']['name']); });
    return $out;
}

/** Same idea as clear_person_cluster(): merge what needs no decision; with $dry the run is tried and undone. */
function clear_org_cluster(PDO $pdo, int $keepId, array $otherIds, bool $dry): array {
    $merged = 0; $pending = array_map('intval', $otherIds);
    if ($dry) $pdo->beginTransaction();
    try {
        $ids = $pending; $gone = [];
        for ($i = 0; $i < count($ids); $i++) {
            for ($j = $i + 1; $j < count($ids); $j++) {
                if (isset($gone[$ids[$j]]) || isset($gone[$ids[$i]])) continue;
                if (!org_row($pdo, $ids[$i]) || !org_row($pdo, $ids[$j])) continue;
                if (plan_org_merge($pdo, $ids[$i], $ids[$j])['status'] === 'identical') { apply_org_merge($pdo, $ids[$i], $ids[$j], [], 'duplicates.php'); $gone[$ids[$j]] = 1; $merged++; }
            }
        }
        $pending = array_values(array_filter($pending, function ($id) use ($gone) { return !isset($gone[$id]); }));
        for ($pass = 0; $pass < 3 && $pending; $pass++) {
            $progress = false; $still = [];
            foreach ($pending as $id) {
                if (!org_row($pdo, $id) || !org_row($pdo, $keepId)) continue;
                $plan = plan_org_merge($pdo, $keepId, $id);
                if ($plan['status'] === 'identical' || $plan['status'] === 'auto') { apply_org_merge($pdo, $keepId, $id, [], 'duplicates.php'); $merged++; $progress = true; }
                else $still[] = $id;
            }
            $pending = $still;
            if (!$progress) break;
        }
    } catch (Throwable $e) {
        if ($dry && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    if ($dry && $pdo->inTransaction()) $pdo->rollBack();
    return ['merged' => $merged, 'left' => $pending];
}
