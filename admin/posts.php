<?php
/**
 * admin/posts.php — daftar postingan blog.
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
            Cms::deletePost((int)($_POST['id'] ?? 0));
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: posts.php?deleted=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['deleted'])) {
    $notice = 'Postingan berhasil dihapus.';
}

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? 'all');
$posts = Cms::posts(false);
if ($statusFilter === 'published' || $statusFilter === 'draft') {
    $posts = array_values(array_filter($posts, static fn(array $p): bool => $p['status'] === $statusFilter));
}
if ($search !== '') {
    $posts = array_values(array_filter($posts, static function (array $p) use ($search): bool {
        return mb_stripos($p['title'], $search) !== false
            || mb_stripos($p['slug'], $search) !== false
            || mb_stripos((string)$p['category'], $search) !== false;
    }));
}

$totalPosts = Cms::postsCount(false);
$publishedPosts = Cms::postsCount(true);

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Blog</h2>
    <p class="sub">Tulis artikel, atur kategori, dan terbitkan ke halaman publik.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="<?= h(Cms::blogUrl()) ?>" target="_blank" rel="noopener">Lihat blog</a>
    <a class="btn primary" href="post-edit.php">+ Postingan baru</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="toolbar">
  <form method="get" class="actions-row" style="flex:1">
    <input class="search" type="search" name="q" value="<?= h($search) ?>" placeholder="Cari judul, slug, atau kategori…">
    <select name="status" style="max-width:150px">
      <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua status</option>
      <option value="published" <?= $statusFilter === 'published' ? 'selected' : '' ?>>Terbit</option>
      <option value="draft" <?= $statusFilter === 'draft' ? 'selected' : '' ?>>Draf</option>
    </select>
    <button class="btn" type="submit">Filter</button>
    <?php if ($search !== '' || $statusFilter !== 'all'): ?><a class="btn ghost" href="posts.php">Reset</a><?php endif; ?>
  </form>
  <span class="muted"><?= count($posts) ?> dari <?= $totalPosts ?> postingan · <?= $publishedPosts ?> terbit</span>
</div>

<div class="card" style="overflow:auto">
  <?php if (!$posts): ?>
    <div class="empty">
      <?= $search !== '' || $statusFilter !== 'all' ? 'Tidak ada postingan yang cocok.' : 'Belum ada postingan. Tulis artikel pertama Anda.' ?>
    </div>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th style="width:48px">#</th>
          <th>Judul</th>
          <th style="width:150px">Kategori</th>
          <th style="width:110px">Status</th>
          <th style="width:140px">Terbit</th>
          <th style="width:130px">Diperbarui</th>
          <th style="width:190px">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($posts as $p): ?>
          <tr>
            <td class="muted"><?= (int)$p['id'] ?></td>
            <td>
              <strong><?= h($p['title']) ?></strong>
              <div class="muted">/blog/<?= h($p['slug']) ?></div>
            </td>
            <td><?= h($p['category'] !== '' ? $p['category'] : '—') ?></td>
            <td><span class="badge <?= $p['status'] === 'published' ? 'published' : 'draft' ?>"><?= $p['status'] === 'published' ? 'Terbit' : 'Draf' ?></span></td>
            <td class="muted"><?= h(Cms::formatDate($p['published_at'] ?: $p['created_at'])) ?></td>
            <td class="muted"><?= h($p['updated_at']) ?></td>
            <td>
              <div class="actions-row">
                <a class="btn small primary" href="post-edit.php?id=<?= (int)$p['id'] ?>">Edit</a>
                <?php if ($p['status'] === 'published'): ?>
                  <a class="btn small" href="<?= h(Cms::postUrl($p)) ?>" target="_blank" rel="noopener">Lihat</a>
                <?php endif; ?>
                <form method="post" data-confirm="Hapus postingan &quot;<?= h($p['title']) ?>&quot;?" style="display:inline">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                  <button class="btn small danger" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin:0 0 8px">Tentang blog</h3>
  <p class="muted" style="margin:0">Postingan terbit muncul otomatis di <code>/blog</code>, di navigasi situs, dan bisa ditampilkan di landing page lewat blok <strong>Postingan terbaru</strong>. Isi artikel mendukung HTML; tag <code>script</code> dan <code>style</code> dibersihkan otomatis.</p>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
