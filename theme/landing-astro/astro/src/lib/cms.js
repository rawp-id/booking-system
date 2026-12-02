const DEFAULT_BASE = 'http://127.0.0.1:8080';

/** Basis URL CMS saat build. Bisa dioverride lewat env CMS_BASE_URL. */
export const cmsBase = (process.env.CMS_BASE_URL || DEFAULT_BASE).replace(/\/+$/, '');

async function get(path) {
  const url = `${cmsBase}${path}`;
  let response;

  try {
    response = await fetch(url, { headers: { accept: 'application/json' } });
  } catch (error) {
    throw new Error(
      `Tidak bisa menghubungi CMS di ${url}. Jalankan server PHP atau set CMS_BASE_URL. (${error.message})`
    );
  }

  if (!response.ok) {
    throw new Error(`CMS membalas ${response.status} untuk ${url}`);
  }

  const payload = await response.json();
  return payload.data;
}

/** Ambil semua data yang dibutuhkan beranda dari JSON API. */
export async function loadHome() {
  const [settings, nav, pages] = await Promise.all([
    get('/api/settings'),
    get('/api/nav'),
    get('/api/pages'),
  ]);

  const homeRef = Array.isArray(pages)
    ? pages.find((item) => item.is_home) || pages[0] || null
    : null;
  const page = homeRef ? await get(`/api/pages/${encodeURIComponent(homeRef.slug)}`) : null;
  const posts = (await get('/api/posts?per_page=4')) || [];

  const blocks = Array.isArray(page?.blocks) ? page.blocks : [];
  const block = (type) => blocks.find((item) => item.type === type)?.data ?? null;

  return {
    settings: settings || {},
    nav: Array.isArray(nav) ? nav : [],
    page,
    posts: Array.isArray(posts) ? posts.slice(0, 4) : [],
    blocks: {
      hero: block('hero'),
      features: block('features'),
      imageText: block('image_text'),
      faq: block('faq'),
      booking: block('booking'),
      posts: block('posts'),
    },
  };
}

/** Samakan perilaku URL dengan tombol blok CMS. */
export function resolveLink(value, fallback = '#') {
  const raw = String(value ?? '').trim();
  if (raw === '') return fallback;
  if (/^(https?:|mailto:|tel:)/i.test(raw)) return raw;
  if (raw === 'booking') return '/booking';
  return '/' + raw.replace(/^\/+/, '');
}

export function formatDate(value) {
  if (!value) return '';
  const date = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return '';

  const months = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
  ];
  return `${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}`;
}

/** Pecah HTML blok menjadi paragraf teks agar aman dirender statis. */
export function splitParagraphs(html) {
  const named = {
    amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ',
  };

  const decode = (text) => text.replace(/&(#x?[0-9a-f]+|[a-z]+);/gi, (match, code) => {
    if (code[0] === '#') {
      const hex = code[1]?.toLowerCase() === 'x';
      const value = Number.parseInt(code.slice(hex ? 2 : 1), hex ? 16 : 10);
      return Number.isFinite(value) ? String.fromCodePoint(value) : match;
    }
    return named[code.toLowerCase()] ?? match;
  });

  return String(html ?? '')
    .split(/<\/p>/i)
    .map((part) => decode(part.replace(/<[^>]*>/g, ' ')).replace(/\s+/g, ' ').trim())
    .filter(Boolean);
}

export function phoneHref(phone) {
  return `tel:${String(phone ?? '').replace(/[^\d+]/g, '')}`;
}
