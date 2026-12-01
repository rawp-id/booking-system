<?php
/**
 * admin/page-edit.php — editor halaman + page builder blok.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Blocks;
use App\Cms;

$id = (int)($_GET['id'] ?? 0);
$notice = '';
$error = '';

function fieldId(int $blockId, string $name, string $suffix = ''): string
{
    return 'f' . $blockId . '_' . preg_replace('/[^a-z0-9]+/i', '_', $name) . ($suffix !== '' ? '_' . preg_replace('/[^a-z0-9]+/i', '_', $suffix) : '');
}

function renderField(array $field, mixed $value, int $blockId, string $suffix = '', ?string $inputName = null): string
{
    $name = (string)$field['name'];
    $type = (string)($field['type'] ?? 'text');
    $label = (string)($field['label'] ?? $name);
    $fid = fieldId($blockId, $name, $suffix);
    $inputName = $inputName ?? ('f[' . $name . ']');
    $value = is_array($value) ? '' : (string)$value;
    $html = '<div class="field' . ($type === 'textarea' || $type === 'html' ? ' span-2' : '') . '">';
    $html .= '<label for="' . h($fid) . '">' . h($label) . '<span class="type-tag">' . h($type) . '</span></label>';

    if ($type === 'textarea' || $type === 'html') {
        $class = $type === 'html' ? ' class="code"' : '';
        $html .= '<textarea id="' . h($fid) . '" name="' . h($inputName) . '"' . $class . '>' . h($value) . '</textarea>';
    } elseif ($type === 'select') {
        $html .= '<select id="' . h($fid) . '" name="' . h($inputName) . '">';
        foreach (($field['options'] ?? []) as $optValue => $optLabel) {
            $html .= '<option value="' . h((string)$optValue) . '"' . ((string)$optValue === $value ? ' selected' : '') . '>' . h((string)$optLabel) . '</option>';
        }
        $html .= '</select>';
    } elseif ($type === 'image') {
        $html .= '<div class="media-field">';
        $html .= '<input id="' . h($fid) . '" type="text" name="' . h($inputName) . '" value="' . h($value) . '" placeholder="uploads/gambar.jpg">';
        $html .= '<button type="button" class="btn small" data-media-open="' . h($fid) . '">Pilih</button>';
        $html .= '</div>';
    } else {
        $inputType = $type === 'url' ? 'url' : ($type === 'number' ? 'number' : 'text');
        $html .= '<input id="' . h($fid) . '" type="' . $inputType . '" name="' . h($inputName) . '" value="' . h($value) . '">';
    }

    if (!empty($field['help'])) {
        $html .= '<div class="help">' . h((string)$field['help']) . '</div>';
    }
    $html .= '</div>';
    return $html;
}

function renderRepeaterItem(array $rep, array $item, int $blockId, int $index): string
{
    $html = '<div class="item-row">';
    $html .= '<div class="item-row__head"><span class="item-row__num">Item ' . ($index + 1) . '</span>';
    $html .= '<button type="button" class="item-row__remove" data-remove-item>Hapus</button></div>';
    $html .= '<div class="field-grid">';
    foreach (($rep['fields'] ?? []) as $col) {
        $value = $item[$col['name']] ?? '';
        $inputName = 'rep[' . $rep['key'] . '][' . $col['name'] . '][]';
        $html .= renderField($col, $value, $blockId, 'item' . $index, $inputName);
    }
    $html .= '</div></div>';
    return $html;
}

/* ===================== aksi ===================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'save_page') {
                $savedId = Cms::savePage($_POST, $id > 0 ? $id : null);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: page-edit.php?id=' . $savedId . '&saved=1');
                exit;
            }

            $pageId = (int)($_POST['page_id'] ?? $id);
            if ($pageId <= 0) {
                throw new RuntimeException('Simpan halaman terlebih dahulu sebelum menambah blok.');
            }

            if ($action === 'add_block') {
                Cms::addBlock($pageId, (string)($_POST['type'] ?? ''));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: page-edit.php?id=' . $pageId . '&added=1');
                exit;
            }

            $blockId = (int)($_POST['block_id'] ?? 0);
            $block = $blockId > 0 ? Cms::block($blockId) : null;
            if (!$block) {
                throw new RuntimeException('Blok tidak ditemukan.');
            }

            if ($action === 'save_block') {
                $content = Blocks::contentFromPost((string)$block['type'], $_POST);
                Cms::saveBlock($blockId, $content, !empty($_POST['active']));
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: page-edit.php?id=' . $pageId . '&saved_block=1#block-' . $blockId);
                exit;
            }
            if ($action === 'move_up' || $action === 'move_down') {
                Cms::moveBlock($blockId, $action === 'move_up' ? -1 : 1);
                header('Location: page-edit.php?id=' . $pageId . '#block-' . $blockId);
                exit;
            }
            if ($action === 'delete_block') {
                Cms::deleteBlock($blockId);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: page-edit.php?id=' . $pageId . '&deleted_block=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $notice = 'Halaman disimpan.';
} elseif (isset($_GET['saved_block'])) {
    $notice = 'Blok disimpan.';
} elseif (isset($_GET['added'])) {
    $notice = 'Blok baru ditambahkan. Atur isinya di bawah.';
} elseif (isset($_GET['deleted_block'])) {
    $notice = 'Blok dihapus.';
}

$page = $id > 0 ? Cms::page($id) : null;
if ($id > 0 && !$page) {
    http_response_code(404);
}
$blocks = $page ? Cms::blocks((int)$page['id'], false) : [];
$types = Blocks::types();

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2><?= $page ? 'Edit halaman' : 'Halaman baru' ?></h2>
    <p class="sub"><?= $page ? h($page['title']) : 'Buat halaman lalu susun blok kontennya.' ?></p>
  </div>
  <div class="actions-row">
    <a class="btn" href="pages.php">← Semua halaman</a>
    <?php if ($page): ?>
      <a class="btn" href="<?= h(Cms::pageUrl($page)) ?>" target="_blank" rel="noopener">Lihat halaman</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>
<?php if ($id > 0 && !$page): ?><div class="alert err">Halaman tidak ditemukan.</div><?php endif; ?>

<div class="builder">
  <div class="builder__main">
    <?php if ($page): ?>
      <div class="toolbar">
        <strong style="font-size:14px">Blok konten</strong>
        <span class="muted"><?= count($blocks) ?> blok</span>
        <div class="spacer"></div>
        <form method="post" class="actions-row add-block" style="margin:0">
          <?= adminCsrfInput() ?>
          <input type="hidden" name="action" value="add_block">
          <input type="hidden" name="page_id" value="<?= (int)$page['id'] ?>">
          <select name="type" aria-label="Jenis blok">
            <?php foreach ($types as $type => $schema): ?>
              <option value="<?= h($type) ?>"><?= h($schema['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn primary" type="submit">+ Tambah blok</button>
        </form>
      </div>

      <?php if (!$blocks): ?>
        <div class="builder-empty">
          <p style="margin:0 0 10px">Halaman ini belum punya blok.</p>
          <p class="muted" style="margin:0">Pilih jenis blok di kanan atas untuk mulai menyusun halaman.</p>
        </div>
      <?php endif; ?>

      <?php foreach ($blocks as $block): ?>
        <?php
          $schema = $types[$block['type']] ?? null;
          if (!$schema) {
              continue;
          }
          $data = $block['data'];
          $bid = (int)$block['id'];
        ?>
        <form method="post" class="block-card <?= (int)$block['is_active'] === 1 ? '' : 'is-off' ?>" id="block-<?= $bid ?>">
          <?= adminCsrfInput() ?>
          <input type="hidden" name="action" value="save_block">
          <input type="hidden" name="page_id" value="<?= (int)$page['id'] ?>">
          <input type="hidden" name="block_id" value="<?= $bid ?>">
          <div class="block-card__head">
            <span class="block-card__handle">⋮⋮</span>
            <span class="block-card__type"><?= h($schema['label']) ?></span>
            <?php if ((int)$block['is_active'] !== 1): ?><span class="badge draft">Nonaktif</span><?php endif; ?>
            <div class="block-card__tools">
              <button class="icon-btn" type="submit" name="action" value="move_up" title="Naikkan" formnovalidate>↑</button>
              <button class="icon-btn" type="submit" name="action" value="move_down" title="Turunkan" formnovalidate>↓</button>
              <button class="icon-btn danger" type="submit" name="action" value="delete_block" title="Hapus blok" formnovalidate onclick="return confirm('Hapus blok ini?')">×</button>
            </div>
          </div>
          <div class="block-card__body">
            <?php if (!empty($schema['description'])): ?>
              <p class="muted" style="margin:0 0 12px"><?= h($schema['description']) ?></p>
            <?php endif; ?>

            <?php if (!empty($schema['fields'])): ?>
              <div class="field-grid">
                <?php foreach ($schema['fields'] as $field): ?>
                  <?= renderField($field, $data[$field['name']] ?? '', $bid) ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if (!empty($schema['repeater'])): ?>
              <?php $rep = $schema['repeater']; $items = is_array($data[$rep['key']] ?? null) ? $data[$rep['key']] : []; ?>
              <div class="repeater">
                <div class="repeater__head">
                  <span class="repeater__title"><?= h($rep['label']) ?></span>
                  <button type="button" class="btn small" data-add-item>+ Tambah item</button>
                </div>
                <div class="repeater__list">
                  <?php foreach ($items as $i => $item): ?>
                    <?= renderRepeaterItem($rep, $item, $bid, (int)$i) ?>
                  <?php endforeach; ?>
                </div>
                <template>
                  <?= renderRepeaterItem($rep, [], $bid, 999) ?>
                </template>
              </div>
            <?php endif; ?>

            <div class="toolbar" style="margin:16px 0 0;padding-top:14px;border-top:1px solid var(--line)">
              <label class="checkbox-row" style="font-size:13px;font-weight:600">
                <input type="checkbox" name="active" value="1" <?= (int)$block['is_active'] === 1 ? 'checked' : '' ?>>
                Tampilkan blok ini
              </label>
              <div class="spacer"></div>
              <button class="btn primary" type="submit" name="action" value="save_block">Simpan blok</button>
            </div>
          </div>
        </form>
      <?php endforeach; ?>

      <?php if ($blocks): ?>
        <div class="toolbar" style="justify-content:flex-end">
          <form method="post" class="actions-row add-block" style="margin:0">
            <?= adminCsrfInput() ?>
            <input type="hidden" name="action" value="add_block">
            <input type="hidden" name="page_id" value="<?= (int)$page['id'] ?>">
            <select name="type" aria-label="Jenis blok">
              <?php foreach ($types as $type => $schema): ?>
                <option value="<?= h($type) ?>"><?= h($schema['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn" type="submit">+ Tambah blok</button>
          </form>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <div class="builder-empty">
        <p style="margin:0 0 8px"><strong>Simpan halaman dulu</strong></p>
        <p class="muted" style="margin:0">Setelah halaman dibuat, Anda bisa menambahkan dan menyusun blok konten di sini.</p>
      </div>
    <?php endif; ?>
  </div>

  <aside class="builder__side">
    <form method="post" class="side-card">
      <?= adminCsrfInput() ?>
      <input type="hidden" name="action" value="save_page">
      <h3><?= $page ? 'Pengaturan halaman' : 'Buat halaman' ?></h3>

      <div class="field">
        <label for="pageTitle">Judul</label>
        <input id="pageTitle" name="title" value="<?= h($page['title'] ?? '') ?>" data-slug-source required>
      </div>
      <div class="field">
        <label for="pageSlug">Slug</label>
        <input id="pageSlug" name="slug" value="<?= h($page['slug'] ?? '') ?>" data-slug-target placeholder="otomatis-dari-judul">
        <div class="help">Alamat publik: <code>/<?= h($page['slug'] ?? 'slug') ?></code></div>
      </div>
      <div class="field">
        <label for="pageStatus">Status</label>
        <select id="pageStatus" name="status">
          <option value="published" <?= ($page['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Terbit</option>
          <option value="draft" <?= ($page['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draf</option>
        </select>
      </div>
      <div class="field">
        <label for="pageTemplate">Template</label>
        <select id="pageTemplate" name="template">
          <?php foreach (['default' => 'Standar', 'full-width' => 'Lebar penuh', 'landing' => 'Landing'] as $tplValue => $tplLabel): ?>
            <option value="<?= h($tplValue) ?>" <?= ($page['template'] ?? 'default') === $tplValue ? 'selected' : '' ?>><?= h($tplLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="checkbox-row" style="font-weight:600">
          <input type="checkbox" name="is_home" value="1" <?= (int)($page['is_home'] ?? 0) === 1 ? 'checked' : '' ?>>
          Jadikan beranda
        </label>
        <div class="help">Hanya satu halaman yang bisa menjadi beranda.</div>
      </div>
      <div class="field">
        <label for="pageOrder">Urutan navigasi</label>
        <input id="pageOrder" type="number" name="sort_order" value="<?= h($page['sort_order'] ?? 0) ?>">
      </div>
      <div class="field">
        <label for="pageExcerpt">Ringkasan</label>
        <textarea id="pageExcerpt" name="excerpt" style="min-height:64px"><?= h($page['excerpt'] ?? '') ?></textarea>
      </div>
      <div class="field">
        <label for="pageContent">Konten HTML (opsional)</label>
        <textarea id="pageContent" class="code" name="content" style="min-height:110px"><?= h($page['content'] ?? '') ?></textarea>
        <div class="help">Dipakai jika halaman tidak punya blok.</div>
      </div>
      <div class="field">
        <label for="metaTitle">Meta title</label>
        <input id="metaTitle" name="meta_title" value="<?= h($page['meta_title'] ?? '') ?>">
      </div>
      <div class="field">
        <label for="metaDesc">Meta description</label>
        <textarea id="metaDesc" name="meta_description" style="min-height:64px"><?= h($page['meta_description'] ?? '') ?></textarea>
      </div>
      <div class="field">
        <label for="ogImage">Gambar OG</label>
        <div class="media-field">
          <input id="ogImage" name="og_image" value="<?= h($page['og_image'] ?? '') ?>" placeholder="uploads/og.jpg">
          <button type="button" class="btn small" data-media-open="ogImage">Pilih</button>
        </div>
      </div>

      <div class="actions-row" style="margin-top:14px">
        <button class="btn primary" type="submit"><?= $page ? 'Simpan halaman' : 'Buat halaman' ?></button>
        <a class="btn" href="pages.php">Batal</a>
      </div>
    </form>

    <div class="side-card">
      <h3>Tips</h3>
      <p class="muted" style="margin:0 0 10px">Susun halaman dari blok. Gunakan <strong>HTML bebas</strong> jika butuh kontrol penuh, atau <strong>Teks bebas</strong> untuk artikel.</p>
      <p class="muted" style="margin:0">Simpan blok satu per satu setelah mengubah isinya.</p>
    </div>
  </aside>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
