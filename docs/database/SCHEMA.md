# Skema Fase 2

Tabel aktual tercantum dalam [matriks](IMPLEMENTATION_MATRIX.md). Identitas users.id tetap bigint, demikian pula semua FK pengguna. Model baru memakai HasUuids Laravel dengan UUIDv7. Trigger keanggotaan pemilik dan default ID job Go memakai gen_random_uuid() PostgreSQL 17 (UUIDv4). Tabel penghubung menggunakan UUID serta UNIQUE pasangan bisnis agar Eloquent dapat memperbarui baris tunggal.

Anggaran proyek menggunakan numeric(20,2) dan kode mata uang tiga huruf. Nilai tidak diketahui dapat NULL. Nilai negatif dan NaN ditolak. Gunakan string desimal untuk I/O. Waktu peristiwa memakai timestamptz, tanggal produksi memakai date. Zona workspace digunakan saat tampilan. Workspace dan proyek yang dihapus lunak tetap mencadangkan slug dan kode.

Dalam satu transaksi Laravel, simpan perubahan agregat dan OutboxEvent dengan event_id stabil, aggregate_id, jenis, versi serta payload JSONB minimal. Kegagalan membatalkan keduanya. Belum ada pengiriman atau klaim jaminan pengiriman.

## Rencana logis, belum dimigrasikan

Setiap entitas Studio berikut akan membawa workspace_id. Entitas proyek juga membawa project_id dan referensi gabungan ke induknya. Nama berikut tidak masuk hitungan fisik.

| Modul | Usulan tabel dan atribut penting |
|---|---|
| Kru | crew_profiles(member_id,position_id), project_crew(profile_id,department_id,start_date,end_date) |
| Tugas dan Kanban | boards(name), board_columns(board_id,sort_order), tasks(column_id,assignee_id,due_at,status) |
| Timeline dan kalender | timeline_entries(phase_id,start_at,end_at), calendar_events(entry_id,timezone) |
| Naskah dan versi | scripts(title), script_versions(script_id,revision,asset_id) dengan revisi unik |
| Adegan dan breakdown | scenes(version_id,number), breakdown_items(scene_id,category,quantity) |
| Shot list dan storyboard | shots(scene_id,number), storyboard_frames(shot_id,asset_id,sort_order) |
| Hari syuting dan call sheet | shooting_days(date,location), call_sheets(day_id,revision,call_time) |
| Anggaran dan biaya | budgets(currency,revision), budget_lines(budget_id,amount), expenses(line_id,amount,status) dengan uang desimal |
| Pascaproduksi | edits(asset_id,revision), review_comments(edit_id,timecode,author_id), deliverables(edit_id,status,due_at) |
| Aset digital | assets(object_key,checksum,media_type,size_bytes), asset_versions(asset_id,revision) |
| Analitik Go | metric_projections(workspace_id,project_id,metric,period,value) dari event terverifikasi, tanpa FK ke Studio |
