<?php
/**
 * admin/form-builder.php — susun field formulir dengan drag & drop + preview.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Forms;

$formId = (int)($_GET['id'] ?? $_POST['form_id'] ?? 0);
$form = Forms::get($formId);
if (!$form) {
    http_response_code(404);
    require __DIR__ . '/_header.php';
    echo '<div class="page-head"><div><h2>Formulir tidak ditemukan</h2><p class="sub">Formulir ini tidak ada atau milik bisnis lain.</p></div></div>';
    echo '<p><a class="btn" href="forms.php">← Kembali ke daftar formulir</a></p>';
    require __DIR__ . '/_footer.php';
    exit;
}

$message = '';
$error = '';
$openFieldId = (int)($_GET['edit'] ?? 0);
$lastAction = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lastAction = (string)($_POST['action'] ?? '');
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            if ($lastAction === 'save_form') {
                Forms::update($formId, $_POST);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $formId . '&saved=form');
                exit;
            }
            if ($lastAction === 'add_field') {
                $newId = Forms::addField($formId, (string)($_POST['type'] ?? 'text'));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $formId . '&saved=field&edit=' . $newId . '#field-' . $newId);
                exit;
            }
            if ($lastAction === 'save_field') {
                $fieldId = (int)($_POST['field_id'] ?? 0);
                Forms::saveField($formId, $_POST, $fieldId);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $formId . '&saved=field&edit=' . $fieldId . '#field-' . $fieldId);
                exit;
            }
            if ($lastAction === 'duplicate_field') {
                $newId = Forms::duplicateField((int)($_POST['field_id'] ?? 0));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $formId . '&saved=field&edit=' . $newId . '#field-' . $newId);
                exit;
            }
            if ($lastAction === 'delete_field') {
                Forms::deleteField((int)($_POST['field_id'] ?? 0));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $formId . '&saved=deleted');
                exit;
            }
            if ($lastAction === 'move_field') {
                Forms::moveField($formId, (int)($_POST['field_id'] ?? 0), (int)($_POST['direction'] ?? 0));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $formId . '&saved=moved#builder-fields');
                exit;
            }
            if ($lastAction === 'reorder') {
                Forms::reorder($formId, (array)($_POST['order'] ?? []));
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true]);
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
            if ($lastAction === 'save_field') {
                $openFieldId = (int)($_POST['field_id'] ?? 0);
            }
        }
    }
}

if (isset($_GET['created'])) {
    $message = 'Formulir dibuat. Tambahkan field, atur tampilan, lalu tempel penandanya di template.';
} elseif (isset($_GET['duplicated'])) {
    $message = 'Formulir diduplikasi dalam keadaan nonaktif. Periksa field dan kuncinya sebelum diaktifkan.';
} elseif (isset($_GET['saved'])) {
    $message = match ((string)$_GET['saved']) {
        'form' => 'Pengaturan formulir disimpan.',
        'field' => 'Field disimpan.',
        'deleted' => 'Field dihapus.',
        'moved' => 'Urutan field diperbarui.',
        default => 'Perubahan disimpan.',
    };
}

$form = Forms::get($formId) ?: $form;
$fields = Forms::fields($formId, false);
$previewFields = Forms::fields($formId, true);
$formDraft = $form;
if ($error !== '' && $lastAction === 'save_form') {
    $formDraft = array_merge($form, $_POST);
    $formDraft['is_active'] = isset($_POST['is_active']) ? 1 : 0;
}

require __DIR__ . '/_header.php';
?>
<style>
.builder-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(320px,390px);gap:18px;align-items:start}
.builder-side{position:sticky;top:16px;display:grid;gap:18px}
.builder-palette{display:flex;flex-wrap:wrap;gap:7px}
.builder-palette button{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border:1px solid rgba(255,255,255,.13);border-radius:999px;background:rgba(255,255,255,.06);box-shadow:inset 0 1px 0 rgba(255,255,255,.09);color:#e9e7f0;font:inherit;font-size:11.5px;font-weight:600;cursor:pointer;transition:background .15s ease,border-color .15s ease,color .15s ease}
.builder-palette button:hover{border-color:rgba(140,190,255,.6);color:#fff;background:rgba(255,255,255,.13)}
.builder-field{border:1px solid rgba(255,255,255,.10);border-radius:14px;background:linear-gradient(160deg,rgba(255,255,255,.075),rgba(255,255,255,.025));backdrop-filter:blur(20px) saturate(150%);-webkit-backdrop-filter:blur(20px) saturate(150%);box-shadow:inset 0 1px 0 rgba(255,255,255,.10);margin-bottom:10px;overflow:hidden}
.builder-field.is-dragging{opacity:.45}
.builder-field__head{display:flex;align-items:center;gap:8px;padding:10px 12px;flex-wrap:wrap}
.builder-field__head strong{font-size:13px;color:#f2f1f6}
.builder-field__body{padding:14px;border-top:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.025)}
.builder-drag{padding:4px 5px;border:0;background:transparent;color:var(--muted);font-size:17px;line-height:1;cursor:grab;touch-action:none}
.builder-drag:active{cursor:grabbing}
.builder-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-left:auto}
.builder-actions form{display:inline}
.builder-actions .btn{padding:5px 9px;font-size:11px}
.builder-snippet{margin:0;padding:11px 12px;background:#1a191f;border:1px solid var(--line);border-radius:10px;overflow:auto;white-space:pre-wrap;word-break:break-word;font-size:11.5px;color:#d8d6e2}
.builder-empty{padding:28px 16px;text-align:center;color:var(--muted);border:1px dashed var(--line-strong);border-radius:14px;background:#1d1c23}
.builder-tip{margin:8px 0 0;color:var(--muted);font-size:11.5px;line-height:1.5}
@media (max-width:1100px){.builder-layout{grid-template-columns:1fr}.builder-side{position:static}}
</style>

<div class="page-head">
  <div class="page-head__main">
    <h2><?= h($form['name']) ?></h2>
    <p class="sub">Susun field, atur tampilan, lalu tempel penandanya di template. <code><?= h($form['form_key']) ?></code></p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="forms.php">← Semua formulir</a>
    <a class="btn" href="form-submissions.php?form_id=<?= (int)$form['id'] ?>">Submission</a>
    <a class="btn primary" href="#builder-fields">+ Tambah field</a>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert ok" role="status">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
    <span><?= h($message) ?></span>
  </div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert err" role="alert">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5"></path><path d="M12 16h.01"></path></svg>
    <span><?= h($error) ?></span>
  </div>
<?php endif; ?>

<div class="builder-layout">
  <div style="display:grid;gap:18px;min-width:0">
    <section class="panel">
      <div class="panel__head">
        <h3>Pengaturan formulir</h3>
        <span class="spacer"></span>
        <span class="badge <?= !empty($formDraft['is_active']) ? 'confirmed' : 'cancelled' ?>"><?= !empty($formDraft['is_active']) ? 'Aktif' : 'Nonaktif' ?></span>
      </div>
      <form method="post">
        <div class="panel__body">
          <?= adminCsrfInput() ?>
          <input type="hidden" name="action" value="save_form">
          <div class="form-grid">
            <div class="field">
              <label class="field__label" for="fb-name">Nama formulir <span class="req" aria-hidden="true">*</span></label>
              <input id="fb-name" name="name" value="<?= h($formDraft['name'] ?? '') ?>" required data-slug-source>
            </div>
            <div class="field">
              <label class="field__label" for="fb-key">Kunci formulir</label>
              <input id="fb-key" name="form_key" value="<?= h($formDraft['form_key'] ?? '') ?>" data-slug-target>
              <div class="field__hint">Dipakai di template: <code>&lt;div data-cms-form="<?= h($formDraft['form_key'] ?? '') ?>"&gt;</code>. Mengubah kunci memutus penanda yang sudah dipasang.</div>
            </div>
            <div class="field">
              <label class="field__label" for="fb-headline">Judul yang tampil</label>
              <input id="fb-headline" name="headline" value="<?= h($formDraft['headline'] ?? '') ?>" placeholder="Kosongkan untuk memakai nama formulir">
            </div>
            <div class="field">
              <label class="field__label" for="fb-submit">Label tombol kirim</label>
              <input id="fb-submit" name="submit_label" value="<?= h($formDraft['submit_label'] ?? 'Kirim') ?>">
            </div>
            <div class="field field--full">
              <label class="field__label" for="fb-description">Deskripsi</label>
              <textarea id="fb-description" name="description" style="min-height:68px"><?= h($formDraft['description'] ?? '') ?></textarea>
            </div>
            <div class="field field--full">
              <label class="field__label" for="fb-success">Pesan setelah terkirim</label>
              <input id="fb-success" name="success_message" value="<?= h($formDraft['success_message'] ?? '') ?>">
            </div>
            <div class="field">
              <label class="field__label" for="fb-notify">Email notifikasi</label>
              <input id="fb-notify" type="email" name="notify_email" value="<?= h($formDraft['notify_email'] ?? '') ?>" placeholder="opsional">
              <div class="field__hint">Kirim ringkasan submission ke email ini (jika email server aktif).</div>
            </div>
            <div class="field">
              <span class="field__label">Status</span>
              <label class="check">
                <input type="checkbox" name="is_active" value="1" <?= !empty($formDraft['is_active']) ? 'checked' : '' ?>>
                <span>Aktifkan formulir<small>Formulir nonaktif tidak dirender di template.</small></span>
              </label>
            </div>
          </div>
        </div>
        <div class="panel__foot">
          <button class="btn primary" type="submit">Simpan pengaturan</button>
        </div>
      </form>
    </section>

    <section class="panel" id="builder-fields">
      <div class="panel__head">
        <h3>Field formulir</h3>
        <span class="spacer"></span>
        <span class="muted" style="font-size:12px"><?= count($fields) ?> field</span>
      </div>
      <div class="panel__body">
        <form method="post" class="builder-palette" style="margin-bottom:14px">
          <?= adminCsrfInput() ?>
          <input type="hidden" name="action" value="add_field">
          <input type="hidden" name="form_id" value="<?= (int)$form['id'] ?>">
          <?php foreach (Forms::types() as $type => $info): ?>
            <button type="submit" name="type" value="<?= h($type) ?>">+ <?= h($info['label']) ?></button>
          <?php endforeach; ?>
        </form>

        <?php if (!$fields): ?>
          <div class="builder-empty">
            <strong>Belum ada field.</strong>
            <p style="margin:6px 0 0">Pilih jenis field di atas untuk mulai menyusun formulir.</p>
          </div>
        <?php else: ?>
          <div id="builderFieldList">
            <?php foreach ($fields as $field):
                $fieldId = (int)$field['id'];
                $isOpen = $openFieldId === $fieldId;
                $values = $field;
                if ($isOpen && $error !== '' && $lastAction === 'save_field') {
                    $values = array_merge($field, $_POST);
                    $values['required'] = isset($_POST['required']) ? 1 : 0;
                    $values['is_active'] = isset($_POST['is_active']) ? 1 : 0;
                }
                $type = (string)($values['type'] ?? 'text');
                if (!isset(Forms::types()[$type])) {
                    $type = 'text';
                }
                $isStatic = Forms::isStatic($type);
                $isChoice = Forms::isChoice($type);
            ?>
            <div class="builder-field" id="field-<?= $fieldId ?>" data-field-id="<?= $fieldId ?>">
              <div class="builder-field__head">
                <button type="button" class="builder-drag" draggable="true" title="Geser untuk mengubah urutan" aria-label="Geser field">⠿</button>
                <span class="badge home"><?= h(Forms::typeLabel($type)) ?></span>
                <strong><?= h($values['label'] ?? '') ?></strong>
                <?php if (!empty($values['required'])): ?><span class="badge cancelled">Wajib</span><?php endif; ?>
                <?php if (empty($values['is_active'])): ?><span class="badge cancelled">Nonaktif</span><?php endif; ?>
                <div class="builder-actions">
                  <form method="post">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="action" value="move_field">
                    <input type="hidden" name="form_id" value="<?= (int)$form['id'] ?>">
                    <input type="hidden" name="field_id" value="<?= $fieldId ?>">
                    <input type="hidden" name="direction" value="-1">
                    <button class="btn small icon" type="submit" title="Naikkan" aria-label="Naikkan"><?= adminActionIcon('up') ?></button>
                  </form>
                  <form method="post">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="action" value="move_field">
                    <input type="hidden" name="form_id" value="<?= (int)$form['id'] ?>">
                    <input type="hidden" name="field_id" value="<?= $fieldId ?>">
                    <input type="hidden" name="direction" value="1">
                    <button class="btn small icon" type="submit" title="Turunkan" aria-label="Turunkan"><?= adminActionIcon('down') ?></button>
                  </form>
                  <form method="post" data-confirm="Duplikat field &quot;<?= h($values['label'] ?? '') ?>&quot;?" data-confirm-label="Ya, duplikat">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="action" value="duplicate_field">
                    <input type="hidden" name="form_id" value="<?= (int)$form['id'] ?>">
                    <input type="hidden" name="field_id" value="<?= $fieldId ?>">
                    <button class="btn small icon" type="submit" title="Duplikat field" aria-label="Duplikat field"><?= adminActionIcon('copy') ?></button>
                  </form>
                  <form method="post" data-confirm="Hapus field &quot;<?= h($values['label'] ?? '') ?>&quot;?" data-confirm-label="Ya, hapus">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="action" value="delete_field">
                    <input type="hidden" name="form_id" value="<?= (int)$form['id'] ?>">
                    <input type="hidden" name="field_id" value="<?= $fieldId ?>">
                    <button class="btn danger small icon" type="submit" title="Hapus field" aria-label="Hapus field"><?= adminActionIcon('trash') ?></button>
                  </form>
                  <button class="btn small primary icon" type="button" data-field-edit aria-expanded="<?= $isOpen ? 'true' : 'false' ?>" title="<?= $isOpen ? 'Tutup' : 'Edit' ?>" aria-label="<?= $isOpen ? 'Tutup' : 'Edit' ?>"><?= adminActionIcon($isOpen ? 'close' : 'edit') ?></button>
                </div>
              </div>
              <div class="builder-field__body" <?= $isOpen ? '' : 'hidden' ?>>
                <form method="post">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="action" value="save_field">
                  <input type="hidden" name="form_id" value="<?= (int)$form['id'] ?>">
                  <input type="hidden" name="field_id" value="<?= $fieldId ?>">
                  <div class="form-grid">
                    <div class="field field--full">
                      <label class="field__label" for="f<?= $fieldId ?>-label">Label <span class="req" aria-hidden="true">*</span></label>
                      <input id="f<?= $fieldId ?>-label" name="label" value="<?= h($values['label'] ?? '') ?>" required>
                    </div>
                    <div class="field">
                      <label class="field__label" for="f<?= $fieldId ?>-key">Kunci data</label>
                      <input id="f<?= $fieldId ?>-key" name="field_key" value="<?= h($values['field_key'] ?? '') ?>" placeholder="otomatis dari label">
                    </div>
                    <div class="field">
                      <label class="field__label" for="f<?= $fieldId ?>-type">Jenis</label>
                      <select id="f<?= $fieldId ?>-type" name="type" data-field-type>
                        <?php foreach (Forms::types() as $optionType => $info): ?>
                          <option value="<?= h($optionType) ?>" <?= $type === $optionType ? 'selected' : '' ?>><?= h($info['label']) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="field js-input-only" <?= $isStatic ? 'hidden' : '' ?>>
                      <label class="field__label" for="f<?= $fieldId ?>-placeholder">Placeholder</label>
                      <input id="f<?= $fieldId ?>-placeholder" name="placeholder" value="<?= h($values['placeholder'] ?? '') ?>">
                    </div>
                    <div class="field">
                      <label class="field__label" for="f<?= $fieldId ?>-width">Lebar</label>
                      <select id="f<?= $fieldId ?>-width" name="width">
                        <option value="full" <?= ($values['width'] ?? 'full') === 'full' ? 'selected' : '' ?>>Penuh</option>
                        <option value="half" <?= ($values['width'] ?? '') === 'half' ? 'selected' : '' ?>>Setengah</option>
                      </select>
                    </div>
                    <div class="field field--full">
                      <label class="field__label" for="f<?= $fieldId ?>-help">Teks bantuan</label>
                      <input id="f<?= $fieldId ?>-help" name="help_text" value="<?= h($values['help_text'] ?? '') ?>">
                    </div>
                    <div class="field field--full js-choice-only" <?= $isChoice ? '' : 'hidden' ?>>
                      <label class="field__label" for="f<?= $fieldId ?>-options">Opsi pilihan</label>
                      <textarea id="f<?= $fieldId ?>-options" name="options" style="min-height:76px" placeholder="Satu opsi per baris"><?= h($values['options'] ?? '') ?></textarea>
                      <div class="field__hint">Hanya dipakai untuk Dropdown dan Pilihan ganda.</div>
                    </div>
                    <div class="field js-input-only" <?= $isStatic ? 'hidden' : '' ?>>
                      <span class="field__label">Kewajiban</span>
                      <label class="check">
                        <input type="checkbox" name="required" value="1" <?= !empty($values['required']) ? 'checked' : '' ?>>
                        <span>Wajib diisi<small>Pelanggan harus mengisi field ini.</small></span>
                      </label>
                    </div>
                    <div class="field">
                      <span class="field__label">Status</span>
                      <label class="check">
                        <input type="checkbox" name="is_active" value="1" <?= !empty($values['is_active']) ? 'checked' : '' ?>>
                        <span>Tampilkan field<small>Field nonaktif tidak dirender.</small></span>
                      </label>
                    </div>
                  </div>
                  <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
                    <button class="btn primary" type="submit">Simpan field</button>
                  </div>
                </form>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <p class="builder-tip">Geser ikon ⠿ untuk mengubah urutan, atau pakai tombol ↑/↓. Perubahan urutan langsung disimpan.</p>
        <?php endif; ?>
      </div>
    </section>

    <section class="panel">
      <div class="panel__head"><h3>Sematkan di template</h3></div>
      <div class="panel__body">
        <p class="muted" style="margin:0 0 8px">Tempel penanda ini di HTML template pada posisi formulir ingin tampil:</p>
        <pre class="builder-snippet" id="embedSnippet">&lt;div data-cms-form="<?= h($form['form_key']) ?>"&gt;&lt;/div&gt;</pre>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
          <button class="btn small icon" type="button" id="copySnippet" title="Salin penanda" aria-label="Salin penanda"><?= adminActionIcon('copy') ?></button>
          <span class="builder-tip" id="copyStatus" aria-live="polite"></span>
        </div>
        <p class="builder-tip">Formulir dirender server-side. Template cukup menyediakan wadah; CSS dasar ikut disuntikkan dan bisa ditimpa dari CSS template.</p>
      </div>
    </section>
  </div>

  <aside class="builder-side">
    <section class="panel">
      <div class="panel__head">
        <h3>Pratinjau</h3>
        <span class="spacer"></span>
        <span class="badge <?= !empty($formDraft['is_active']) ? 'confirmed' : 'cancelled' ?>"><?= !empty($formDraft['is_active']) ? 'Aktif' : 'Draft' ?></span>
      </div>
      <div class="panel__body" id="formPreview">
        <div id="formPreviewBody"><?= Forms::preview($form, $previewFields) ?></div>
      </div>
    </section>
  </aside>
</div>

<script>
(function () {
  var formId = <?= (int)$form['id'] ?>;
  var csrfInput = document.querySelector('input[name="csrf"]');
  var previewBody = document.getElementById('formPreviewBody');
  var list = document.getElementById('builderFieldList');

  // Pindahkan style form ke <head> agar tidak hilang saat preview dirender ulang.
  var injectedStyle = document.querySelector('#formPreview style[data-cms-form-style]');
  if (injectedStyle) document.head.appendChild(injectedStyle);

  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  function fieldData(card) {
    var q = function (selector) { return card.querySelector(selector); };
    var required = q('[name="required"]');
    var active = q('[name="is_active"]');
    return {
      label: q('[name="label"]').value,
      type: q('[data-field-type]').value,
      placeholder: q('[name="placeholder"]') ? q('[name="placeholder"]').value : '',
      help: q('[name="help_text"]') ? q('[name="help_text"]').value : '',
      options: q('[name="options"]') ? q('[name="options"]').value : '',
      width: q('[name="width"]') ? q('[name="width"]').value : 'full',
      required: required ? required.checked : false,
      active: active ? active.checked : true
    };
  }

  function fieldHtml(f, index) {
    if (!f.active) return '';
    var id = 'preview-' + index;
    var width = f.width === 'half' ? ' cms-form__field--half' : '';
    var label = esc(f.label || 'Field');
    var help = f.help ? '<p class="cms-form__help">' + esc(f.help).replace(/\n/g, '<br>') + '</p>' : '';
    var req = f.required ? ' <span class="cms-form__req">*</span>' : '';
    var options = f.options.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean);

    if (f.type === 'heading') {
      return '<div class="cms-form__field cms-form__field--full cms-form__field--static"><h3 class="cms-form__heading">' + label + '</h3>' + help + '</div>';
    }
    if (f.type === 'paragraph') {
      return '<div class="cms-form__field cms-form__field--full cms-form__field--static"><p class="cms-form__paragraph">' + label.replace(/\n/g, '<br>') + '</p>' + help + '</div>';
    }
    var html = '<div class="cms-form__field cms-form__field--' + (f.width === 'half' ? 'half' : 'full') + '">';
    if (f.type === 'checkbox' || f.type === 'consent') {
      html += '<label class="cms-form__check"><input type="checkbox"> <span>' + label + req + '</span></label>';
    } else if (f.type === 'radio') {
      html += '<fieldset class="cms-form__choice-group"><legend>' + label + req + '</legend>';
      options.forEach(function (opt, i) {
        html += '<label class="cms-form__choice"><input type="radio" name="' + id + '"> <span>' + esc(opt) + '</span></label>';
      });
      html += '</fieldset>';
    } else {
      html += '<span class="cms-form__label">' + label + req + '</span>';
      if (f.type === 'textarea') {
        html += '<textarea class="cms-form__input cms-form__textarea" placeholder="' + esc(f.placeholder) + '"></textarea>';
      } else if (f.type === 'select') {
        html += '<select class="cms-form__input cms-form__select"><option>' + esc(f.placeholder || '— Pilih —') + '</option>';
        options.forEach(function (opt) { html += '<option>' + esc(opt) + '</option>'; });
        html += '</select>';
      } else {
        var types = {email:'email',tel:'tel',number:'number',url:'url',date:'date',time:'time'};
        html += '<input class="cms-form__input" type="' + (types[f.type] || 'text') + '" placeholder="' + esc(f.placeholder) + '">';
      }
    }
    html += help + '</div>';
    return html;
  }

  function renderPreview() {
    if (!previewBody) return;
    var cards = list ? list.querySelectorAll('[data-field-id]') : [];
    var settings = {
      headline: document.getElementById('fb-headline'),
      name: document.getElementById('fb-name'),
      description: document.getElementById('fb-description'),
      submit: document.getElementById('fb-submit')
    };
    var title = settings.headline && settings.headline.value.trim() !== ''
      ? settings.headline.value
      : (settings.name ? settings.name.value : 'Formulir');
    var html = '<div class="cms-form"><h2 class="cms-form__title">' + esc(title) + '</h2>';
    if (settings.description && settings.description.value.trim() !== '') {
      html += '<p class="cms-form__description">' + esc(settings.description.value).replace(/\n/g, '<br>') + '</p>';
    }
    html += '<div class="cms-form__grid">';
    Array.prototype.forEach.call(cards, function (card, i) { html += fieldHtml(fieldData(card), i); });
    html += '</div>';
    html += '<button type="button" class="cms-form__submit" disabled>' + esc(settings.submit ? settings.submit.value : 'Kirim') + '</button>';
    html += '</div>';
    previewBody.innerHTML = html;
  }

  // Buka/tutup editor field.
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-field-edit]');
    if (toggle) {
      var card = toggle.closest('.builder-field');
      var body = card ? card.querySelector('.builder-field__body') : null;
      if (!body) return;
      body.hidden = !body.hidden;
      toggle.textContent = body.hidden ? 'Edit' : 'Tutup';
      toggle.setAttribute('aria-expanded', body.hidden ? 'false' : 'true');
      return;
    }
  });

  // Tampilkan field yang relevan sesuai jenis.
  function syncType(card) {
    var type = card.querySelector('[data-field-type]');
    if (!type) return;
    var value = type.value;
    var staticTypes = ['heading', 'paragraph'];
    card.querySelectorAll('.js-input-only').forEach(function (el) { el.hidden = staticTypes.indexOf(value) !== -1; });
    card.querySelectorAll('.js-choice-only').forEach(function (el) { el.hidden = ['select', 'radio'].indexOf(value) === -1; });
  }

  if (list) {
    list.addEventListener('change', function (e) {
      var card = e.target.closest('.builder-field');
      if (!card) return;
      if (e.target.matches('[data-field-type]')) syncType(card);
      renderPreview();
    });
    list.addEventListener('input', renderPreview);
    ['fb-name', 'fb-headline', 'fb-description', 'fb-submit'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener('input', renderPreview);
    });
    list.querySelectorAll('.builder-field').forEach(syncType);
  }

  // Drag & drop urutan.
  var dragged = null;
  if (list) {
    list.addEventListener('dragstart', function (e) {
      var handle = e.target.closest('.builder-drag');
      if (!handle) return;
      dragged = handle.closest('.builder-field');
      if (dragged) {
        dragged.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', dragged.getAttribute('data-field-id')); } catch (err) {}
      }
    });
    list.addEventListener('dragend', function () {
      if (dragged) dragged.classList.remove('is-dragging');
      dragged = null;
    });
    list.addEventListener('dragover', function (e) {
      if (!dragged) return;
      e.preventDefault();
      var target = e.target.closest('.builder-field');
      if (!target || target === dragged) return;
      var rect = target.getBoundingClientRect();
      var after = (e.clientY - rect.top) > rect.height / 2;
      list.insertBefore(dragged, after ? target.nextSibling : target);
    });
    list.addEventListener('drop', function (e) {
      if (!dragged) return;
      e.preventDefault();
      var order = Array.prototype.map.call(list.querySelectorAll('[data-field-id]'), function (el) {
        return el.getAttribute('data-field-id');
      });
      var body = new URLSearchParams();
      body.set('action', 'reorder');
      body.set('form_id', String(formId));
      if (csrfInput) body.set('csrf', csrfInput.value);
      order.forEach(function (id) { body.append('order[]', id); });
      fetch(location.pathname + location.search, { method: 'POST', body: body, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
        .then(function (res) { return res.json(); })
        .then(function () { location.reload(); })
        .catch(function () { location.reload(); });
    });
  }

  // Salin penanda.
  var copyBtn = document.getElementById('copySnippet');
  var snippet = document.getElementById('embedSnippet');
  var copyStatus = document.getElementById('copyStatus');
  if (copyBtn && snippet) {
    copyBtn.addEventListener('click', function () {
      var text = snippet.textContent || '';
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
          if (copyStatus) copyStatus.textContent = 'Tersalin.';
        }).catch(function () {
          if (copyStatus) copyStatus.textContent = 'Salin manual: ' + text;
        });
      } else {
        if (copyStatus) copyStatus.textContent = 'Salin manual: ' + text;
      }
    });
  }
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
