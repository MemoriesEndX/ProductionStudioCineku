# Target versi

## Verifikasi Fase 1.3

Versi aktual mengikuti lockfile. Vue 3.5.49 dan ECharts 6.1.0 memperbaiki temuan npm. Konfigurasi components.json tetap tersedia untuk generator shadcn-vue. CLI opsional dilepas dari instalasi rutin karena temuan pada dependensi transitifnya. MinIO memakai build lokal dari commit upstream 7aac2a2c5b7c882e68c1ce017d8256be2feea27f.

## Pemeriksaan Fase 1.1

Tidak ada perubahan versi dependensi. Rentang utama memiliki irisan menurut metadata berikut. Resolusi transitif dan ketersediaan seluruh artefak tetap harus dibuktikan dengan instalasi bersih.

- [Sanctum](https://packagist.org/packages/laravel/sanctum) dan [Reverb](https://packagist.org/packages/laravel/reverb) mendukung Illuminate 13. [Plugin Laravel Pest 4](https://github.com/pestphp/pest-plugin-laravel/blob/4.x/composer.json) menerima Laravel 13 dan Pest mulai 4.4.1 dalam rentang 4.x. [Laravel](https://laravel.com/docs/13.x/database) mendukung PostgreSQL 17 melalui PDO.
- [Plugin Vue](https://github.com/vitejs/vite-plugin-vue/blob/main/packages/plugin-vue/package.json) mendukung Vue 3.5 dan Vite 8. [vue-tsc 3.2.5](https://github.com/vuejs/language-tools/blob/v3.2.5/packages/tsc/package.json) menerima TypeScript 5.9. [Tailwind 4.2.2](https://github.com/tailwindlabs/tailwindcss/releases/tag/v4.2.2) menambahkan dukungan Vite 8. [shadcn-vue](https://www.shadcn-vue.com/docs/installation/vite.html) memakai plugin Tailwind untuk Vite.
- [Gin 1.12.0](https://github.com/gin-gonic/gin/blob/v1.12.0/go.mod) dan [pgx 5.9.2](https://github.com/jackc/pgx/blob/v5.9.2/go.mod) meminta Go 1.25 minimum. Target 1.26 memenuhinya. [pgx](https://github.com/jackc/pgx/blob/v5.9.2/README.md) mendukung versi PostgreSQL yang masih dipelihara.

| Komponen | Target |
| --- | --- |
| UI | Node 24, Vue 3.5.49, TypeScript 5.9.3, Vite 8, Tailwind 4, Reka UI 2 |
| Klien | Router 4, Pinia 3, Axios 1, I18n 11, Lucide Vue, ECharts 6 |
| API | PHP 8.4 CLI, Composer 2, Laravel 13, Sanctum 4, Reverb 1, phpredis, pdo_pgsql |
| Engine | Go 1.26, Gin 1.12.0, pgx 5.9.2 |
| Infrastruktur | PostgreSQL 17, Redis 7.4, Nginx 1.28, RabbitMQ 4.1, MinIO dari sumber |
| Mutu | Pest 4, Pint, ESLint 9, Prettier 3, Vitest 4, Playwright, Go testing |

Versi target mengikuti manifest. [Laravel 13](https://laravel.com/docs/13.x/releases) mendukung PHP 8.4. Node 24 memenuhi [persyaratan Vite](https://vite.dev/guide/).
