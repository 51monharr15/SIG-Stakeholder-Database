// Search as you type on the People, Organisations and Projects lists. The Search button still works without script.
(function () {
  var f = document.querySelector('form.search-bar');
  var list = document.getElementById('livelist');
  if (!f || !list) return;
  var q = f.querySelector('input[name=q]');
  var add = document.getElementById('addtyped');
  var timer = null, seq = 0;

  function addButton() {
    if (!add) return;
    var v = q.value.trim();
    add.hidden = !v;
    add.textContent = 'Add "' + v + '"';
    add.href = add.getAttribute('data-base') + '?name=' + encodeURIComponent(v);
    add.title = 'Opens the add form with "' + v + '" filled in, which you can edit';
  }
  function run() {
    var n = ++seq;
    var url = location.pathname + '?' + new URLSearchParams(new FormData(f)).toString();
    fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
      if (n !== seq) return;
      var d = new DOMParser().parseFromString(html, 'text/html');
      var nl = d.getElementById('livelist');
      if (!nl) return;
      list.innerHTML = nl.innerHTML;
      var s1 = document.querySelector('.page-header .subtitle'), s2 = d.querySelector('.page-header .subtitle');
      if (s1 && s2) s1.innerHTML = s2.innerHTML;
      history.replaceState(null, '', url);
    });
  }
  q.addEventListener('input', function () { addButton(); clearTimeout(timer); timer = setTimeout(run, 250); });
  f.addEventListener('change', function (e) { if (e.target !== q) run(); });
  f.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(timer); run(); });
  addButton();
})();
