<?php
/**
 * src/Blocks.php — skema & render blok untuk page builder CMS.
 */
declare(strict_types=1);

namespace App;

class Blocks
{
    /**
     * Definisi semua jenis blok beserta field-nya.
     * Field repeater disimpan sebagai array item di dalam konten blok.
     */
    public static function types(): array
    {
        return [
            'hero' => [
                'label' => 'Hero',
                'description' => 'Bagian pembuka besar dengan judul, deskripsi, dan tombol.',
                'fields' => [
                    ['name' => 'eyebrow', 'label' => 'Label kecil', 'type' => 'text'],
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'subtitle', 'label' => 'Deskripsi', 'type' => 'textarea'],
                    ['name' => 'image', 'label' => 'Gambar', 'type' => 'image'],
                    ['name' => 'primary_label', 'label' => 'Label tombol utama', 'type' => 'text'],
                    ['name' => 'primary_url', 'label' => 'URL tombol utama', 'type' => 'text', 'help' => 'Contoh: booking, layanan, atau https://...'],
                    ['name' => 'secondary_label', 'label' => 'Label tombol kedua', 'type' => 'text'],
                    ['name' => 'secondary_url', 'label' => 'URL tombol kedua', 'type' => 'text'],
                    ['name' => 'align', 'label' => 'Perataan', 'type' => 'select', 'options' => ['left' => 'Kiri', 'center' => 'Tengah']],
                    ['name' => 'theme', 'label' => 'Tema', 'type' => 'select', 'options' => ['light' => 'Terang', 'dark' => 'Gelap']],
                ],
            ],
            'rich_text' => [
                'label' => 'Teks bebas',
                'description' => 'Blok teks dengan editor HTML sederhana.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'html', 'label' => 'Isi (HTML)', 'type' => 'html'],
                    ['name' => 'width', 'label' => 'Lebar', 'type' => 'select', 'options' => ['narrow' => 'Sempit', 'wide' => 'Lebar']],
                ],
            ],
            'features' => [
                'label' => 'Fitur / keunggulan',
                'description' => 'Grid kartu berisi ikon, judul, dan penjelasan.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'subtitle', 'label' => 'Deskripsi', 'type' => 'textarea'],
                ],
                'repeater' => [
                    'key' => 'items',
                    'label' => 'Item fitur',
                    'fields' => [
                        ['name' => 'icon', 'label' => 'Ikon (emoji/teks)', 'type' => 'text'],
                        ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                        ['name' => 'text', 'label' => 'Deskripsi', 'type' => 'textarea'],
                    ],
                ],
            ],
            'image_text' => [
                'label' => 'Gambar + teks',
                'description' => 'Dua kolom: gambar di satu sisi, teks dan tombol di sisi lain.',
                'fields' => [
                    ['name' => 'eyebrow', 'label' => 'Label kecil', 'type' => 'text'],
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'html', 'label' => 'Isi (HTML)', 'type' => 'html'],
                    ['name' => 'image', 'label' => 'Gambar', 'type' => 'image'],
                    ['name' => 'image_position', 'label' => 'Posisi gambar', 'type' => 'select', 'options' => ['right' => 'Kanan', 'left' => 'Kiri']],
                    ['name' => 'button_label', 'label' => 'Label tombol', 'type' => 'text'],
                    ['name' => 'button_url', 'label' => 'URL tombol', 'type' => 'text'],
                ],
            ],
            'stats' => [
                'label' => 'Statistik',
                'description' => 'Baris angka pencapaian.',
                'fields' => [],
                'repeater' => [
                    'key' => 'items',
                    'label' => 'Item statistik',
                    'fields' => [
                        ['name' => 'value', 'label' => 'Angka', 'type' => 'text'],
                        ['name' => 'label', 'label' => 'Keterangan', 'type' => 'text'],
                    ],
                ],
            ],
            'testimonials' => [
                'label' => 'Testimoni',
                'description' => 'Kartu kutipan dari pelanggan.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'subtitle', 'label' => 'Deskripsi', 'type' => 'textarea'],
                ],
                'repeater' => [
                    'key' => 'items',
                    'label' => 'Item testimoni',
                    'fields' => [
                        ['name' => 'quote', 'label' => 'Kutipan', 'type' => 'textarea'],
                        ['name' => 'name', 'label' => 'Nama', 'type' => 'text'],
                        ['name' => 'role', 'label' => 'Jabatan / keterangan', 'type' => 'text'],
                        ['name' => 'avatar', 'label' => 'Foto', 'type' => 'image'],
                        ['name' => 'rating', 'label' => 'Rating (1–5)', 'type' => 'text'],
                    ],
                ],
            ],
            'faq' => [
                'label' => 'FAQ',
                'description' => 'Daftar pertanyaan yang bisa dibuka-tutup.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'subtitle', 'label' => 'Deskripsi', 'type' => 'textarea'],
                ],
                'repeater' => [
                    'key' => 'items',
                    'label' => 'Item FAQ',
                    'fields' => [
                        ['name' => 'q', 'label' => 'Pertanyaan', 'type' => 'text'],
                        ['name' => 'a', 'label' => 'Jawaban', 'type' => 'textarea'],
                    ],
                ],
            ],
            'gallery' => [
                'label' => 'Galeri',
                'description' => 'Grid gambar dengan keterangan opsional.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'subtitle', 'label' => 'Deskripsi', 'type' => 'textarea'],
                ],
                'repeater' => [
                    'key' => 'items',
                    'label' => 'Item galeri',
                    'fields' => [
                        ['name' => 'image', 'label' => 'Gambar', 'type' => 'image'],
                        ['name' => 'caption', 'label' => 'Keterangan', 'type' => 'text'],
                    ],
                ],
            ],
            'cta' => [
                'label' => 'Ajakan bertindak',
                'description' => 'Panel lebar dengan tombol ajakan.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'text', 'label' => 'Deskripsi', 'type' => 'textarea'],
                    ['name' => 'button_label', 'label' => 'Label tombol', 'type' => 'text'],
                    ['name' => 'button_url', 'label' => 'URL tombol', 'type' => 'text'],
                    ['name' => 'theme', 'label' => 'Tema', 'type' => 'select', 'options' => ['light' => 'Terang', 'dark' => 'Gelap']],
                ],
            ],
            'booking' => [
                'label' => 'Ajakan booking',
                'description' => 'Panel khusus yang mengarah ke halaman booking.',
                'fields' => [
                    ['name' => 'eyebrow', 'label' => 'Label kecil', 'type' => 'text'],
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'text', 'label' => 'Deskripsi', 'type' => 'textarea'],
                    ['name' => 'button_label', 'label' => 'Label tombol', 'type' => 'text'],
                ],
            ],
            'contact' => [
                'label' => 'Kontak',
                'description' => 'Menampilkan detail kontak dari pengaturan situs.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'text', 'label' => 'Deskripsi', 'type' => 'textarea'],
                ],
            ],
            'logos' => [
                'label' => 'Logo klien',
                'description' => 'Baris logo mitra atau klien.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                ],
                'repeater' => [
                    'key' => 'items',
                    'label' => 'Logo',
                    'fields' => [
                        ['name' => 'image', 'label' => 'Gambar', 'type' => 'image'],
                        ['name' => 'url', 'label' => 'URL', 'type' => 'text'],
                    ],
                ],
            ],
            'posts' => [
                'label' => 'Postingan terbaru',
                'description' => 'Menampilkan postingan blog terbaru di landing page.',
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text'],
                    ['name' => 'subtitle', 'label' => 'Deskripsi', 'type' => 'textarea'],
                    ['name' => 'category', 'label' => 'Kategori (opsional)', 'type' => 'text', 'help' => 'Kosongkan untuk semua kategori.'],
                    ['name' => 'count', 'label' => 'Jumlah postingan', 'type' => 'number', 'help' => '1–12'],
                    ['name' => 'show_cover', 'label' => 'Tampilkan gambar', 'type' => 'select', 'options' => ['yes' => 'Ya', 'no' => 'Tidak']],
                ],
            ],
            'html' => [
                'label' => 'HTML bebas',
                'description' => 'Sisipkan HTML kustom (tanpa tag script).',
                'fields' => [
                    ['name' => 'html', 'label' => 'HTML', 'type' => 'html'],
                ],
            ],
        ];
    }

    public static function label(string $type): string
    {
        return self::types()[$type]['label'] ?? ucfirst($type);
    }

    public static function defaultContent(string $type): array
    {
        $schema = self::types()[$type] ?? null;
        if (!$schema) {
            return [];
        }
        $content = [];
        foreach ($schema['fields'] as $field) {
            $content[$field['name']] = $field['type'] === 'select'
                ? (string)array_key_first($field['options'])
                : '';
        }
        if (!empty($schema['repeater'])) {
            $content[$schema['repeater']['key']] = [];
        }
        return $content;
    }

    /**
     * Bangun konten blok dari input POST form admin.
     */
    public static function contentFromPost(string $type, array $post): array
    {
        $schema = self::types()[$type] ?? null;
        if (!$schema) {
            return [];
        }
        $content = [];
        foreach ($schema['fields'] as $field) {
            $value = $post['f'][$field['name']] ?? '';
            $content[$field['name']] = is_array($value) ? '' : trim((string)$value);
        }
        if (!empty($schema['repeater'])) {
            $key = $schema['repeater']['key'];
            $cols = $schema['repeater']['fields'];
            $raw = $post['rep'][$key] ?? [];
            $count = 0;
            foreach ($cols as $col) {
                $count = max($count, count((array)($raw[$col['name']] ?? [])));
            }
            $items = [];
            for ($i = 0; $i < $count; $i++) {
                $item = [];
                $empty = true;
                foreach ($cols as $col) {
                    $value = trim((string)($raw[$col['name']][$i] ?? ''));
                    $item[$col['name']] = $value;
                    if ($value !== '') {
                        $empty = false;
                    }
                }
                if (!$empty) {
                    $items[] = $item;
                }
            }
            $content[$key] = $items;
        }
        return $content;
    }

    /* ===================== render ===================== */

    public static function render(string $type, array $d): string
    {
        return match ($type) {
            'hero' => self::hero($d),
            'rich_text' => self::richText($d),
            'features' => self::features($d),
            'image_text' => self::imageText($d),
            'stats' => self::stats($d),
            'testimonials' => self::testimonials($d),
            'faq' => self::faq($d),
            'gallery' => self::gallery($d),
            'cta' => self::cta($d),
            'booking' => self::booking($d),
            'contact' => self::contact($d),
            'logos' => self::logos($d),
            'posts' => self::postsBlock($d),
            'html' => self::rawHtml($d),
            default => '',
        };
    }

    private static function hero(array $d): string
    {
        $align = ($d['align'] ?? 'left') === 'center' ? 'center' : 'left';
        $theme = ($d['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
        $image = Cms::mediaUrl($d['image'] ?? '');
        $html = '<section class="hero hero--' . $align . ' hero--' . $theme . ($image === '' ? ' hero--no-media' : '') . '">';
        $html .= '<div class="container hero__inner">';
        $html .= '<div class="hero__copy">';
        if (!empty($d['eyebrow'])) {
            $html .= '<span class="eyebrow">' . self::h($d['eyebrow']) . '</span>';
        }
        $html .= '<h1 class="hero__title">' . self::h($d['title'] ?? '') . '</h1>';
        if (!empty($d['subtitle'])) {
            $html .= '<p class="hero__lead">' . nl2br(self::h($d['subtitle'])) . '</p>';
        }
        $html .= self::buttons($d['primary_label'] ?? '', $d['primary_url'] ?? '', $d['secondary_label'] ?? '', $d['secondary_url'] ?? '');
        $html .= '</div>';
        if ($image !== '') {
            $html .= '<div class="hero__media"><img src="' . self::h($image) . '" alt="' . self::h($d['title'] ?? '') . '" loading="eager"></div>';
        }
        $html .= '</div></section>';
        return $html;
    }

    private static function richText(array $d): string
    {
        $width = ($d['width'] ?? 'narrow') === 'wide' ? 'wide' : 'narrow';
        $html = '<section class="section"><div class="container container--' . $width . '">';
        if (!empty($d['title'])) {
            $html .= '<h2 class="section__title">' . self::h($d['title']) . '</h2>';
        }
        $html .= '<div class="prose">' . self::sanitizeHtml((string)($d['html'] ?? '')) . '</div>';
        $html .= '</div></section>';
        return $html;
    }

    private static function features(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $html = '<section class="section section--muted"><div class="container">';
        $html .= self::sectionHead($d);
        $html .= '<div class="feature-grid">';
        foreach ($items as $item) {
            $html .= '<article class="feature-card">';
            if (!empty($item['icon'])) {
                $html .= '<div class="feature-card__icon" aria-hidden="true">' . self::h($item['icon']) . '</div>';
            }
            $html .= '<h3>' . self::h($item['title'] ?? '') . '</h3>';
            $html .= '<p>' . nl2br(self::h($item['text'] ?? '')) . '</p>';
            $html .= '</article>';
        }
        $html .= '</div></div></section>';
        return $html;
    }

    private static function imageText(array $d): string
    {
        $image = Cms::mediaUrl($d['image'] ?? '');
        $position = ($d['image_position'] ?? 'right') === 'left' ? 'left' : 'right';
        $html = '<section class="section"><div class="container split split--' . $position . ($image === '' ? ' split--solo' : '') . '">';
        $html .= '<div class="split__copy">';
        if (!empty($d['eyebrow'])) {
            $html .= '<span class="eyebrow">' . self::h($d['eyebrow']) . '</span>';
        }
        if (!empty($d['title'])) {
            $html .= '<h2 class="section__title">' . self::h($d['title']) . '</h2>';
        }
        $html .= '<div class="prose">' . self::sanitizeHtml((string)($d['html'] ?? '')) . '</div>';
        $html .= self::buttons($d['button_label'] ?? '', $d['button_url'] ?? '', '', '');
        $html .= '</div>';
        if ($image !== '') {
            $html .= '<div class="split__media"><img src="' . self::h($image) . '" alt="' . self::h($d['title'] ?? '') . '" loading="lazy"></div>';
        }
        $html .= '</div></section>';
        return $html;
    }

    private static function stats(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $html = '<section class="section section--tight"><div class="container"><div class="stats">';
        foreach ($items as $item) {
            $html .= '<div class="stats__item"><div class="stats__value">' . self::h($item['value'] ?? '') . '</div>';
            $html .= '<div class="stats__label">' . self::h($item['label'] ?? '') . '</div></div>';
        }
        $html .= '</div></div></section>';
        return $html;
    }

    private static function testimonials(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $html = '<section class="section section--muted"><div class="container">';
        $html .= self::sectionHead($d);
        $html .= '<div class="testimonial-grid">';
        foreach ($items as $item) {
            $rating = max(0, min(5, (int)($item['rating'] ?? 5)));
            $avatar = Cms::mediaUrl($item['avatar'] ?? '');
            $html .= '<figure class="testimonial">';
            if ($rating > 0) {
                $html .= '<div class="testimonial__stars" aria-label="' . $rating . ' dari 5">' . str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) . '</div>';
            }
            $html .= '<blockquote>' . nl2br(self::h($item['quote'] ?? '')) . '</blockquote>';
            $html .= '<figcaption class="testimonial__author">';
            if ($avatar !== '') {
                $html .= '<img src="' . self::h($avatar) . '" alt="' . self::h($item['name'] ?? '') . '" loading="lazy">';
            }
            $html .= '<span><strong>' . self::h($item['name'] ?? '') . '</strong>';
            if (!empty($item['role'])) {
                $html .= '<small>' . self::h($item['role']) . '</small>';
            }
            $html .= '</span></figcaption></figure>';
        }
        $html .= '</div></div></section>';
        return $html;
    }

    private static function faq(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $html = '<section class="section"><div class="container container--narrow">';
        $html .= self::sectionHead($d);
        $html .= '<div class="faq">';
        foreach ($items as $item) {
            $html .= '<details class="faq__item"><summary>' . self::h($item['q'] ?? '') . '</summary>';
            $html .= '<div class="faq__answer">' . nl2br(self::h($item['a'] ?? '')) . '</div></details>';
        }
        $html .= '</div></div></section>';
        return $html;
    }

    private static function gallery(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $html = '<section class="section"><div class="container">';
        $html .= self::sectionHead($d);
        $html .= '<div class="gallery">';
        foreach ($items as $item) {
            $src = Cms::mediaUrl($item['image'] ?? '');
            if ($src === '') {
                continue;
            }
            $html .= '<figure class="gallery__item"><img src="' . self::h($src) . '" alt="' . self::h($item['caption'] ?? '') . '" loading="lazy">';
            if (!empty($item['caption'])) {
                $html .= '<figcaption>' . self::h($item['caption']) . '</figcaption>';
            }
            $html .= '</figure>';
        }
        $html .= '</div></div></section>';
        return $html;
    }

    private static function cta(array $d): string
    {
        $theme = ($d['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
        $html = '<section class="section"><div class="container"><div class="cta cta--' . $theme . '">';
        $html .= '<div><h2>' . self::h($d['title'] ?? '') . '</h2>';
        if (!empty($d['text'])) {
            $html .= '<p>' . nl2br(self::h($d['text'])) . '</p>';
        }
        $html .= '</div>';
        $html .= self::buttons($d['button_label'] ?? '', $d['button_url'] ?? '', '', '', 'button button--light');
        $html .= '</div></div></section>';
        return $html;
    }

    private static function booking(array $d): string
    {
        $html = '<section class="section"><div class="container"><div class="booking-band">';
        $html .= '<div class="booking-band__copy">';
        if (!empty($d['eyebrow'])) {
            $html .= '<span class="eyebrow">' . self::h($d['eyebrow']) . '</span>';
        }
        $html .= '<h2>' . self::h($d['title'] ?? '') . '</h2>';
        if (!empty($d['text'])) {
            $html .= '<p>' . nl2br(self::h($d['text'])) . '</p>';
        }
        $html .= '</div>';
        $label = $d['button_label'] ?? '';
        if ($label === '') {
            $label = Cms::setting('booking_cta_label', 'Booking Sekarang');
        }
        $html .= '<a class="button button--primary button--lg" href="' . self::h(Cms::bookingUrl()) . '">' . self::h($label) . '</a>';
        $html .= '</div></div></section>';
        return $html;
    }

    private static function contact(array $d): string
    {
        $email = Cms::setting('contact_email');
        $phone = Cms::setting('contact_phone');
        $wa = preg_replace('/\D+/', '', Cms::setting('contact_whatsapp'));
        $address = Cms::setting('contact_address');
        $hours = Cms::setting('contact_hours');
        $html = '<section class="section"><div class="container container--narrow">';
        $html .= self::sectionHead($d);
        $html .= '<div class="contact-grid">';
        if ($email !== '') {
            $html .= '<a class="contact-card" href="mailto:' . self::h($email) . '"><span>Email</span><strong>' . self::h($email) . '</strong></a>';
        }
        if ($phone !== '') {
            $html .= '<a class="contact-card" href="tel:' . self::h(preg_replace('/[^\d+]/', '', $phone)) . '"><span>Telepon</span><strong>' . self::h($phone) . '</strong></a>';
        }
        if ($wa !== '') {
            $html .= '<a class="contact-card" href="https://wa.me/' . self::h($wa) . '" target="_blank" rel="noopener"><span>WhatsApp</span><strong>Chat sekarang</strong></a>';
        }
        if ($address !== '') {
            $html .= '<div class="contact-card"><span>Alamat</span><strong>' . self::h($address) . '</strong></div>';
        }
        if ($hours !== '') {
            $html .= '<div class="contact-card"><span>Jam operasional</span><strong>' . self::h($hours) . '</strong></div>';
        }
        $html .= '</div>';
        $maps = trim(Cms::setting('maps_embed'));
        if ($maps !== '') {
            $html .= '<div class="map-embed">' . self::sanitizeHtml($maps) . '</div>';
        }
        $html .= '</div></section>';
        return $html;
    }

    private static function logos(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $html = '<section class="section section--tight"><div class="container">';
        if (!empty($d['title'])) {
            $html .= '<p class="logos__title">' . self::h($d['title']) . '</p>';
        }
        $html .= '<div class="logos">';
        foreach ($items as $item) {
            $src = Cms::mediaUrl($item['image'] ?? '');
            if ($src === '') {
                continue;
            }
            $img = '<img src="' . self::h($src) . '" alt="Logo" loading="lazy">';
            $html .= !empty($item['url'])
                ? '<a href="' . self::h($item['url']) . '" target="_blank" rel="noopener">' . $img . '</a>'
                : '<span>' . $img . '</span>';
        }
        $html .= '</div></div></section>';
        return $html;
    }

    private static function postsBlock(array $d): string
    {
        $count = (int)($d['count'] ?? 3);
        $count = max(1, min(12, $count));
        $category = trim((string)($d['category'] ?? ''));
        $posts = Cms::posts(true, $category !== '' ? $category : null, $count);
        if (!$posts) {
            return '';
        }
        $showCover = ($d['show_cover'] ?? 'yes') !== 'no';
        $html = '<section class="section"><div class="container">';
        $html .= self::sectionHead($d);
        $html .= '<div class="post-grid">';
        foreach ($posts as $post) {
            $html .= self::postCard($post, $showCover);
        }
        $html .= '</div>';
        $html .= '<div class="button-row" style="margin-top:24px"><a class="button button--ghost" href="' . self::h(Cms::blogUrl()) . '">Lihat semua postingan</a></div>';
        $html .= '</div></section>';
        return $html;
    }

    /** Kartu postingan blog, dipakai blok dan halaman blog. */
    public static function postCard(array $post, bool $showCover = true): string
    {
        $url = Cms::postUrl($post);
        $cover = Cms::mediaUrl($post['cover'] ?? '');
        $date = Cms::formatDate((string)($post['published_at'] ?: ($post['created_at'] ?? '')));
        $category = trim((string)($post['category'] ?? ''));
        $excerpt = trim((string)($post['excerpt'] ?? ''));
        if ($excerpt === '') {
            $excerpt = Cms::excerpt((string)($post['content'] ?? ''), 140);
        }

        $html = '<article class="post-card">';
        if ($showCover && $cover !== '') {
            $html .= '<a class="post-card__media" href="' . self::h($url) . '"><img src="' . self::h($cover) . '" alt="' . self::h($post['title'] ?? '') . '" loading="lazy"></a>';
        }
        $html .= '<div class="post-card__body">';
        if ($category !== '' || $date !== '') {
            $html .= '<div class="post-card__meta">';
            if ($category !== '') {
                $html .= '<span class="post-card__category">' . self::h($category) . '</span>';
            }
            if ($date !== '') {
                $html .= '<time datetime="' . self::h((string)($post['published_at'] ?? '')) . '">' . self::h($date) . '</time>';
            }
            $html .= '</div>';
        }
        $html .= '<h3><a href="' . self::h($url) . '">' . self::h($post['title'] ?? '') . '</a></h3>';
        if ($excerpt !== '') {
            $html .= '<p>' . self::h($excerpt) . '</p>';
        }
        $html .= '<a class="post-card__link" href="' . self::h($url) . '">Baca selengkapnya →</a>';
        $html .= '</div></article>';
        return $html;
    }

    private static function rawHtml(array $d): string
    {
        return '<section class="section"><div class="container">' . self::sanitizeHtml((string)($d['html'] ?? '')) . '</div></section>';
    }

    /* ===================== helper render ===================== */

    private static function sectionHead(array $d): string
    {
        if (empty($d['title']) && empty($d['subtitle'])) {
            return '';
        }
        $html = '<div class="section__head">';
        if (!empty($d['title'])) {
            $html .= '<h2 class="section__title">' . self::h($d['title']) . '</h2>';
        }
        if (!empty($d['subtitle'])) {
            $html .= '<p class="section__subtitle">' . nl2br(self::h($d['subtitle'])) . '</p>';
        }
        $html .= '</div>';
        return $html;
    }

    private static function buttons(string $primaryLabel, string $primaryUrl, string $secondaryLabel, string $secondaryUrl, string $primaryClass = 'button button--primary'): string
    {
        if ($primaryLabel === '' && $secondaryLabel === '') {
            return '';
        }
        $html = '<div class="button-row">';
        if ($primaryLabel !== '') {
            $html .= '<a class="' . self::h($primaryClass) . '" href="' . self::h(self::link($primaryUrl)) . '">' . self::h($primaryLabel) . '</a>';
        }
        if ($secondaryLabel !== '') {
            $html .= '<a class="button button--ghost" href="' . self::h(self::link($secondaryUrl)) . '">' . self::h($secondaryLabel) . '</a>';
        }
        $html .= '</div>';
        return $html;
    }

    public static function link(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '#';
        }
        if (preg_match('~^(https?:)?//~i', $url) || preg_match('~^(mailto:|tel:|#)~i', $url)) {
            return $url;
        }
        if ($url === 'booking') {
            return Cms::bookingUrl();
        }
        return '/' . ltrim($url, '/');
    }

    /**
     * Sanitasi ringan untuk konten yang hanya bisa diedit admin.
     * Menghapus tag script/style dan atribut event handler.
     */
    public static function sanitizeHtml(string $html): string
    {
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? '';
        $html = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html) ?? '';
        $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? '';
        $html = preg_replace('#(href|src)\s*=\s*("|\')\s*javascript:#i', '$1=$2#', $html) ?? '';
        return $html;
    }

    private static function h(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
