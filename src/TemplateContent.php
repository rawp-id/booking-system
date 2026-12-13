<?php
/**
 * src/TemplateContent.php — simpan & muat konten template per bisnis.
 *
 * Satu baris database berisi satu dokumen JSON lengkap untuk kombinasi
 * business_id + template_id. Nilai yang belum pernah disimpan diambil dari
 * content.default.json, sehingga field baru pada template langsung terisi.
 */
declare(strict_types=1);

namespace App;

use RuntimeException;

class TemplateContent
{
    public static function load(int $businessId, ?string $templateId = null): array
    {
        $templateId = $templateId ?? Templates::active();
        if ($templateId === '' || !Templates::exists($templateId)) {
            return [];
        }
        $defaults = Templates::defaultContent($templateId);
        if ($businessId <= 0) {
            return $defaults;
        }

        $row = Db::find(
            'SELECT content, updated_at FROM template_content WHERE business_id = :bid AND template_id = :tid',
            [':bid' => $businessId, ':tid' => $templateId]
        );
        if (!$row) {
            $content = self::personalize($defaults);
            self::store($businessId, $templateId, $content);
            return $content;
        }

        $saved = json_decode((string)$row['content'], true);
        if (!is_array($saved)) {
            $saved = [];
        }
        $content = self::merge($defaults, $saved);
        $content['schema'] = 1;
        $content['template'] = $templateId;
        return self::prune($templateId, $content);
    }

    public static function save(int $businessId, string $templateId, array $content): array
    {
        if ($businessId <= 0) {
            throw new RuntimeException('Konteks bisnis tidak valid.');
        }
        if (!Templates::exists($templateId)) {
            throw new RuntimeException('Template tidak ditemukan.');
        }
        $content = self::prune($templateId, $content);
        $content = self::normalize($templateId, $content);
        $errors = Templates::validateContent($templateId, $content);
        if ($errors) {
            throw new RuntimeException(implode("\n", array_unique($errors)));
        }
        self::store($businessId, $templateId, $content);
        return $content;
    }

    public static function updatedAt(int $businessId, string $templateId): string
    {
        return (string)(Db::find(
            'SELECT updated_at FROM template_content WHERE business_id = :bid AND template_id = :tid',
            [':bid' => $businessId, ':tid' => $templateId]
        )['updated_at'] ?? '');
    }

    public static function reset(int $businessId, string $templateId): array
    {
        if (!Templates::exists($templateId)) {
            throw new RuntimeException('Template tidak ditemukan.');
        }
        $content = self::personalize(Templates::defaultContent($templateId));
        self::store($businessId, $templateId, $content);
        return $content;
    }

    public static function deleteForTemplate(int $businessId, string $templateId): void
    {
        Db::affect(
            'DELETE FROM template_content WHERE business_id = :bid AND template_id = :tid',
            [':bid' => $businessId, ':tid' => $templateId]
        );
    }

    private static function store(int $businessId, string $templateId, array $content): void
    {
        $content['schema'] = 1;
        $content['template'] = $templateId;
        $json = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Konten tidak bisa dikodekan sebagai JSON.');
        }
        Db::execute(
            'INSERT INTO template_content (business_id, template_id, content, updated_at)
             VALUES (:bid, :tid, :content, :updated)
             ON CONFLICT(business_id, template_id) DO UPDATE SET content = excluded.content, updated_at = excluded.updated_at',
            [
                ':bid' => $businessId,
                ':tid' => $templateId,
                ':content' => $json,
                ':updated' => date('Y-m-d H:i:s'),
            ]
        );
    }

    /** Isi identitas bisnis pada konten awal agar tidak semua situs bernama contoh. */
    private static function personalize(array $content): array
    {
        $business = Tenant::current() ?? [];
        $name = trim((string)($business['name'] ?? ''));
        $phone = trim((string)($business['phone'] ?? ''));
        $email = trim((string)($business['owner_email'] ?? ''));
        if ($name === '') {
            $name = Cms::setting('site_name', Tenant::name());
        }
        if ($phone === '') {
            $phone = Cms::setting('contact_phone');
        }
        if ($email === '') {
            $email = Cms::setting('contact_email');
        }

        if (!isset($content['site']) || !is_array($content['site'])) {
            $content['site'] = [];
        }

        // Ganti nama merek contoh pada seluruh teks agar situs baru konsisten.
        $demoName = trim((string)($content['site']['name'] ?? ''));
        if ($name !== '' && $demoName !== '' && $demoName !== $name) {
            $content = self::replaceText($content, $demoName, $name);
        }

        if ($name !== '') {
            $content['site']['name'] = $name;
        }
        if ($phone !== '') {
            $digits = preg_replace('/\D+/', '', $phone) ?? '';
            if (str_starts_with($digits, '62')) {
                $digits = substr($digits, 2);
            }
            $digits = ltrim($digits, '0');
            $content['site']['phone_display'] = $phone;
            $content['site']['phone'] = '+62' . $digits;
            $content['site']['whatsapp'] = '62' . $digits;
        }
        if ($email !== '') {
            $content['site']['email'] = $email;
        }
        return $content;
    }

    /** Ganti teks pada semua nilai string di dalam dokumen konten. */
    private static function replaceText(array $content, string $from, string $to): array
    {
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $content[$key] = self::replaceText($value, $from, $to);
            } elseif (is_string($value)) {
                $content[$key] = str_replace($from, $to, $value);
            }
        }
        return $content;
    }

    /** Gabungkan default dengan nilai tersimpan. List diganti utuh, objek di-merge. */
    private static function merge(array $default, array $saved): array
    {
        foreach ($saved as $key => $value) {
            if (!array_key_exists($key, $default)) {
                $default[$key] = $value;
                continue;
            }
            if (is_array($default[$key]) && is_array($value) && !array_is_list($default[$key]) && !array_is_list($value)) {
                $default[$key] = self::merge($default[$key], $value);
            } else {
                $default[$key] = $value;
            }
        }
        return $default;
    }

    /** Buang field yang tidak ada di manifest agar konten tetap sesuai kontrak. */
    private static function prune(string $templateId, array $content): array
    {
        $manifest = Templates::get($templateId);
        if (!$manifest) {
            return $content;
        }
        $out = [
            'schema' => 1,
            'template' => $templateId,
            'site' => [],
            'pages' => [],
        ];
        $defaults = Templates::defaultContent($templateId);
        foreach (Templates::siteFields($templateId) as $name => $field) {
            $out['site'][$name] = $content['site'][$name]
                ?? $defaults['site'][$name]
                ?? ($field['default'] ?? '');
        }
        foreach ((array)($manifest['pages'] ?? []) as $pageId => $page) {
            $sections = [];
            foreach ((array)($page['sections'] ?? []) as $sectionId => $section) {
                $values = [];
                foreach ((array)($section['fields'] ?? []) as $name => $field) {
                    $value = $content['pages'][$pageId][$sectionId][$name]
                        ?? $defaults['pages'][$pageId][$sectionId][$name]
                        ?? ($field['default'] ?? '');
                    $values[$name] = self::pruneField($field, $value);
                }
                $sections[$sectionId] = $values;
            }
            $out['pages'][$pageId] = $sections;
        }
        return $out;
    }

    private static function pruneField(array $field, mixed $value): mixed
    {
        if (($field['type'] ?? '') !== 'repeater') {
            return $value;
        }
        if (!is_array($value)) {
            return [];
        }
        $items = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = [];
            foreach ((array)($field['fields'] ?? []) as $name => $itemField) {
                $row[$name] = self::pruneField($itemField, $item[$name] ?? ($itemField['default'] ?? ''));
            }
            $items[] = $row;
        }
        return $items;
    }

    /** Rapikan daftar repeater: reindex, buang baris kosong, konversi boolean. */
    private static function normalize(string $templateId, array $content): array
    {
        foreach (Templates::fieldMap($templateId) as $path => $field) {
            if (str_contains($path, '#')) {
                continue;
            }
            $type = (string)($field['type'] ?? '');
            if ($type === 'repeater') {
                $items = Templates::valueAt($content, $path);
                if (!is_array($items)) {
                    $items = [];
                }
                $clean = [];
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $empty = true;
                    foreach ($item as $value) {
                        if ($value !== null && (!is_string($value) || trim($value) !== '')) {
                            $empty = false;
                            break;
                        }
                    }
                    if (!$empty) {
                        $clean[] = $item;
                    }
                }
                self::setAt($content, $path, $clean);
                continue;
            }
            if ($type === 'boolean') {
                $value = Templates::valueAt($content, $path);
                if ($value !== null) {
                    self::setAt($content, $path, (bool)$value);
                }
                continue;
            }
            if ($type === 'number') {
                $value = Templates::valueAt($content, $path);
                if ($value !== null && $value !== '' && is_numeric($value)) {
                    $number = (float)$value;
                    self::setAt($content, $path, floor($number) === $number ? (int)$number : $number);
                }
            }
        }
        return $content;
    }

    private static function setAt(array &$data, string $path, mixed $value): void
    {
        $parts = explode('.', $path);
        $cursor = &$data;
        foreach ($parts as $i => $part) {
            if ($i === count($parts) - 1) {
                $cursor[$part] = $value;
                return;
            }
            if (!isset($cursor[$part]) || !is_array($cursor[$part])) {
                $cursor[$part] = [];
            }
            $cursor = &$cursor[$part];
        }
    }
}
