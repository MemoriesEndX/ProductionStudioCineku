# Form Validation

- Validasi sisi klien (`validateSecret` di `router/guard.ts`, atribut HTML `required`, `minlength`, `maxlength`) membantu UX sebelum pengiriman.
- Validasi backend Laravel tetap otoritatif. Error `422` dipetakan per field melalui `extractFieldErrors` ke komponen `FormField` (`aria-invalid` + pesan `role="alert"`).
- Pengiriman ganda dicegah melalui guard `busy`/`waiting` dan state `:loading` pada `Button`.
- Aksi sensitif atau destruktif (hapus anggota, cabut undangan, keluar workspace, transfer kepemilikan) wajib melalui `ConfirmActionDialog`.
