<?php
/**
 * admin/content.php — editor konten template otomatis dari template.json.
 *
 * Pengguna hanya melihat field teks, gambar, tautan, dan daftar item yang
 * didefinisikan manifest. Struktur HTML/CSS/JS tidak pernah bisa diubah.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Templates, TemplateContent, Tenant};

$templateId = Templates::active();
$manifest = $templateId !== '' ? Templates::get($templateId) : null;

$error = '';
$notice = '';

if (!$manifest) {
    require __DIR__ . '/_header.php';
    echo '<div class="page-title-row"><div><h2>Konten situs</h2><p class="sub">Belum ada template yang bisa dipakai.</p></div></div>';
    echo '<div class="alert err">Tambahkan folder template di <code>templates/</code> yang berisi <code>template.json</code> dan <code>content.default.json</code>.</div>';
    require __DIR__ . '/_footer.php';
    exit;
}

$pageIds = array_keys((array)$manifest['pages']);
$view = (string)($_GET['page'] ?? 'site');
if ($view !== 'site' && !in_array($view, $pageIds, true)) {
    $view = 'site';
}

$sections = $view === 'site'
    ? ['site' => ['label' => (string)($manifest['site']['label'] ?? 'Identitas situs'), 'fields' => Templates::siteFields($templateId)]]
    : Templates::pageSections($templateId, $view);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $content = TemplateContent::load(Tenant::id(), $templateId);
            $input = is_array($_POST['cms'] ?? null) ? $_POST['cms'] : [];
            if ($view === 'site') {
                $incoming = is_array($input['site'] ?? null) ? $input['site'] : [];
                $content['site'] = array_replace(is_array($content['site'] ?? null) ? $content['site'] : [], $incoming);
            } else {
                $incoming = is_array($input['pages'][$view] ?? null) ? $input['pages'][$view] : [];
                $existing = is_array($content['pages'][$view] ?? null) ? $content['pages'][$view] : [];
                foreach ($incoming as $sectionId => $sectionValues) {
                    $currentSection = is_array($existing[$sectionId] ?? null) ? $existing[$sectionId] : [];
                    $existing[$sectionId] = is_array($sectionValues)
                        ? array_replace($currentSection, $sectionValues)
                        : $sectionValues;
                }
                $content['pages'][$view] = $existing;
            }
            TemplateContent::save(Tenant::id(), $templateId, $content);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: content.php?page=' . urlencode($view) . '&saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $notice = 'Konten disimpan.';
}

$content = TemplateContent::load(Tenant::id(), $templateId);
$values = $view === 'site'
    ? (is_array($content['site'] ?? null) ? $content['site'] : [])
    : (is_array($content['pages'][$view] ?? null) ? $content['pages'][$view] : []);
$updatedAt = TemplateContent::updatedAt(Tenant::id(), $templateId);
$previewUrl = $view === 'site'
    ? Tenant::url('')
    : Templates::pageUrl($templateId, $view, Tenant::basePath());

function contentFieldId(string $view, string $section, string $name, string $suffix = ''): string
{
    $id = 'c_' . preg_replace('/[^a-z0-9]+/i', '_', $view . '_' . $section . '_' . $name);
    return $suffix !== '' ? $id . '_' . preg_replace('/[^a-z0-9]+/i', '_', $suffix) : $id;
}

function contentAssetUrl(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (preg_match('#^(https?:)?//#i', $value) || str_starts_with($value, '/')) {
        return $value;
    }
    if (str_starts_with($value, 'uploads/') || preg_match('~^b\d+/~', $value)) {
        return App\Cms::mediaUrl(str_starts_with($value, 'uploads/') ? $value : 'uploads/' . $value);
    }
    return Tenant::url($value);
}

function contentRenderField(array $field, string $name, mixed $value, string $view, string $section, string $suffix = '', ?string $index = null, ?string $inputName = null): string
{
    $type = (string)($field['type'] ?? 'text');
    $label = (string)($field['label'] ?? $name);
    $help = trim((string)($field['help'] ?? ''));
    $required = !empty($field['required']);
    $fid = contentFieldId($view, $section, $name, $suffix);
    if ($inputName === null) {
        $inputName = $view === 'site'
            ? 'cms[site][' . $name . ']'
            : 'cms[pages][' . $view . '][' . $section . '][' . $name . ']';
    }
    $max = isset($field['max']) ? (int)$field['max'] : 0;
    $valueString = is_array($value) ? '' : (string)$value;

    $wide = in_array($type, ['textarea', 'richtext'], true) ? ' span-2' : '';
    $html = '<div class="field' . $wide . '">';
    $html .= '<label for="' . h($fid) . '">' . h($label);
    if ($required) {
        $html .= ' <span class="type-tag">wajib</span>';
    }
    $html .= '</label>';

    switch ($type) {
        case 'textarea':
            $html .= '<textarea id="' . h($fid) . '" name="' . h($inputName) . '"' . ($max > 0 ? ' maxlength="' . $max . '"' : '') . '>' . h($valueString) . '</textarea>';
            break;
        case 'richtext':
            $html .= '<textarea id="' . h($fid) . '" class="code" name="' . h($inputName) . '" style="min-height:220px">' . h($valueString) . '</textarea>';
            $html .= '<div class="help">HTML terbatas: paragraf, judul, daftar, tautan, dan penekanan.</div>';
            break;
        case 'select':
            $html .= '<select id="' . h($fid) . '" name="' . h($inputName) . '">';
            foreach ((array)($field['options'] ?? []) as $optValue => $optLabel) {
                $html .= '<option value="' . h((string)$optValue) . '"' . ((string)$optValue === $valueString ? ' selected' : '') . '>' . h((string)$optLabel) . '</option>';
            }
            $html .= '</select>';
            break;
        case 'boolean':
            $html .= '<label class="checkbox-row" style="font-weight:500"><input type="hidden" name="' . h($inputName) . '" value="0"><input type="checkbox" id="' . h($fid) . '" name="' . h($inputName) . '" value="1"' . (!empty($value) ? ' checked' : '') . '> ' . h($label) . '</label>';
            break;
        case 'image':
            $preview = contentAssetUrl($valueString);
            $html .= '<div class="media-field">';
            $html .= '<input id="' . h($fid) . '" name="' . h($inputName) . '" value="' . h($valueString) . '" placeholder="assets/img/foto.webp">';
            $html .= '<button type="button" class="btn small icon" data-media-open="' . h($fid) . '" title="Pilih gambar" aria-label="Pilih gambar">' . adminActionIcon('image') . '</button>';
            $html .= '</div>';
            if ($preview !== '') {
                $html .= '<div style="margin-top:8px"><img src="' . h($preview) . '" alt="" style="max-width:220px;max-height:130px;border-radius:8px;border:1px solid var(--line)"></div>';
            }
            break;
        default:
            $inputType = match ($type) {
                'url' => 'url',
                'number' => 'number',
                'tel' => 'tel',
                'email' => 'email',
                default => 'text',
            };
            $step = $type === 'number' ? ' step="any"' : '';
            $html .= '<input id="' . h($fid) . '" type="' . $inputType . '" name="' . h($inputName) . '" value="' . h($valueString) . '"' . ($max > 0 ? ' maxlength="' . $max . '"' : '') . $step . '>';
            break;
    }

    if ($help !== '') {
        $html .= '<div class="help">' . h($help) . '</div>';
    }
    $html .= '</div>';
    return $html;
}

function contentRenderRepeater(array $field, string $name, mixed $items, string $view, string $section): string
{
    $items = is_array($items) ? array_values($items) : [];
    $label = (string)($field['label'] ?? $name);
    $itemLabel = (string)($field['item_label'] ?? '');
    $min = isset($field['min']) ? (int)$field['min'] : 0;
    $max = isset($field['max']) ? (int)$field['max'] : 0;

    $html = '<div class="card" style="box-shadow:none;background:rgba(255,255,255,.025)">';
    $html .= '<div class="repeater" data-repeater>';
    $html .= '<div class="repeater__head"><div><strong>' . h($label) . '</strong>';
    $html .= '<div class="help" style="margin-top:2px">' . count($items) . ' item';
    if ($min > 0 || $max > 0) {
        $html .= ' · ' . ($min > 0 ? 'minimal ' . $min : '') . ($min > 0 && $max > 0 ? ' · ' : '') . ($max > 0 ? 'maksimal ' . $max : '');
    }
    $html .= '</div></div><button type="button" class="btn small icon" data-add-item title="Tambah item" aria-label="Tambah item">' . adminActionIcon('plus') . '</button></div>';
    $html .= '<div class="repeater__list">';
    foreach ($items as $i => $item) {
        $html .= contentRenderRepeaterRow($field, $name, is_array($item) ? $item : [], $view, $section, (string)$i, $i + 1, $itemLabel);
    }
    $html .= '</div>';
    $html .= '<template>' . contentRenderRepeaterRow($field, $name, [], $view, $section, '__i__', 0, $itemLabel) . '</template>';
    $html .= '</div></div>';
    return $html;
}

function contentRenderRepeaterRow(array $field, string $name, array $item, string $view, string $section, string $index, int $number, string $itemLabel): string
{
    $html = '<div class="item-row">';
    $html .= '<div class="item-row__head"><span class="item-row__num">' . ($number > 0 ? 'Item ' . $number : 'Item baru') . '</span>';
    if ($itemLabel !== '' && trim((string)($item[$itemLabel] ?? '')) !== '') {
        $html .= '<span class="muted" style="font-size:12px">' . h((string)$item[$itemLabel]) . '</span>';
    }
    $html .= '<div class="spacer"></div><button type="button" class="item-row__remove" data-remove-item title="Hapus item" aria-label="Hapus item">' . adminActionIcon('trash') . '</button></div>';
    $html .= '<div class="field-grid">';
    foreach ((array)($field['fields'] ?? []) as $childName => $child) {
        if (!is_array($child)) {
            continue;
        }
        $value = $item[$childName] ?? ($child['default'] ?? '');
        $suffix = $index . '_' . $childName;
        $inputName = 'cms[pages][' . $view . '][' . $section . '][' . $name . '][' . $index . '][' . $childName . ']';
        $html .= contentRenderField(
            ['label' => (string)($child['label'] ?? $childName)] + $child,
            $childName,
            $value,
            $view,
            $section,
            $suffix,
            $index,
            $inputName
        );
    }
    $html .= '</div></div>';
    return $html;
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Konten situs</h2>
    <p class="sub">Ubah teks dan gambar. Layout dan kode template tetap milik developer.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="<?= h($previewUrl) ?>" target="_blank" rel="noopener">Lihat halaman</a>
    <a class="btn" href="settings.php">Ganti template</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err" style="white-space:pre-line"><?= h($error) ?></div><?php endif; ?>

<div class="card" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
  <div style="flex:1;min-width:220px">
    <strong><?= h((string)($manifest['name'] ?? $templateId)) ?> <span class="muted" style="font-weight:500">· v<?= h((string)($manifest['version'] ?? '1.0.0')) ?></span></strong>
    <div class="muted" style="font-size:12.5px">Template <code><?= h($templateId) ?></code><?= $updatedAt !== '' ? ' · terakhir disimpan ' . h($updatedAt) : '' ?></div>
  </div>
  <span class="muted" style="font-size:12.5px">Field dibuat otomatis dari <code>template.json</code>.</span>
</div>

<nav class="actions-row" style="margin:0 0 16px;flex-wrap:wrap">
  <a class="btn small <?= $view === 'site' ? 'primary' : '' ?>" href="content.php?page=site">Identitas situs</a>
  <?php foreach (Templates::pages($templateId) as $page): ?>
    <a class="btn small <?= $view === $page['id'] ? 'primary' : '' ?>" href="content.php?page=<?= h($page['id']) ?>"><?= h($page['label']) ?></a>
  <?php endforeach; ?>
</nav>

<form method="post" class="builder" style="grid-template-columns:minmax(0,1fr)">
  <?= adminCsrfInput() ?>
  <div class="builder__main">
    <?php foreach ($sections as $sectionId => $section): ?>
      <div class="card">
        <h3 style="margin:0 0 4px"><?= h((string)($section['label'] ?? $sectionId)) ?></h3>
        <p class="muted" style="margin:0 0 16px;font-size:12.5px">Bagian <code><?= h($sectionId) ?></code></p>
        <div class="field-grid">
          <?php foreach ((array)($section['fields'] ?? []) as $fieldName => $field): ?>
            <?php
              if (!is_array($field)) {
                  continue;
              }
              $value = $view === 'site'
                  ? ($values[$fieldName] ?? ($field['default'] ?? ''))
                  : ($values[$sectionId][$fieldName] ?? ($field['default'] ?? ''));
              if (($field['type'] ?? '') === 'repeater') {
                  echo contentRenderRepeater($field, $fieldName, $value, $view, (string)$sectionId);
                  continue;
              }
            ?>
            <?= contentRenderField($field, $fieldName, $value, $view, (string)$sectionId, (string)$sectionId) ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <div class="actions-row">
      <button class="btn primary" type="submit">Simpan konten</button>
      <a class="btn" href="content.php?page=<?= h($view) ?>">Batalkan perubahan</a>
      <span class="muted" style="font-size:12.5px">Perubahan hanya tersimpan setelah tombol simpan ditekan.</span>
    </div>
  </div>
</form>

<?php require __DIR__ . '/_footer.php'; ?>
