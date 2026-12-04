<?php
/**
 * src/Api.php — payload JSON publik.
 * Dipakai endpoint /api dan exporter statis supaya bentuk datanya identik.
 */
declare(strict_types=1);

namespace App;

class Api
{
    public static function index(): array
    {
        $base = Tenant::basePath();
        $prefix = ($base === '' ? '' : $base) . '/api';
        return [
            'name' => 'CMS + Booking API',
            'version' => Cms::SCHEMA_VERSION,
            'endpoints' => [
                $prefix . '/settings',
                $prefix . '/nav',
                $prefix . '/pages',
                $prefix . '/pages/{slug}',
                $prefix . '/posts?page=1&per_page=10&category=',
                $prefix . '/posts/{slug}',
                $prefix . '/categories',
                $prefix . '/blocks/types',
            ],
        ];
    }

    public static function settings(): array
    {
        return ['data' => Cms::publicSettings()];
    }

    public static function nav(): array
    {
        return ['data' => Cms::navItems()];
    }

    public static function pages(): array
    {
        return ['data' => array_map([self::class, 'pageSummary'], Cms::pages(true))];
    }

    public static function page(string $slug): ?array
    {
        $page = Cms::pageBySlug($slug);
        if (!$page) {
            return null;
        }
        $blocks = Cms::blocks((int)$page['id']);
        $html = '';
        foreach ($blocks as $block) {
            $html .= Blocks::render((string)$block['type'], is_array($block['data'] ?? null) ? $block['data'] : []);
        }
        if ($html === '') {
            $html = Blocks::sanitizeHtml((string)$page['content']);
        }

        return [
            'data' => self::pageSummary($page) + [
                'template' => $page['template'],
                'updated_at' => $page['updated_at'],
                'blocks' => array_map(static fn(array $b): array => [
                    'id' => (int)$b['id'],
                    'type' => $b['type'],
                    'data' => $b['data'],
                ], $blocks),
                'content_html' => $html,
            ],
        ];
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

    public static function blockTypes(): array
    {
        return ['data' => Blocks::types()];
    }

    private static function pageSummary(array $page): array
    {
        return [
            'id' => (int)$page['id'],
            'title' => $page['title'],
            'slug' => $page['slug'],
            'url' => Cms::pageUrl($page),
            'excerpt' => $page['excerpt'],
            'is_home' => (int)$page['is_home'] === 1,
            'meta_title' => $page['meta_title'],
            'meta_description' => $page['meta_description'],
            'og_image' => Cms::mediaUrl($page['og_image']),
        ];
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
