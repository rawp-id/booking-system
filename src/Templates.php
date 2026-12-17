<?php
/**
 * src/Templates.php - registry template dan manifest kontraknya.
 *
 * Setiap template adalah folder di templates/ yang berisi:
 *   template.json          manifest field, halaman, dan JSON-LD
 *   content.default.json   konten awal
 *   *.html                 markup halaman dengan penanda data-cms-*
 *   styles.css, script.js, assets/
 *
 * Template disediakan developer; pengguna hanya mengubah nilai konten.
 */
declare(strict_types=1);

namespace App;

use RuntimeException;

class Templates
{
    public const DEFAULT_ID = 'hotel';
    public const FIELD_TYPES = [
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

    /** @var array<string,array>|null */
    private static ?array $cache = null;

    public static function root(): string
    {
        return APP_ROOT . '/templates';
    }

    /** Semua template valid, diurutkan berdasarkan id. */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $out = [];
        foreach (glob(self::root() . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $id)) {
                continue;
            }
            $manifest = self::readJson($dir . '/template.json');
            if ($manifest === null || !isset($manifest['pages']) || !is_array($manifest['pages'])) {
                continue;
            }
            $manifest['id'] = $id;
            $manifest['_dir'] = $dir;
            $out[$id] = $manifest;
        }
        ksort($out);
        return self::$cache = $out;
    }

    public static function get(string $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    public static function exists(string $id): bool
    {
        return self::get($id) !== null;
    }

    /** Template aktif dari pengaturan, fallback ke template bawaan. */
    public static function active(): string
    {
        $id = trim((string)Cms::setting('active_template', self::DEFAULT_ID));
        if ($id !== '' && self::exists($id)) {
            return $id;
        }
        return self::exists(self::DEFAULT_ID) ? self::DEFAULT_ID : '';
    }

    public static function setActive(string $id): void
    {
        $id = trim($id);
        if ($id !== '' && !self::exists($id)) {
            throw new RuntimeException('Template tidak ditemukan.');
        }
        Cms::saveSettings(['active_template' => $id]);
    }

    public static function manifestFile(string $id): ?string
    {
        $manifest = self::get($id);
        return $manifest ? $manifest['_dir'] . '/template.json' : null;
    }

    public static function defaultContent(string $id): array
    {
        $manifest = self::get($id);
        if (!$manifest) {
            return [];
        }
        $content = self::readJson($manifest['_dir'] . '/content.default.json') ?? [];
        $content['schema'] = 1;
        $content['template'] = $id;
        return $content;
    }

    public static function page(string $id, string $pageId): ?array
    {
        return self::get($id)['pages'][$pageId] ?? null;
    }

    public static function pageFile(string $id, string $pageId): ?string
    {
        $manifest = self::get($id);
        $page = $manifest['pages'][$pageId] ?? null;
        if (!$manifest || !is_array($page)) {
            return null;
        }
        $file = (string)($page['file'] ?? '');
        return $file !== '' ? $manifest['_dir'] . '/' . $file : null;
    }

    /** Halaman template yang cocok dengan rute publik, mis. '' atau 'kebijakan-privasi'. */
    public static function pageIdByRoute(string $id, string $route): ?string
    {
        $route = trim($route, '/');
        $manifest = self::get($id);
        if (!$manifest) {
            return null;
        }
        foreach ($manifest['pages'] as $pageId => $page) {
            $pageRoute = trim((string)($page['route'] ?? ''), '/');
            if ($route === $pageRoute) {
                return (string)$pageId;
            }
        }
        return null;
    }

    public static function pageUrl(string $id, string $pageId, string $base = ''): string
    {
        $page = self::page($id, $pageId);
        if (!$page) {
            return $base === '' ? '/' : rtrim($base, '/') . '/';
        }
        $route = trim((string)($page['route'] ?? ''), '/');
        $base = rtrim($base, '/');
        return $route === '' ? ($base === '' ? '/' : $base . '/') : ($base === '' ? '/' . $route : $base . '/' . $route);
    }

    /** Daftar halaman untuk API/navigasi: id, label, route, url. */
    public static function pages(string $id, string $base = ''): array
    {
        $manifest = self::get($id);
        if (!$manifest) {
            return [];
        }
        $out = [];
        foreach ($manifest['pages'] as $pageId => $page) {
            $out[] = [
                'id' => (string)$pageId,
                'label' => (string)($page['label'] ?? $pageId),
                'route' => trim((string)($page['route'] ?? ''), '/'),
                'url' => self::pageUrl($id, (string)$pageId, $base),
            ];
        }
        return $out;
    }

    /** Semua field manifest dalam bentuk path datar. Item repeater memakai path#field. */
    public static function fieldMap(string $id): array
    {
        $manifest = self::get($id);
        if (!$manifest) {
            return [];
        }
        $map = [];
        self::collectFields((array)($manifest['site']['fields'] ?? []), 'site', $map);
        foreach ((array)($manifest['pages'] ?? []) as $pageId => $page) {
            foreach ((array)($page['sections'] ?? []) as $sectionId => $section) {
                self::collectFields((array)($section['fields'] ?? []), "pages.$pageId.$sectionId", $map);
            }
        }
        return $map;
    }

    /** Field satu halaman, dikelompokkan per section. */
    public static function pageSections(string $id, string $pageId): array
    {
        return (array)(self::page($id, $pageId)['sections'] ?? []);
    }

    public static function siteFields(string $id): array
    {
        return (array)(self::get($id)['site']['fields'] ?? []);
    }

    /**
     * Cari file statis template. Mengembalikan null bila di luar folder template.
     */
    public static function assetFile(string $id, string $relative): ?string
    {
        $manifest = self::get($id);
        if (!$manifest) {
            return null;
        }
        $relative = rawurldecode(trim($relative, '/'));
        if ($relative === '' || str_contains($relative, "\0") || str_contains($relative, '..')) {
            return null;
        }
        // Jangan pernah menyajikan sumber/dokumen internal template.
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if (in_array($extension, ['php', 'phtml', 'json', 'md', 'sql', 'env', 'log', 'ini', 'html', 'htm'], true)) {
            return null;
        }
        $base = realpath($manifest['_dir']);
        $file = realpath($manifest['_dir'] . '/' . $relative);
        if ($base === false || $file === false || !is_file($file) || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $file;
    }

    public static function mime(string $file): string
    {
        return match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'html', 'htm' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'js' => 'text/javascript; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'avif' => 'image/avif',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'ico' => 'image/x-icon',
            'txt' => 'text/plain; charset=utf-8',
            default => 'application/octet-stream',
        };
    }

    /**
     * Validasi isi konten terhadap manifest. Mengembalikan daftar error.
     * Nilai yang tidak wajib boleh kosong; batas max hanya peringatan lembut
     * di editor, tetapi tetap ditolak saat disimpan agar kontrak konsisten.
     */
    public static function validateContent(string $id, array $content): array
    {
        $errors = [];
        foreach (self::fieldMap($id) as $path => $field) {
            if (str_contains($path, '#')) {
                continue;
            }
            $value = self::valueAt($content, $path);
            self::validateValue($path, $field, $value, $errors);
        }
        return $errors;
    }

    private static function validateValue(string $path, array $field, mixed $value, array &$errors): void
    {
        $type = (string)($field['type'] ?? 'text');
        $label = (string)($field['label'] ?? $path);

        if ($type === 'repeater') {
            if ($value === null) {
                $value = [];
            }
            if (!is_array($value) || !array_is_list($value)) {
                $errors[] = "Konten '$path' ($label) harus berupa daftar item.";
                return;
            }
            $min = isset($field['min']) ? (int)$field['min'] : 0;
            $max = isset($field['max']) ? (int)$field['max'] : null;
            if (count($value) < $min) {
                $errors[] = "Konten '$path' minimal $min item.";
            }
            if ($max !== null && count($value) > $max) {
                $errors[] = "Konten '$path' maksimal $max item.";
            }
            foreach ($value as $i => $item) {
                if (!is_array($item)) {
                    $errors[] = "Konten '$path[$i]' harus berupa objek.";
                    continue;
                }
                foreach ((array)($field['fields'] ?? []) as $name => $itemField) {
                    $itemPath = $path . "[$i].$name";
                    $itemValue = $item[$name] ?? null;
                    if (!empty($itemField['required']) && self::isEmpty($itemValue)) {
                        $errors[] = "Konten '$itemPath' wajib diisi.";
                        continue;
                    }
                    if (!self::isEmpty($itemValue)) {
                        self::validateValue($itemPath, $itemField, $itemValue, $errors);
                    }
                }
            }
            return;
        }

        if (!empty($field['required']) && self::isEmpty($value)) {
            $errors[] = "Konten '$path' ($label) wajib diisi.";
            return;
        }
        if (self::isEmpty($value)) {
            return;
        }

        $expected = self::FIELD_TYPES[$type] ?? 'string';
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
            $options = array_map('strval', array_keys((array)($field['options'] ?? [])));
            if (!in_array((string)$value, $options, true)) {
                $errors[] = "Konten '$path' ($label) berisi nilai yang tidak tersedia.";
            }
        }
        if (isset($field['max']) && is_string($value) && mb_strlen($value) > (int)$field['max']) {
            $errors[] = "Konten '$path' ($label) melebihi " . (int)$field['max'] . ' karakter.';
        }
    }

    private static function collectFields(array $fields, string $prefix, array &$map): void
    {
        foreach ($fields as $name => $field) {
            if (!is_array($field)) {
                continue;
            }
            $path = str_ends_with($prefix, '#') ? $prefix . $name : $prefix . '.' . $name;
            $map[$path] = $field;
            if (($field['type'] ?? '') === 'repeater') {
                self::collectFields((array)($field['fields'] ?? []), $path . '#', $map);
            }
        }
    }

    public static function valueAt(array $data, string $path): mixed
    {
        $cursor = $data;
        foreach (explode('.', $path) as $part) {
            if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
                return null;
            }
            $cursor = $cursor[$part];
        }
        return $cursor;
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private static function readJson(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }
}
