# Manajemen Anggota Workspace

Anggota workspace dikelola melalui `App\Http\Controllers\MemberController` dan `App\Services\MembershipService`.

## Operasi yang Didukung

- **Daftar & Detail Anggota**: `GET /workspaces/{workspace}/members` (paginasi 25/halaman) dan `GET /workspaces/{workspace}/members/{member}`.
- **Suspensi & Reaktivasi**: `PATCH /workspaces/{workspace}/members/{member}` mengubah `status` antara `active` dan `suspended`.
- **Penetapan Peran**: `PUT /workspaces/{workspace}/members/{member}/roles` mengganti 1–11 peran anggota dalam ruang lingkup delegasi aktor.
- **Penghapusan & Keluar**: `DELETE /workspaces/{workspace}/members/{member}` dan `POST /workspaces/{workspace}/leave` mengubah `status` menjadi `left`, menghapus assignment peran, mencabut undangan `pending` yang dibuat anggota tersebut, dan menghapus cache izin Redis.

## Perlindungan

- Pemilik (`owner_id`) tidak dapat disuspensi, dihapus, atau keluar sebelum melakukan transfer kepemilikan.
- Aktor tidak dapat mengelola dirinya sendiri pada endpoint anggota atau menetapkan peran di luar cakupan delegasinya.
- Menghapus anggota tidak menghapus akun `users` yang mendasarinya.
