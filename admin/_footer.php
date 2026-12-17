  </main>
  <footer class="appfoot"><?= h($__siteName ?? 'CMS') ?> · CMS + Booking · PHP + SQLite</footer>
</div>
<dialog id="confirmDialog" class="confirm-dialog" aria-labelledby="confirmTitle" aria-describedby="confirmMessage">
  <form method="dialog">
    <div class="confirm-dialog__body">
      <h2 id="confirmTitle">Konfirmasi tindakan</h2>
      <p id="confirmMessage"></p>
    </div>
    <div class="confirm-dialog__actions">
      <button class="btn" value="cancel" autofocus>Batal</button>
      <button class="btn danger" value="confirm" id="confirmOk">Ya, lanjutkan</button>
    </div>
  </form>
</dialog>
<script>
(function () {
  // Sticky navbar: show glass bar once the page is scrolled
  var topNav = document.querySelector('.topnav');
  if (topNav) {
    var syncNav = function () {
      topNav.classList.toggle('is-stuck', topNav.getBoundingClientRect().top <= 0.5);
    };
    window.addEventListener('scroll', syncNav, { passive: true });
    window.addEventListener('resize', syncNav);
    syncNav();
  }

  // Dropdowns (avatar + Booking) close on outside click
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.avatar-menu, details.nav-more').forEach(function (d) {
      if (d.open && !e.target.closest('details.avatar-menu, details.nav-more')) {
        d.open = false;
      }
    });
    var item = e.target.closest('.nav-more__item');
    if (item) {
      var more = item.closest('details.nav-more');
      if (more) more.open = false;
    }
  });
  document.addEventListener('click', function (e) {
    if (e.target.closest('.avatar-menu__item')) {
      var menu = e.target.closest('details.avatar-menu');
      if (menu) menu.open = false;
    }
  });

  // Image fields: preview from link or selected upload
  function imagePreviewSrc(field, value) {
    value = (value || '').trim();
    if (!value) return '';
    if (/^(https?:)?\/\//i.test(value) || value.charAt(0) === '/' || /^data:image\//i.test(value)) return value;
    var uploadBase = field.getAttribute('data-upload-base') || '';
    var siteBase = field.getAttribute('data-site-base') || '';
    if (value.indexOf('uploads/') === 0) return uploadBase + value.slice(8);
    if (/^b\d+\//.test(value)) return uploadBase + value;
    return siteBase + value;
  }
  function paintImagePreview(field, src) {
    var img = field.querySelector('[data-image-preview]');
    var placeholder = field.querySelector('[data-image-placeholder]');
    if (!img) return;
    if (src) {
      img.src = src;
      img.hidden = false;
      if (placeholder) placeholder.hidden = true;
    } else {
      img.removeAttribute('src');
      img.hidden = true;
      if (placeholder) placeholder.hidden = false;
    }
  }
  document.addEventListener('input', function (e) {
    var input = e.target.closest('[data-image-url]');
    if (!input) return;
    var field = input.closest('[data-image-field]');
    if (field) paintImagePreview(field, imagePreviewSrc(field, input.value));
  });
  document.addEventListener('change', function (e) {
    var fileInput = e.target.closest('[data-image-file]');
    if (!fileInput) return;
    var field = fileInput.closest('[data-image-field]');
    if (!field) return;
    var picked = field.querySelector('[data-image-picked]');
    var file = fileInput.files && fileInput.files[0];
    if (!file) {
      if (picked) {
        picked.hidden = true;
        picked.textContent = '';
      }
      var urlInput = field.querySelector('[data-image-url]');
      paintImagePreview(field, urlInput ? imagePreviewSrc(field, urlInput.value) : '');
      return;
    }
    paintImagePreview(field, URL.createObjectURL(file));
    if (picked) {
      picked.hidden = false;
      picked.textContent = 'Dipilih: ' + file.name + ' · tersimpan saat form disimpan';
    }
  });

  // Repeater add/remove
  function renumber(rep) {
    if (!rep) return;
    rep.querySelectorAll('.item-row').forEach(function (row, i) {
      var num = row.querySelector('.item-row__num');
      if (num) num.textContent = 'Item ' + (i + 1);
      row.querySelectorAll('[name]').forEach(function (el) {
        el.name = el.name.replace(/\[(?:__i__|\d+)\](\[[^\[\]]+\])$/, '[' + i + ']$1');
      });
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

  // Confirm actions with an accessible dialog, falling back to window.confirm.
  var confirmDialog = document.getElementById('confirmDialog');
  var confirmMessage = document.getElementById('confirmMessage');
  var confirmOk = document.getElementById('confirmOk');
  var pendingForm = null;

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.matches('[data-confirm]') || form.dataset.confirmed === '1') return;
    if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
      if (!window.confirm(form.getAttribute('data-confirm'))) e.preventDefault();
      return;
    }
    e.preventDefault();
    pendingForm = form;
    confirmMessage.textContent = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
    confirmOk.textContent = form.getAttribute('data-confirm-label') || 'Ya, lanjutkan';
    confirmDialog.returnValue = '';
    confirmDialog.showModal();
  });

  if (confirmDialog) {
    confirmDialog.addEventListener('click', function (e) {
      if (e.target === confirmDialog) confirmDialog.close('cancel');
    });
    confirmDialog.addEventListener('close', function () {
      if (confirmDialog.returnValue === 'confirm' && pendingForm) {
        pendingForm.dataset.confirmed = '1';
        pendingForm.submit();
      }
      pendingForm = null;
      confirmDialog.returnValue = '';
    });
  }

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
