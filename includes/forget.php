<?php // stakeholders/includes/forget.php — the right to be forgotten

const FORGOTTEN_NAME = 'Role holder has exercised their right to be forgotten';

function dnl_hash(string $value): string {
    return hash('sha256', strtolower(trim($value)));
}

/** True if this email or ORCID iD belongs to someone who asked to be forgotten. */
function on_do_not_list(PDO $pdo, ?string $email, ?string $orcid = null): bool {
    try {
        foreach (array_filter([$email, $orcid]) as $v) {
            $st = $pdo->prepare('SELECT 1 FROM do_not_list WHERE hash = ?');
            $st->execute([dnl_hash($v)]);
            if ($st->fetchColumn()) return true;
        }
    } catch (Throwable $e) {}
    return false;
}

/**
 * Forgets a person: name replaced, contact details, ORCID iD, town, photo, notes and role emails and notes removed (role titles stay: the post belongs to its organisation),
 * self-declared categories removed, their sign-in deleted, and earlier copies in the change log, claims and to-do list blanked.
 * Their roles stay, so organisations and projects still count them. The request email (and ORCID iD) go on the do-not-list.
 */
function forget_person(PDO $pdo, int $pid, ?string $requestEmail): void {
    $p = person_row($pdo, $pid);
    if (!$p) return;
    $pdo->beginTransaction();
    try {
        foreach (array_filter([$requestEmail, $p['email']]) as $e) $pdo->prepare('INSERT IGNORE INTO do_not_list (hash, kind) VALUES (?, "email")')->execute([dnl_hash($e)]);
        if ($p['orcid']) $pdo->prepare('INSERT IGNORE INTO do_not_list (hash, kind) VALUES (?, "orcid")')->execute([dnl_hash($p['orcid'])]);

        if (!empty($p['photo_file'])) delete_person_photo($pid);
        $pdo->prepare('UPDATE persons SET full_name = ?, title_before = NULL, title_after = NULL, preferred_name = NULL, sort_as = ?, orcid = NULL, country = NULL, town = NULL, latitude = NULL, longitude = NULL,
                       photo_file = NULL, email = NULL, phone = NULL, address = NULL, notes = NULL, accept_messages = 0, unsubscribe_token = NULL WHERE person_id = ?')
            ->execute([FORGOTTEN_NAME, 'zzz ' . FORGOTTEN_NAME, $pid]);
        $pdo->prepare('UPDATE person_organisation_roles SET email = NULL, notes = NULL WHERE person_id = ?')->execute([$pid]);
        $pdo->prepare('UPDATE person_project_roles SET email = NULL, notes = NULL WHERE person_id = ?')->execute([$pid]);
        $pdo->prepare('DELETE l FROM person_category_links l JOIN person_categories c ON c.category_id = l.category_id WHERE l.person_id = ? AND c.self_only = 1')->execute([$pid]);
        $pdo->prepare("DELETE FROM entity_sources WHERE entity_type = 'person' AND entity_id = ?")->execute([$pid]);

        // Their sign-in, and everything recorded about it
        $st = $pdo->prepare('SELECT user_id FROM users WHERE person_id = ?');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $pdo->prepare('DELETE FROM email_login_tokens WHERE email IN (SELECT email FROM user_logins WHERE user_id = ?)')->execute([$uid]);
            $pdo->prepare('DELETE FROM users WHERE user_id = ?')->execute([$uid]); // logins, remember tokens and admin rights go with it
        }
        $pdo->prepare('DELETE FROM user_invites WHERE person_id = ?')->execute([$pid]);
        $pdo->prepare('UPDATE person_claims SET email = NULL WHERE person_id = ?')->execute([$pid]);

        // Earlier copies
        $pdo->prepare("UPDATE edit_log SET before_json = NULL, after_json = NULL WHERE entity_type = 'person' AND entity_id = ?")->execute([$pid]);
        $pdo->prepare("UPDATE admin_todos SET summary = 'About a role holder who exercised the right to be forgotten', data_json = NULL, note = NULL WHERE person_id = ?")->execute([$pid]);
        if ($requestEmail) $pdo->prepare('DELETE FROM email_login_tokens WHERE email = ?')->execute([strtolower(trim($requestEmail))]);
        $pdo->prepare('UPDATE forget_requests SET email = "" WHERE person_id = ? OR email = ?')->execute([$pid, strtolower(trim((string)$requestEmail))]);

        $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action) VALUES (?,?,?,?,?)')
            ->execute([current_user_id() ?: null, basename($_SERVER['SCRIPT_NAME'] ?? ''), 'person', $pid, 'forgotten']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Entries an email address identifies: the entry's own email, or a role email nobody else has. */
function entries_for_email(PDO $pdo, string $email): array {
    return persons_with_email($pdo, $email, true);
}

/**
 * True when the email address is on the website domain of an organisation the person is linked to
 * (for example a university address for a university post). Free mail addresses never match.
 * Returns the organisation name, or '' when there is no match.
 */
function email_matches_linked_organisation(PDO $pdo, int $personId, string $email): string {
    $dom = strtolower(substr(strrchr($email, '@') ?: '', 1));
    if ($dom === '' || in_array($dom, ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'hotmail.co.uk', 'live.com', 'yahoo.com', 'yahoo.co.uk', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'btinternet.com', 'sky.com', 'msn.com'], true)) return '';
    $st = $pdo->prepare('SELECT DISTINCT o.name, o.website FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = ? AND o.website IS NOT NULL AND o.website <> ""');
    $st->execute([$personId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $host = strtolower((string)parse_url(strpos($o['website'], '//') === false ? '//' . $o['website'] : $o['website'], PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        if ($host !== '' && ($dom === $host || substr($dom, -strlen($host) - 1) === '.' . $host)) return (string)$o['name'];
    }
    return '';
}
