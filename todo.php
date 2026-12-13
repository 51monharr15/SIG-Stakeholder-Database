<?php // stakeholders/todo.php — the admin to-do list
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
if (!$me || !feature('todo')) { set_flash('info', 'Sign in as an admin to see the to-do list.'); redirect('index.php'); }

$load = function (int $id) use ($pdo): ?array {
    $stmt = $pdo->prepare('SELECT * FROM admin_todos WHERE todo_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $t = $load((int)($_POST['todo_id'] ?? 0));
    if (!$t || $t['done_at'] || !todo_can_handle($pdo, $t)) { set_flash('danger', 'That item has gone, or isn\'t yours to deal with.'); redirect('todo.php'); }
    $data    = json_decode((string)$t['data_json'], true) ?: [];
    $do      = (string)($_POST['do'] ?? '');
    $outcome = '';
    $pid     = (int)$t['person_id'];

    if ($t['kind'] === 'email_changed' && $do === 'approve') {
        $p = person_row($pdo, $pid);
        if (!$p)                              $outcome = 'Entry no longer exists';
        elseif (person_is_claimed($pdo, $pid)) $outcome = 'Entry was claimed meanwhile; nothing sent';
        else $outcome = send_claim_link($pdo, $p, (string)$data['email'], true) ? 'Approved: claim link sent to ' . $data['email'] : 'Approved, but the email failed to send';
    } elseif ($t['kind'] === 'not_me' && $do === 'release') {
        $pdo->prepare('UPDATE users SET person_id = NULL WHERE person_id = ?')->execute([$pid]);
        $outcome = 'Claim released: the entry can be claimed again';
    } elseif ($t['kind'] === 'email_not_me' && $do === 'restore') {
        $e = (string)($data['emails'][0] ?? '');
        if ($e) $pdo->prepare('UPDATE persons SET email = ? WHERE person_id = ? AND (email IS NULL OR email = \'\')')->execute([$e, $pid]);
        $outcome = 'Email address put back';
    } elseif ($t['kind'] === 'self_join' && $do === 'remove') {
        $table = $t['scope_type'] === 'organisation' ? 'person_organisation_roles' : 'person_project_roles';
        $col   = $t['scope_type'] === 'organisation' ? 'organisation_id' : 'project_id';
        $pdo->prepare("DELETE FROM $table WHERE person_id = ? AND $col = ? AND COALESCE(role_title, '') = ?")
            ->execute([$pid, (int)$t['scope_id'], (string)($data['role_title'] ?? '')]);
        $outcome = 'Connection removed';
    } elseif ($do === 'reject') {
        $outcome = 'Turned down';
    } else {
        $outcome = 'Acknowledged';
    }
    $pdo->prepare('UPDATE admin_todos SET done_at = NOW(), done_by = ?, outcome = ? WHERE todo_id = ?')->execute([(int)$me['user_id'], $outcome, (int)$t['todo_id']]);
    $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, after_json) VALUES (?,?,?,?,?,?)')
        ->execute([(int)$me['user_id'], 'todo.php', 'person', $pid ?: null, 'todo:' . $t['kind'], json_encode(['todo_id' => (int)$t['todo_id'], 'outcome' => $outcome])]);
    set_flash('success', $outcome . '.');
    redirect('todo.php');
}

[$where, $args] = todo_visible_where();
$sql = "SELECT t.*, p.full_name, COALESCE(rp.full_name, ru.display_name) AS raised_name, COALESCE(dp.full_name, du.display_name) AS done_name,
               COALESCE(o.name, pj.name) AS scope_name
        FROM admin_todos t
        LEFT JOIN persons p ON p.person_id = t.person_id
        LEFT JOIN users ru ON ru.user_id = t.raised_by LEFT JOIN persons rp ON rp.person_id = ru.person_id
        LEFT JOIN users du ON du.user_id = t.done_by   LEFT JOIN persons dp ON dp.person_id = du.person_id
        LEFT JOIN organisations o ON t.scope_type = 'organisation' AND o.organisation_id = t.scope_id
        LEFT JOIN projects pj ON t.scope_type = 'project' AND pj.project_id = t.scope_id
        WHERE $where AND ";
$open = $pdo->prepare($sql . 't.done_at IS NULL ORDER BY t.todo_id');
$open->execute($args);
$open = $open->fetchAll(PDO::FETCH_ASSOC);
// Done recently: newest first, 10 at a time; "Show 10 more" adds the next 10 older ones
$showDone = max(10, min(10000, (int)($_GET['done'] ?? 10)));
$done = $pdo->prepare($sql . 't.done_at IS NOT NULL ORDER BY t.done_at DESC, t.todo_id DESC LIMIT ' . ($showDone + 1));
$done->execute($args);
$done = $done->fetchAll(PDO::FETCH_ASSOC);
$moreDone = count($done) > $showDone;
$done = array_slice($done, 0, $showDone);

$buttons = [
    'email_changed' => ['approve' => 'Approve and send the claim link', 'reject' => 'Turn down'],
    'not_me'        => ['release' => 'Release the claim', 'ok' => 'Acknowledged'],
    'email_not_me'  => ['ok' => 'Acknowledged', 'restore' => 'Put the email back'],
    'self_merge'    => ['ok' => 'Acknowledged'],
    'self_join'     => ['ok' => 'Acknowledged', 'remove' => 'Remove this connection'],
];
$scopeLink = function (array $t): string {
    if (!$t['scope_type']) return 'Superadmins';
    $url = $t['scope_type'] === 'organisation' ? 'organisation_detail.php' : 'project_detail.php';
    return '<a href="' . $url . '?id=' . (int)$t['scope_id'] . '">' . h($t['scope_name'] ?? $t['scope_type']) . '</a> admins';
};

$pageTitle   = 'To-do';
$breadcrumbs = [['label' => 'To-do']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>To-do</h1>
  <div class="subtitle"><?= help_link('todo') ?> Things waiting for an admin. You see the ones for projects and organisations you're an admin of<?= is_superadmin() ? ', and as a superadmin, everything' : '' ?>.</div></div></div>
<?php show_flash(); ?>

<?php if (!$open): ?>
  <p class="cell-empty">Nothing waiting.</p>
<?php else: ?>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th>When</th><th>What</th><th>For</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($open as $t): $data = json_decode((string)$t['data_json'], true) ?: []; ?>
    <tr>
      <td><?= h(substr($t['created_at'], 0, 16)) ?></td>
      <td><?= h($t['summary']) ?>
        <?php if ($t['person_id'] && $t['full_name']): ?><br><a href="person_detail.php?id=<?= (int)$t['person_id'] ?>"><?= h($t['full_name']) ?></a><?php endif; ?>
        <?php if (!empty($data['note'])): ?><br><span class="cell-meta" style="display:inline">They said: <?= h($data['note']) ?></span><?php endif; ?>
        <?php if (!empty($data['old_email'])): ?><br><span class="cell-meta" style="display:inline">Address on the entry: <?= h($data['old_email']) ?></span><?php endif; ?>
      </td>
      <td><?= $scopeLink($t) ?></td>
      <td class="todo-actions">
        <?php foreach ($buttons[$t['kind']] ?? ['ok' => 'Acknowledged'] as $do => $label): ?>
          <form method="POST" class="inline-form"><?= csrf_field() ?>
            <input type="hidden" name="todo_id" value="<?= (int)$t['todo_id'] ?>"><input type="hidden" name="do" value="<?= $do ?>">
            <button class="btn btn-sm <?= in_array($do, ['approve', 'ok'], true) ? 'btn-secondary' : 'btn-ghost' ?>"><?= h($label) ?></button>
          </form>
        <?php endforeach; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php if ($done): ?>
<div class="rel-section" id="done">
  <h2><span>Done recently</span></h2>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Done</th><th>What</th><th>Outcome</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($done as $t): ?>
      <tr><td><?= h(substr($t['done_at'], 0, 16)) ?></td><td><?= h($t['summary']) ?></td><td><?= h($t['outcome']) ?></td><td><?= h($t['done_name'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($moreDone): ?><p><a class="btn btn-sm btn-secondary" href="todo.php?done=<?= $showDone + 10 ?>#done">Show 10 more</a></p><?php endif; ?>
</div>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
