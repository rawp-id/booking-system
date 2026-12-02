import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const DEFAULT_BASE = 'http://127.0.0.1:8080';
const cacheDir = process.env.CMS_SNAPSHOT_DIR
  ? resolve(process.env.CMS_SNAPSHOT_DIR)
  : resolve(process.cwd(), '.cms-cache');

/** Basis URL CMS saat build. Bisa dioverride lewat env CMS_BASE_URL. */
export const cmsBase = (process.env.CMS_BASE_URL || DEFAULT_BASE).replace(/\/+$/, '');

/** Saat build, pakai snapshot lokal lebih dulu supaya tidak butuh server HTTP. */
const preferSnapshot = Boolean(import.meta.env?.PROD);

function snapshotFile(path) {
  if (path === '/api/settings') return 'settings.json';
  if (path === '/api/nav') return 'nav.json';
  if (path === '/api/pages') return 'pages.json';
  if (path === '/api/posts') return 'posts.json';

  const page = path.match(/^\/api\/pages\/([^/?]+)$/);
  if (page) return `pages/${decodeURIComponent(page[1])}.json`;

  const post = path.match(/^\/api\/posts\/([^/?]+)$/);
  if (post) return `posts/${decodeURIComponent(post[1])}.json`;

  return null;
}

async function readSnapshot(path) {
  const file = snapshotFile(path);
  if (!file) return undefined;

  try {
    const raw = await readFile(resolve(cacheDir, file), 'utf8');
    return JSON.parse(raw)?.data;
  } catch {
    return undefined;
  }
}

async function get(path) {
  if (preferSnapshot) {
    const cached = await readSnapshot(path);
    if (cached !== undefined) return cached;
  }

  const url = `${cmsBase}${path}`;

  try {
    const response = await fetch(url, { headers: { accept: 'application/json' } });
    if (!response.ok) throw new Error(`CMS membalas ${response.status}`);

    const payload = await response.json();
    return payload.data;
  } catch (error) {
    const cached = await readSnapshot(path);
    if (cached !== undefined) {
      console.warn(`[astro] ${url} gagal (${error.message}); memakai snapshot lokal.`);
      return cached;
    }

    throw new Error(
      `Data CMS tidak tersedia di ${url}. Jalankan "npm run snapshot" atau hidupkan server CMS. (${error.message})`
    );
  }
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

  const [page, posts] = await Promise.all([
    homeRef ? get(`/api/pages/${encodeURIComponent(homeRef.slug)}`) : Promise.resolve(null),
    get('/api/posts'),
  ]);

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
