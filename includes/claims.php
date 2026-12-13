<?php // stakeholders/includes/claims.php — merging entries and sending claim links (used by several pages)

function person_row(PDO $pdo, int $id): ?array {
    if ($id <= 0) return null;
    $stmt = $pdo->prepare('SELECT * FROM persons WHERE person_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Merges entry $remove into entry $keep: fills $keep's blanks from $remove, joins notes, moves every link,
 * sign-in and admin right, logs both as they were, then deletes $remove. Throws on failure (nothing changes).
 */
function merge_persons(PDO $pdo, int $keep, int $remove, string $page): void {
    $k = person_row($pdo, $keep);
    $r = person_row($pdo, $remove);
    if (!$k || !$r || $keep === $remove) throw new RuntimeException('Those entries can\'t be merged.');
    $pdo->beginTransaction();
    try {
        $fields = ['preferred_name', 'sort_as', 'country', 'email', 'phone', 'address', 'town', 'latitude', 'longitude', 'photo_file'];
        $orcid = $k['orcid'] ?: $r['orcid'];
        $pdo->prepare('UPDATE persons SET orcid = NULL WHERE person_id = ?')->execute([$remove]); // ORCID iDs must stay unique
        $set = []; $vals = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $k) && ($k[$f] === null || $k[$f] === '') && isset($r[$f]) && $r[$f] !== '') { $set[] = "`$f` = ?"; $vals[] = $r[$f]; }
        }
        $set[] = 'orcid = ?'; $vals[] = $orcid;
        if (trim((string)$r['notes']) !== '' && trim((string)$r['notes']) !== trim((string)$k['notes'])) {
            $set[] = 'notes = ?'; $vals[] = trim(trim((string)$k['notes']) . "\n\n[Merged from entry $remove] " . trim((string)$r['notes']));
        }
        $vals[] = $keep;
        $pdo->prepare('UPDATE persons SET ' . implode(', ', $set) . ' WHERE person_id = ?')->execute($vals);

        if (empty($k['photo_file']) && !empty($r['photo_file'])) {
            $ext = pathinfo($r['photo_file'], PATHINFO_EXTENSION);
            $new = 'person_' . $keep . '.' . $ext;
            @rename(photo_dir() . '/' . $r['photo_file'], photo_dir() . '/' . $new);
            $pdo->prepare('UPDATE persons SET photo_file = ? WHERE person_id = ?')->execute([$new, $keep]);
        }

        $pdo->prepare('UPDATE person_organisation_roles SET person_id = ? WHERE person_id = ?')->execute([$keep, $remove]);
        $pdo->prepare('UPDATE person_project_roles SET person_id = ? WHERE person_id = ?')->execute([$keep, $remove]);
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
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Emails a claim link for an entry. $typed: the address was typed in, not the one on the entry. */
function send_claim_link(PDO $pdo, array $p, string $to, bool $typed): bool {
    $token = random_token();
    $pdo->prepare('INSERT INTO user_invites (token_hash, person_id, created_by, expires_at, sent_to, typed_email) VALUES (?,?,?, NOW() + INTERVAL 30 DAY, ?, ?)')
        ->execute([hash('sha256', $token), (int)$p['person_id'], current_user_id() ?: null, $to, $typed ? 1 : 0]);
    $link = auth_url('invite.php?t=' . $token);
    $text = "Hello " . $p['full_name'] . ",\n\n"
          . "The Stroke Improvement Group stakeholder database has an entry for you. Someone has asked for this link to be sent to you so that you can claim the entry and keep it up to date.\n\n"
          . "To claim it, open this link and sign in any way you like (an email link, ORCID or LinkedIn):\n\n$link\n\n"
          . "The link works once and lasts 30 days. A five-minute guide: " . auth_url('start.php') . "\n\n"
          . "If this wasn't you, or you're not interested, ignore this email. Nothing changes.\n\n"
          . "This register lists people professionally or otherwise involved in stroke. Some entries were started from publicly available sources, for example university staff pages and published papers. "
          . "If you'd rather not be listed, you can ask to be removed: " . auth_url('forget.php?person_id=' . (int)$p['person_id']) . "\n";
    return send_email($to, 'Your entry in the Stroke Improvement Group stakeholder database', $text);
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
