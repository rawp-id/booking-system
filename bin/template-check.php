<?php
/**
 * bin/template-check.php — validasi kontrak template CMS.
 *
 * Memeriksa:
 *   1. template.json: struktur, tipe field, halaman, dan file HTML.
 *   2. content.default.json: field wajib, tipe nilai, dan repeater.
 *   3. HTML: setiap data-cms-* menunjuk field yang ada di manifest,
 *      dan setiap field manifest dipakai di HTML atau JSON-LD.
 *
 * Jalankan: php bin/template-check.php [template-id]
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$only = $argv[1] ?? null;
$templatesDir = $root . '/templates';

$FIELD_TYPES = [
    'text' => 'string',
    'textarea' => 'string',
    'richtext' => 'string',
    'image' => 'string',
    'url' => 'string',
    'tel' => 'string',
    'email' => 'string',
    'select' => 'string',
    'number' => 'number',
    'boolean' => 'bool',
    'repeater' => 'array',
];

$errors = [];
$warnings = [];
$checked = 0;
$GLOBALS['FIELD_TYPES'] = $FIELD_TYPES;

/** Field manifest dalam bentuk path datar. */
function collectFields(array $fields, string $prefix, array &$map, array &$errors, array $types, string $where): void
{
    foreach ($fields as $name => $field) {
        $path = str_ends_with($prefix, '#') ? $prefix . $name : $prefix . '.' . $name;
        if (!is_array($field)) {
            $errors[] = "$where: field '$path' harus berupa objek.";
            continue;
        }
        $type = (string)($field['type'] ?? '');
        if (!isset($types[$type])) {
            $errors[] = "$where: field '$path' punya tipe tidak dikenal '$type'.";
            continue;
        }
        if (trim((string)($field['label'] ?? '')) === '') {
            $errors[] = "$where: field '$path' belum punya label.";
        }
        if (isset($field['max']) && (!is_int($field['max']) || $field['max'] <= 0)) {
            $errors[] = "$where: field '$path' punya max tidak valid.";
        }
        if ($type === 'select') {
            $options = $field['options'] ?? null;
            if (!is_array($options) || $options === []) {
                $errors[] = "$where: field '$path' bertipe select tanpa options.";
            }
        }
        if ($type === 'repeater') {
            $itemFields = $field['fields'] ?? null;
            if (!is_array($itemFields) || $itemFields === []) {
                $errors[] = "$where: repeater '$path' tanpa fields.";
                continue;
            }
            $map[$path] = $field;
            collectFields($itemFields, $path . '#', $map, $errors, $types, $where);
            continue;
        }
        $map[$path] = $field;
    }
}

/** Ambil nilai dotted-path; $found membedakan kosong dari tidak ada. */
function valueAt(array $data, string $path, ?bool &$found = null): mixed
{
    $found = true;
    $cursor = $data;
    foreach (explode('.', $path) as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            $found = false;
            return null;
        }
        $cursor = $cursor[$part];
    }
    return $cursor;
}

function isEmptyValue(mixed $value): bool
{
    return $value === null || (is_string($value) && trim($value) === '');
}

function validateValue(string $path, array $field, mixed $value, array &$errors): void
{
    $type = (string)$field['type'];
    $label = (string)($field['label'] ?? $path);

    if ($type === 'repeater') {
        if (!is_array($value) || !array_is_list($value)) {
            $errors[] = "Konten '$path' ($label) harus berupa array item.";
            return;
        }
        $min = isset($field['min']) ? (int)$field['min'] : 0;
        $max = isset($field['max']) ? (int)$field['max'] : null;
        if (count($value) < $min) {
            $errors[] = "Konten '$path' minimal $min item, sekarang " . count($value) . '.';
        }
        if ($max !== null && count($value) > $max) {
            $errors[] = "Konten '$path' maksimal $max item, sekarang " . count($value) . '.';
        }
        foreach ($value as $i => $item) {
            if (!is_array($item)) {
                $errors[] = "Konten '$path[$i]' harus berupa objek.";
                continue;
            }
            foreach (($field['fields'] ?? []) as $name => $itemField) {
                $itemPath = $path . "[$i].$name";
                $itemValue = $item[$name] ?? null;
                if (!empty($itemField['required']) && isEmptyValue($itemValue)) {
                    $errors[] = "Konten '$itemPath' wajib diisi.";
                    continue;
                }
                if (!isEmptyValue($itemValue)) {
                    validateValue($itemPath, $itemField, $itemValue, $errors);
                }
            }
        }
        return;
    }

    if (!empty($field['required']) && isEmptyValue($value)) {
        $errors[] = "Konten '$path' ($label) wajib diisi.";
        return;
    }
    if (isEmptyValue($value)) {
        return;
    }

    $expected = $GLOBALS['FIELD_TYPES'][$type] ?? null;
    if ($expected === 'string' && !is_string($value) && !is_int($value) && !is_float($value)) {
        $errors[] = "Konten '$path' ($label) harus berupa teks.";
        return;
    }
    if ($expected === 'number' && !is_numeric($value)) {
        $errors[] = "Konten '$path' ($label) harus berupa angka.";
        return;
    }
    if ($expected === 'bool' && !is_bool($value)) {
        $errors[] = "Konten '$path' ($label) harus berupa boolean.";
        return;
    }
    if ($type === 'select') {
        $options = array_keys((array)($field['options'] ?? []));
        if (!in_array((string)$value, array_map('strval', $options), true)) {
            $errors[] = "Konten '$path' ($label) berisi '$value', bukan salah satu opsi.";
        }
    }
    if (isset($field['max']) && is_string($value) && mb_strlen($value) > (int)$field['max']) {
        $errors[] = "Konten '$path' ($label) melebihi " . (int)$field['max'] . ' karakter.';
    }
}

/** Kumpulkan path yang dipakai di atribut data-cms-* pada HTML. */
function scanHtml(string $file, array $manifest, array $fieldMap, array &$errors, array &$warnings, array &$used): void
{
    $html = (string)file_get_contents($file);
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $ok = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    if (!$ok) {
        $errors[] = basename($file) . ': HTML tidak bisa dibaca.';
        return;
    }
    $xp = new DOMXPath($dom);
    $pageIds = array_keys($manifest['pages'] ?? []);

    $addUse = static function (string $path, string $context) use (&$errors, $fieldMap, &$used): void {
        if (!isset($fieldMap[$path])) {
            $errors[] = "$context: path '$path' tidak ada di template.json.";
            return;
        }
        $used[$path] = true;
    };

    foreach ($xp->query('//*[@data-cms-text or @data-cms-html or @data-cms-href or @data-cms-src or @data-cms-srcset or @data-cms-alt or @data-cms-attr or @data-cms-list or @data-cms-options or @data-cms-page or @data-cms-jsonld]') as $node) {
        /** @var DOMElement $node */
        $tag = strtolower($node->tagName);
        $context = basename($file) . " <$tag>";

        // Elemen di dalam repeater divalidasi terhadap field item, bukan field global.
        if ($xp->query('ancestor::*[@data-cms-list]', $node)->length > 0) {
            continue;
        }

        foreach (['data-cms-text', 'data-cms-html', 'data-cms-href', 'data-cms-src', 'data-cms-srcset', 'data-cms-alt'] as $attr) {
            $path = $node->getAttribute($attr);
            if ($path !== '') {
                $addUse($path, "$context [$attr]");
            }
        }

        if ($node->hasAttribute('data-cms-attr')) {
            foreach (explode(';', $node->getAttribute('data-cms-attr')) as $pair) {
                $pair = trim($pair);
                if ($pair === '') {
                    continue;
                }
                if (!str_contains($pair, '=')) {
                    $errors[] = "$context: data-cms-attr '$pair' harus berformat atribut=path.";
                    continue;
                }
                [$attrName, $path] = array_map('trim', explode('=', $pair, 2));
                if ($attrName === '' || $path === '') {
                    $errors[] = "$context: data-cms-attr '$pair' tidak lengkap.";
                    continue;
                }
                $addUse($path, "$context [data-cms-attr $attrName]");
            }
        }

        if ($node->hasAttribute('data-cms-page')) {
            $page = $node->getAttribute('data-cms-page');
            if (!in_array($page, $pageIds, true)) {
                $errors[] = "$context: data-cms-page '$page' tidak ada di manifest.";
            }
        }

        if ($node->hasAttribute('data-cms-options')) {
            $listPath = $node->getAttribute('data-cms-options');
            $listField = $fieldMap[$listPath] ?? null;
            if ($listField === null || ($listField['type'] ?? '') !== 'repeater') {
                $errors[] = "$context: data-cms-options '$listPath' bukan repeater.";
            } else {
                $used[$listPath] = true;
                foreach (['data-cms-option-value', 'data-cms-option-label'] as $optAttr) {
                    $itemField = $node->getAttribute($optAttr);
                    if ($itemField !== '' && !isset($fieldMap[$listPath . '#' . $itemField])) {
                        $errors[] = "$context: $optAttr '$itemField' tidak ada di repeater '$listPath'.";
                    }
                }
            }
        }

        if ($node->hasAttribute('data-cms-list')) {
            $listPath = $node->getAttribute('data-cms-list');
            $listField = $fieldMap[$listPath] ?? null;
            if ($listField === null || ($listField['type'] ?? '') !== 'repeater') {
                $errors[] = "$context: data-cms-list '$listPath' bukan repeater.";
                continue;
            }
            $used[$listPath] = true;
            $items = $xp->query('.//*[@data-cms-item]', $node);
            if ($items->length === 0) {
                $errors[] = "$context: data-cms-list '$listPath' tidak punya elemen data-cms-item.";
                continue;
            }
            $item = $items->item(0);
            foreach ($xp->query('.//*[@data-cms-text or @data-cms-html or @data-cms-href or @data-cms-src or @data-cms-srcset or @data-cms-alt or @data-cms-attr]', $item) as $child) {
                /** @var DOMElement $child */
                foreach (['data-cms-text', 'data-cms-html', 'data-cms-href', 'data-cms-src', 'data-cms-srcset', 'data-cms-alt'] as $attr) {
                    $path = $child->getAttribute($attr);
                    if ($path === '') {
                        continue;
                    }
                    $full = $listPath . '#' . $path;
                    if (!isset($fieldMap[$full])) {
                        $errors[] = "$context: item path '$path' tidak ada di repeater '$listPath'.";
                    } else {
                        $used[$full] = true;
                    }
                }
                if ($child->hasAttribute('data-cms-attr')) {
                    foreach (explode(';', $child->getAttribute('data-cms-attr')) as $pair) {
                        $pair = trim($pair);
                        if ($pair === '' || !str_contains($pair, '=')) {
                            continue;
                        }
                        [, $path] = array_map('trim', explode('=', $pair, 2));
                        $full = $listPath . '#' . $path;
                        if (!isset($fieldMap[$full])) {
                            $errors[] = "$context: item path '$path' tidak ada di repeater '$listPath'.";
                        } else {
                            $used[$full] = true;
                        }
                    }
                }
            }
        }
    }

    // Path di dalam template JSON-LD.
    $walk = static function (mixed $node) use (&$walk, &$errors, &$used, $fieldMap, $file): void {
        if (is_array($node)) {
            foreach ($node as $value) {
                $walk($value);
            }
            return;
        }
        if (!is_string($node) || !str_starts_with($node, '$')) {
            return;
        }
        $path = substr($node, 1);
        if (preg_match('/^(number|bool|raw):(.+)$/', $path, $m)) {
            $path = $m[2];
        }
        if (!isset($fieldMap[$path])) {
            $errors[] = basename($file) . ': jsonld path \'$' . $path . '\' tidak ada di template.json.';
            return;
        }
        $used[$path] = true;
    };
    $walk($manifest['jsonld'] ?? []);
}

/* ===================== mulai ===================== */

if (!is_dir($templatesDir)) {
    fwrite(STDERR, "Folder templates/ tidak ditemukan.\n");
    exit(1);
}

$dirs = glob($templatesDir . '/*', GLOB_ONLYDIR) ?: [];
sort($dirs);

foreach ($dirs as $dir) {
    $id = basename($dir);
    if ($only !== null && $only !== $id) {
        continue;
    }
    $manifestFile = $dir . '/template.json';
    $contentFile = $dir . '/content.default.json';
    if (!is_file($manifestFile)) {
        continue;
    }
    $checked++;

    $manifest = json_decode((string)file_get_contents($manifestFile), true);
    if (!is_array($manifest)) {
        $errors[] = "$id: template.json bukan JSON yang valid: " . json_last_error_msg();
        continue;
    }
    if ((int)($manifest['schema'] ?? 0) !== 1) {
        $errors[] = "$id: schema harus 1.";
    }
    if (($manifest['id'] ?? '') !== $id) {
        $errors[] = "$id: id di manifest harus sama dengan nama folder.";
    }
    if (trim((string)($manifest['name'] ?? '')) === '') {
        $errors[] = "$id: name wajib diisi.";
    }
    if (!preg_match('/^\d+\.\d+\.\d+$/', (string)($manifest['version'] ?? ''))) {
        $errors[] = "$id: version harus semver, mis. 1.0.0.";
    }
    if (empty($manifest['site']['fields']) || !is_array($manifest['site']['fields'])) {
        $errors[] = "$id: site.fields wajib ada.";
    }
    if (empty($manifest['pages']) || !is_array($manifest['pages'])) {
        $errors[] = "$id: pages wajib ada.";
    }

    $fieldMap = [];
    collectFields((array)($manifest['site']['fields'] ?? []), 'site', $fieldMap, $errors, $FIELD_TYPES, "$id/site");
    foreach ((array)($manifest['pages'] ?? []) as $pageId => $page) {
        $file = (string)($page['file'] ?? '');
        if ($file === '' || !is_file($dir . '/' . $file)) {
            $errors[] = "$id: halaman '$pageId' tidak punya file HTML yang valid.";
        }
        if (trim((string)($page['label'] ?? '')) === '') {
            $errors[] = "$id: halaman '$pageId' belum punya label.";
        }
        $sections = (array)($page['sections'] ?? []);
        if ($sections === []) {
            $errors[] = "$id: halaman '$pageId' belum punya section.";
        }
        foreach ($sections as $sectionId => $section) {
            $fields = (array)($section['fields'] ?? []);
            if ($fields === []) {
                $errors[] = "$id: section '$pageId.$sectionId' belum punya field.";
                continue;
            }
            collectFields($fields, "pages.$pageId.$sectionId", $fieldMap, $errors, $FIELD_TYPES, "$id/pages/$pageId/$sectionId");
        }
    }

    // Konten default.
    if (!is_file($contentFile)) {
        $errors[] = "$id: content.default.json tidak ditemukan.";
        continue;
    }
    $content = json_decode((string)file_get_contents($contentFile), true);
    if (!is_array($content)) {
        $errors[] = "$id: content.default.json bukan JSON yang valid: " . json_last_error_msg();
        continue;
    }
    if ((int)($content['schema'] ?? 0) !== 1) {
        $errors[] = "$id: content.schema harus 1.";
    }
    if (($content['template'] ?? '') !== $id) {
        $errors[] = "$id: content.template harus '$id'.";
    }
    if (!isset($content['site']) || !is_array($content['site'])) {
        $errors[] = "$id: content.site wajib ada.";
    }
    if (!isset($content['pages']) || !is_array($content['pages'])) {
        $errors[] = "$id: content.pages wajib ada.";
    }

    // Validasi nilai per field.
    foreach ($fieldMap as $path => $field) {
        if (str_contains($path, '#')) {
            continue;
        }
        if (str_starts_with($path, 'site.')) {
            $relative = substr($path, 5);
            $value = $content['site'][$relative] ?? null;
            $found = array_key_exists($relative, (array)($content['site'] ?? []));
        } else {
            $parts = explode('.', $path);
            $pageId = $parts[1] ?? '';
            $sectionId = $parts[2] ?? '';
            $fieldName = $parts[3] ?? '';
            $value = $content['pages'][$pageId][$sectionId][$fieldName] ?? null;
            $found = isset($content['pages'][$pageId][$sectionId]) && array_key_exists($fieldName, (array)$content['pages'][$pageId][$sectionId]);
        }
        if (!$found && empty($field['required'])) {
            $warnings[] = "$id: field opsional '$path' tidak ada di konten default.";
            continue;
        }
        validateValue($path, $field, $value, $errors);
    }

    // Setiap halaman manifest harus punya konten.
    foreach (array_keys((array)($manifest['pages'] ?? [])) as $pageId) {
        if (!isset($content['pages'][$pageId]) || !is_array($content['pages'][$pageId])) {
            $errors[] = "$id: halaman '$pageId' tidak punya konten default.";
        }
    }

    // Scan HTML.
    $used = [];
    foreach ((array)($manifest['pages'] ?? []) as $pageId => $page) {
        $file = (string)($page['file'] ?? '');
        if ($file !== '' && is_file($dir . '/' . $file)) {
            scanHtml($dir . '/' . $file, $manifest, $fieldMap, $errors, $warnings, $used);
        }
    }

    // Field yang tidak dipakai di HTML/JSON-LD.
    foreach ($fieldMap as $path => $field) {
        if (!isset($used[$path])) {
            $warnings[] = "$id: field '$path' belum dipakai di HTML atau JSON-LD.";
        }
    }

    echo "OK   $id — " . count($fieldMap) . " field, " . count((array)$manifest['pages']) . " halaman\n";
}

if ($checked === 0) {
    fwrite(STDERR, "Tidak ada template yang diperiksa.\n");
    exit(1);
}

foreach (array_unique($warnings) as $warning) {
    echo "WARN $warning\n";
}
foreach (array_unique($errors) as $error) {
    echo "ERR  $error\n";
}

echo "\n";
if ($errors) {
    echo 'GAGAL: ' . count(array_unique($errors)) . " error, " . count(array_unique($warnings)) . " peringatan.\n";
    exit(1);
}
echo 'LULUS: ' . $checked . " template, " . count(array_unique($warnings)) . " peringatan.\n";
