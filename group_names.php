<?php // stakeholders/group_names.php — which name the database uses when it writes to people (system admins only)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only system admins can see this page.'); redirect('index.php'); }
$me = current_user();

function save_setting(PDO $pdo, string $name, string $value, int $uid): void {
    $pdo->prepare('INSERT INTO app_settings (name, value, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)')
        ->execute([$name, $value, $uid]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $list = group_names(); $cur = group_name_index(); $act = (string)($_POST['action'] ?? ''); $uid = (int)$me['user_id'];
    if ($act === 'use') {
        $i = (int)($_POST['i'] ?? -1);
        if (isset($list[$i])) { save_setting($pdo, 'group_names', json_encode($list), $uid); save_setting($pdo, 'group_name_current', (string)$i, $uid); set_flash('success', 'Now using ' . $list[$i]['short'] . '.'); }
    } elseif ($act === 'add') {
        $short = trim((string)($_POST['short'] ?? '')); $full = trim((string)($_POST['full'] ?? ''));
        if ($short === '' || $full === '') set_flash('danger', 'Give both a short name and a full name.');
        else { $list[] = ['short' => mb_substr($short, 0, 40), 'full' => mb_substr($full, 0, 150)]; save_setting($pdo, 'group_names', json_encode($list), $uid); save_setting($pdo, 'group_name_current', (string)$cur, $uid); set_flash('success', 'Added.'); }
    } elseif ($act === 'edit') {
        $i = (int)($_POST['i'] ?? -1);
        $short = trim((string)($_POST['short'] ?? '')); $full = trim((string)($_POST['full'] ?? ''));
        if (!isset($list[$i])) { }
        elseif ($short === '' || $full === '') set_flash('danger', 'Give both a short name and a full name.');
        else { $list[$i] = ['short' => mb_substr($short, 0, 40), 'full' => mb_substr($full, 0, 150)]; save_setting($pdo, 'group_names', json_encode($list), $uid); save_setting($pdo, 'group_name_current', (string)$cur, $uid); set_flash('success', 'Saved.'); }
    } elseif ($act === 'remove') {
        $i = (int)($_POST['i'] ?? -1);
        if (!isset($list[$i])) { }
        elseif ($i === $cur) set_flash('danger', 'That is the name in use. Choose another first.');
        elseif (count($list) <= 1) set_flash('danger', 'Keep at least one name.');
        else { array_splice($list, $i, 1); if ($cur > $i) $cur--; save_setting($pdo, 'group_names', json_encode($list), $uid); save_setting($pdo, 'group_name_current', (string)$cur, $uid); set_flash('success', 'Removed.'); }
    }
    redirect('group_names.php');
}

$list = group_names(); $cur = group_name_index();
$pageTitle   = 'Sender names';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Sender names']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Sender names</h1>
  <div class="subtitle">The name the database uses when it writes to people: the sign-up agreement and the emails it sends. Change any name in the boxes and press Save. The one marked In use stays until you choose another.</div></div></div>
<?php show_flash(); ?>
<div class="card"><div class="card-body">
  <table class="data-table" style="width:auto">
    <thead><tr><th>Short name</th><th>Full name</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $i => $r): ?>
      <tr>
        <td><input type="text" name="short" form="e<?= $i ?>" value="<?= h($r['short']) ?>" maxlength="40" style="width:8em"></td>
        <td><input type="text" name="full" form="e<?= $i ?>" value="<?= h($r['full']) ?>" maxlength="150" style="min-width:22em"></td>
        <td style="white-space:nowrap">
          <form id="e<?= $i ?>" method="POST" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="i" value="<?= $i ?>"><button class="btn btn-sm btn-secondary">Save</button></form>
          <?php if ($i === $cur): ?> <strong>In use</strong>
          <?php else: ?>
            <form method="POST" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="use"><input type="hidden" name="i" value="<?= $i ?>"><button class="btn btn-sm btn-secondary">Use this one</button></form>
            <form method="POST" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="i" value="<?= $i ?>"><button class="btn btn-sm btn-ghost">Delete</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div></div>
<div class="card"><div class="card-header">Add a name</div><div class="card-body">
  <form method="POST" class="search-bar"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <input type="text" name="short" placeholder="Short name, for example WSO" maxlength="40">
    <input type="text" name="full" placeholder="Full name, for example World Stroke Organization" maxlength="150" style="min-width:20em">
    <button class="btn btn-sm btn-secondary">Add</button>
  </form>
</div></div>
<?php require 'includes/footer.php'; ?>
