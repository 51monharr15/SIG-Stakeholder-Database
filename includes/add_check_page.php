<?php
// stakeholders/includes/add_check_page.php — the page shown first by every Add button. Included by the three Add forms.
// Expects $addKind ('person', 'organisation' or 'project') and $pdo.
[$addOne, $addMany, $addForm, $addTitle] = add_kind_words($addKind);
$addTyped    = trim((string)($_GET['name'] ?? ''));
$pageTitle   = $addTitle;
$title       = $addTitle;
$breadcrumbs = [['label' => ucfirst($addMany), 'url' => $addMany . '.php'], ['label' => $addTitle]];
require __DIR__ . '/header.php';
?>
<div class="page-header"><div><h1><?= h($addTitle) ?></h1>
  <div class="subtitle">Check first whether the <?= h($addOne) ?> is already here.</div></div></div>
<?php show_flash(); ?>
<form method="GET" action="<?= h($addForm) ?>" id="addcheck" class="search-bar">
  <input type="text" id="addname" name="name" class="form-control" value="<?= h($addTyped) ?>" placeholder="Type the name of the <?= h($addOne) ?>" autocomplete="off" autofocus>
  <button class="btn btn-secondary">Check</button>
</form>
<div id="addmatches" aria-live="polite"><?= add_matches_html($pdo, $addKind, $addTyped) ?></div>
<script>
(function () {
  var box = document.getElementById('addname'), out = document.getElementById('addmatches'), t = null;
  box.addEventListener('input', function () {
    clearTimeout(t);
    t = setTimeout(function () {
      fetch('add_matches.php?kind=<?= h($addKind) ?>&q=' + encodeURIComponent(box.value), {credentials: 'same-origin'})
        .then(function (r) { return r.ok ? r.text() : ''; })
        .then(function (html) { if (html) out.innerHTML = html; });
    }, 200);
  });
})();
</script>
<?php require __DIR__ . '/footer.php'; ?>
