import test from 'node:test'
import { checkServices } from './services.mjs'
import assert from 'node:assert/strict'
import { readFileSync, existsSync } from 'node:fs'
import { parseEnv } from 'node:util'
import { execFileSync } from 'node:child_process'
import { createHash } from 'node:crypto'

const read = path => readFileSync(path,'utf8')
const env = path => parseEnv(read(path+'.env'))

test('Composer locks reviewed plugin and HTTPS archives at specific revisions', () => {
  const lock = JSON.parse(read('apps/api/composer.lock'))
  const packages = [...lock.packages, ...lock['packages-dev']]
  assert.deepEqual(packages.filter(p => p.type === 'composer-plugin').map(p => p.name),
    ['pestphp/pest-plugin'])
  for (const pkg of packages) {
    assert.match(pkg.dist.url, /^https:\/\/api\.github\.com\//)
    assert.match(pkg.dist.reference, /^[a-f0-9]{40}$/)
    assert.equal(pkg.dist.reference, pkg.source.reference)
  }
})

test('Go module checksums cover direct and indirect dependencies', () => {
  const dir = 'services/production-engine/'
  const entries = read(dir+'go.sum').trim().split(/\r?\n/)
  for (const entry of entries) assert.match(entry, /^\S+ \S+ h1:[\w+/]{43}=$/)
  const sums = new Set(entries.map(line => line.split(' h1:')[0]))
  const required = [...read(dir+'go.mod').matchAll(/^\s+(\S+ v\S+)/gm)]
  assert.ok(required.length > 0)
  for (const [, dependency] of required) assert.ok(sums.has(dependency), dependency)
})

test('web lockfile matches the manifest and verifies registry downloads', () => {
  const manifest = JSON.parse(read('apps/web/package.json'))
  const { packages } = JSON.parse(read('apps/web/package-lock.json'))
  for (const group of ['dependencies', 'devDependencies']) {
    assert.deepEqual(packages[''][group], manifest[group])
  }
  for (const [path, entry] of Object.entries(packages)) {
    if (!path || entry.inBundle) continue
    assert.ok(entry.resolved?.startsWith('https://registry.npmjs.org/'), path)
    assert.ok(entry.integrity?.startsWith('sha512-'), path)
  }
})

test('Compose audit rejects missing probes and external bindings', () => {
  const rows = ['api','nginx','redis','postgres','production-engine','web','reverb',
    'production-worker','api-scheduler','api-worker'].map((Service, i) => ({
    Service, State: 'running', Health: i < 7 ? 'healthy' : '', Publishers: [],
  }))
  rows[1].Publishers.push({ URL: '127.0.0.1', PublishedPort: 8090, TargetPort: 8080 })
  checkServices(JSON.stringify(rows), '8090')
  checkServices(rows.map(row => JSON.stringify(row)).join('\n'), '8090')
  const check = () => checkServices(JSON.stringify(rows), '8090')
  rows[0].Health = ''
  assert.throws(check, /api has not passed/)
  rows[0].Health = 'healthy'
  rows[2].Publishers.push({ PublishedPort: 6379 })
  assert.throws(check, /binding on redis/)
  rows[2].Publishers = []
  rows[1].Publishers[0].URL = '0.0.0.0'
  assert.throws(check, /gateway binding/)
})

test('setup keeps generated credentials stable and separate', () => {
  const paths = ['', 'apps/api/', 'apps/web/', 'services/production-engine/']
  const fingerprints = () => paths.map(p => createHash('sha256').update(read(p+'.env')).digest('hex'))
  const before = fingerprints()
  execFileSync(process.execPath, ['scripts/env.mjs'])
  assert.ok(fingerprints().every((hash,i) => hash === before[i]), 'Existing env changed')
  const [root,api,web,engine] = paths.map(env)
  assert.equal(Buffer.from(api.APP_KEY.slice(7),'base64').length,32)
  assert.ok(root.DB_PASSWORD === api.DB_PASSWORD)
  assert.ok(root.ENGINE_PASSWORD === engine.PGPASSWORD)
  assert.ok(root.REDIS_PASSWORD === api.REDIS_PASSWORD)
  const secrets = [api.APP_KEY,root.POSTGRES_PASSWORD,api.DB_PASSWORD,engine.PGPASSWORD,
    api.REDIS_PASSWORD,root.RABBITMQ_DEFAULT_PASS,root.MINIO_ROOT_PASSWORD,api.REVERB_APP_SECRET,api.REVERB_APP_KEY]
  assert.equal(new Set(secrets).size, secrets.length)
  assert.ok(secrets.every(s => s.length >= 32 && !JSON.stringify(web).includes(s)))
  for (const p of paths) {
    assert.ok(!secrets.some(s => read(p+'.env.example').includes(s)))
  }
})

test('only the gateway publishes a host binding', () => {
  const compose = read('compose.yaml')
  assert.equal(compose.match(/^ +ports:/gm)?.length,1)
  const nginx = compose.split('\n  nginx:\n')[1].split(/\n  [\w-]+:/)[0]
  assert.match(nginx,/ports: \["127\.0\.0\.1:/)
  assert.doesNotMatch(read('infrastructure/nginx/default.conf'),/production-engine|8081/)
})

test('database bootstrap grants separate ownership and revokes public access', () => {
  const sql = read('infrastructure/postgres/01-init.sql')
  const api = env('apps/api/')
  const go = env('services/production-engine/')
  assert.notEqual(api.DB_DATABASE,go.PGDATABASE)
  assert.notEqual(api.DB_USERNAME,go.PGUSER)
  for (const [db,user] of [[api.DB_DATABASE,api.DB_USERNAME],[go.PGDATABASE,go.PGUSER]]) {
    assert.ok(sql.includes('CREATE DATABASE '+db+' OWNER '+user+' '))
    assert.ok(sql.includes('REVOKE ALL ON DATABASE '+db+' FROM PUBLIC;'))
  }
})

test('contract routes, locales and required event fields agree', () => {
  for (const endpoint of ['health','version']) {
    assert.ok(read('apps/api/routes/api.php').includes("'v1/"+endpoint+"'"))
    assert.ok(read('packages/contracts/openapi/studio.yaml').includes('/'+endpoint+':'))
  }
  const keys = lang => Object.keys(JSON.parse(read('apps/web/src/locales/'+lang+'.json'))).sort()
  assert.deepEqual(keys('id-ID'),keys('en-US'))
  const schema = JSON.parse(read('packages/contracts/events/envelope.schema.json'))
  assert.deepEqual(schema.required.sort(),Object.keys(schema.properties).sort())
  assert.equal(schema.required.length,9)
  assert.ok(existsSync('apps/api/database/migrations/0001_01_01_000000_create_framework_tables.php'))
})
