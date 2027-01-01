# Privasi & Perlindungan Data Kru

## Masking Field Level Server
- `CrewProfileResource`: menyembunyikan `professional_email`, `phone`, dan `internal_notes` jika pemanggil tidak memiliki `crew.contacts.view`.
- `CrewAssignmentResource`: menyembunyikan `negotiated_rate`, `rate_currency`, dan `rate_unit` jika pemanggil tidak memiliki `crew.rates.view`.
- `CrewContractResource`: menyembunyikan `agreed_amount`, `currency`, dan `rate_unit` jika pemanggil tidak memiliki `crew.rates.view`.
- `CrewController::store` & `update`: mengabaikan field kontak pribadi apabila pemanggil tidak memiliki `crew.contacts.view`.
- `CrewAssignmentController` & `CrewRateContractController`: mengabaikan field nominal apabila pemanggil tidak memiliki `crew.rates.manage`.

## Pencegahan Kebocoran Tidak Langsung
- Pencarian `CrewController::index` hanya mencari `professional_email` jika pemanggil memiliki `crew.contacts.view`.
- Deteksi benturan (`CrewService::detectConflicts`) menyamarkan nama proyek `restricted` menjadi `Restricted Project`.
- `audit_logs`, `activity_logs`, dan `outbox_events` tidak pernah menyimpan email pribadi, nomor telepon, atau nominal tarif.
- Frontend tidak menyimpan data kru sensitif di `localStorage`.
