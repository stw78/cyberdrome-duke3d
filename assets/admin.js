/* Duke Nukem 3D admin page: live previews for the engine cards, mouse speed and start screen title. */
(function () {
  'use strict';
  var root = document.querySelector('.cdk-admin');
  if (!root) return;

  // Mark the chosen default engine's card as soon as the radio changes.
  root.querySelectorAll('.cdk-engine input[type=radio]').forEach(function (r) {
    r.addEventListener('change', function () {
      root.querySelectorAll('.cdk-engine').forEach(function (c) {
        c.classList.toggle('is-default', c.contains(r) && r.checked);
      });
    });
  });

  root.querySelectorAll('input[data-out]').forEach(function (inp) {
    var out = document.getElementById(inp.getAttribute('data-out'));
    if (!out) return;
    inp.addEventListener('input', function () { out.textContent = inp.value + ' %'; });
  });

  var title = document.getElementById('cdk-title'), titleOut = document.getElementById('cdk-title-out');
  if (title && titleOut) title.addEventListener('input', function () { titleOut.textContent = title.value || 'DUKE NUKEM 3D'; });

  // Highlight the section in view in the top menu.
  var links = root.querySelectorAll('.cdk-nav a');
  if ('IntersectionObserver' in window && links.length) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        links.forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('href') === '#' + en.target.id); });
      });
    }, { rootMargin: '-40% 0px -55% 0px' });
    links.forEach(function (a) { var t = document.querySelector(a.getAttribute('href')); if (t) io.observe(t); });
  }
})();
