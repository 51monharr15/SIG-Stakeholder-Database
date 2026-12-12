<?php // stakeholders/merge.php — merge duplicate person entries (superadmins)
require 'config.php';
session_start();
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only superadmins can merge entries.'); redirect('index.php'); }

$keep   = (int)($_REQUEST['keep'] ?? 0);
$remove = (int)($_REQUEST['remove'] ?? 0);
$error  = '';

$load = function (int $id) use ($pdo): ?array {
    if ($id <= 0) return null;
    $stmt = $pdo->prepare('SELECT * FROM persons WHERE person_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
};
$counts = function (int $id) use ($pdo): array {
    $q = function (string $sql) use ($pdo, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return (int)$s->fetchColumn(); };
    return [
        'organisation roles' => $q('SELECT COUNT(*) FROM person_organisation_roles WHERE person_id = ?'),
        'project roles'      => $q('SELECT COUNT(*) FROM person_project_roles WHERE person_id = ?'),
        'domain tags'        => $q("SELECT COUNT(*) FROM entity_domains WHERE entity_type = 'person' AND entity_id = ?"),
        'sources'            => $q("SELECT COUNT(*) FROM entity_sources WHERE entity_type = 'person' AND entity_id = ?"),
        'categories'         => $q('SELECT COUNT(*) FROM person_category_links WHERE person_id = ?'),
        'sign-in'            => $q('SELECT COUNT(*) FROM users WHERE person_id = ?'),
    ];
};

$k = $load($keep);
$r = $load($remove);
if ($keep && $remove) {
    if (!$k || !$r)          $error = 'One of those entry numbers doesn\'t exist.';
    elseif ($keep === $remove) $error = 'Those are the same entry.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error && $k && $r && !empty($_POST['confirm'])) {
    csrf_check();
    $pdo->beginTransaction();
    try {
        // Fill the kept entry's blank fields from the removed one; join the notes
        $fields = ['preferred_name', 'country', 'email', 'phone', 'address', 'town', 'latitude', 'longitude', 'photo_file'];
        $orcid = $k['orcid'] ?: $r['orcid'];
        $pdo->prepare('UPDATE persons SET orcid = NULL WHERE person_id = ?')->execute([$remove]); // ORCID iDs must stay unique
        $set = []; $vals = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $k) && ($k[$f] === null || $k[$f] === '') && $r[$f] !== null && $r[$f] !== '') { $set[] = "`$f` = ?"; $vals[] = $r[$f]; }
        }
        $set[] = 'orcid = ?'; $vals[] = $orcid;
        if (trim((string)$r['notes']) !== '' && trim((string)$r['notes']) !== trim((string)$k['notes'])) {
            $set[] = 'notes = ?'; $vals[] = trim(trim((string)$k['notes']) . "\n\n[Merged from entry $remove] " . trim((string)$r['notes']));
        }
        $vals[] = $keep;
        $pdo->prepare('UPDATE persons SET ' . implode(', ', $set) . ' WHERE person_id = ?')->execute($vals);

        // Move a photo file across if the kept entry had none
        if (empty($k['photo_file']) && !empty($r['photo_file'])) {
            $ext = pathinfo($r['photo_file'], PATHINFO_EXTENSION);
            $new = 'person_' . $keep . '.' . $ext;
            @rename(photo_dir() . '/' . $r['photo_file'], photo_dir() . '/' . $new);
            $pdo->prepare('UPDATE persons SET photo_file = ? WHERE person_id = ?')->execute([$new, $keep]);
        }

        // Re-point every link to the kept entry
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
            ->execute([current_user_id(), 'merge.php', 'person', $keep, 'merge', json_encode(['kept' => $k, 'removed' => $r], JSON_UNESCAPED_UNICODE), json_encode($load($keep), JSON_UNESCAPED_UNICODE)]);
        $pdo->prepare('DELETE FROM persons WHERE person_id = ?')->execute([$remove]);
        $pdo->commit();
        set_flash('success', "Merged: entry $remove is now part of entry $keep, and has been removed.");
        redirect('person_detail.php?id=' . $keep);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('merge: ' . $e->getMessage());
        $error = 'The merge didn\'t complete, and nothing was changed. (' . $e->getMessage() . ')';
    }
}

$pageTitle   = 'Merge entries';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Merge entries']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Merge entries</h1>
  <div class="subtitle"><?= help_link('merging') ?> For a person entered twice: everything linked to the entry you remove moves to the entry you keep, then the removed entry is deleted.</div></div></div>
<?php show_flash(); ?>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<form method="GET" class="search-bar">
  <label>Keep entry <input type="number" name="keep" class="form-control input-inline" value="<?= $keep ?: '' ?>" required></label>
  <label>Remove entry <input type="number" name="remove" class="form-control input-inline" value="<?= $remove ?: '' ?>" required></label>
  <button class="btn btn-secondary btn-sm">Compare</button>
</form>
<p class="field-hint">The entry number is the <code>id=</code> at the end of a person page's address.</p>

<?php if ($k && $r && !$error): ?>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th></th><th>Keep: <a href="person_detail.php?id=<?= $keep ?>"><?= $keep ?></a></th><th>Remove: <a href="person_detail.php?id=<?= $remove ?>"><?= $remove ?></a></th></tr></thead>
  <tbody>
  <?php foreach (['full_name' => 'Name', 'preferred_name' => 'Preferred name', 'country' => 'Country', 'town' => 'Town', 'email' => 'Email', 'phone' => 'Phone', 'orcid' => 'ORCID', 'notes' => 'Notes'] as $f => $label): ?>
    <tr><td><strong><?= $label ?></strong></td><td><?= h((string)($k[$f] ?? '')) ?></td><td><?= h((string)($r[$f] ?? '')) ?></td></tr>
  <?php endforeach; ?>
  <?php $ck = $counts($keep); $cr = $counts($remove); foreach ($ck as $label => $n): ?>
    <tr><td><strong><?= h(ucfirst($label)) ?></strong></td><td><?= $n ?></td><td><?= $cr[$label] ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p>After merging, entry <?= $keep ?> keeps its own details, takes any details it's missing from entry <?= $remove ?>, adds entry <?= $remove ?>'s notes, and gains all its links. Entry <?= $remove ?> is deleted. The change log keeps a copy of both entries as they were.</p>
<form method="POST">
  <?= csrf_field() ?>
  <input type="hidden" name="keep" value="<?= $keep ?>"><input type="hidden" name="remove" value="<?= $remove ?>"><input type="hidden" name="confirm" value="1">
  <button class="btn btn-danger" onclick="return confirm('Merge entry <?= $remove ?> into <?= $keep ?> and delete <?= $remove ?>?')">Merge <?= $remove ?> into <?= $keep ?></button>
</form>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
