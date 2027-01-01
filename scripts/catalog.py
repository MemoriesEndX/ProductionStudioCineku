"""Render the two public schemas from PostgreSQL 17. Never read application rows."""
import argparse
import json
from collections import Counter
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument('--check', action='store_true')
args = parser.parse_args()


def catalog(db, query):
    result = subprocess.check_output([
        'docker', 'compose', 'exec', '-T', 'postgres', 'psql', '-XAt',
        '-U', 'postgres', '-d', db, '-c',
        'SELECT coalesce(json_agg(q),\'[]\') FROM (' + query + ') q'
    ], cwd=root)
    return json.loads(result)


def classification(table, column):
    if column in ('token', 'token_hash', 'password', 'remember_token') or table in (
            'sessions', 'password_reset_tokens', 'cache', 'cache_locks',
            'jobs', 'failed_jobs', 'job_batches'):
        return 'Terbatas'
    if table in ('users', 'user_profiles', 'workspace_invitations') or column in (
            'owner_id', 'actor_id', 'changed_by', 'created_by', 'user_id', 'invited_by'):
        return 'Pribadi'
    if table in ('permissions', 'migrations', 'schema_versions'):
        return 'Internal'
    return 'Rahasia'


def emit(name, contents):
    path = root / 'docs/database' / (name + '.md')
    contents = contents.rstrip() + '\n'
    if args.check:
        if contents != path.read_text():
            raise SystemExit(f'Catalog drift: {path}')
    else:
        path.write_text(contents)


dictionary = '# Kamus data\n\nKlasifikasi dijelaskan dalam [keamanan](SECURITY.md). Kolom wajib memiliki NOT NULL.\n'
erd = '# ERD fisik\n\nDiagram per kelompok tabel anak. Garis menunjukkan FK aktual. Setiap panel menampilkan kunci primer. Lihat [kamus](DATA_DICTIONARY.md) untuk seluruh atribut.\n'
constraints = '# Batasan PostgreSQL\n\nKunci, pemeriksaan dan referensi tervalidasi. NOT NULL tercantum dalam kamus data.\n'
indexes = '# Indeks PostgreSQL\n\nIndeks parsial pending_events dan pending_processing mendukung antrean berdasarkan waktu ketersediaan. Indeks unik juga mencakup indeks pendukung PK dan UNIQUE.\n'
relationships = '# Relasi fisik\n\nRelasi tokenable Sanctum dan sessions.user_id bersifat logis. Identitas agregat outbox dan objek log bersifat polimorfik tanpa FK. Referensi proyek dan aktor tetap diperiksa sesuai FK berikut.\n'
for db in ('cineku_studio', 'cineku_engine'):
    cols = catalog(db, """
        SELECT t.relname AS tbl,a.attname AS col,format_type(a.atttypid,a.atttypmod) AS typ,
            a.attnotnull AS required, a.attgenerated AS generated,
            pg_get_expr(d.adbin,d.adrelid) AS expr
        FROM pg_class t JOIN pg_attribute a ON t.oid=a.attrelid
        LEFT JOIN pg_attrdef d ON d.adrelid=t.oid AND d.adnum=a.attnum
        WHERE t.relnamespace='public'::regnamespace AND t.relkind='r'
          AND a.attnum>0 AND NOT a.attisdropped ORDER BY t.relname COLLATE "C",a.attnum""")
    keys = catalog(db, """
        SELECT conrelid::regclass::text AS tbl, conname, contype AS kind,
            pg_get_constraintdef(oid) AS def, convalidated AS valid,
            confrelid::regclass::text AS parent,
            ARRAY(SELECT attname FROM pg_attribute WHERE attrelid=conrelid AND attnum=ANY(conkey) ORDER BY attnum) AS cols
        FROM pg_constraint WHERE connamespace='public'::regnamespace ORDER BY conname COLLATE "C" """)
    idx = catalog(db, """
        SELECT indexdef FROM pg_indexes WHERE schemaname='public' ORDER BY indexname COLLATE "C" """)
    assert all(k['valid'] for k in keys)
    tables = sorted({c['tbl'] for c in cols})
    print(db, len(tables), 'tables', len(cols), 'columns', len(idx), 'indexes',
          Counter(k['kind'] for k in keys))
    title = f'\n## {db}\n\n'
    dictionary += title + '| Tabel | Kolom | Tipe | Wajib | Default atau ekspresi | Kelas |\n|---|---|---|---|---|---|\n'
    for c in cols:
        expr = ('GENERATED ' if c['generated'] else '') + (c['expr'] or '—')
        dictionary += f"| {c['tbl']} | {c['col']} | `{c['typ']}` | {'Ya' if c['required'] else 'Tidak'} | `{expr}` | {classification(c['tbl'], c['col'])} |\n"
    indexes += title + '```sql\n' + ''.join(i['indexdef']+';\n' for i in idx) + '```\n'
    constraints += title
    relationships += title
    erd += title
    pk = {}
    for t in tables:
        own = [k for k in keys if k['tbl'] == t]
        pk[t] = next(k['cols'][0] for k in own if k['kind'] == 'p')
        constraints += f'### {t}\n\n```sql\n' + ''.join(
            f"CONSTRAINT {k['conname']} {k['def']}\n" for k in own) + '```\n\n'
        for fk in (k for k in own if k['kind'] == 'f'):
            relationships += f"- `{t}` → `{fk['parent']}` melalui `{fk['def']}`\n"
    if db == 'cineku_engine':
        relationships += 'Tidak ada FK lintas database atau antar tabel Engine.\n'
    for start in range(0, len(tables), 6):
        group = tables[start:start+6]
        edges = [k for k in keys if k['tbl'] in group and k['kind'] == 'f']
        erd += '```mermaid\nerDiagram\n'
        for table in sorted(set(group) | {k['parent'] for k in edges}):
            col = next(c for c in cols if c['tbl'] == table and c['col'] == pk[table])
            erd += f"    {table} {{\n        {col['typ'].split('(')[0].replace(' ', '_')} {pk[table]} PK\n    }}\n"
        for edge in edges:
            child = edge['tbl']
            optional = any(not c['required'] and c['tbl'] == child and c['col'] in edge['cols'] for c in cols)
            unique = any(k['tbl'] == child and k['kind'] in ('p','u') and set(k['cols']) <= set(edge['cols']) for k in keys)
            erd += '    {} {}--{} {} : "{}"\n'.format(edge['parent'], '|o' if optional else '||',
                'o|' if unique else 'o{', child, ', '.join(edge['cols']))
        erd += '```\n\n'
for name, contents in [('ERD', erd), ('DATA_DICTIONARY', dictionary), ('CONSTRAINTS', constraints),
                       ('INDEXES', indexes), ('RELATIONSHIPS', relationships)]:
    emit(name, contents)
