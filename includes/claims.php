<?php // stakeholders/includes/claims.php — merging entries and sending claim links (used by several pages)
require_once __DIR__ . '/orgmerge.php';

function person_row(PDO $pdo, int $id): ?array {
    if ($id <= 0) return null;
    $stmt = $pdo->prepare('SELECT * FROM persons WHERE person_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/* ===== Merging two entries for the same person (rewritten 2026-12-13) =====
 * plan_person_merge() works out, field by field and link by link, what merging would do and what needs a person's decision.
 * apply_person_merge() does it. merge_persons() is the no-questions version used by "Merge into my entry".
 * Rules: identical things are kept once; a value beside a blank is copied across (but asked about if the blank entry
 * has been claimed, because that person may have cleared it on purpose); different values are a clash for a person to
 * choose; entries with different ORCID iDs are different people and are never merged. */

function merge_text_fields(): array {
    return ['full_name' => 'Name', 'title_before' => 'Title before the name', 'title_after' => 'Qualifications and honours', 'preferred_name' => 'Preferred name', 'country' => 'Country', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address'];
}
function merge_blank($v): bool { return $v === null || trim((string)$v) === ''; }
function merge_same($a, $b): bool { return mb_strtolower(trim((string)$a)) === mb_strtolower(trim((string)$b)); }

function person_has_signin(PDO $pdo, int $id): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE person_id = ?'); $s->execute([$id]);
    return (int)$s->fetchColumn() > 0;
}

/** A short description to tell two entries apart without using numbers: name, first organisation, town. */
function person_blurb(PDO $pdo, array $p): string {
    $s = $pdo->prepare('SELECT o.name FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = ? ORDER BY r.person_org_role_id LIMIT 1');
    $s->execute([(int)$p['person_id']]);
    $org = (string)$s->fetchColumn();
    $bits = array_filter([$org, (string)($p['town'] ?? '')]);
    return (string)$p['full_name'] . ($bits ? ' (' . implode(', ', $bits) . ')' : '');
}

function merge_role_years($start, $end): string {
    if (merge_blank($start) && merge_blank($end)) return 'no dates';
    return (merge_blank($start) ? '' : $start) . ' to ' . (merge_blank($end) ? 'now' : $end);
}

/** What merging $remove into $keep would do. status: identical, auto, clash or blocked. */
function plan_person_merge(PDO $pdo, int $keep, int $remove): array {
    $k = person_row($pdo, $keep); $r = person_row($pdo, $remove);
    if (!$k || !$r || $keep === $remove) throw new RuntimeException('Those entries can\'t be merged.');
    $kc = person_has_signin($pdo, $keep); $rc = person_has_signin($pdo, $remove);
    $plan = ['k' => $k, 'r' => $r, 'fields' => [], 'org_roles' => [], 'proj_roles' => [], 'clashes' => 0, 'something' => false,
             'blocked' => (!merge_blank($k['orcid']) && !merge_blank($r['orcid']) && !merge_same($k['orcid'], $r['orcid']))];

    $state = function ($kv, $rv, bool $photo = false) use ($kc, $rc): string {
        if (merge_blank($kv) && merge_blank($rv)) return 'same';
        if (merge_blank($kv)) return $kc ? 'ask' : 'fill';
        if (merge_blank($rv)) return $rc ? 'ask' : 'same';
        if (!$photo && merge_same($kv, $rv)) return 'same';
        return 'clash';
    };
    $add = function (string $key, string $label, $kv, $rv, string $st, bool $own) use (&$plan) {
        $plan['fields'][$key] = ['label' => $label, 'k' => $kv, 'r' => $rv, 'state' => $st, 'own' => $own];
        if ($st === 'clash' || $st === 'ask') $plan['clashes']++;
        if ($st === 'fill' || $st === 'join') $plan['something'] = true;
    };
    foreach (merge_text_fields() as $f => $label) $add($f, $label, $k[$f], $r[$f], $state($k[$f], $r[$f]), true);
    $add('town', 'Town', $k['town'], $r['town'], $state($k['town'], $r['town']), false);
    $add('photo_file', 'Photo', $k['photo_file'], $r['photo_file'], $state($k['photo_file'], $r['photo_file'], true), false);
    // Notes are always joined, never a clash
    $kn = trim((string)$k['notes']); $rn = trim((string)$r['notes']);
    $nst = 'same'; $joined = $kn;
    if ($rn !== '' && $kn === '') { $nst = 'fill'; $joined = $rn; }
    elseif ($rn !== '' && !merge_same($kn, $rn) && mb_stripos($kn, $rn) === false) { $nst = 'join'; $joined = (mb_stripos($rn, $kn) !== false) ? $rn : $kn . "\n\n" . $rn; }
    $plan['notes'] = $joined;
    $add('notes', 'Notes', $kn, $rn, $nst, false);

    // Organisation roles
    $kr = $pdo->prepare('SELECT * FROM person_organisation_roles WHERE person_id = ? ORDER BY person_org_role_id'); $kr->execute([$keep]); $kroles = $kr->fetchAll(PDO::FETCH_ASSOC);
    $rr = $pdo->prepare('SELECT r.*, o.name AS org_name FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = ? ORDER BY r.person_org_role_id'); $rr->execute([$remove]);
    $orgName = $pdo->prepare('SELECT name FROM organisations WHERE organisation_id = ?');
    foreach ($rr->fetchAll(PDO::FETCH_ASSOC) as $role) {
        $match = null;
        foreach ($kroles as $kx) if ((int)$kx['organisation_id'] === (int)$role['organisation_id'] && merge_same($kx['role_title'], $role['role_title'])) { $match = $kx; break; }
        if (!$match) foreach ($kroles as $kx) if ((int)$kx['organisation_id'] === (int)$role['organisation_id']) { $match = $kx; break; }
        $desc = function ($x) use ($role) { return (merge_blank($x['role_title']) ? 'Role' : $x['role_title']) . ' at ' . $role['org_name'] . ', ' . merge_role_years($x['start_year'], $x['end_year']); };
        if (!$match) { $st = 'move'; $plan['something'] = true; }
        else {
            $sameTitle = merge_same($match['role_title'], $role['role_title']);
            $startOk = merge_blank($match['start_year']) || merge_blank($role['start_year']) || (int)$match['start_year'] === (int)$role['start_year'];
            $endOk = (merge_blank($match['end_year']) && merge_blank($role['end_year'])) || (!merge_blank($match['end_year']) && !merge_blank($role['end_year']) && (int)$match['end_year'] === (int)$role['end_year']);
            if ($sameTitle && $startOk && $endOk) $st = 'drop'; else { $st = 'clash'; $plan['clashes']++; }
        }
        $plan['org_roles'][] = ['id' => (int)$role['person_org_role_id'], 'kid' => $match ? (int)$match['person_org_role_id'] : null, 'state' => $st,
                                'k_text' => $match ? $desc($match) : '', 'r_text' => $desc($role)];
    }
    // Project roles (no dates)
    $kp = $pdo->prepare('SELECT * FROM person_project_roles WHERE person_id = ? ORDER BY person_project_role_id'); $kp->execute([$keep]); $kproles = $kp->fetchAll(PDO::FETCH_ASSOC);
    $rp = $pdo->prepare('SELECT r.*, p.name AS project_name FROM person_project_roles r JOIN projects p ON p.project_id = r.project_id WHERE r.person_id = ? ORDER BY r.person_project_role_id'); $rp->execute([$remove]);
    foreach ($rp->fetchAll(PDO::FETCH_ASSOC) as $role) {
        $match = null;
        foreach ($kproles as $kx) if ((int)$kx['project_id'] === (int)$role['project_id'] && merge_same($kx['role_title'], $role['role_title'])) { $match = $kx; break; }
        if (!$match) foreach ($kproles as $kx) if ((int)$kx['project_id'] === (int)$role['project_id']) { $match = $kx; break; }
        $desc = function ($x) use ($role) { return (merge_blank($x['role_title']) ? 'Role' : $x['role_title']) . ' on ' . $role['project_name']; };
        if (!$match) { $st = 'move'; $plan['something'] = true; }
        elseif (merge_same($match['role_title'], $role['role_title'])) $st = 'drop';
        else { $st = 'clash'; $plan['clashes']++; }
        $plan['proj_roles'][] = ['id' => (int)$role['person_project_role_id'], 'kid' => $match ? (int)$match['person_project_role_id'] : null, 'state' => $st,
                                 'k_text' => $match ? $desc($match) : '', 'r_text' => $desc($role)];
    }
    // Other things that would move across: categories, domain tags, sources, sign-in
    $q = function (string $sql, array $a) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($a); return (int)$s->fetchColumn(); };
    if ($q('SELECT COUNT(*) FROM person_category_links c WHERE c.person_id = ? AND c.category_id NOT IN (SELECT category_id FROM person_category_links WHERE person_id = ?)', [$remove, $keep])) $plan['something'] = true;
    if ($q("SELECT COUNT(*) FROM entity_domains d WHERE d.entity_type = 'person' AND d.entity_id = ? AND d.domain_id NOT IN (SELECT domain_id FROM entity_domains WHERE entity_type = 'person' AND entity_id = ?)", [$remove, $keep])) $plan['something'] = true;
    if ($q("SELECT COUNT(*) FROM entity_sources s WHERE s.entity_type = 'person' AND s.entity_id = ? AND s.source_id NOT IN (SELECT source_id FROM entity_sources WHERE entity_type = 'person' AND entity_id = ?)", [$remove, $keep])) $plan['something'] = true;
    if ($rc) $plan['something'] = true;

    $plan['status'] = $plan['blocked'] ? 'blocked' : ($plan['clashes'] ? 'clash' : ($plan['something'] ? 'auto' : 'identical'));
    return $plan;
}

/** Does the person's choice for a clash exist and make sense? Returns the missing keys. */
function merge_missing_choices(array $plan, array $choices): array {
    $missing = [];
    foreach ($plan['fields'] as $key => $f) {
        if ($f['state'] !== 'clash' && $f['state'] !== 'ask') continue;
        $c = $choices['f_' . $key] ?? '';
        if (!in_array($c, ['keep', 'remove'], true) && !($c === 'own' && $f['own'])) $missing[] = $key;
    }
    foreach ($plan['org_roles'] as $x)  if ($x['state'] === 'clash' && !in_array($choices['org_' . $x['id']] ?? '', ['first', 'second', 'both'], true)) $missing[] = 'org_' . $x['id'];
    foreach ($plan['proj_roles'] as $x) if ($x['state'] === 'clash' && !in_array($choices['proj_' . $x['id']] ?? '', ['first', 'second', 'both'], true)) $missing[] = 'proj_' . $x['id'];
    return $missing;
}

/**
 * Merges entry $remove into entry $keep using $choices for anything that clashes (missing choices keep the kept
 * entry's value and keep both roles), moves every link, sign-in and admin right, logs both as they were, then deletes
 * $remove. Throws on failure (nothing changes).
 */
function apply_person_merge(PDO $pdo, int $keep, int $remove, array $choices, string $page): void {
    $plan = plan_person_merge($pdo, $keep, $remove);
    if ($plan['blocked']) throw new RuntimeException('These entries have different ORCID iDs, so they are different people.');
    $k = $plan['k']; $r = $plan['r'];
    $photoOp = null;
    $own = !$pdo->inTransaction(); // false when a trial run (or another caller) already holds a transaction
    if ($own) $pdo->beginTransaction();
    try {
        $set = []; $vals = [];
        $choice = function (string $key, array $f) use ($choices) {
            $c = $choices['f_' . $key] ?? 'keep';
            return ($c === 'own' && !$f['own']) ? 'keep' : $c;
        };
        $nameChanged = false;
        foreach ($plan['fields'] as $key => $f) {
            if ($key === 'notes') continue;
            $take = null; // null: leave the kept entry's value
            $ownText = null;
            if ($f['state'] === 'fill') $take = 'remove';
            elseif ($f['state'] === 'clash' || $f['state'] === 'ask') { $c = $choice($key, $f); if ($c === 'remove') $take = 'remove'; elseif ($c === 'own') { $take = 'own'; $ownText = trim((string)($choices['own_' . $key] ?? '')); } }
            if ($take === null) continue;
            if ($key === 'photo_file') {
                if (merge_blank($r['photo_file'])) { $photoOp = 'blank'; $set[] = 'photo_file = NULL'; }
                else { $photoOp = 'take'; $ext = pathinfo($r['photo_file'], PATHINFO_EXTENSION); $set[] = 'photo_file = ?'; $vals[] = 'person_' . $keep . '.' . $ext; }
                continue;
            }
            if ($key === 'town') {
                $set[] = 'town = ?'; $vals[] = merge_blank($r['town']) ? null : $r['town'];
                $set[] = 'latitude = ?'; $vals[] = merge_blank($r['town']) ? null : $r['latitude'];
                $set[] = 'longitude = ?'; $vals[] = merge_blank($r['town']) ? null : $r['longitude'];
                continue;
            }
            $newVal = $take === 'own' ? $ownText : $r[$key];
            if ($key === 'full_name') {
                if ($newVal === '' || $newVal === null) continue; // a name can't be blanked
                $nameChanged = true;
                $set[] = 'sort_as = ?'; $vals[] = ($take === 'remove' && !merge_blank($r['sort_as'])) ? $r['sort_as'] : name_sort_key((string)$newVal);
            }
            $set[] = "`$key` = ?"; $vals[] = merge_blank($newVal) ? null : $newVal;
        }
        // The kept entry has no map position but the removed one has, for the same town
        if (merge_blank($k['sort_as']) && !$nameChanged && !merge_blank($r['sort_as'])) { $set[] = 'sort_as = ?'; $vals[] = $r['sort_as']; }
        if (!merge_blank($k['town']) && $k['latitude'] === null && merge_same($k['town'], $r['town']) && $r['latitude'] !== null) {
            $set[] = 'latitude = ?'; $vals[] = $r['latitude']; $set[] = 'longitude = ?'; $vals[] = $r['longitude'];
        }
        $pdo->prepare('UPDATE persons SET orcid = NULL WHERE person_id = ?')->execute([$remove]); // ORCID iDs must stay unique
        $set[] = 'orcid = ?'; $vals[] = $k['orcid'] ?: $r['orcid'];
        $set[] = 'notes = ?'; $vals[] = $plan['notes'] === '' ? null : $plan['notes'];
        $vals[] = $keep;
        $pdo->prepare('UPDATE persons SET ' . implode(', ', $set) . ' WHERE person_id = ?')->execute($vals);

        // Organisation roles
        foreach ($plan['org_roles'] as $x) {
            $c = $x['state'] === 'clash' ? ($choices['org_' . $x['id']] ?? 'both') : ($x['state'] === 'drop' ? 'first' : 'move');
            if ($x['state'] === 'drop') {
                // Keep one copy, filling its blanks from the other
                $pdo->prepare('UPDATE person_organisation_roles k JOIN person_organisation_roles r ON r.person_org_role_id = ? SET k.start_year = COALESCE(k.start_year, r.start_year), k.email = COALESCE(NULLIF(k.email, \'\'), r.email), k.notes = COALESCE(NULLIF(k.notes, \'\'), r.notes) WHERE k.person_org_role_id = ?')->execute([$x['id'], $x['kid']]);
                $pdo->prepare('DELETE FROM person_organisation_roles WHERE person_org_role_id = ?')->execute([$x['id']]);
            } elseif ($c === 'first') {
                $pdo->prepare('DELETE FROM person_organisation_roles WHERE person_org_role_id = ?')->execute([$x['id']]);
            } elseif ($c === 'second') {
                $pdo->prepare('DELETE FROM person_organisation_roles WHERE person_org_role_id = ?')->execute([$x['kid']]);
                $pdo->prepare('UPDATE person_organisation_roles SET person_id = ? WHERE person_org_role_id = ?')->execute([$keep, $x['id']]);
            } else {
                $pdo->prepare('UPDATE person_organisation_roles SET person_id = ? WHERE person_org_role_id = ?')->execute([$keep, $x['id']]);
            }
        }
        // Project roles
        foreach ($plan['proj_roles'] as $x) {
            $c = $x['state'] === 'clash' ? ($choices['proj_' . $x['id']] ?? 'both') : ($x['state'] === 'drop' ? 'first' : 'move');
            if ($x['state'] === 'drop') {
                $pdo->prepare('UPDATE person_project_roles k JOIN person_project_roles r ON r.person_project_role_id = ? SET k.email = COALESCE(NULLIF(k.email, \'\'), r.email), k.notes = COALESCE(NULLIF(k.notes, \'\'), r.notes) WHERE k.person_project_role_id = ?')->execute([$x['id'], $x['kid']]);
                $pdo->prepare('DELETE FROM person_project_roles WHERE person_project_role_id = ?')->execute([$x['id']]);
            } elseif ($c === 'first') {
                $pdo->prepare('DELETE FROM person_project_roles WHERE person_project_role_id = ?')->execute([$x['id']]);
            } elseif ($c === 'second') {
                $pdo->prepare('DELETE FROM person_project_roles WHERE person_project_role_id = ?')->execute([$x['kid']]);
                $pdo->prepare('UPDATE person_project_roles SET person_id = ? WHERE person_project_role_id = ?')->execute([$keep, $x['id']]);
            } else {
                $pdo->prepare('UPDATE person_project_roles SET person_id = ? WHERE person_project_role_id = ?')->execute([$keep, $x['id']]);
            }
        }

        $pdo->prepare("UPDATE IGNORE entity_domains SET entity_id = ? WHERE entity_type = 'person' AND entity_id = ?")->execute([$keep, $remove]);
        $pdo->prepare("DELETE FROM entity_domains WHERE entity_type = 'person' AND entity_id = ?")->execute([$remove]);
        $pdo->prepare("UPDATE IGNORE entity_sources SET entity_id = ? WHERE entity_type = 'person' AND entity_id = ?")->execute([$keep, $remove]);
        $pdo->prepare("DELETE FROM entity_sources WHERE entity_type = 'person' AND entity_id = ?")->execute([$remove]);
        $pdo->prepare('INSERT IGNORE INTO person_category_links (person_id, category_id) SELECT ?, category_id FROM person_category_links WHERE person_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE user_invites SET person_id = ? WHERE person_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE person_claims SET person_id = ? WHERE person_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE message_log SET recipient_person_id = ? WHERE recipient_person_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE admin_todos SET person_id = ? WHERE person_id = ?')->execute([$keep, $remove]);

        // Sign-ins: if only the removed entry was claimed, the kept one inherits it.
        // If both were claimed by different users, the removed one's sign-ins and admin rights join the kept one's user.
        $uk = $pdo->prepare('SELECT user_id FROM users WHERE person_id = ?'); $uk->execute([$keep]);   $userKeep = (int)$uk->fetchColumn();
        $ur = $pdo->prepare('SELECT user_id FROM users WHERE person_id = ?'); $ur->execute([$remove]); $userRemove = (int)$ur->fetchColumn();
        if ($userRemove && !$userKeep) {
            $pdo->prepare('UPDATE users SET person_id = ? WHERE user_id = ?')->execute([$keep, $userRemove]);
        } elseif ($userRemove && $userKeep && $userRemove !== $userKeep) {
            $pdo->prepare('UPDATE user_logins SET user_id = ? WHERE user_id = ?')->execute([$userKeep, $userRemove]);
            $pdo->prepare('INSERT IGNORE INTO user_org_admins (user_id, organisation_id, granted_by) SELECT ?, organisation_id, granted_by FROM user_org_admins WHERE user_id = ?')->execute([$userKeep, $userRemove]);
            $pdo->prepare('INSERT IGNORE INTO user_project_admins (user_id, project_id, granted_by) SELECT ?, project_id, granted_by FROM user_project_admins WHERE user_id = ?')->execute([$userKeep, $userRemove]);
            $sa = $pdo->prepare('SELECT is_superadmin FROM users WHERE user_id = ?'); $sa->execute([$userRemove]);
            if ((int)$sa->fetchColumn() === 1) $pdo->prepare('UPDATE users SET is_superadmin = 1 WHERE user_id = ?')->execute([$userKeep]);
            $pdo->prepare('DELETE FROM users WHERE user_id = ?')->execute([$userRemove]);
        }

        $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, before_json, after_json) VALUES (?,?,?,?,?,?,?)')
            ->execute([current_user_id() ?: null, $page, 'person', $keep, 'merge', json_encode(['kept' => $k, 'removed' => $r], JSON_UNESCAPED_UNICODE), json_encode(person_row($pdo, $keep), JSON_UNESCAPED_UNICODE)]);
        $pdo->prepare('DELETE FROM persons WHERE person_id = ?')->execute([$remove]);
        if ($own) $pdo->commit();
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    if (!$own) return; // trial run: leave the photo files alone
    // Photo files, only once the database change has gone through
    $dir = photo_dir(); $kf = (string)$k['photo_file']; $rf = (string)$r['photo_file'];
    if ($photoOp === 'take') {
        if ($kf !== '') @unlink($dir . '/' . basename($kf));
        @rename($dir . '/' . basename($rf), $dir . '/person_' . $keep . '.' . pathinfo($rf, PATHINFO_EXTENSION));
    } elseif ($photoOp === 'blank') {
        if ($kf !== '') @unlink($dir . '/' . basename($kf));
    } elseif ($kf !== '' && $rf !== '') {
        @unlink($dir . '/' . basename($rf));
    }
}

/**
 * People with more than one entry. Each result is one person: the entry to keep, the other entries that would
 * contribute to it, and why they look the same. Overlapping reasons (same name, same email...) are joined into one person.
 */
function find_person_clusters(PDO $pdo): array {
    $norm = function (string $s): string {
        $s = mb_strtolower(trim($s));
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') $s = $t;
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    };
    $people = $pdo->query("SELECT p.person_id, p.full_name, p.orcid, LOWER(TRIM(p.email)) AS email, p.town,
            (SELECT o.name FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = p.person_id ORDER BY r.person_org_role_id LIMIT 1) AS org_name,
            (SELECT COUNT(*) FROM person_organisation_roles r WHERE r.person_id = p.person_id) +
            (SELECT COUNT(*) FROM person_project_roles r WHERE r.person_id = p.person_id) AS links,
            (SELECT COUNT(*) FROM users u WHERE u.person_id = p.person_id) AS claimed
        FROM persons p ORDER BY p.person_id")->fetchAll(PDO::FETCH_ASSOC);
    $byId = []; foreach ($people as $p) $byId[(int)$p['person_id']] = $p;
    $parent = []; $find = function ($x) use (&$parent, &$find) { while ($parent[$x] !== $x) { $parent[$x] = $parent[$parent[$x]]; $x = $parent[$x]; } return $x; };
    foreach ($byId as $id => $_) $parent[$id] = $id;
    $union = function ($a, $b) use (&$parent, $find) { $ra = $find($a); $rb = $find($b); if ($ra !== $rb) $parent[$rb] = $ra; };

    $keys = [];
    foreach ($people as $p) {
        $id = (int)$p['person_id'];
        $keys['Same name|' . $norm(name_sort_key((string)$p['full_name']))][] = $id;
        if ($p['orcid']) $keys['Same ORCID iD|' . $p['orcid']][] = $id;
        if ($p['email']) $keys['Same email|' . $p['email']][] = $id;
    }
    $reasons = [];
    $apply = function (array $keys) use (&$reasons, $union) {
        foreach ($keys as $k => $ids) {
            $ids = array_values(array_unique($ids));
            if (count($ids) < 2) continue;
            foreach ($ids as $i) $union($ids[0], $i);
            $reasons[$ids[0]][] = explode('|', $k)[0];
        }
    };
    $apply($keys);
    // Possibly the same: same family name and first initial, among entries not already matched
    $matched = [];
    foreach ($keys as $ids) if (count(array_unique($ids)) > 1) foreach ($ids as $i) $matched[$i] = 1;
    $loose = [];
    foreach ($people as $p) {
        $id = (int)$p['person_id'];
        if (isset($matched[$id])) continue;
        $parts = explode(' ', $norm(name_sort_key((string)$p['full_name'])));
        if (count($parts) < 2) continue;
        $loose['Possibly the same|' . $parts[0] . ' ' . substr($parts[1], 0, 1)][] = $id;
    }
    $apply($loose);
    // Possibly the same, spelled differently: family names up to two letters apart and given names that start alike
    // (for example Freddie van Wijke and Frederike van Wijck), among entries not already matched
    $split = [];
    foreach ($people as $p) {
        $id = (int)$p['person_id'];
        if (isset($matched[$id])) continue;
        $sk = name_sort_key((string)$p['full_name']);
        if (strpos($sk, ',') === false) continue;
        [$fam, $given] = array_map($norm, explode(',', $sk, 2));
        if ($fam === '' || $given === '') continue;
        $split[$id] = [str_replace(' ', '', $fam), preg_replace('/\s.*$/', '', $given)];
    }
    $sids = array_keys($split);
    foreach ($sids as $x => $a) for ($y = $x + 1; $y < count($sids); $y++) {
        $b = $sids[$y];
        [$fa, $ga] = $split[$a]; [$fb, $gb] = $split[$b];
        if (strlen($fa) < 5 || strlen($fb) < 5 || levenshtein($fa, $fb) > 2 || $fa[0] !== $fb[0]) continue;
        if (substr($ga, 0, 3) !== substr($gb, 0, 3)) continue;
        $apply(['Possibly the same, spelled differently|' . min($a, $b) . '-' . max($a, $b) => [$a, $b]]);
    }

    $clusters = [];
    foreach ($byId as $id => $p) $clusters[$find($id)][] = $p;
    $why = [];
    foreach ($reasons as $root => $list) $why[$find($root)] = array_merge($why[$find($root)] ?? [], $list);
    $out = [];
    foreach ($clusters as $root => $rows) {
        if (count($rows) < 2) continue;
        // Keep the claimed entry, else the one with most links, else the oldest
        usort($rows, function ($a, $b) { return [$b['claimed'], $b['links'], (int)$a['person_id']] <=> [$a['claimed'], $a['links'], (int)$b['person_id']]; });
        // Entries with a different ORCID iD from the one kept are different people: never offered
        $anchor = '';
        foreach ($rows as $r) if (!empty($r['orcid'])) { $anchor = $r['orcid']; break; }
        $rows = array_values(array_filter($rows, function ($r) use ($anchor) { return empty($r['orcid']) || $r['orcid'] === $anchor; }));
        if (count($rows) < 2) continue;
        $reason = array_values(array_unique($why[$root] ?? ['Possibly the same']));
        $out[] = ['keep' => $rows[0], 'others' => array_slice($rows, 1), 'why' => implode(', ', $reason)];
    }
    usort($out, function ($a, $b) {
        return [strpos($a['why'], 'Possibly') === 0, mb_strtolower($a['keep']['full_name'])] <=> [strpos($b['why'], 'Possibly') === 0, mb_strtolower($b['keep']['full_name'])];
    });
    return $out;
}

/**
 * Merges every entry for one person into the one kept, one at a time, re-checking after each, so an entry that
 * becomes redundant once another has been merged is simply deleted. Anything that clashes is left alone.
 * With $dry the whole run is tried and undone, to say what would happen. Returns merged (count) and left (ids).
 */
function clear_person_cluster(PDO $pdo, int $keepId, array $otherIds, bool $dry): array {
    $merged = 0; $pending = array_map('intval', $otherIds);
    if ($dry) $pdo->beginTransaction();
    try {
        // Identical copies among the others go first, so each different version is compared with the kept entry once
        $ids = $pending; $gone = [];
        for ($i = 0; $i < count($ids); $i++) {
            if (isset($gone[$ids[$i]])) continue;
            for ($j = $i + 1; $j < count($ids); $j++) {
                if (isset($gone[$ids[$j]]) || isset($gone[$ids[$i]])) continue;
                if (!person_row($pdo, $ids[$i]) || !person_row($pdo, $ids[$j])) continue;
                $pl = plan_person_merge($pdo, $ids[$i], $ids[$j]);
                if ($pl['status'] === 'identical') { apply_person_merge($pdo, $ids[$i], $ids[$j], [], 'duplicates.php'); $gone[$ids[$j]] = 1; $merged++; }
            }
        }
        $pending = array_values(array_filter($pending, function ($id) use ($gone) { return !isset($gone[$id]); }));
        for ($pass = 0; $pass < 3 && $pending; $pass++) {
            $progress = false; $still = [];
            foreach ($pending as $id) {
                if (!person_row($pdo, $id) || !person_row($pdo, $keepId)) continue; // already gone
                $plan = plan_person_merge($pdo, $keepId, $id);
                if ($plan['status'] === 'blocked') continue;
                if ($plan['status'] === 'identical' || $plan['status'] === 'auto') {
                    apply_person_merge($pdo, $keepId, $id, [], 'duplicates.php');
                    $merged++; $progress = true;
                } else $still[] = $id;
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

/** Merge without asking anything: the kept entry's value wins any clash, and both roles are kept. */
function merge_persons(PDO $pdo, int $keep, int $remove, string $page): void {
    apply_person_merge($pdo, $keep, $remove, [], $page);
}

/** Emails a claim link for an entry. $typed: the address was typed in, not the one on the entry. */
function send_claim_link(PDO $pdo, array $p, string $to, bool $typed): bool {
    $token = random_token();
    $pdo->prepare('INSERT INTO user_invites (token_hash, person_id, created_by, expires_at, sent_to, typed_email) VALUES (?,?,?, NOW() + INTERVAL 30 DAY, ?, ?)')
        ->execute([hash('sha256', $token), (int)$p['person_id'], current_user_id() ?: null, $to, $typed ? 1 : 0]);
    $link = auth_url('invite.php?t=' . $token);
    $srcSt = $pdo->prepare("SELECT s.citation, es.notes FROM entity_sources es JOIN sources s ON s.source_id = es.source_id WHERE es.entity_type = 'person' AND es.entity_id = ? ORDER BY es.entity_source_id");
    $srcSt->execute([(int)$p['person_id']]);
    $srcText = implode('; ', array_map(fn($r) => $r['citation'] . ($r['notes'] ? ' (' . $r['notes'] . ')' : ''), $srcSt->fetchAll(PDO::FETCH_ASSOC)));
    $ok = send_templated($to, 'claim-listed', [
        'name'        => $p['full_name'],
        'sources'     => $srcText !== '' ? "Where your details came from: $srcText." : '',
        'claim_link'  => $link,
        'guide_link'  => auth_url('start.php'),
        'remove_link' => auth_url('forget.php?person_id=' . (int)$p['person_id']),
    ]);
    if ($ok && !$typed) $pdo->prepare('UPDATE persons SET informed_at = NOW() WHERE person_id = ? AND informed_at IS NULL')->execute([(int)$p['person_id']]);
    return $ok;
}

/** Addresses on an entry (main and role addresses) that the signed-in user has proved are theirs. */
function my_emails_on_person(PDO $pdo, int $personId): array {
    $u = current_user();
    if (!$u) return [];
    $mine = user_verified_emails($pdo, (int)$u['user_id']);
    if (!$mine) return [];
    // The entry's own email, and its role emails that aren't shared with other people
    $stmt = $pdo->prepare('SELECT LOWER(TRIM(email)) FROM persons WHERE person_id = ?');
    $stmt->execute([$personId]);
    $found = array_filter($stmt->fetchAll(PDO::FETCH_COLUMN));
    $stmt = $pdo->prepare('SELECT LOWER(TRIM(email)) FROM person_organisation_roles WHERE person_id = ?
                           UNION SELECT LOWER(TRIM(email)) FROM person_project_roles WHERE person_id = ?');
    $stmt->execute([$personId, $personId]);
    foreach (array_filter($stmt->fetchAll(PDO::FETCH_COLUMN)) as $e) if (!email_is_shared_role($pdo, $e)) $found[] = $e;
    return array_values(array_intersect($mine, array_unique($found)));
}

/** "Link a person" box for organisation and project admins: the whole list shows at once and narrows as you type. */
function render_link_person_picker(PDO $pdo, string $kind, int $id): string {
    if (!feature('link_person')) return '';
    $isOrg = $kind === 'organisation';
    if (!($isOrg ? is_org_admin($pdo, $id) : is_project_admin($pdo, $id))) return '';
    fill_missing_sort_keys($pdo);
    $people = $pdo->query("SELECT person_id, full_name, town FROM persons ORDER BY COALESCE(NULLIF(sort_as, ''), full_name)")->fetchAll(PDO::FETCH_ASSOC);
    $form = $isOrg ? 'person_org_role_form.php?organisation_id=' : 'person_project_role_form.php?project_id=';
    $uid  = 'lp' . $kind . $id;
    $out  = '<div class="link-picker" id="' . $uid . '"><input type="search" class="form-control" placeholder="Link a person: start typing a name" aria-label="Link a person">'
          . '<div class="link-picker-list" hidden>';
    foreach ($people as $p) {
        $out .= '<a href="' . $form . $id . '&amp;person_id=' . (int)$p['person_id'] . '">' . h($p['full_name'])
              . ($p['town'] ? '<span class="cell-meta">' . h($p['town']) . '</span>' : '') . '</a>';
    }
    $out .= '<a href="person_form.php" class="cell-meta">Not in the list? Add a new person</a></div></div>'
          . '<script>(function(){var b=document.getElementById(' . json_encode($uid) . '),i=b.querySelector("input"),l=b.querySelector(".link-picker-list");'
          . 'function f(){var t=i.value.toLowerCase();l.hidden=false;l.querySelectorAll("a").forEach(function(a){if(!a.classList.contains("cell-meta"))a.hidden=t&&a.textContent.toLowerCase().indexOf(t)<0;});}'
          . 'i.addEventListener("focus",f);i.addEventListener("input",f);document.addEventListener("click",function(e){if(!b.contains(e.target))l.hidden=true;});})();</script>';
    return $out;
}

/** True if an unclaimed entry has nothing on it but its name: no contact details, town, ORCID, photo, notes or links. */
function person_is_bare(PDO $pdo, int $pid): bool {
    $p = person_row($pdo, $pid);
    if (!$p || person_is_claimed($pdo, $pid)) return false;
    foreach (['email', 'phone', 'address', 'orcid', 'town', 'photo_file', 'notes', 'country'] as $f) if (trim((string)($p[$f] ?? '')) !== '') return false;
    $st = $pdo->prepare("SELECT (SELECT COUNT(*) FROM person_organisation_roles WHERE person_id = ?) + (SELECT COUNT(*) FROM person_project_roles WHERE person_id = ?)
                       + (SELECT COUNT(*) FROM person_category_links WHERE person_id = ?) + (SELECT COUNT(*) FROM entity_domains WHERE entity_type = 'person' AND entity_id = ?)
                       + (SELECT COUNT(*) FROM entity_sources WHERE entity_type = 'person' AND entity_id = ?)");
    $st->execute([$pid, $pid, $pid, $pid, $pid]);
    return (int)$st->fetchColumn() === 0;
}

/** People with an email address who have not yet been told they are listed. */
function people_not_told(PDO $pdo): int {
    return (int)$pdo->query("SELECT COUNT(*) FROM persons WHERE informed_at IS NULL AND email IS NOT NULL AND TRIM(email) <> ''")->fetchColumn();
}

/** People with an email address who have not been told they are listed. */
function people_to_tell(PDO $pdo): array {
    return $pdo->query("SELECT person_id, full_name, email FROM persons WHERE informed_at IS NULL AND email IS NOT NULL AND TRIM(email) <> '' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
}

/** Tell the chosen people (by person_id) they are listed. Anyone already told is skipped. Returns how many were sent. */
function tell_people_listed(PDO $pdo, array $ids): int {
    $sent = 0;
    foreach (people_to_tell($pdo) as $r) {
        if (in_array((int)$r['person_id'], $ids, true) && send_claim_link($pdo, $r, trim($r['email']), false)) $sent++;
    }
    return $sent;
}
