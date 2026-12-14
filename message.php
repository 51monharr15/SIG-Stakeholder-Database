<?php // stakeholders/message.php — send a message to one person, or (admins) to everyone in an organisation or project
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
if (!$me) redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/stakeholders/'));
$limits  = auth_config()['messages'];
$replyTo = sender_email($pdo, $me);

$personId  = (int)($_GET['person'] ?? $_POST['person'] ?? 0);
$groupType = in_array($_GET['group'] ?? $_POST['group'] ?? '', ['organisation', 'project'], true) ? ($_GET['group'] ?? $_POST['group']) : '';
$groupId   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$error = '';

if ($groupType) {
    // ---- Admin message to everyone linked to an organisation or project ----
    $isAdmin = $groupType === 'organisation' ? is_org_admin($pdo, $groupId) : is_project_admin($pdo, $groupId);
    if (!$isAdmin) { set_flash('danger', 'Only its admins can message everyone in it.'); redirect('index.php'); }
    $table = $groupType === 'organisation' ? 'organisations' : 'projects';
    $pk    = $groupType === 'organisation' ? 'organisation_id' : 'project_id';
    $roles = $groupType === 'organisation' ? 'person_organisation_roles' : 'person_project_roles';
    $stmt = $pdo->prepare("SELECT name FROM $table WHERE $pk = ?");
    $stmt->execute([$groupId]);
    $groupName = (string)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT p.person_id, p.full_name, COALESCE(NULLIF(MAX(r.email),''), p.email) AS email
                           FROM $roles r JOIN persons p ON p.person_id = r.person_id
                           WHERE r.$pk = ? AND p.accept_messages = 1 AND p.person_id <> ? GROUP BY p.person_id, p.full_name, p.email");
    $stmt->execute([$groupId, (int)($me['person_id'] ?? 0)]);
    $recipients = array_values(array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), function ($r) { return filter_var($r['email'], FILTER_VALIDATE_EMAIL); }));
    $title = 'Message everyone in ' . $groupName;
    $back  = ($groupType === 'organisation' ? 'organisation_detail.php?id=' : 'project_detail.php?id=') . $groupId;
    $usedToday = messages_sent_today($pdo, (int)$me['user_id'], true);
    $limit     = (int)$limits['admin_group_per_day'];
} else {
    // ---- One person ----
    $stmt = $pdo->prepare('SELECT person_id, full_name, accept_messages FROM persons WHERE person_id = ?');
    $stmt->execute([$personId]);
    $person = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$person) redirect('persons.php');
    $back = 'person_detail.php?id=' . $personId;
    if (!$person['accept_messages']) { set_flash('info', $person['full_name'] . ' doesn\'t accept messages.'); redirect($back); }
    $addresses = person_message_addresses($pdo, $personId);
    if (!$addresses) { set_flash('info', 'There\'s no email address recorded for ' . $person['full_name'] . '.'); redirect($back); }
    $title = 'Message ' . $person['full_name'];
    $usedToday = messages_sent_today($pdo, (int)$me['user_id'], false);
    $limit     = (int)$limits['per_user_per_day'];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM message_log WHERE sender_user_id = ? AND recipient_person_id = ? AND sent_at >= CURDATE()');
    $stmt->execute([$me['user_id'], $personId]);
    $alreadyToday = (int)$stmt->fetchColumn() > 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $subject = trim((string)($_POST['subject'] ?? ''));
    $body    = trim((string)($_POST['body'] ?? ''));
    $body    = str_replace(['{{', '}}'], ['{ {', '} }'], $body); // a message can't carry the email link markup
    $senderName = user_label($me);
    if (!$replyTo)                                $error = 'Your entry has no email address for replies. Add one to your entry first.';
    elseif ($usedToday >= $limit)                 $error = 'You\'ve reached today\'s limit of ' . $limit . '. Try again tomorrow.';
    elseif (!$groupType && $alreadyToday)         $error = 'You\'ve already messaged ' . $person['full_name'] . ' today.';
    elseif ($subject === '' || $body === '')      $error = 'Add a subject and a message.';
    elseif (mb_strlen($body) > 5000)              $error = 'Keep the message under 5,000 characters.';

    if (!$error && $groupType) {
        $sent = 0;
        foreach ($recipients as $r) {
            $text = "$senderName, an admin of $groupName in the " . group_full() . " stakeholder database, has sent this message to everyone linked to $groupName.\n"
                  . "Reply to this email to answer $senderName directly.\n\n---\n\n$body\n\n---\n"
                  . "You're receiving this because the " . group_full() . " stakeholder database lists you with $groupName. "
                  . "{{Stop messages from database users|" . unsubscribe_link($pdo, (int)$r['person_id']) . "}}\n";
            if (send_email($r['email'], $subject, $text, $replyTo, $senderName)) $sent++;
        }
        $pdo->prepare('INSERT INTO message_log (sender_user_id, group_type, group_id, via, recipients) VALUES (?,?,?,?,?)')
            ->execute([$me['user_id'], $groupType, $groupId, $groupType, $sent]);
        set_flash($sent ? 'success' : 'danger', $sent ? "Message sent to $sent " . ($sent === 1 ? 'person' : 'people') . '. Replies go to ' . $replyTo . '.' : 'The message couldn\'t be sent.');
        redirect($back);
    }
    if (!$error && !$groupType) {
        $key = (string)($_POST['via'] ?? '');
        if (!isset($addresses[$key])) $key = array_key_first($addresses);
        [$via, $viaId, $label, $to] = $addresses[$key];
        $text = "$senderName, a user of the " . group_full() . " stakeholder database, has sent you a message.\n"
              . "Reply to this email to answer $senderName directly. They don't see your email address unless you reply.\n\n---\n\n$body\n\n---\n"
              . "You're receiving this because the " . group_full() . " stakeholder database has an entry for you. "
              . "{{Stop messages from database users|" . unsubscribe_link($pdo, $personId) . "}}\n";
        $ok = send_email($to, $subject, $text, $replyTo, $senderName);
        if ($ok) {
            $pdo->prepare('INSERT INTO message_log (sender_user_id, recipient_person_id, via, via_id) VALUES (?,?,?,?)')
                ->execute([$me['user_id'], $personId, $via, $viaId ?: null]);
        }
        set_flash($ok ? 'success' : 'danger', $ok ? 'Message sent. Replies go to ' . $replyTo . '.' : 'The message couldn\'t be sent. Try again in a minute.');
        redirect($back);
    }
}

$pageTitle   = $title;
$breadcrumbs = [['label' => $title]];
require 'includes/header.php';
?>
<div class="page-header"><div><h1><?= h($title) ?></h1>
  <div class="subtitle"><?= help_link('messaging') ?> Replies go to you at <?= h($replyTo ?: 'no address on your entry yet') ?>.
  <?= (int)$usedToday ?> of <?= (int)$limit ?> <?= $groupType ? 'group messages' : 'messages' ?> used today.</div></div></div>
<?php show_flash(); ?>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<form method="POST" class="detail-form">
  <?= csrf_field() ?>
  <?php if ($groupType): ?>
    <input type="hidden" name="group" value="<?= h($groupType) ?>"><input type="hidden" name="id" value="<?= $groupId ?>">
    <p class="inline-field"><strong>To</strong>: <?= count($recipients) ?> <?= count($recipients) === 1 ? 'person' : 'people' ?> linked to <?= h($groupName) ?> who have an email address and accept messages. Each gets their own copy; nobody sees the others' addresses. People without an email address on record aren't included.</p>
  <?php else: ?>
    <input type="hidden" name="person" value="<?= $personId ?>">
    <p class="inline-field"><strong>Send to</strong>:
      <?php if (count($addresses) === 1): ?>
        <?= h(reset($addresses)[2]) ?>
      <?php else: ?>
        <select name="via">
          <?php foreach ($addresses as $k => $a): ?><option value="<?= h($k) ?>"><?= h($a[2]) ?></option><?php endforeach; ?>
        </select>
      <?php endif; ?>
      <span class="cell-meta" style="display:inline">you won't see the address</span></p>
  <?php endif; ?>
  <div class="form-group"><label for="subject">Subject</label>
    <input type="text" id="subject" name="subject" class="form-control" maxlength="150" required value="<?= h($_POST['subject'] ?? '') ?>"></div>
  <div class="form-group"><label for="body">Message</label>
    <textarea id="body" name="body" rows="8" class="form-control" maxlength="5000" required><?= h($_POST['body'] ?? '') ?></textarea>
    <div class="field-hint">Up to 5,000 characters. Your name and a line explaining why they got it are added automatically.</div></div>
  <div class="form-actions">
    <button class="btn btn-primary">Send</button>
    <a class="btn btn-ghost" href="<?= h($back) ?>">Cancel</a>
  </div>
</form>
<?php require 'includes/footer.php'; ?>
