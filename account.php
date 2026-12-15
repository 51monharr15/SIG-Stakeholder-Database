<?php // stakeholders/account.php — your sign-ins, your entry, what you're admin of
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
if (!$me) redirect('login.php?next=' . urlencode('/stakeholders/account.php'));
$uid = (int)$me['user_id'];

$logins = $pdo->prepare('SELECT provider, provider_subject, email, last_used_at FROM user_logins WHERE user_id = ? ORDER BY provider');
$logins->execute([$uid]);
$logins = $logins->fetchAll(PDO::FETCH_ASSOC);

$orgs = $pdo->prepare('SELECT o.organisation_id, o.name FROM user_org_admins a JOIN organisations o ON o.organisation_id = a.organisation_id WHERE a.user_id = ? ORDER BY o.name');
$orgs->execute([$uid]);
$orgs = $orgs->fetchAll(PDO::FETCH_ASSOC);
$projs = $pdo->prepare('SELECT p.project_id, p.name FROM user_project_admins a JOIN projects p ON p.project_id = a.project_id WHERE a.user_id = ? ORDER BY p.name');
$projs->execute([$uid]);
$projs = $projs->fetchAll(PDO::FETCH_ASSOC);

$labels = ['orcid' => 'ORCID', 'google' => 'Google', 'linkedin' => 'LinkedIn', 'email' => 'Email link'];
$pageTitle   = 'Your account';
$breadcrumbs = [['label' => 'Your account']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Your account</h1><div class="subtitle"><a href="help.php#permissions">What you can change</a> · <a href="help.php#claiming">How your entry is linked</a></div></div></div>
<?php show_flash(); ?>

<div class="card">
  <div class="card-header">Your entry</div>
  <div class="card-body">
    <?php if ($me['person_id']): ?>
      <p><a href="person_detail.php?id=<?= (int)$me['person_id'] ?>"><?= h($me['full_name']) ?></a> · <a href="person_form.php?id=<?= (int)$me['person_id'] ?>">Edit your details</a></p>
    <?php else: ?>
      <p>Your sign-in isn't linked to an entry yet. If someone has added you, ask them for an invite link. Otherwise create your own:</p>
      <form method="POST" action="admin_action.php" class="search-bar">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_my_entry">
        <input type="text" name="full_name" class="form-control" placeholder="Your full name" value="<?= h($me['display_name'] ?? '') ?>" required>
        <button class="btn btn-primary btn-sm">Create my entry</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($me['person_id']):
  $am = $pdo->prepare('SELECT accept_messages FROM persons WHERE person_id = ?'); $am->execute([(int)$me['person_id']]); $accept = (int)$am->fetchColumn(); ?>
<div class="card" id="messages">
  <div class="card-header">Messages <?= help_link('messaging') ?></div>
  <div class="card-body">
    <form method="POST" action="admin_action.php">
      <?= csrf_field() ?><input type="hidden" name="action" value="set_accept_messages"><input type="hidden" name="back" value="account.php#messages">
      <label class="check-inline"><input type="checkbox" name="accept_messages" value="1" <?= $accept ? 'checked' : '' ?> onchange="this.form.submit()"> Accept messages from other database users</label>
    </form>
    <p class="field-hint">They never see your email address unless you reply; you see theirs. Turning this off means people can't reach you through the database.</p>
  </div>
</div>
<?php endif; ?>

<div class="card" id="agreement">
  <div class="card-header">Sign-up agreement</div>
  <div class="card-body">
    <form method="POST" action="admin_action.php">
      <?= csrf_field() ?><input type="hidden" name="action" value="withdraw_agreement">
      <button class="btn btn-sm btn-secondary">Withdraw my agreement</button>
    </form>
    <p class="field-hint">You will be signed out and can no longer maintain your entry. Your entry stays visible as it is. If you sign in again you will be asked to agree first.</p>
  </div>
</div>

<div class="card">
  <div class="card-header">Ways you sign in</div>
  <div class="card-body">
    <ul class="admin-list">
      <?php foreach ($logins as $l): ?>
        <li><strong><?= h($labels[$l['provider']] ?? $l['provider']) ?></strong>
          <?= h($l['provider'] === 'orcid' ? $l['provider_subject'] : ($l['email'] ?? '')) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if (enabled_providers()): ?>
      <p class="field-hint">Add another way to sign in:</p>
      <?php foreach (enabled_providers() as $k => $p): if (in_array($k, array_column($logins, 'provider'), true)) continue; ?>
        <a class="btn btn-sm btn-ghost" href="auth_start.php?provider=<?= h($k) ?>"><?= h($p['label']) ?></a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<?php $waiting = admin_proposals_for_person($pdo, (int)($me['person_id'] ?? 0)); if ($waiting): ?>
<div class="card" id="admin-proposals">
  <div class="card-header">Waiting for your answer</div>
  <div class="card-body">
    <p>You have been proposed as admin of <?= count($waiting) ?> <?= count($waiting) === 1 ? 'record' : 'records' ?>. <a class="btn btn-sm btn-primary" href="admin_proposals.php">Answer</a></p>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header">You're an admin of</div>
  <div class="card-body">
    <?php if (is_superadmin($me)): ?><p><strong>Everything:</strong> you're a system admin, so you can edit every record. <a href="admins.php">Manage system admins</a></p><?php endif; ?>
    <?php if (!$orgs && !$projs && !is_superadmin($me)): ?><p class="cell-empty">Nothing yet.</p><?php endif; ?>
    <?php foreach ($orgs as $o): ?><p>Organisation: <a href="organisation_detail.php?id=<?= (int)$o['organisation_id'] ?>"><?= h($o['name']) ?></a></p><?php endforeach; ?>
    <?php foreach ($projs as $p): ?><p>Project: <a href="project_detail.php?id=<?= (int)$p['project_id'] ?>"><?= h($p['name']) ?></a></p><?php endforeach; ?>
  </div>
</div>
<?php require 'includes/footer.php'; ?>
