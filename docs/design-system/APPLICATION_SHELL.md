# Application Shell

`AppShellLayout.vue` menyediakan tata letak terautentikasi:

- **Desktop Sidebar**: Lebar `256px` (expanded) atau `68px` (collapsed), status disimpan di `localStorage` (`cineku:sidebar-collapsed`), tooltip otomatis saat collapsed, `WorkspaceSwitcher` di atas, grup navigasi (`Workspace`, `Produksi`, `Manajemen`, `Pengaturan`), dan `UserMenu` + tombol keluar cepat di footer.
- **Topbar**: Breadcrumb semantik, pemicu `CommandPalette` (`Ctrl+K` / `Cmd+K`), `LanguageSwitcher`, dan `ThemeSwitcher`.
- **Mobile**: Header responsif dengan tombol drawer yang membuka navigasi seluler sebagai modal dialog dengan focus trap.
- **Navigasi Terencana**: Modul Fase 5–15 ditampilkan dengan label fase yang jelas dan status `aria-disabled="true"` tanpa tautan atau layar CRUD palsu.
