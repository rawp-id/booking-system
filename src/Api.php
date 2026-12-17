<?php
/**
 * src/Api.php - payload JSON publik untuk template headless.
 *
 * Endpoint utama menyajikan dokumen konten yang sama dengan yang dipakai
 * renderer server-side, sehingga template eksternal dan situs bawaan selalu
 * memakai data yang identik.
 */
declare(strict_types=1);

namespace App;

class Api
{
    public static function index(): array
    {
        $base = Tenant::basePath();
        $prefix = ($base === '' ? '' : $base) . '/api/v1';
        return [
            'name' => 'CMS Template API',
            'version' => Cms::SCHEMA_VERSION,
            'template' => Templates::active(),
            'endpoints' => [
                $prefix . '/site',
                $prefix . '/pages',
                $prefix . '/pages/{id}',
                $prefix . '/settings',
                $prefix . '/forms',
                $prefix . '/forms/{key}',
            ],
        ];
    }

    /** Dokumen konten situs lengkap untuk template aktif. */
    public static function site(): array
    {
        $templateId = Templates::active();
        $manifest = $templateId !== '' ? Templates::get($templateId) : null;
        $content = $templateId !== '' ? TemplateContent::load(Tenant::id(), $templateId) : [];
        return [
            'data' => $content,
            'meta' => [
                'template' => $templateId,
                'name' => (string)($manifest['name'] ?? ''),
                'version' => (string)($manifest['version'] ?? ''),
                'pages' => $templateId !== '' ? Templates::pages($templateId, Tenant::basePath()) : [],
            ],
        ];
    }

    /** Konten satu halaman template. */
    public static function page(string $pageId): ?array
    {
        $templateId = Templates::active();
        if ($templateId === '' || !Templates::exists($templateId) || Templates::page($templateId, $pageId) === null) {
            return null;
        }
        $content = TemplateContent::load(Tenant::id(), $templateId);
        $page = $content['pages'][$pageId] ?? null;
        if (!is_array($page)) {
            return null;
        }
        return [
            'data' => $page,
            'meta' => [
                'template' => $templateId,
                'page' => $pageId,
                'url' => Templates::pageUrl($templateId, $pageId, Tenant::basePath()),
            ],
        ];
    }

    /** Daftar halaman template beserta rute publiknya. */
    public static function pages(): array
    {
        $templateId = Templates::active();
        if ($templateId === '') {
            return ['data' => []];
        }
        return ['data' => Templates::pages($templateId, Tenant::basePath())];
    }

    public static function settings(): array
    {
        return ['data' => Cms::publicSettings()];
    }

    /** Daftar formulir umum yang aktif beserta skema field-nya. */
    public static function forms(): array
    {
        $out = [];
        foreach (Forms::all() as $form) {
            if (!empty($form['is_active'])) {
                $out[] = Forms::publicSchema($form);
            }
        }
        return ['data' => $out];
    }

    public static function form(string $key): ?array
    {
        $form = Forms::byKey($key);
        if (!$form) {
            return null;
        }
        return ['data' => Forms::publicSchema($form)];
    }
}
