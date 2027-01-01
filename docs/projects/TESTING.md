# Project Management Testing

- **Laravel Pest (`tests/Feature/ProjectTest.php`)**: 10 skenario terintegrasi PostgreSQL 17 (CRUD transaksional, idempotency, filter/sort/paginasi, matriks transisi status, arsip/pulihkan, isolasi tenant lintas workspace & proyek, keanggotaan terbatas, fase & milestone, tag, dan pencabutan peran langsung).
- **Vue Vitest**: `projectHelpers.test.ts` (5 tes) dan `projects.test.ts` (2 tes) di samping 26 tes fondasi/shell yang sudah ada.
- **Playwright + axe-core (`e2e/phase5-projects.spec.ts`)**: Alur end-to-end nyata melalui Nginx gateway, pengujian aksesibilitas WCAG 2.2 AA, layout mobile 390px, serta 15 tangkapan layar QA visual.
