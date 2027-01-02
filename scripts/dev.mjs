import './env.mjs'
import { checkServices } from './services.mjs'
import { existsSync, mkdirSync, readFileSync } from 'node:fs'
import { execFileSync, spawnSync } from 'node:child_process'
import { parseEnv } from 'node:util'
import { resolve } from 'node:path'

const GATEWAY_PORT = process.env.GATEWAY_PORT || parseEnv(readFileSync('.env', 'utf8')).GATEWAY_PORT
const engine = 'services/production-engine'
const gateway = 'http://localhost:' + GATEWAY_PORT
if (process.getuid?.()) process.env.LOCAL_UID ??= String(process.getuid())
function docker(...args) {
  const result = spawnSync('docker', args, { stdio: 'inherit' })
  if (result.error?.code === 'ENOENT') {
    console.error('Docker CLI tidak tersedia. Periksa Docker Desktop dan PATH.')
    process.exit(1)
  }
  if (result.error) throw result.error
  if (result.status !== 0) process.exit(result.status ?? 1)
}
const compose = (...args) => docker('compose', ...args)
const run = (service, ...args) => compose('run', '--rm', '--no-deps', service, ...args)
const go = (cmd, live = false) => docker('run', '--rm',
  ...(live ? ['--network','cineku_studio','--env-file',engine+'/.env'] : []),
  '-v',resolve(engine)+':/src','-v','cineku_gomod:/go/pkg/mod',
  '-v','cineku_gobuild:/root/.cache/go-build','-w','/src',
  'golang:1.26-alpine','sh','-ec',cmd)

function migrate() {
  compose('up','-d','--wait','postgres','redis','minio')
  run('api','php','artisan','migrate','--no-interaction')
}
function api() {
  mkdirSync('apps/api/vendor', {recursive:true})
  for (const dir of ['bootstrap/cache','storage/app/private','storage/framework/cache/data',
    'storage/framework/sessions','storage/framework/views','storage/logs']) {
    mkdirSync('apps/api/'+dir, {recursive:true})
  }
  compose('--profile','extras','config','--quiet')
  compose('build','api')
  run('api','composer','install','--no-interaction','--prefer-dist')
  run('api','composer','validate','--strict')
  run('api','composer','check-platform-reqs')
  migrate()
}
function setup() {
  api()
  run('api','php','artisan','db:seed','--no-interaction')
  mkdirSync('apps/web/node_modules', {recursive:true})
  compose('build','web')
  if (!existsSync('apps/web/package-lock.json')) run('web','npm','install','--package-lock-only')
  run('web','npm','ci')
  if (!existsSync(engine+'/go.sum')) go('go mod tidy && go fmt ./...')
  go('go mod tidy -diff && go mod verify')
  compose('build')
  compose('run','--rm','--no-deps','production-engine','/migrate')
  compose('up','-d','--wait')
}
async function health() {
  const services = execFileSync('docker',['compose','ps','--all','--format','json'],{encoding:'utf8'}).trim()
  checkServices(services, GATEWAY_PORT)
  compose('exec','-T','nginx','nginx','-t')
  compose('exec','-T','redis','sh','-ec','redis-cli ping | grep -qx PONG')
  for (const path of ['/', '/api/v1/health', '/api/v1/version', '/sanctum/csrf-cookie']) {
    const res = await fetch(gateway + path, {redirect:'manual',signal:AbortSignal.timeout(10000)})
    if (res.status !== (path.startsWith('/sanctum/') ? 204 : 200)) throw Error(path+' HTTP '+res.status)
    if (path === '/' && !(await res.text()).includes('id="app"')) throw Error('SPA root missing')
    if (path.startsWith('/api/')) {
      const {data} = await res.json()
      if (path.endsWith('health')
        ? data.status !== 'ok' || data.checks?.postgres !== true || data.checks?.redis !== true
        : !data.version || data.name !== 'CineKU Production Studio') throw Error(path)
    }
    console.log(path, res.status)
  }
  for (const [path, expected] of [['health/live','live'],['health/ready','ready'],['version',null]]) {
    compose('exec','-T','web','node','--input-type=module','-e',`
      const res = await fetch('http://production-engine:8081/${path}', {
        redirect:'manual', signal: AbortSignal.timeout(6000)
      })
      console.log('${path}', res.status)
      const body = await res.json()
      const expected = ${JSON.stringify(expected)}
      if (res.status !== 200 || !res.headers.get('x-request-id') ||
          (expected ? body.status !== expected : !body.version || body.name !== 'production-engine'))
        throw Error('Unexpected engine response')
    `)
  }
  compose('exec','-T','postgres','sh','-ec',
    'test "$(psql -U postgres -At -c "' +
    "SELECT count(*) FROM pg_database WHERE (datname,pg_get_userbyid(datdba)) IN (('cineku_studio','cineku_app'),('cineku_engine','cineku_engine_app')) AND NOT has_database_privilege(CASE WHEN datname='cineku_studio' THEN 'cineku_engine_app' ELSE 'cineku_app' END,datname,'CONNECT')" +
    '")" = 2')
  for (const [user, password, own, other] of [
    ['cineku_app', 'STUDIO_PASSWORD', 'cineku_studio', 'cineku_engine'],
    ['cineku_engine_app', 'ENGINE_PASSWORD', 'cineku_engine', 'cineku_studio'],
  ]) {
    compose('exec','-T','postgres','sh','-ec',`
      export PGHOST=127.0.0.1 PGUSER=${user} PGPASSWORD="$${password}" PGCONNECT_TIMEOUT=5
      test "$(psql -XAtw -d ${own} -c 'SHOW timezone')" = UTC
      if result=$(psql -XAtw -d ${other} -c 'SELECT 1' 2>&1); then exit 1; fi
      echo "$result" | grep -q 'permission denied for database'
    `)
    console.log(user, 'UTC, cross-database connection denied')
  }
}
const commands = {
  setup, api, migrate, health,
  async extras() {
    await health()
    compose('--profile','extras','up','-d','--wait','rabbitmq','minio')
    compose('exec','-T','rabbitmq','rabbitmq-diagnostics','-q','check_port_connectivity')
    compose('exec','-T','web','node','--input-type=module','-e',`
      const response = await fetch('http://minio:9000/minio/health/ready', {signal:AbortSignal.timeout(5000)})
      console.log('MinIO readiness',response.status)
      if (response.status !== 200) process.exit(1)
    `)
  },
  up: () => compose('up','-d','--wait'),
  down: () => compose('--profile','extras','down'),
  restart: () => compose('restart'),
  build: () => compose('build'),
  logs: () => compose('logs','-f'),
  ps: () => compose('ps'),
  lint() {
    run('api','vendor/bin/pint','--test')
    run('web','npm','run','lint')
    run('web','npm','run','typecheck')
    go('test -z "$(gofmt -l .)" && go vet ./...')
  },
  test() {
    for (const cmd of ['about','migrate:status','route:list','test']) run('api','php','artisan',cmd)
    run('web','npm','test')
    run('web','npm','run','build')
    go('test -n "$PGHOST" && go mod tidy -diff && go mod verify && go test -v -count=1 ./... && go build ./...',true)
  },
}
const action = process.argv[2]
if (!Object.hasOwn(commands,action)) throw Error('Unknown command')
await commands[action]()
