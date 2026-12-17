# Kontrak template CMS

Setiap template adalah satu folder di `templates/{id}/`:

```
templates/hotel/
├── template.json          # manifest: halaman + field yang boleh diedit
├── content.default.json   # konten awal, sekaligus contoh bentuk payload API
├── index.html             # markup dengan penanda data-cms-*
├── kebijakan-privasi.html
├── syarat-ketentuan.html
├── styles.css             # milik template, tidak diedit user
├── script.js              # milik template, tidak diedit user
└── assets/                # gambar & font milik template
```

User hanya mengubah nilai konten (lewat admin, tersimpan di database).
File `content.default.json` adalah nilai awal dan contoh bentuk data.
HTML, CSS, JS, dan manifest tidak pernah diedit user.

---

## 1. `template.json`

Manifest mendefinisikan **apa yang boleh diedit**, bukan **bagaimana halaman disusun**.

```json
{
  "schema": 1,
  "id": "hotel",
  "name": "Hotel & Villa",
  "version": "1.0.0",
  "site": {
    "label": "Identitas situs",
    "fields": { "name": { "type": "text", "label": "Nama properti", "required": true } }
  },
  "pages": {
    "home": {
      "label": "Beranda",
      "file": "index.html",
      "route": "",
      "sections": {
        "hero": {
          "label": "Hero",
          "fields": {
            "title": { "type": "text", "label": "Judul", "required": true, "max": 80 }
          }
        }
      }
    }
  },
  "jsonld": { "@type": "Hotel", "name": "$site.name" }
}
```

### Tipe field

| Tipe | Nilai | Dipakai untuk |
|---|---|---|
| `text` | string | judul, label, satu baris teks |
| `textarea` | string | paragraf pendek |
| `richtext` | string | HTML tersanitasi (paragraf, heading, list, tautan) |
| `image` | string | path gambar relatif terhadap folder template |
| `url` | string | tautan eksternal |
| `tel` | string | nomor telepon |
| `email` | string | alamat email |
| `number` | angka | koordinat, jumlah kamar |
| `boolean` | boolean | saklar tampil/sembunyi |
| `select` | string | pilihan dari `options` |
| `repeater` | array objek | daftar kamar, kegiatan, item berulang |

Atribut field: `type`, `label`, `required`, `max`, `help`, `options`, `default`.
Khusus repeater: `fields`, `min`, `max`, `item_label` (nama field untuk judul item di admin).

### Halaman

Setiap halaman punya:

- `label` - nama di admin.
- `file` - file HTML di folder template.
- `route` - URL publik. `""` berarti beranda. Contoh lain: `kebijakan-privasi`.

---

## 2. `content.default.json`

Bentuk datanya mengikuti manifest:

```json
{
  "schema": 1,
  "template": "hotel",
  "version": 1,
  "site": { "name": "Sepoi" },
  "pages": {
    "home": {
      "hero": { "title": "Dua belas kamar di tepi teluk." },
      "rooms": {
        "items": [
          { "name": "Kamar Taman", "price": "Rp 850.000" }
        ]
      }
    }
  }
}
```

Path konten:

- `site.name`
- `pages.home.hero.title`
- `pages.home.rooms.items` (array)
- `pages.home.rooms.items[0].name` (item)

Payload API nanti memakai dokumen yang sama, dibungkus metadata:

```json
{
  "data": { "...content..." },
  "meta": { "template": "hotel", "version": 1, "updated_at": "..." }
}
```

---

## 3. Penanda di HTML

Template hanya boleh menambah atribut `data-cms-*`; struktur, class, dan CSS tidak berubah.

### Teks dan HTML

```html
<h1 data-cms-text="pages.home.hero.title">Judul contoh</h1>
<div data-cms-html="pages.privacy.page.body_html">...</div>
```

- `data-cms-text` → `textContent`.
- `data-cms-html` → `innerHTML` setelah disanitasi.

### Atribut

```html
<img data-cms-src="pages.home.hero.image"
     data-cms-alt="pages.home.hero.image_alt">

<source data-cms-srcset="pages.home.hero.image_mobile">

<a data-cms-href="site.phone" data-cms-href-prefix="tel:">...</a>
<a data-cms-href="site.email" data-cms-href-prefix="mailto:">...</a>

<html data-cms-attr="lang=site.locale">
<meta name="description" data-cms-attr="content=pages.home.seo.description">
```

- `data-cms-src`, `data-cms-srcset`, `data-cms-alt`, `data-cms-href`.
- `data-cms-href-prefix` untuk `tel:` / `mailto:`.
- `data-cms-attr="atribut=path; atribut2=path2"` untuk atribut lain.
- `data-cms-text` pada `<title>` juga berlaku.

### Daftar berulang

```html
<ul data-cms-list="pages.home.rooms.items">
  <li data-cms-item>
    <h3 data-cms-text="name">Kamar Taman</h3>
    <p data-cms-text="description">Kebun kelapa, teras kecil.</p>
  </li>
</ul>
```

- Elemen pertama dengan `data-cms-item` adalah **prototipe**.
- Renderer mengosongkan container lalu mengulang prototipe sesuai jumlah item.
- Di dalam item, path ditulis relatif (`name`, bukan `pages.home.rooms.items[0].name`).
- Contoh markup kedua dan ketiga hanya untuk pratinjau statis; renderer mengabaikannya.

### Pilihan dari daftar

```html
<select data-cms-options="pages.home.rooms.items"
        data-cms-option-value="name"
        data-cms-option-label="name"
        data-cms-options-keep-first>
  <option value="Belum tahu">Belum tahu</option>
</select>
```

`data-cms-options-keep-first` mempertahankan opsi pertama (mis. "Belum tahu") lalu menambahkan item.

### Tautan antarhalaman

```html
<a href="kebijakan-privasi.html" data-cms-page="privacy">Privasi</a>
```

Renderer mengganti `href` menjadi URL halaman sesuai `route` di manifest, sehingga template tetap bisa dibuka sebagai file statis.

### JSON-LD

```html
<script type="application/ld+json" data-cms-jsonld></script>
```

Isi script diganti dari `jsonld` di manifest. Nilai string yang diawali `$` adalah referensi konten:

- `"$site.name"` → teks.
- `"$number:site.geo_lat"` → angka.
- `"$bool:site.is_open"` → boolean.
- `"$raw:site.name"` → nilai apa adanya (tanpa konversi).

### Formulir umum

Formulir dibuat admin lewat **Admin → Formulir**, bukan lewat manifest. Template hanya menyediakan wadah kosong:

```html
<div data-cms-form="kontak"></div>
```

- Nilai atribut adalah **kunci formulir** yang tampil di builder (mis. `kontak`, `pendaftaran`).
- Tanpa nilai (`<div data-cms-form></div>`) renderer memakai formulir aktif pertama.
- Formulir hanya dirender jika statusnya **aktif** dan punya minimal satu field yang bisa diisi (bukan hanya judul/teks penjelasan).
- Markup, CSS dasar, token CSRF, dan pesan validasi disuntikkan server-side; jangan menulis `<form>` sendiri di dalam wadah.
- CSS dasar memakai class `cms-form*`. Template boleh menimpanya dari `styles.css` tanpa mengubah markup.
- Formulir butuh server dinamis (PHP). Pada export statis, wadah diganti catatan nonaktif kecuali exporter diberi `--form-base` ke instance CMS live.

---

## 4. Aturan path

- Path memakai titik: `pages.home.hero.title`.
- Repeater memakai indeks di data, tetapi **tanpa indeks** di HTML item.
- Field yang tidak ada di manifest akan ditolak validator.
- Field wajib harus ada di konten; field opsional boleh kosong.

---

## 5. Gambar

Nilai `image` disimpan relatif terhadap folder template, mis. `assets/img/hero.webp`.
Saat dirender, engine menambahkan base URL template:

```
/b/{slug}/template-assets/hotel/assets/img/hero.webp
```

Upload baru dari admin disimpan di `public/uploads/` dan ditulis sebagai path absolut
(`/uploads/...`) agar tidak ikut aturan base template.

---

## 6. Validasi

```bash
php bin/template-check.php
php bin/template-check.php hotel
```

Yang diperiksa:

1. Struktur manifest dan tipe field.
2. Field wajib dan tipe nilai di `content.default.json`.
3. Setiap `data-cms-*` menunjuk field yang ada.
4. Setiap field manifest dipakai di HTML atau JSON-LD.
5. Halaman punya file HTML dan konten default.

Perintah ini keluar dengan kode 1 bila ada error, cocok untuk CI.

### Pratinjau tanpa engine

`bin/template-render.php` adalah implementasi referensi kontrak. Ia membaca manifest,
konten default, dan HTML, lalu menerapkan semua `data-cms-*`:

```bash
php bin/template-render.php hotel home --out=/tmp/home.html
php bin/template-render.php hotel privacy --out=/tmp/privacy.html
php bin/template-render.php hotel home --base=/b/sepoi/ --out=/tmp/home.html
```

Tanpa `--out`, HTML ditulis ke stdout. `--base` dipakai untuk menguji URL halaman
(`data-cms-page`) seperti saat situs berjalan di `/b/{slug}/`.

Renderer ini juga menjadi acuan perilaku untuk `TemplateRenderer` di engine:

- `data-cms-text` → `textContent`
- `data-cms-html` → `innerHTML` tersanitasi
- `data-cms-src` / `srcset` / `alt` / `href` → atribut
- `data-cms-attr` → atribut lain
- `data-cms-list` + `data-cms-item` → kloning item
- `data-cms-options` → opsi `<select>`
- `data-cms-page` → URL halaman dari manifest
- `data-cms-jsonld` → JSON-LD dari `jsonld`

Atribut `data-cms-*` sengaja dibiarkan di HTML hasil render agar bisa dipakai
untuk debugging atau hidrasi client-side. Engine boleh menghapusnya di produksi.

---

## 7. Batas yang dijaga

Yang **tidak** bisa dilakukan user:

- Mengubah HTML, CSS, JS, atau manifest.
- Menambah/menghapus section atau mengubah urutannya.
- Menulis HTML bebas di field `text`/`textarea`.
- Mengubah layout, warna, atau tipografi.

Yang bisa dilakukan user:

- Mengubah semua teks yang punya `data-cms-*`.
- Mengganti gambar.
- Menambah/menghapus item repeater dalam batas `min`/`max`.
- Mengubah tautan kontak dan peta.

---

## 8. Status integrasi

Engine template sudah aktif:

1. `src/Templates.php` - registry manifest, template aktif, validasi field, dan penyajian aset.
2. `src/TemplateContent.php` - load/save/validasi konten per bisnis, merge dengan default.
3. `src/TemplateRenderer.php` - render `data-cms-*` di server (dipakai situs publik dan exporter).
4. Tabel `template_content` dan pengaturan `active_template`.
5. Endpoint `GET /b/{slug}/api/v1/site` (plus `/pages`, `/pages/{id}`, `/settings`).
6. Editor **Admin → Konten situs** dibuat otomatis dari `template.json`.
7. Page builder, `theme/`, dan pengaturan `active_theme` sudah dihapus.

Alur menambah template baru: salin `templates/hotel/`, ubah manifest + markup, jalankan `php bin/template-check.php`, lalu pilih di **Admin → Pengaturan → Template situs**.
