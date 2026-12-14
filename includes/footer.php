</div><!-- /.container -->
<footer class="site-footer">
  Build <?= htmlspecialchars($appBuild ?? 'dev') ?> &middot; Stroke Stakeholder Ecosystem &mdash; <a href="https://stroke.logicalmodel.net/flarum" target="_blank">Stroke Improvement Group</a>
<?php
// Backup status, written each night by ops/backup.sh; always links to the log page
$bf = __DIR__ . '/../backup_status.txt';
$bl = is_readable($bf) ? (string)fgets(fopen($bf, 'r')) : '';
$bp = explode('|', trim($bl), 3);
echo '  &middot; <a href="/stakeholders/backup_log.php">' . htmlspecialchars(count($bp) === 3 ? $bp[2] : 'BACKUP: no report yet') . "</a>\n";
?>
  &middot; <a href="/stakeholders/help.php#cookies">How we remember you're signed in</a>
  &middot; <a href="https://github.com/51monharr15/SIG-Stakeholder-Database" target="_blank">Based on the SIG Stakeholder Database</a> (AGPL)
</footer>
<script src="/stakeholders/js/livesearch.js?v=<?= htmlspecialchars($appBuild ?? 'dev') ?>"></script>
<script>
// A link to #something lands below the sticky menu bar, not under it
(function () {
  function fix() {
    var h = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
    var n = document.querySelector('nav.site-nav');
    if (h && n) window.scrollTo(0, h.getBoundingClientRect().top + window.pageYOffset - n.offsetHeight - 8);
  }
  window.addEventListener('load', fix);
  window.addEventListener('hashchange', fix);
})();
</script>
<script>
// R46: every link that opens a new tab says so in its tooltip
(function () {
  function mark(root) {
    (root.querySelectorAll ? root : document).querySelectorAll('a[target="_blank"]').forEach(function (a) {
      if (a.dataset.newTab) return;
      a.dataset.newTab = 1;
      a.title = a.title ? a.title + ' (opens in a new tab)' : 'Opens in a new tab';
      if (!a.rel) a.rel = 'noopener';
    });
  }
  mark(document);
  new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) mark(n); }); }); })
    .observe(document.body, { childList: true, subtree: true });
})();
</script>
</body>
</html>
