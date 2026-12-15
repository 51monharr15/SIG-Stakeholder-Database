<?php // stakeholders/categories.php — the list of person categories and their pin colours (system admins)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!is_superadmin()) { set_flash('danger', 'Only system admins can change categories.'); redirect('help.php#map-categories'); }
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do   = (string)($_POST['do'] ?? '');
    $id   = (int)($_POST['category_id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $col  = strtoupper(trim((string)($_POST['pin_colour'] ?? '')));
    $log  = function (string $what, int $cid, array $detail) use ($pdo, $me) {
        $pdo->prepare('INSERT INTO edit_log (user_id, page, entity_type, entity_id, action, after_json) VALUES (?,?,?,?,?,?)')
            ->execute([(int)$me['user_id'], 'categories.php', 'category', $cid ?: null, $what, json_encode($detail, JSON_UNESCAPED_UNICODE)]);
    };
    try {
        if ($do === 'add' || $do === 'save') {
            if ($name === '') throw new RuntimeException('Give the category a name.');
            if (!preg_match('/^#[0-9A-F]{6}$/', $col)) throw new RuntimeException('Pick a colour.');
        }
        if ($do === 'add') {
            $max = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM person_categories')->fetchColumn();
            $pdo->prepare('INSERT INTO person_categories (name, pin_colour, sort_order) VALUES (?,?,?)')->execute([$name, $col, $max + 10]);
            $log('add', (int)$pdo->lastInsertId(), ['name' => $name, 'pin_colour' => $col]);
            set_flash('success', 'Added ' . $name . '.');
        } elseif ($do === 'save') {
            $pdo->prepare('UPDATE person_categories SET name = ?, pin_colour = ? WHERE category_id = ?')->execute([$name, $col, $id]);
            $log('update', $id, ['name' => $name, 'pin_colour' => $col]);
            set_flash('success', 'Saved ' . $name . '.');
        } elseif ($do === 'self_only') {
            $on = !empty($_POST['self_only']) ? 1 : 0;
            $pdo->prepare('UPDATE person_categories SET self_only = ? WHERE category_id = ?')->execute([$on, $id]);
            $log('self_only', $id, ['self_only' => $on]);
            set_flash('success', $on ? 'Only the person can now set this category.' : 'Anyone who can edit an entry can now set this category.');
        } elseif ($do === 'up' || $do === 'down') {
            $rows = $pdo->query('SELECT category_id FROM person_categories ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN);
            $i = array_search((string)$id, array_map('strval', $rows), true);
            $j = $do === 'up' ? $i - 1 : $i + 1;
            if ($i !== false && isset($rows[$j])) { [$rows[$i], $rows[$j]] = [$rows[$j], $rows[$i]]; }
            $up = $pdo->prepare('UPDATE person_categories SET sort_order = ? WHERE category_id = ?');
            foreach (array_values($rows) as $k => $cid) $up->execute([($k + 1) * 10, (int)$cid]);
            $log('reorder', $id, ['order' => $rows]);
        } elseif ($do === 'delete') {
            $n = $pdo->prepare('SELECT COUNT(*) FROM person_category_links WHERE category_id = ?');
            $n->execute([$id]);
            if ((int)$n->fetchColumn() > 0) throw new RuntimeException('Take everyone out of that category first; it\'s still in use.');
            $pdo->prepare('DELETE FROM person_categories WHERE category_id = ?')->execute([$id]);
            $log('delete', $id, []);
            set_flash('success', 'Category removed.');
        }
    } catch (PDOException $e) {
        set_flash('danger', 'There\'s already a category with that name.');
    } catch (RuntimeException $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('categories.php');
}

$cats = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM person_category_links l WHERE l.category_id = c.category_id) AS people
                     FROM person_categories c ORDER BY c.sort_order, c.name')->fetchAll(PDO::FETCH_ASSOC);

$pageTitle   = 'Categories';
$breadcrumbs = [['label' => 'Admins', 'url' => 'admins.php'], ['label' => 'Categories']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Categories</h1>
  <div class="subtitle"><?= help_link('map-categories') ?> They colour the map pins and filter the people list and map. When someone is in several, the one highest in this list sets their pin colour.</div></div></div>
<?php show_flash(); ?>
<div class="table-wrap"><table class="data-table">
  <thead><tr><th>Order</th><th>Name and colour</th><th>Who can set it</th><th>People</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($cats as $i => $c): ?>
    <tr>
      <td>
        <form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
          <button class="btn btn-sm btn-ghost" name="do" value="up" <?= $i === 0 ? 'disabled' : '' ?> title="Move up">↑</button>
          <button class="btn btn-sm btn-ghost" name="do" value="down" <?= $i === count($cats) - 1 ? 'disabled' : '' ?> title="Move down">↓</button>
        </form>
      </td>
      <td>
        <form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
          <input type="color" name="pin_colour" value="<?= h($c['pin_colour']) ?>" title="Pin colour">
          <input name="name" class="form-control input-inline" value="<?= h($c['name']) ?>" required>
          <button class="btn btn-sm btn-secondary" name="do" value="save">Save</button>
        </form>
      </td>
      <td>
        <form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>"><input type="hidden" name="do" value="self_only">
          <label class="checkbox-line" style="margin:0"><input type="checkbox" name="self_only" value="1" <?= !empty($c['self_only']) ? 'checked' : '' ?> onchange="this.form.submit()"> Only the person themselves</label>
        </form>
      </td>
      <td><a href="persons.php?cat=<?= (int)$c['category_id'] ?>"><?= (int)$c['people'] ?></a></td>
      <td><?php if (!$c['people']): ?>
        <form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
          <button class="btn btn-sm btn-ghost" name="do" value="delete" onclick="return confirm('Remove this category?')">Remove</button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<form method="POST" class="search-panel"><?= csrf_field() ?>
  <strong>Add a category</strong>
  <input type="color" name="pin_colour" value="#3A7BD5" title="Pin colour">
  <input name="name" class="form-control input-inline" required placeholder="For example Carer">
  <button class="btn btn-sm btn-primary" name="do" value="add">Add</button>
</form>
<?php require 'includes/footer.php'; ?>
