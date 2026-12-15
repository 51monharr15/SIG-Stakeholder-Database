<?php // stakeholders/admins.php — system admins and everyone who has signed in (system admins only)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only system admins can see this page.'); redirect('index.php'); }

$users = $pdo->query('SELECT u.user_id, u.is_superadmin, u.is_tester, u.last_login_at, u.person_id,
        COALESCE(p.full_name, u.display_name) AS label,
        (SELECT GROUP_CONCAT(provider ORDER BY provider SEPARATOR ", ") FROM user_logins l WHERE l.user_id = u.user_id) AS providers,
        (SELECT COUNT(*) FROM user_org_admins a WHERE a.user_id = u.user_id) + (SELECT COUNT(*) FROM user_project_admins a WHERE a.user_id = u.user_id) AS scopes
    FROM users u LEFT JOIN persons p ON p.person_id = u.person_id
    ORDER BY u.is_superadmin DESC, label')->fetchAll(PDO::FETCH_ASSOC);
$log = $pdo->query('SELECT l.changed_at, l.page, l.entity_type, l.entity_id, l.action, l.allowed, COALESCE(p.full_name, u.display_name, "not signed in") AS who
    FROM edit_log l LEFT JOIN users u ON u.user_id = l.user_id LEFT JOIN persons p ON p.person_id = u.person_id
    ORDER BY l.log_id DESC LIMIT 2000')->fetchAll(PDO::FETCH_ASSOC);
$logTotal = count($log); $log = array_slice($log, 0, more_limit('log'));

$pageTitle   = 'Admins';
$breadcrumbs = [['label' => 'Admins']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Admins</h1>
  <div class="subtitle"><a href="help.php#superadmins">About system admins</a> · <a href="help.php#permissions">Who can change what</a><?php if (feature_list()): ?> · <a href="#switches">Release switches</a><?php endif; ?></div></div></div>
<?php show_flash(); ?>

<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>Person</th><th>Signs in with</th><th>Admin of</th><th>Last signed in</th><?php if (feature_list()): ?><th>Tester</th><?php endif; ?><th>System admin</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= $u['person_id'] ? '<a href="person_detail.php?id=' . (int)$u['person_id'] . '">' . h($u['label']) . '</a>' : h($u['label']) ?></td>
      <td><?= h($u['providers'] ?: 'not yet') ?></td>
      <td><?= (int)$u['scopes'] ?></td>
      <td><?= h($u['last_login_at'] ?: '—') ?></td>
      <?php if (feature_list()): ?><td>
        <form method="POST" action="admin_action.php" class="inline-form"><?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>"><input type="hidden" name="back" value="admins.php">
          <input type="hidden" name="action" value="set_tester">
          <label class="checkbox-line" style="margin:0"><input type="checkbox" name="is_tester" value="1" <?= !empty($u['is_tester']) ? 'checked' : '' ?> onchange="this.form.submit()"> Tester</label>
        </form>
      </td><?php endif; ?>
      <td>
        <form method="POST" action="admin_action.php" style="display:inline">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
          <input type="hidden" name="back" value="admins.php">
          <?php if ($u['is_superadmin']): ?>
            Yes <button class="btn btn-sm btn-ghost" name="action" value="revoke_super" onclick="return confirm('Remove system admin?')">Remove</button>
          <?php else: ?>
            <button class="btn btn-sm btn-ghost" name="action" value="grant_super" onclick="return confirm('Make this person a system admin?')">Make system admin</button>
          <?php endif; ?>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php
$claims = $pdo->query('SELECT c.claimed_at, c.method, c.email, c.person_id, p.full_name FROM person_claims c LEFT JOIN persons p ON p.person_id = c.person_id ORDER BY c.claim_id DESC')->fetchAll(PDO::FETCH_ASSOC);
$claimsTotal = count($claims); $claims = array_slice($claims, 0, more_limit('claims'));
$msgs   = $pdo->query('SELECT m.sent_at, m.via, m.recipients, m.group_type, m.group_id, COALESCE(ps.full_name, u.display_name) AS sender, pr.full_name AS recipient, pr.person_id AS rid,
                              COALESCE(o.name, pj.name) AS groupname
                       FROM message_log m LEFT JOIN users u ON u.user_id = m.sender_user_id LEFT JOIN persons ps ON ps.person_id = u.person_id
                       LEFT JOIN persons pr ON pr.person_id = m.recipient_person_id
                       LEFT JOIN organisations o ON m.group_type = "organisation" AND o.organisation_id = m.group_id
                       LEFT JOIN projects pj ON m.group_type = "project" AND pj.project_id = m.group_id
                       ORDER BY m.message_id DESC')->fetchAll(PDO::FETCH_ASSOC);
$msgsTotal = count($msgs); $msgs = array_slice($msgs, 0, more_limit('msgs'));
?>
<?php
$gDays = max(1, min(3650, (int)($_GET['days'] ?? 90)));
$gAdded = (int)$pdo->query("SELECT COUNT(*) FROM entity_sources WHERE entity_type = 'person' AND notes LIKE 'Added by %' AND created_at >= NOW() - INTERVAL $gDays DAY")->fetchColumn();
$gInvited = (int)$pdo->query("SELECT COUNT(*) FROM user_invites WHERE created_by IS NOT NULL AND used_at IS NOT NULL AND used_at >= NOW() - INTERVAL $gDays DAY")->fetchColumn();
$gMembers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$gR = $gMembers > 0 ? round(($gAdded + $gInvited) / $gMembers, 2) : null;
?>
<div class="card" id="growth"><div class="card-header">Community growth (R number)</div><div class="card-body">
  <form method="GET" class="search-bar"><span>In the last</span> <input type="number" name="days" value="<?= $gDays ?>" min="1" max="3650" style="width:5em"> <span>days</span> <button class="btn btn-sm btn-secondary">Show</button></form>
  <p><strong>R = <?= $gR === null ? 'not available' : h(number_format($gR, 2)) ?></strong> <?= $gR !== null && $gR > 1 ? '(growing)' : ($gR !== null ? '(not growing yet)' : '') ?></p>
  <p class="field-hint"><?= $gAdded ?> people added by members and <?= $gInvited ?> who joined on a member's invitation, shared across <?= $gMembers ?> members. Above 1 means each member brings in more than one new person on average.</p>
</div></div>
<div class="card" id="tell"><div class="card-header">Telling people they are listed</div><div class="card-body">
  <?php $toTell = people_to_tell($pdo); ?>
  <?php if (!$toTell): ?><p>Everyone with an email address on their entry has been told they are listed.</p>
  <?php else: ?>
  <p>These people have an email address on their entry and have not been told they are listed. Tick the ones to tell, then press <strong>Send to the ticked people</strong>. Each gets an email saying they are listed, where their details came from, and how to claim, correct or remove their entry. Once sent they drop off this list.</p>
  <form method="POST" action="admin_action.php"><?= csrf_field() ?><input type="hidden" name="action" value="notify_listed"><input type="hidden" name="back" value="admins.php#tell">
    <p><a href="#tell" onclick="document.querySelectorAll('#tell input[name=&quot;tell[]&quot;]').forEach(function(c){c.checked=true});return false;">Tick all</a> · <a href="#tell" onclick="document.querySelectorAll('#tell input[name=&quot;tell[]&quot;]').forEach(function(c){c.checked=false});return false;">Untick all</a></p>
    <?php foreach ($toTell as $t): ?><label class="check-inline" style="display:block"><input type="checkbox" name="tell[]" value="<?= (int)$t['person_id'] ?>"> <?= h($t['full_name']) ?> <span class="cell-meta" style="display:inline"><?= h($t['email']) ?></span></label><?php endforeach; ?>
    <p><button class="btn btn-sm btn-secondary">Send to the ticked people</button></p>
  </form>
  <?php endif; ?>
</div></div>
<p class="inline-field"><strong>Tools</strong>: <a class="btn btn-sm btn-secondary" href="duplicates.php" title="Entries that look like the same person or organisation, to tidy or merge">Possible duplicates</a> <a class="btn btn-sm btn-secondary" href="categories.php" title="The categories people can be placed in">Categories</a> <a class="btn btn-sm btn-secondary" href="check_links.php" title="Test that the web addresses on entries still work">Check links</a> <a class="btn btn-sm btn-secondary" href="todo.php" title="Requests waiting for an admin to decide">To-do list</a> <a class="btn btn-sm btn-secondary" href="group_names.php" title="The group name used in the agreement and in emails the site sends">Sender names</a></p>

<div class="rel-section" id="claims">
  <h2><span>Claimed entries <?= help_link('claiming') ?></span> <span class="rel-count"><?= $claimsTotal ?></span></h2>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>When</th><th>Entry</th><th>How</th><th>Address or iD used</th></tr></thead>
    <tbody>
    <?php foreach ($claims as $c): ?>
      <tr><td><?= h($c['claimed_at']) ?></td>
          <td><?= $c['person_id'] ? '<a href="person_detail.php?id=' . (int)$c['person_id'] . '">' . h($c['full_name']) . '</a>' : '<span class="cell-empty">deleted</span>' ?></td>
          <td><?= h($c['method']) ?></td><td><?= h($c['email'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$claims): ?><tr><td colspan="4" class="cell-empty">None yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= more_form('claims', count($claims), $claimsTotal) ?>
</div>

<div class="rel-section" id="msgs">
  <h2><span>Messages sent <?= help_link('messaging') ?></span> <span class="rel-count"><?= $msgsTotal ?></span></h2>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>When</th><th>From</th><th>To</th><th>Address used</th></tr></thead>
    <tbody>
    <?php foreach ($msgs as $m): ?>
      <tr><td><?= h($m['sent_at']) ?></td><td><?= h($m['sender'] ?? '') ?></td>
          <td><?= $m['group_type'] ? 'Everyone in ' . h($m['groupname']) . ' (' . (int)$m['recipients'] . ')' : ($m['rid'] ? '<a href="person_detail.php?id=' . (int)$m['rid'] . '">' . h($m['recipient']) . '</a>' : '') ?></td>
          <td><?= h($m['via']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$msgs): ?><tr><td colspan="4" class="cell-empty">None yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= more_form('msgs', count($msgs), $msgsTotal) ?>
  <p class="field-hint">Message text is never stored or copied. Only who sent to whom, and when, is logged.</p>
</div>

<div class="rel-section" id="log">
  <h2><span>Recent changes <?= help_link('change-log') ?></span> <span class="rel-count"><?= $logTotal ?></span></h2>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Record</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($log as $l): ?>
      <tr>
        <td><?= h($l['changed_at']) ?></td><td><?= h($l['who']) ?></td>
        <td><?= h($l['action']) ?> · <?= h($l['page']) ?></td>
        <td><?= h(trim($l['entity_type'] . ' ' . $l['entity_id'])) ?></td>
        <td><?= $l['allowed'] ? '' : '<span class="text-warning">refused</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= more_form('log', count($log), $logTotal) ?>
</div>

<?php if (feature_list()): ?>
<div class="rel-section" id="switches">
  <h2><span>Release switches <?= help_link('release-switches') ?></span></h2>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Feature</th><th>Enabled for</th></tr></thead>
    <tbody>
    <?php foreach (feature_list() as $fname => $fdesc): $cur = feature_setting($fname); if (!isset(feature_levels()[$cur])) $cur = 'superadmins'; ?>
      <tr>
        <td><?= h($fdesc) ?></td>
        <td>
          <form method="POST" action="admin_action.php" class="switch-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_switch">
            <input type="hidden" name="feature" value="<?= h($fname) ?>">
            <input type="hidden" name="back" value="admins.php#switches">
            <select name="value" onchange="this.form.submit()">
              <?php foreach (feature_levels() as $v => $lbl): ?>
                <option value="<?= $v ?>" <?= $cur === $v ? 'selected' : '' ?>><?= $lbl ?></option>
              <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm btn-secondary">Save</button></noscript>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="field-hint">Each level includes the ones before it. None: nobody. System admins. Admins: admins of any organisation or project. Testers: admins, and people ticked as testers above. All: every user. Features listed here are experimental; once one is declared live, it leaves this list.</p>
</div>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
