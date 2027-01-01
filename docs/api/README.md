# HTTP dan event

[OpenAPI](../../packages/contracts/openapi/studio.yaml) dan [konvensi internal](../../packages/contracts/README.md) adalah acuan kontrak. GET /api/v1/health memeriksa SELECT 1 PostgreSQL serta PING Redis. GET /api/v1/version mengembalikan nama dan versi. Gangguan dependensi menghasilkan HTTP 503. Pengecualian memakai kode HTTP dan pesan aman.

Sanctum memakai sesi same-origin. SPA kelak mengambil GET /sanctum/csrf-cookie sebelum permintaan mutasi dengan X-XSRF-TOKEN. /broadcasting/auth memerlukan autentikasi. /app/ meneruskan upgrade WebSocket. Belum ada kanal bisnis. Endpoint internal Go tidak memiliki rute di gateway.

[Envelope](../../packages/contracts/events/envelope.schema.json) menentukan sembilan field tanpa mengaktifkan penerbit atau konsumen.
