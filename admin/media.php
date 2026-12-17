<?php
/**
 * admin/media.php — media library sederhana.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Cms;

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'upload') {
                Cms::addMedia($_FILES['file'] ?? [], (string)($_POST['alt'] ?? ''));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: media.php?uploaded=1');
                exit;
            }
            if ($action === 'alt') {
                Cms::updateMediaAlt((int)($_POST['id'] ?? 0), (string)($_POST['alt'] ?? ''));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: media.php?saved=1');
                exit;
            }
            if ($action === 'delete') {
                Cms::deleteMedia((int)($_POST['id'] ?? 0));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: media.php?deleted=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$notice = '';
if (isset($_GET['uploaded'])) {
    $notice = 'Media berhasil diunggah.';
} elseif (isset($_GET['saved'])) {
    $notice = 'Keterangan media disimpan.';
} elseif (isset($_GET['deleted'])) {
    $notice = 'Media dihapus.';
}

$media = Cms::media();

function formatBytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Media</h2>
    <p class="sub">Unggah dan kelola gambar untuk halaman, hero, galeri, dan testimoni.</p>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin:0 0 12px">Unggah gambar</h3>
  <form method="post" enctype="multipart/form-data">
    <?= adminCsrfInput() ?>
    <input type="hidden" name="action" value="upload">
    <div class="upload-box">
      <p style="margin:0 0 10px" class="muted">JPG, PNG, WEBP, atau GIF. Maksimal 5 MB.</p>
      <input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" required>
      <div style="max-width:360px;margin:12px auto 0">
        <input type="text" name="alt" placeholder="Teks alternatif (opsional)">
      </div>
      <button class="btn primary" type="submit" style="margin-top:12px">Unggah</button>
    </div>
  </form>
</div>

<?php if (!$media): ?>
  <div class="empty">Belum ada media. Unggah gambar pertama Anda di atas.</div>
<?php else: ?>
  <div class="media-grid">
    <?php foreach ($media as $m): ?>
      <?php $url = Cms::mediaUrl('uploads/' . $m['filename']); ?>
      <div class="media-card">
        <div class="media-card__thumb">
          <img src="<?= h($url) ?>" alt="<?= h($m['alt'] ?: $m['original_name']) ?>" loading="lazy">
        </div>
        <div class="media-card__body">
          <div class="media-card__name"><?= h($m['original_name']) ?></div>
          <div class="media-card__meta"><?= h(formatBytes((int)$m['size'])) ?> · <?= h($m['created_at']) ?></div>
          <div class="actions-row" style="margin-bottom:8px">
            <input class="copy-input" readonly value="<?= h($url) ?>" onclick="this.select()">
            <button type="button" class="btn small icon" data-copy title="Salin URL media" aria-label="Salin URL media"><?= adminActionIcon('copy') ?></button>
          </div>
          <form method="post" class="actions-row" style="margin-bottom:8px">
            <?= adminCsrfInput() ?>
            <input type="hidden" name="action" value="alt">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <input name="alt" value="<?= h($m['alt']) ?>" placeholder="Teks alternatif" style="flex:1;min-width:0">
            <button class="btn small icon" type="submit" title="Simpan teks alternatif" aria-label="Simpan teks alternatif"><?= adminActionIcon('check') ?></button>
          </form>
          <form method="post" data-confirm="Hapus media ini?">
            <?= adminCsrfInput() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="btn small danger icon" type="submit" title="Hapus media" aria-label="Hapus media"><?= adminActionIcon('trash') ?></button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
