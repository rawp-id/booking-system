import { cp, mkdir, readdir, rm } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const project = resolve(here, '..');
const dist = resolve(project, 'dist');
const theme = resolve(project, '..');

await cp(resolve(dist, 'index.html'), resolve(theme, 'index.html'));

// Salin aset build (jika ada) ke folder tema dengan nama yang sama.
for (const entry of await readdir(dist)) {
  if (entry === 'index.html') continue;
  await rm(resolve(theme, entry), { recursive: true, force: true });
  await cp(resolve(dist, entry), resolve(theme, entry), { recursive: true });
}

await mkdir(theme, { recursive: true });
console.log('Build Astro diterbitkan ke', theme);
