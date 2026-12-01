<?php
/**
 * admin/pages.php — daftar halaman CMS.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Cms;

$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            Cms::deletePage((int)($_POST['id'] ?? 0));
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: pages.php?deleted=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['deleted'])) {
    $notice = 'Halaman berhasil dihapus.';
}

$search = trim((string)($_GET['q'] ?? ''));
$pages = Cms::pages(false);
if ($search !== '') {
    $pages = array_values(array_filter($pages, static function (array $p) use ($search): bool {
        return mb_stripos($p['title'], $search) !== false
            || mb_stripos($p['slug'], $search) !== false;
    }));
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Halaman</h2>
    <p class="sub">Kelola halaman situs dan susun kontennya dengan blok.</p>
  </div>
  <div class="actions-row">
    <a class="btn primary" href="page-edit.php">+ Halaman baru</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="toolbar">
  <form method="get" class="actions-row" style="flex:1">
    <input class="search" type="search" name="q" value="<?= h($search) ?>" placeholder="Cari judul atau slug…">
    <button class="btn" type="submit">Cari</button>
    <?php if ($search !== ''): ?><a class="btn ghost" href="pages.php">Reset</a><?php endif; ?>
  </form>
  <span class="muted"><?= count($pages) ?> halaman</span>
</div>

<div class="card" style="overflow:auto">
  <?php if (!$pages): ?>
    <div class="empty">
      <?= $search !== '' ? 'Tidak ada halaman yang cocok.' : 'Belum ada halaman. Mulai dengan membuat halaman pertama.' ?>
    </div>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th style="width:48px">#</th>
          <th>Judul</th>
          <th style="width:170px">Slug</th>
          <th style="width:120px">Status</th>
          <th style="width:80px">Urutan</th>
          <th style="width:130px">Diperbarui</th>
          <th style="width:200px">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pages as $p): ?>
          <tr>
            <td class="muted"><?= (int)$p['id'] ?></td>
            <td>
              <strong><?= h($p['title']) ?></strong>
              <?php if ((int)$p['is_home'] === 1): ?><span class="badge home" style="margin-left:6px">Beranda</span><?php endif; ?>
              <?php if (!empty($p['excerpt'])): ?><div class="muted"><?= h(Cms::excerpt($p['excerpt'], 90)) ?></div><?php endif; ?>
            </td>
            <td><code>/<?= h($p['slug']) ?></code></td>
            <td><span class="badge <?= $p['status'] === 'published' ? 'published' : 'draft' ?>"><?= $p['status'] === 'published' ? 'Terbit' : 'Draf' ?></span></td>
            <td><?= (int)$p['sort_order'] ?></td>
            <td class="muted"><?= h($p['updated_at']) ?></td>
            <td>
              <div class="actions-row">
                <a class="btn small primary" href="page-edit.php?id=<?= (int)$p['id'] ?>">Edit</a>
                <a class="btn small" href="<?= h(Cms::pageUrl($p)) ?>" target="_blank" rel="noopener">Lihat</a>
                <?php if ((int)$p['is_home'] !== 1): ?>
                  <form method="post" data-confirm="Hapus halaman &quot;<?= h($p['title']) ?>&quot;?" style="display:inline">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button class="btn small danger" type="submit">Hapus</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin:0 0 8px">Cara kerja halaman</h3>
  <p class="muted" style="margin:0">Setiap halaman punya slug yang menjadi alamat publiknya. Tandai satu halaman sebagai <strong>beranda</strong>; halaman lain muncul otomatis di navigasi situs sesuai urutan. Isi halaman disusun dari blok di editor.</p>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
