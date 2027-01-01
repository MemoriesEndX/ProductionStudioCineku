# Tenant Context dan Isolasi Workspace

`App\Services\TenantContext` didaftarkan sebagai layanan `scoped` di `AppServiceProvider` sehingga selalu di-reset di antara request HTTP, job antrean, dan proses jangka panjang.

## Urutan Resolusi Tenant (`ResolveWorkspace`)

1. Validasi parameter route `{workspace}` harus berbentuk UUID valid (jika tidak: `404 Not Found`).
2. Ambil `Workspace` dengan `status = 'active'` menggunakan `sharedLock()` untuk metode aman (`GET`/`HEAD`) atau `lockForUpdate()` untuk mutasi. Jika tidak ditemukan/suspended/deleted/archived: `404 Not Found`.
3. `TenantContext::bind($workspace, $request->user()->id)` mencari keanggotaan dengan `status = 'active'`. Jika bukan anggota aktif: `404 Not Found` (concealment lintas tenant).
4. `Gate::authorize('perform', [$workspace, 'workspace.view'])` memverifikasi izin dasar melihat workspace.

## Pencegahan Kebocoran Tenant

- Header `X-Workspace-ID` atau `workspace_id` di request body **tidak pernah** digunakan untuk menentukan konteks otorisasi.
- Identifier bersarang (`{member}`, `{invitation}`, `roles[]`) selalu di-query melalui relasi `$workspace->members()`, `$workspace->invitations()`, dan `$workspace->roles()` sehingga ID milik tenant lain menghasilkan `404 Not Found`.
- Session `workspace` hanya menyimpan preferensi navigasi UI, bukan hak akses.
