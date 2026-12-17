<?php
/**
 * admin/forms.php - daftar formulir umum dan pembuatan form baru.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Forms;

$message = '';
$error = '';
$draft = ['name' => '', 'form_key' => '', 'headline' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'create') {
                $id = Forms::create($_POST);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $id . '&created=1');
                exit;
            }
            if ($action === 'duplicate') {
                $id = Forms::duplicate((int)($_POST['id'] ?? 0));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: form-builder.php?id=' . $id . '&duplicated=1');
                exit;
            }
            if ($action === 'delete') {
                Forms::delete((int)($_POST['id'] ?? 0));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: forms.php?deleted=1');
                exit;
            }
            if ($action === 'toggle') {
                Forms::setActive((int)($_POST['id'] ?? 0), !empty($_POST['active']));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: forms.php?toggled=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
            if ($action === 'create') {
                $draft = [
                    'name' => (string)($_POST['name'] ?? ''),
                    'form_key' => (string)($_POST['form_key'] ?? ''),
                    'headline' => (string)($_POST['headline'] ?? ''),
                ];
            }
        }
    }
}

if (isset($_GET['deleted'])) {
    $message = 'Formulir dan seluruh submission-nya dihapus.';
}
if (isset($_GET['toggled'])) {
    $message = 'Status formulir diperbarui.';
}

$forms = Forms::all();
$showCreate = isset($_GET['new']) || $error !== '' && ($_POST['action'] ?? '') === 'create';

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Formulir</h2>
    <p class="sub">Susun formulir umum untuk halaman template, lalu tempelkan penandanya di HTML template.</p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="form-submissions.php">Semua submission</a>
    <a class="btn primary" href="forms.php?new=1#form-baru">+ Formulir baru</a>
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

<?php if ($showCreate): ?>
<section class="panel" id="form-baru">
  <div class="panel__head">
    <h3>Formulir baru</h3>
    <span class="spacer"></span>
    <a class="btn ghost small" href="forms.php">Tutup</a>
  </div>
  <form method="post">
    <div class="panel__body">
      <?= adminCsrfInput() ?>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="is_active" value="1">
      <div class="form-grid">
        <div class="field">
          <label class="field__label" for="form-name">Nama formulir <span class="req" aria-hidden="true">*</span></label>
          <input id="form-name" name="name" value="<?= h($draft['name']) ?>" required autocomplete="off" placeholder="Contoh: Hubungi kami" data-slug-source>
        </div>
        <div class="field">
          <label class="field__label" for="form-key">Kunci formulir</label>
          <input id="form-key" name="form_key" value="<?= h($draft['form_key']) ?>" placeholder="otomatis dari nama" data-slug-target>
          <div class="field__hint">Dipakai di template: <code>&lt;div data-cms-form="kunci"&gt;</code></div>
        </div>
        <div class="field field--full">
          <label class="field__label" for="form-headline">Judul yang tampil</label>
          <input id="form-headline" name="headline" value="<?= h($draft['headline']) ?>" placeholder="Contoh: Ada pertanyaan?">
          <div class="field__hint">Kosongkan untuk memakai nama formulir.</div>
        </div>
      </div>
    </div>
    <div class="panel__foot">
      <a class="btn" href="forms.php">Batal</a>
      <button class="btn primary" type="submit">Buat &amp; susun field</button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h3>Daftar formulir</h3>
    <span class="spacer"></span>
    <a class="btn small" href="form-submissions.php">Lihat submission</a>
  </div>

  <?php if (!$forms): ?>
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="8" y1="13" x2="16" y2="13"></line><line x1="8" y1="17" x2="13" y2="17"></line></svg>
      </div>
      <h3>Belum ada formulir</h3>
      <p>Buat formulir seperti halaman kontak, pendaftaran, atau survei. Setelah disusun, developer menempelkan penanda form di template.</p>
      <a class="btn primary" href="forms.php?new=1#form-baru">+ Formulir baru</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Formulir</th>
            <th scope="col">Field</th>
            <th scope="col">Submission</th>
            <th scope="col">Status</th>
            <th scope="col" style="text-align:right">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($forms as $form): ?>
          <tr>
            <td>
              <div class="cell-title"><a href="form-builder.php?id=<?= (int)$form['id'] ?>"><?= h($form['name']) ?></a></div>
              <div class="cell-mono"><?= h($form['form_key']) ?></div>
            </td>
            <td data-label="Field"><?= (int)$form['field_count'] ?></td>
            <td data-label="Submission">
              <?php if ((int)$form['submission_count'] > 0): ?>
                <a href="form-submissions.php?form_id=<?= (int)$form['id'] ?>"><?= (int)$form['submission_count'] ?></a>
                <?php if ((int)$form['new_count'] > 0): ?>
                  <span class="badge confirmed" style="margin-left:6px"><?= (int)$form['new_count'] ?> baru</span>
                <?php endif; ?>
              <?php else: ?>
                <span class="muted">Belum ada</span>
              <?php endif; ?>
            </td>
            <td data-label="Status">
              <form method="post" style="display:inline">
                <?= adminCsrfInput() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
                <input type="hidden" name="active" value="<?= !empty($form['is_active']) ? '0' : '1' ?>">
                <button class="badge <?= !empty($form['is_active']) ? 'confirmed' : 'cancelled' ?>" type="submit" style="border:0;cursor:pointer" title="Ubah status">
                  <?= !empty($form['is_active']) ? 'Aktif' : 'Nonaktif' ?>
                </button>
              </form>
            </td>
            <td data-label="Aksi">
              <div class="row-actions">
                <a class="btn small primary icon" href="form-builder.php?id=<?= (int)$form['id'] ?>" title="Susun field formulir" aria-label="Susun field formulir"><?= adminActionIcon('sliders') ?></a>
                <a class="btn small icon" href="form-submissions.php?form_id=<?= (int)$form['id'] ?>" title="Lihat submission" aria-label="Lihat submission"><?= adminActionIcon('inbox') ?></a>
                <form method="post" data-confirm="Duplikat formulir &quot;<?= h($form['name']) ?>&quot;?" data-confirm-label="Ya, duplikat">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="action" value="duplicate">
                  <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
                  <button class="btn small icon" type="submit" title="Duplikat formulir" aria-label="Duplikat formulir"><?= adminActionIcon('copy') ?></button>
                </form>
                <form method="post" data-confirm="Hapus formulir &quot;<?= h($form['name']) ?>&quot; beserta semua submission-nya?" data-confirm-label="Ya, hapus">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
                  <button class="btn danger small icon" type="submit" title="Hapus formulir" aria-label="Hapus formulir"><?= adminActionIcon('trash') ?></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="panel">
  <div class="panel__head"><h3>Cara memasang di template</h3></div>
  <div class="panel__body">
    <p class="muted" style="margin:0 0 8px">Tempelkan penanda berikut di HTML template pada posisi formulir ingin tampil:</p>
    <pre style="margin:0;padding:12px 14px;background:#1a191f;border:1px solid var(--line);border-radius:10px;overflow:auto"><code>&lt;div data-cms-form="kunci-form"&gt;&lt;/div&gt;</code></pre>
    <p class="field__hint" style="margin-top:8px">Tanpa nilai, penanda akan memakai formulir aktif pertama. Formulir hanya tampil jika statusnya aktif dan sudah punya field.</p>
  </div>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
