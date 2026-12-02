<?php
/**
 * admin/post-edit.php — editor postingan blog (teks/HTML + cover).
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Cms;

$id = (int)($_GET['id'] ?? 0);
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $savedId = Cms::savePost($_POST, $id > 0 ? $id : null);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: post-edit.php?id=' . $savedId . '&saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $notice = 'Postingan disimpan.';
}

$post = $id > 0 ? Cms::post($id) : null;
if ($id > 0 && !$post) {
    http_response_code(404);
}

$publishedValue = '';
if (!empty($post['published_at'])) {
    $ts = strtotime((string)$post['published_at']);
    $publishedValue = $ts !== false ? date('Y-m-d\TH:i', $ts) : '';
}
$tagsValue = '';
if ($post) {
    $tagsValue = implode(', ', is_array($post['tags'] ?? null) ? $post['tags'] : Cms::splitTags((string)($post['tags'] ?? '')));
}
$categories = Cms::postCategories();

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2><?= $post ? 'Edit postingan' : 'Postingan baru' ?></h2>
    <p class="sub"><?= $post ? h($post['title']) : 'Tulis artikel lalu terbitkan ke blog.' ?></p>
  </div>
  <div class="actions-row">
    <a class="btn" href="posts.php">← Semua postingan</a>
    <?php if ($post && $post['status'] === 'published'): ?>
      <a class="btn" href="<?= h(Cms::postUrl($post)) ?>" target="_blank" rel="noopener">Lihat postingan</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>
<?php if ($id > 0 && !$post): ?><div class="alert err">Postingan tidak ditemukan.</div><?php endif; ?>

<form method="post" class="builder">
  <?= adminCsrfInput() ?>
  <div class="builder__main">
    <div class="card">
      <div class="field" style="margin-bottom:14px">
        <label for="postTitle">Judul</label>
        <input id="postTitle" name="title" value="<?= h($post['title'] ?? '') ?>" data-slug-source required>
      </div>
      <div class="field" style="margin-bottom:14px">
        <label for="postSlug">Slug</label>
        <input id="postSlug" name="slug" value="<?= h($post['slug'] ?? '') ?>" data-slug-target placeholder="otomatis-dari-judul">
        <div class="help">Alamat publik: <code>/blog/<?= h($post['slug'] ?? 'slug') ?></code></div>
      </div>
      <div class="field" style="margin-bottom:14px">
        <label for="postExcerpt">Ringkasan</label>
        <textarea id="postExcerpt" name="excerpt" style="min-height:70px" placeholder="Ringkasan singkat untuk kartu blog dan SEO."><?= h($post['excerpt'] ?? '') ?></textarea>
      </div>
      <div class="field" style="margin-bottom:14px">
        <label for="postCover">Gambar sampul</label>
        <div class="media-field">
          <input id="postCover" name="cover" value="<?= h($post['cover'] ?? '') ?>" placeholder="uploads/sampul.jpg">
          <button type="button" class="btn small" data-media-open="postCover">Pilih</button>
        </div>
      </div>
      <div class="field">
        <label for="postContent">Isi artikel (HTML)</label>
        <textarea id="postContent" class="code" name="content" style="min-height:340px" placeholder="<p>Paragraf pertama…</p>"><?= h($post['content'] ?? '') ?></textarea>
        <div class="help">Gunakan tag HTML seperti <code>&lt;p&gt;</code>, <code>&lt;h2&gt;</code>, <code>&lt;ul&gt;</code>, <code>&lt;blockquote&gt;</code>, dan <code>&lt;img&gt;</code>.</div>
      </div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 14px">SEO</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="postMetaTitle">Meta title</label>
        <input id="postMetaTitle" name="meta_title" value="<?= h($post['meta_title'] ?? '') ?>" placeholder="Kosongkan untuk memakai judul">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="postMetaDesc">Meta description</label>
        <textarea id="postMetaDesc" name="meta_description" style="min-height:70px"><?= h($post['meta_description'] ?? '') ?></textarea>
      </div>
      <div class="field">
        <label for="postOgImage">Gambar OG</label>
        <div class="media-field">
          <input id="postOgImage" name="og_image" value="<?= h($post['og_image'] ?? '') ?>" placeholder="uploads/og.jpg">
          <button type="button" class="btn small" data-media-open="postOgImage">Pilih</button>
        </div>
        <div class="help">Kosongkan untuk memakai gambar sampul.</div>
      </div>
    </div>
  </div>

  <aside class="builder__side">
    <div class="side-card">
      <h3><?= $post ? 'Publikasi' : 'Buat postingan' ?></h3>
      <div class="field">
        <label for="postStatus">Status</label>
        <select id="postStatus" name="status">
          <option value="published" <?= ($post['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Terbit</option>
          <option value="draft" <?= ($post['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draf</option>
        </select>
      </div>
      <div class="field">
        <label for="postPublished">Tanggal terbit</label>
        <input id="postPublished" type="datetime-local" name="published_at" value="<?= h($publishedValue) ?>">
        <div class="help">Kosongkan untuk memakai waktu sekarang saat diterbitkan.</div>
      </div>
      <div class="field">
        <label for="postCategory">Kategori</label>
        <input id="postCategory" name="category" value="<?= h($post['category'] ?? '') ?>" list="postCategories" placeholder="Contoh: Panduan">
        <datalist id="postCategories">
          <?php foreach ($categories as $category): ?><option value="<?= h($category) ?>"></option><?php endforeach; ?>
        </datalist>
      </div>
      <div class="field">
        <label for="postTags">Tag</label>
        <input id="postTags" name="tags" value="<?= h($tagsValue) ?>" placeholder="tips, jadwal, layanan">
        <div class="help">Pisahkan dengan koma.</div>
      </div>
      <div class="actions-row" style="margin-top:14px">
        <button class="btn primary" type="submit"><?= $post ? 'Simpan postingan' : 'Buat postingan' ?></button>
        <a class="btn" href="posts.php">Batal</a>
      </div>
    </div>

    <div class="side-card">
      <h3>Tips</h3>
      <p class="muted" style="margin:0 0 10px">Tulis ringkasan yang jelas; ringkasan dipakai di kartu blog dan meta description.</p>
      <p class="muted" style="margin:0">Postingan terbit langsung muncul di <code>/blog</code> dan navigasi situs.</p>
    </div>
  </aside>
</form>

<?php require __DIR__ . '/_footer.php'; ?>
