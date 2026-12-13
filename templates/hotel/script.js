/* Sepoi — interaksi halaman.
   Nomor WhatsApp dan nama properti dibaca dari konten CMS (meta tag). */
const cmsMeta = (name, fallback) =>
  document.querySelector(`meta[name="${name}"]`)?.getAttribute("content") || fallback;
const WA_NUMBER = cmsMeta("cms:whatsapp", "6281200000000");
const SITE_NAME = cmsMeta("cms:site-name", "Sepoi");

const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];

/* ---------- tahun ---------- */
$$("[data-year]").forEach(el => (el.textContent = new Date().getFullYear()));

/* ---------- header saat menggulir ---------- */
const head = $("[data-head]");
if (head) {
  const onScroll = () => head.classList.toggle("is-stuck", window.scrollY > 8);
  onScroll();
  window.addEventListener("scroll", onScroll, { passive: true });
}

/* ---------- menu ponsel ---------- */
const menuBtn = $("[data-menu-btn]");
const menu = $("[data-menu]");

if (menuBtn && menu) {
  let lastFocus = null;

  const setOpen = (open) => {
    menuBtn.setAttribute("aria-expanded", String(open));
    menu.hidden = !open;
    document.body.style.overflow = open ? "hidden" : "";
    if (open) {
      lastFocus = document.activeElement;
      const first = $("a", menu);
      if (first) first.focus();
    } else if (lastFocus) {
      lastFocus.focus();
    }
  };

  menuBtn.addEventListener("click", () =>
    setOpen(menuBtn.getAttribute("aria-expanded") !== "true")
  );

  menu.addEventListener("click", (e) => {
    if (e.target.closest("a")) setOpen(false);
  });

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && menuBtn.getAttribute("aria-expanded") === "true") {
      setOpen(false);
      return;
    }
    if (e.key === "Tab" && !menu.hidden) {
      const items = $$("a, button", menu);
      if (!items.length) return;
      const first = items[0];
      const last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  });

  window.addEventListener("resize", () => {
    if (window.innerWidth > 860 && !menu.hidden) setOpen(false);
  });
}

/* ---------- tanggal ---------- */
const iso = (d) => d.toISOString().slice(0, 10);
const addDays = (d, n) => {
  const copy = new Date(d);
  copy.setDate(copy.getDate() + n);
  return copy;
};
const fmtDate = (value) => {
  const d = new Date(value + "T00:00:00");
  return d.toLocaleDateString("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
  });
};

function prepDates(form) {
  const tiba = form.elements.tiba;
  const pulang = form.elements.pulang;
  if (!tiba || !pulang) return;

  const today = new Date();
  tiba.min = iso(today);
  if (!pulang.min) pulang.min = iso(addDays(today, 1));

  tiba.addEventListener("change", () => {
    if (!tiba.value) return;
    const next = new Date(tiba.value + "T00:00:00");
    pulang.min = iso(addDays(next, 1));
    if (pulang.value && pulang.value <= tiba.value) pulang.value = "";
  });
}

/* ---------- formulir reservasi ---------- */
function buildMessage(form) {
  const f = form.elements;
  const tiba = f.tiba.value;
  const pulang = f.pulang.value;
  const nights = Math.round(
    (new Date(pulang + "T00:00:00") - new Date(tiba + "T00:00:00")) / 86400000
  );

  const lines = [
    "Halo " + SITE_NAME + ", saya ingin menanyakan ketersediaan kamar.",
    "",
    `Tiba: ${fmtDate(tiba)}`,
    `Pulang: ${fmtDate(pulang)} (${nights} malam)`,
    `Tamu: ${f.tamu.value}`,
  ];
  if (f.kamar && f.kamar.value) lines.push(`Kamar: ${f.kamar.value}`);
  if (f.nama && f.nama.value.trim()) lines.push(`Nama: ${f.nama.value.trim()}`);
  if (f.catatan && f.catatan.value.trim())
    lines.push(`Catatan: ${f.catatan.value.trim()}`);
  lines.push("", "Terima kasih.");
  return { text: lines.join("\n"), nights };
}

function wireForm(form) {
  prepDates(form);
  const error = $("[data-error]", form);
  const sent = $("[data-sent]", form) || $("[data-sent]", form.parentElement);
  if (sent) {
    sent.setAttribute("role", "status");
    sent.setAttribute("aria-live", "polite");
  }

  const fail = (el, message) => {
    if (error) {
      error.textContent = message;
      error.hidden = false;
    }
    if (el) el.focus();
  };

  form.addEventListener("input", () => {
    if (error && !error.hidden) error.hidden = true;
  });

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    const f = form.elements;
    const tiba = f.tiba.value;
    const pulang = f.pulang.value;
    const today = iso(new Date());

    if (!tiba) return fail(f.tiba, "Isi tanggal tiba.");
    if (tiba < today) return fail(f.tiba, "Tanggal tiba sudah lewat. Pilih tanggal lain.");
    if (!pulang) return fail(f.pulang, "Isi tanggal pulang.");
    if (pulang <= tiba) return fail(f.pulang, "Tanggal pulang harus setelah tanggal tiba.");
    if (f.nama && !f.nama.value.trim()) return fail(f.nama, "Isi nama Anda.");

    const { text } = buildMessage(form);
    const url = `https://wa.me/${WA_NUMBER}?text=${encodeURIComponent(text)}`;
    window.open(url, "_blank", "noopener");

    if (sent) {
      const link = $("[data-sent-link]", sent);
      const out = $("[data-sent-text]", sent);
      if (link) link.href = url;
      if (out) out.textContent = text;
      sent.hidden = false;
    }
    if (error) error.hidden = true;
  });
}

$$("[data-booking-form]").forEach(wireForm);

/* ---------- pilih kamar dari daftar tarif ---------- */
$$("[data-room]").forEach((link) => {
  link.addEventListener("click", () => {
    const select = $("[data-room-select]");
    if (select) {
      const value = link.dataset.room;
      [...select.options].forEach((o) => {
        if (o.value === value) select.value = value;
      });
    }
    const target = $("#reservasi");
    if (target) {
      setTimeout(() => {
        const nama = $('input[name="nama"]');
        if (nama) nama.focus({ preventScroll: true });
      }, 500);
    }
  });
});

/* ---------- kemunculan bagian ---------- */
const revealTargets = $$(
  ".split-copy, .split-figure, .rooms-list-col, .rooms-figure, .exp-figure, .exp-copy, .loc-copy, .travel, .reserve-copy, .reserve-form, .band-text"
);

if ("IntersectionObserver" in window) {
  revealTargets.forEach((el) => el.classList.add("reveal"));
  const io = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("in");
          io.unobserve(entry.target);
        }
      });
    },
    { rootMargin: "0px 0px -8% 0px", threshold: 0.05 }
  );
  revealTargets.forEach((el) => io.observe(el));
}
