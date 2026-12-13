</div><!-- /.container -->
<footer class="site-footer">
  Build <?= htmlspecialchars($appBuild ?? 'dev') ?> &middot; Stroke Ecosystem Stakeholder System &mdash; <a href="https://stroke.logicalmodel.net/flarum" target="_blank">Stroke Improvement Group</a>
  &middot; <a href="/stakeholders/help.php#cookies">Only a sign-in cookie</a>
  &middot; <a href="https://github.com/51monharr15/SIG-Stakeholder-Database" target="_blank">Based on the SIG Stakeholder Database</a> (AGPL)
</footer>
<script src="/stakeholders/js/livesearch.js?v=<?= htmlspecialchars($appBuild ?? 'dev') ?>"></script>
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
