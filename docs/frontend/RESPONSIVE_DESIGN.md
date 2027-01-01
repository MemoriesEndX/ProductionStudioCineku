# Responsive Design

- Mendukung viewport mulai dari `360px` / `390px` (mobile), `768px` (tablet), `1024px` (laptop), hingga `1440px` / `1920px` (desktop).
- Pada layar `< lg`, sidebar desktop (`256px` / `68px` collapsed) digantikan oleh drawer navigasi seluler yang dapat diakses dari topbar.
- Tabel data (`MembersPage`, `InvitationsPage`) menggunakan kontainer scroll horizontal (`Table.vue`) dan kartu `<article>` khusus seluler pada `MembersPage`.
- Terverifikasi tanpa horizontal overflow pada Playwright E2E di viewport `390x844` dan `1440x900`.
