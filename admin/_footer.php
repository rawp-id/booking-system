    </div>
    <footer style="margin-top:8px;padding:8px 24px 32px;color:var(--muted);font-size:12px;text-align:center">
      <?= h($__siteName ?? 'CMS') ?> · CMS + Booking · PHP + SQLite
    </footer>
  </div>
</div>
<script>
(function () {
  var sidebar = document.getElementById('sidebar');
  var toggle = document.getElementById('sidebarToggle');
  var backdrop = document.getElementById('sidebarBackdrop');
  function closeSidebar() {
    if (sidebar) sidebar.classList.remove('is-open');
    if (backdrop) backdrop.classList.remove('is-open');
  }
  if (toggle) toggle.addEventListener('click', function () {
    sidebar.classList.toggle('is-open');
    backdrop.classList.toggle('is-open');
  });
  if (backdrop) backdrop.addEventListener('click', closeSidebar);

  // Media picker
  var modal = document.getElementById('mediaModal');
  var activeInput = null;
  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-media-open]');
    if (opener && modal) {
      var field = opener.closest('.media-field');
      activeInput = field ? field.querySelector('input') : null;
      modal.hidden = false;
      return;
    }
    var pick = e.target.closest('[data-media-pick]');
    if (pick && activeInput) {
      activeInput.value = pick.getAttribute('data-media-pick');
      activeInput.dispatchEvent(new Event('input', { bubbles: true }));
      modal.hidden = true;
      activeInput = null;
      return;
    }
    if (e.target.closest('[data-media-close]') || e.target === modal) {
      modal.hidden = true;
      activeInput = null;
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal && !modal.hidden) {
      modal.hidden = true;
      activeInput = null;
    }
  });

  // Repeater add/remove
  function renumber(rep) {
    if (!rep) return;
    rep.querySelectorAll('.item-row').forEach(function (row, i) {
      var num = row.querySelector('.item-row__num');
      if (num) num.textContent = 'Item ' + (i + 1);
    });
  }
  document.addEventListener('click', function (e) {
    var add = e.target.closest('[data-add-item]');
    if (add) {
      var rep = add.closest('.repeater');
      var tpl = rep ? rep.querySelector('template') : null;
      var list = rep ? rep.querySelector('.repeater__list') : null;
      if (tpl && list) {
        var frag = tpl.content.cloneNode(true);
        var uid = '_' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
        frag.querySelectorAll('[id]').forEach(function (el) { el.id = el.id + uid; });
        frag.querySelectorAll('label[for]').forEach(function (el) { el.htmlFor = el.htmlFor + uid; });
        list.appendChild(frag);
        renumber(rep);
      }
      return;
    }
    var remove = e.target.closest('[data-remove-item]');
    if (remove) {
      var row = remove.closest('.item-row');
      var parentRep = remove.closest('.repeater');
      if (row) row.remove();
      renumber(parentRep);
    }
  });

  // Auto slug
  var titleInput = document.querySelector('[data-slug-source]');
  var slugInput = document.querySelector('[data-slug-target]');
  if (titleInput && slugInput) {
    var manual = slugInput.value.trim() !== '';
    slugInput.addEventListener('input', function () { manual = true; });
    titleInput.addEventListener('input', function () {
      if (manual) return;
      slugInput.value = titleInput.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    });
  }

  // Confirm delete forms
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.matches('[data-confirm]')) {
      if (!window.confirm(form.getAttribute('data-confirm'))) e.preventDefault();
    }
  });

  // Copy media URL
  document.addEventListener('click', function (e) {
    var copy = e.target.closest('[data-copy]');
    if (!copy) return;
    var field = copy.closest('.actions-row') ? copy.closest('.actions-row').querySelector('input') : null;
    if (!field) return;
    field.select();
    var done = function () {
      var old = copy.textContent;
      copy.textContent = 'Tersalin';
      setTimeout(function () { copy.textContent = old; }, 1400);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand('copy'); done(); });
    } else {
      document.execCommand('copy');
      done();
    }
  });
})();
</script>
</body>
</html>
