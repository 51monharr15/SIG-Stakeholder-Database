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
    $logIt   = function (string $what, array $detail) use ($pdo, $me, $pid, $t) {
        $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, after_json) VALUES (?,?,?,?,?,?)')
            ->execute([(int)$me['user_id'], 'todo.php', 'person', $pid ?: null, mb_substr($what, 0, 20), json_encode(['todo_id' => (int)$t['todo_id'], 'kind' => $t['kind']] + $detail, JSON_UNESCAPED_UNICODE)]);
    };

    // Any item: "I'm looking into it" (or take it over), and add to its note. The item stays on the list.
    if ($do === 'progress' || $do === 'note') {
        $text = trim((string)($_POST['note'] ?? ''));
        $sets = []; $vals = [];
        if ($do === 'progress') { $sets[] = 'progress_by = ?'; $vals[] = (int)$me['user_id']; $sets[] = 'progress_at = NOW()'; }
        if ($text !== '') {
            $line = date('j M') . ', ' . user_label($me) . ': ' . mb_substr($text, 0, 1000);
            $sets[] = "note = TRIM(BOTH '\n' FROM CONCAT(COALESCE(note, ''), '\n', ?))"; $vals[] = $line;
        }
        if ($sets) {
            $vals[] = (int)$t['todo_id'];
            $pdo->prepare('UPDATE admin_todos SET ' . implode(', ', $sets) . ' WHERE todo_id = ?')->execute($vals);
            $logIt('todo ' . $do, ['note' => $text]);
        }
        set_flash('success', $do === 'progress' ? 'Marked as in progress by you.' : 'Note added.');
        redirect('todo.php#item' . (int)$t['todo_id']);
    }

    if ($t['kind'] === 'email_changed' && $do === 'approve') {
        $p = person_row($pdo, $pid);
        if (!$p)                              $outcome = 'Entry no longer exists';
        elseif (person_is_claimed($pdo, $pid)) $outcome = 'Entry was claimed meanwhile; nothing sent';
        else $outcome = send_claim_link($pdo, $p, (string)$data['email'], true) ? 'Approved: claim link sent to ' . $data['email'] : 'Approved, but the email failed to send';
    } elseif ($t['kind'] === 'not_me' && $do === 'release') {
        $pdo->prepare('UPDATE users SET person_id = NULL WHERE person_id = ?')->execute([$pid]);
        $outcome = 'Claim released: the entry can be claimed again';
    } elseif ($t['kind'] === 'category_request' && ($do === 'add_category' || $do === 'reject')) {
        $cat = (string)($data['category'] ?? '');
        if ($do === 'add_category' && $cat !== '') {
            $st = $pdo->prepare('SELECT category_id FROM person_categories WHERE name = ?');
            $st->execute([$cat]);
            $cid = (int)$st->fetchColumn();
            if (!$cid) {
                $max = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM person_categories')->fetchColumn();
                $pdo->prepare('INSERT INTO person_categories (name, pin_colour, sort_order) VALUES (?, ?, ?)')->execute([$cat, '#6B7A8F', $max + 10]);
                $cid = (int)$pdo->lastInsertId();
            }
            if ($pid) $pdo->prepare('INSERT IGNORE INTO person_category_links (person_id, category_id) VALUES (?, ?)')->execute([$pid, $cid]);
            $outcome = 'Category "' . $cat . '" added';
        } else {
            $outcome = 'Turned down';
        }
        // Thank whoever suggested it, from the admin who dealt with it (replies go to that admin)
        $to = null;
        if ($t['raised_by']) {
            $st = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
            $st->execute([(int)$t['raised_by']]);
            if ($ru = $st->fetch(PDO::FETCH_ASSOC)) $to = sender_email($pdo, $ru);
        }
        if ($to) {
            $text = "Hello,\n\nThank you for suggesting the category \"" . $cat . "\" in the stroke stakeholder register.\n\n"
                  . ($do === 'add_category' ? "We've added it, and ticked it on the entry you were editing.\n" : "We've decided not to add it for now.\n")
                  . "\nIf you'd like to discuss it, reply to this email.\n";
            $sent = send_email($to, 'Your category suggestion', $text, sender_email($pdo, $me), user_label($me));
            $outcome .= $sent ? '; thanked by email' : '; the thank-you email failed to send';
        }
    } elseif ($t['kind'] === 'forget_check' && $do === 'forget') {
        forget_person($pdo, $pid, (string)($data['email'] ?? ''));
        $outcome = 'Entry forgotten';
    } elseif ($t['kind'] === 'email_not_me' && $do === 'delete_entry') {
        if (!person_is_bare($pdo, $pid)) {
            $outcome = 'Not deleted: the entry has something on it now';
        } else {
            $before = person_row($pdo, $pid);
            $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, before_json) VALUES (?,?,?,?,?,?)')
                ->execute([(int)$me['user_id'], 'todo.php', 'person', $pid, 'delete', json_encode($before, JSON_UNESCAPED_UNICODE)]);
            $pdo->prepare('DELETE FROM persons WHERE person_id = ?')->execute([$pid]);
            $outcome = 'Entry deleted: nothing else was on it';
        }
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
    } elseif ($t['kind'] === 'email_changed' && $do === 'reject') {
        // Tell the person who asked, at the address they gave; replies go to the admin who turned it down
        $p    = person_row($pdo, $pid);
        $name = $p ? $p['full_name'] : 'an entry';
        $text = "Hello,\n\n"
              . "Someone using this email address asked to claim the entry for " . $name . " in the Stroke Improvement Group stakeholder database, saying the email address on it had changed.\n\n"
              . "We haven't been able to accept that request, so no claim link has been sent.\n\n"
              . "If you think this is a mistake, reply to this email.\n";
        $sent = send_email((string)$data['email'], 'Your request to claim an entry in the Stroke Improvement Group stakeholder database', $text, sender_email($pdo, $me), user_label($me));
        $outcome = 'Turned down; ' . ($sent ? 'the person was told at ' . $data['email'] : 'the email telling them failed to send');
    } elseif ($do === 'reject') {
        $outcome = 'Turned down';
    } else {
        $outcome = 'Acknowledged';
    }
    $pdo->prepare('UPDATE admin_todos SET done_at = NOW(), done_by = ?, outcome = ? WHERE todo_id = ?')->execute([(int)$me['user_id'], $outcome, (int)$t['todo_id']]);
    $logIt('todo done', ['outcome' => $outcome]);
    set_flash('success', $outcome . '.');
    redirect('todo.php');
}

[$where, $args] = todo_visible_where();
$sql = "SELECT t.*, p.full_name, ru.person_id AS raised_person, COALESCE(rp.full_name, ru.display_name) AS raised_name, COALESCE(dp.full_name, du.display_name) AS done_name,
               (SELECT COALESCE(gp.full_name, gu.display_name) FROM users gu LEFT JOIN persons gp ON gp.person_id = gu.person_id WHERE gu.user_id = t.progress_by) AS progress_name,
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
    'forget_check'  => ['forget' => 'Forget this entry', 'reject' => 'Turn down'],
    'category_request' => ['add_category' => 'Add it', 'reject' => 'Turn down'],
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
  <thead><tr><th>When</th><th>What</th><th>For</th><th>Resolve</th></tr></thead>
  <tbody>
  <?php foreach ($open as $t): $data = json_decode((string)$t['data_json'], true) ?: []; ?>
    <tr id="item<?= (int)$t['todo_id'] ?>">
      <td><?= h(substr($t['created_at'], 0, 16)) ?>
        <br><?= $t['progress_by'] ? '<span class="todo-state todo-progress">In progress</span>' : '<span class="todo-state todo-new">New</span>' ?></td>
      <td><?= h($t['summary']) ?>
        <?php if ($t['person_id'] && $t['full_name']): ?><br><a href="person_detail.php?id=<?= (int)$t['person_id'] ?>"><?= h($t['full_name']) ?></a><?php endif; ?>
        <?php // A direct link to the role, where it still exists, to change or delete it
          if (!empty($data['role_table']) && !empty($data['role_id'])) {
              $isOrgRole = $data['role_table'] === 'person_organisation_roles';
              $rk = $isOrgRole ? 'person_org_role_id' : 'person_project_role_id';
              $rt = $isOrgRole ? 'person_organisation_roles' : 'person_project_roles';
              $st = $pdo->prepare("SELECT 1 FROM $rt WHERE $rk = ?"); $st->execute([(int)$data['role_id']]);
              if ($st->fetchColumn()) echo ' · <a href="' . ($isOrgRole ? 'person_org_role_form.php' : 'person_project_role_form.php') . '?id=' . (int)$data['role_id'] . '">Open this role</a>';
          } ?>
        <?php if (!empty($data['note'])): ?><br><span class="cell-meta" style="display:inline">They said: <?= h($data['note']) ?></span><?php endif; ?>
        <?php if (!empty($data['old_email'])): ?><br><span class="cell-meta" style="display:inline">Address on the entry: <?= h($data['old_email']) ?></span><?php endif; ?>
        <?php
          // Contact the people involved, through the database's messaging
          $contacts = [];
          if ($t['person_id'] && $t['full_name']) $contacts[] = '<a href="message.php?person=' . (int)$t['person_id'] . '">Message ' . h($t['full_name']) . '</a>';
          if ($t['raised_person'] && (int)$t['raised_person'] !== (int)$t['person_id']) $contacts[] = '<a href="message.php?person=' . (int)$t['raised_person'] . '">Message ' . h($t['raised_name']) . ' (who raised it)</a>';
          if ($contacts) echo '<br><span class="todo-contacts">' . implode(' · ', $contacts) . '</span>';
        ?>
        <?php if ($t['progress_by']): ?><div class="todo-progress-line">In progress: <?= h($t['progress_name'] ?? '') ?> since <?= h(date('j M H:i', strtotime($t['progress_at']))) ?></div><?php endif; ?>
        <?php if ($t['note']): ?><div class="todo-note"><?= nl2br(h($t['note'])) ?></div><?php endif; ?>
        <form method="POST" class="todo-note-form"><?= csrf_field() ?>
          <input type="hidden" name="todo_id" value="<?= (int)$t['todo_id'] ?>">
          <input name="note" class="form-control input-inline" placeholder="Add a note for other admins, for example: emailed them 13 Dec">
          <button class="btn btn-sm btn-ghost" name="do" value="note">Add note</button>
          <?php if ((int)$t['progress_by'] !== (int)$me['user_id']): ?>
            <button class="btn btn-sm btn-secondary" name="do" value="progress"><?= $t['progress_by'] ? 'Take it over' : 'I\'m looking into it' ?></button>
          <?php endif; ?>
        </form>
      </td>
      <td><?= $scopeLink($t) ?></td>
      <td class="todo-actions">
        <?php $btns = $buttons[$t['kind']] ?? ['ok' => 'Acknowledged'];
              if ($t['kind'] === 'email_not_me' && $t['person_id'] && person_is_bare($pdo, (int)$t['person_id'])) $btns['delete_entry'] = 'Delete this entry'; ?>
        <?php if (isset($btns['delete_entry'])): ?><div class="cell-meta" style="display:block">This entry has nothing on it but a name.</div><?php endif; ?>
        <?php foreach ($btns as $do => $label): ?>
          <form method="POST" class="inline-form"<?= $do === 'delete_entry' ? ' onsubmit="return confirm(\'Delete this entry? It has nothing on it but a name.\')"' : '' ?>><?= csrf_field() ?>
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
      <tr><td><?= h(substr($t['done_at'], 0, 16)) ?></td><td><?= h($t['summary']) ?><?php if ($t['note']): ?><div class="todo-note"><?= nl2br(h($t['note'])) ?></div><?php endif; ?></td><td><?= h($t['outcome']) ?></td><td><?= h($t['done_name'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($moreDone): ?><p><a class="btn btn-sm btn-secondary" href="todo.php?done=<?= $showDone + 10 ?>#done">Show 10 more</a></p><?php endif; ?>
</div>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
