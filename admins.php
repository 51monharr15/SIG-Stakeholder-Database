<?php // stakeholders/admins.php — superadmins and everyone who has signed in (superadmins only)
require 'config.php';
session_start();
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only superadmins can see this page.'); redirect('index.php'); }

$users = $pdo->query('SELECT u.user_id, u.is_superadmin, u.last_login_at, u.person_id,
        COALESCE(p.full_name, u.display_name) AS label,
        (SELECT GROUP_CONCAT(provider ORDER BY provider SEPARATOR ", ") FROM user_logins l WHERE l.user_id = u.user_id) AS providers,
        (SELECT COUNT(*) FROM user_org_admins a WHERE a.user_id = u.user_id) + (SELECT COUNT(*) FROM user_project_admins a WHERE a.user_id = u.user_id) AS scopes
    FROM users u LEFT JOIN persons p ON p.person_id = u.person_id
    ORDER BY u.is_superadmin DESC, label')->fetchAll(PDO::FETCH_ASSOC);
$log = $pdo->query('SELECT l.changed_at, l.page, l.entity_type, l.entity_id, l.action, l.allowed, COALESCE(p.full_name, u.display_name, "not signed in") AS who
    FROM edit_log l LEFT JOIN users u ON u.user_id = l.user_id LEFT JOIN persons p ON p.person_id = u.person_id
    ORDER BY l.log_id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);

$pageTitle   = 'Admins';
$breadcrumbs = [['label' => 'Admins']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Admins</h1>
  <div class="subtitle"><a href="help.php#superadmins">About superadmins</a> · <a href="help.php#permissions">Who can change what</a> · <a href="help.php#test-mode">Test mode</a></div>
  <div class="subtitle">Sign-in checks are <?= auth_enforced() ? '<strong>on</strong>' : '<strong>in test mode</strong> (nothing is refused yet; refusals are logged)' ?>.</div></div></div>
<?php show_flash(); ?>

<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>Person</th><th>Signs in with</th><th>Admin of</th><th>Last signed in</th><th>Superadmin</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= $u['person_id'] ? '<a href="person_detail.php?id=' . (int)$u['person_id'] . '">' . h($u['label']) . '</a>' : h($u['label']) ?></td>
      <td><?= h($u['providers'] ?: 'not yet') ?></td>
      <td><?= (int)$u['scopes'] ?></td>
      <td><?= h($u['last_login_at'] ?: '—') ?></td>
      <td>
        <form method="POST" action="admin_action.php" style="display:inline">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
          <input type="hidden" name="back" value="admins.php">
          <?php if ($u['is_superadmin']): ?>
            Yes <button class="btn btn-sm btn-ghost" name="action" value="revoke_super" onclick="return confirm('Remove superadmin?')">Remove</button>
          <?php else: ?>
            <button class="btn btn-sm btn-ghost" name="action" value="grant_super" onclick="return confirm('Make this person a superadmin?')">Make superadmin</button>
          <?php endif; ?>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<div class="rel-section">
  <h2>Recent changes <a class="help-link" href="help.php#change-log">?</a></h2>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Record</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($log as $l): ?>
      <tr>
        <td><?= h($l['changed_at']) ?></td><td><?= h($l['who']) ?></td>
        <td><?= h($l['action']) ?> · <?= h($l['page']) ?></td>
        <td><?= h(trim($l['entity_type'] . ' ' . $l['entity_id'])) ?></td>
        <td><?= $l['allowed'] ? '' : '<span class="text-warning">would be refused</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php require 'includes/footer.php'; ?>
