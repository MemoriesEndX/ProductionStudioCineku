# Accessibility

Target desain mengacu pada WCAG 2.2 AA:

- Landmark semantik (`<header>`, `<aside>`, `<main id="main-content">`, `<footer>`, `<nav aria-label="Breadcrumb">`).
- Skip-to-content link (`.skip-link`) pada seluruh layout.
- Focus-visible ring (`--ring`) konsisten di seluruh kontrol interaktif.
- Dialog (`Dialog.vue`, `ConfirmActionDialog.vue`, `CommandPalette.vue`) menggunakan `reka-ui` untuk focus trapping, penutupan `Escape`, dan pemulihan fokus.
- Dukungan `prefers-reduced-motion: reduce` pada `styles/tokens.css`.
- Pengaturan kontras warna pada mode gelap dan terang (misalnya `--fg-muted` `#52525B` di mode terang, `#9697A3` di mode gelap, dan `#FFFFFF` di atas `#7656E8`/`#6D4BD8`).
- Keterbatasan: Kepatuhan penuh WCAG 2.2 AA tidak diklaim hanya dari pemeriksaan otomatis; verifikasi keyboard manual dan Playwright landmark check telah dilakukan pada alur utama.
