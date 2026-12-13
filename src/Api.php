<?php
/**
 * src/Api.php — payload JSON publik untuk template headless.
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
                $prefix . '/posts?page=1&per_page=10&category=',
                $prefix . '/posts/{slug}',
                $prefix . '/categories',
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

    public static function posts(int $page = 1, int $perPage = 10, string $category = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $total = Cms::postsCount(true, $category !== '' ? $category : null);
        $posts = Cms::posts(true, $category !== '' ? $category : null, $perPage, ($page - 1) * $perPage);

        return [
            'data' => array_map([self::class, 'postSummary'], $posts),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => max(1, (int)ceil($total / $perPage)),
                'category' => $category,
            ],
        ];
    }

    /** Semua postingan terbit, tanpa pagination (untuk snapshot statis). */
    public static function allPosts(): array
    {
        return ['data' => array_map([self::class, 'postSummary'], Cms::posts(true))];
    }

    public static function post(string $slug): ?array
    {
        $post = Cms::postBySlug($slug);
        if (!$post) {
            return null;
        }

        return [
            'data' => self::postSummary($post) + [
                'meta_title' => $post['meta_title'],
                'meta_description' => $post['meta_description'],
                'og_image' => Cms::mediaUrl($post['og_image']),
                'content_html' => Blocks::sanitizeHtml((string)$post['content']),
            ],
        ];
    }

    public static function categories(): array
    {
        return ['data' => Cms::postCategories()];
    }

    public static function postSummary(array $post): array
    {
        return [
            'id' => (int)$post['id'],
            'title' => $post['title'],
            'slug' => $post['slug'],
            'url' => Cms::postUrl($post),
            'excerpt' => $post['excerpt'],
            'cover' => Cms::mediaUrl($post['cover']),
            'category' => $post['category'],
            'tags' => $post['tags'],
            'published_at' => $post['published_at'] !== '' ? $post['published_at'] : $post['created_at'],
            'updated_at' => $post['updated_at'],
        ];
    }
}
