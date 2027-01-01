# Project Tags

Tabel: `project_tags` dan `project_tag_assignments`

- Tag dimiliki oleh workspace (`workspace_id`).
- Kolom `normalized_name` (`GENERATED ALWAYS AS (lower(btrim(name))) STORED`) memastikan keunikan nama tag tanpa membedakan huruf besar/kecil per workspace (`409 Conflict` bila duplikat).
- Warna tag dibatasi pada palet semantik terizinkan (`TagColor`: `slate`, `violet`, `indigo`, `blue`, `emerald`, `amber`, `rose`, `cyan`).
- Sinkronisasi tag proyek (`PUT /projects/{project}/tags`) berjalan transaksional dan menolak tag lintas workspace (`422`).
