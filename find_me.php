<?php // stakeholders/find_me.php — signed in, but no entry matched: find yourself, or create your entry
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
if (!$me) redirect('login.php');
if ($me['person_id'] || !empty($_GET['skip'])) after_login_redirect();

$q = trim((string)($_GET['q'] ?? ($me['display_name'] ?? '')));
if (strpos($q, '@') !== false) $q = '';
$rows = [];
if ($q !== '') {
    $words = array_filter(preg_split('/\s+/', $q));
    $sql = 'SELECT p.person_id, p.full_name, p.town, p.country, (SELECT COUNT(*) FROM users u WHERE u.person_id = p.person_id) AS claimed FROM persons p WHERE ';
    $conds = []; $args = [];
    foreach ($words as $w) { $conds[] = '(p.full_name LIKE ? OR p.preferred_name LIKE ?)'; $args[] = '%' . $w . '%'; $args[] = '%' . $w . '%'; }
    $stmt = $pdo->prepare($sql . implode(' OR ', $conds) . ' ORDER BY p.full_name LIMIT 30');
    $stmt->execute($args);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$stmt = $pdo->prepare("SELECT provider_subject FROM user_logins WHERE user_id = ? AND provider = 'orcid' LIMIT 1");
$stmt->execute([(int)$me['user_id']]);
$orcid = (string)$stmt->fetchColumn();

$pageTitle   = 'Find your entry';
$breadcrumbs = [['label' => 'Find your entry']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Find your entry</h1>
  <div class="subtitle">You're signed in, but we couldn't match you to an entry. You may already be in the database under another name or address. <?= help_link('claiming') ?></div></div></div>
<form method="GET" class="search-panel">
  <input type="search" name="q" class="form-control input-inline" value="<?= h($q) ?>" placeholder="Your name">
  <button class="btn btn-secondary btn-sm">Search</button>
</form>
<?php if ($q !== ''): ?>
  <?php if (!$rows): ?><p class="cell-empty">Nobody found by that name.</p><?php else: ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Name</th><th>Where</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><a href="person_detail.php?id=<?= (int)$r['person_id'] ?>"><?= h($r['full_name']) ?></a></td>
          <td><?= h(trim(($r['town'] ?? '') . ($r['town'] && $r['country'] ? ', ' : '') . ($r['country'] ?? ''))) ?></td>
          <td><?= $r['claimed'] ? '<span class="cell-meta" style="display:inline">already claimed</span>' : '<a class="btn btn-sm btn-secondary" href="person_detail.php?id=' . (int)$r['person_id'] . '">That\'s me: claim it</a>' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
<?php endif; ?>

<div class="rel-section">
  <h2><span>Not there? Create your entry</span></h2>
  <form method="POST" action="admin_action.php" class="search-panel">
    <?= csrf_field() ?><input type="hidden" name="action" value="create_my_entry">
    <label>Your name <input name="full_name" class="form-control input-inline" required value="<?= h(strpos((string)$me['display_name'], '@') === false ? (string)$me['display_name'] : '') ?>"></label>
    <?php if ($orcid): ?><span class="cell-meta" style="display:inline">ORCID iD <?= h($orcid) ?> will be added</span><?php endif; ?>
    <button class="btn btn-primary btn-sm">Create my entry</button>
  </form>
</div>
<p><a href="find_me.php?skip=1">Skip for now</a></p>
<?php require 'includes/footer.php'; ?>
