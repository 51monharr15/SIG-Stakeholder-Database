<?php // stakeholders/choose_entry.php — your sign-in email is on more than one entry: pick yours
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me  = current_user();
if (!$me) redirect('login.php');
$ids = array_map('intval', (array)($_SESSION['choose_entries'] ?? []));
$ids = array_values(array_filter($ids, function ($id) use ($pdo) { return !person_is_claimed($pdo, $id); }));
if ($me['person_id'] || !$ids) { unset($_SESSION['choose_entries']); after_login_redirect(); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pick = (int)($_POST['person_id'] ?? 0);
    unset($_SESSION['choose_entries']);
    if ($pick && in_array($pick, $ids, true)) {
        $pdo->prepare('UPDATE users SET person_id = ? WHERE user_id = ? AND person_id IS NULL')->execute([$pick, (int)$me['user_id']]);
        $emails = user_verified_emails($pdo, (int)$me['user_id']);
        record_claim($pdo, $pick, (int)$me['user_id'], 'chose between entries', $emails[0] ?? null);
        $_SESSION['first_claim'] = 1;
        // Finding yourself isn't needed now
        $_SESSION['after_login'] = array_values(array_diff((array)($_SESSION['after_login'] ?? []), ['find_me.php']));
        $_SESSION['login_next']  = '/stakeholders/person_detail.php?id=' . $pick;
    }
    after_login_redirect();
}

$in  = implode(',', $ids);
$rows = $pdo->query("SELECT p.person_id, p.full_name, p.town, p.country,
        (SELECT GROUP_CONCAT(DISTINCT o.name SEPARATOR ', ') FROM person_organisation_roles r JOIN organisations o ON o.organisation_id = r.organisation_id WHERE r.person_id = p.person_id) AS orgs,
        (SELECT GROUP_CONCAT(DISTINCT j.name SEPARATOR ', ') FROM person_project_roles r JOIN projects j ON j.project_id = r.project_id WHERE r.person_id = p.person_id) AS projects
        FROM persons p WHERE p.person_id IN ($in) ORDER BY p.full_name")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle   = 'Which entry is you?';
$breadcrumbs = [['label' => 'Which entry is you?']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Which entry is you?</h1>
  <div class="subtitle">Your email address is on <?= count($rows) ?> entries. Pick yours. The others will then offer "Merge into my entry" or "This isn't me". <?= help_link('claiming') ?></div></div></div>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th>Name</th><th>Where</th><th>Organisations</th><th>Projects</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>" target="_blank"><?= h($r['full_name']) ?></a></td>
      <td><?= h(trim(($r['town'] ?? '') . ($r['town'] && $r['country'] ? ', ' : '') . ($r['country'] ?? ''))) ?></td>
      <td><?= h($r['orgs'] ?? '') ?></td><td><?= h($r['projects'] ?? '') ?></td>
      <td><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="person_id" value="<?= (int)$r['person_id'] ?>"><button class="btn btn-sm btn-primary">This is me</button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<form method="POST"><?= csrf_field() ?><button class="btn btn-ghost">None of these is me</button></form>
<?php require 'includes/footer.php'; ?>
