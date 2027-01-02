import { randomBytes } from 'node:crypto'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { parseEnv } from 'node:util'
import { fileURLToPath } from 'node:url'
process.chdir(fileURLToPath(new URL('../', import.meta.url)))
const secret = () => randomBytes(32).toString('hex')
function create(dir, values) {
  const path = dir + '.env'
  if (!existsSync(path)) {
    const template = readFileSync(path + '.example', 'utf8')
    writeFileSync(path, template.replace(/^(\w+)=(.*)$/gm, (line, k) =>
      values[k] ? k + '=' + values[k] : line), {flag:'wx',mode:0o600})
  }
  const env = parseEnv(readFileSync(path,'utf8'))
  const optional = new Set(['AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'TRUSTED_PROXIES'])
  for (const key of Object.keys(parseEnv(readFileSync(path+'.example','utf8')))) {
    if (!env[key] && !optional.has(key)) throw Error(path+' missing '+key)
  }
  return env
}
const root = create('', Object.fromEntries(['POSTGRES_PASSWORD','DB_PASSWORD','ENGINE_PASSWORD','REDIS_PASSWORD','RABBITMQ_DEFAULT_PASS','MINIO_ROOT_PASSWORD'].map(k => [k,secret()])))
const domain = 'localhost:' + root.GATEWAY_PORT
const api = create('apps/api/', {APP_URL:'http://' + domain, SANCTUM_STATEFUL_DOMAINS:domain,
  APP_KEY:'base64:'+randomBytes(32).toString('base64'), DB_PASSWORD:root.DB_PASSWORD,
  REDIS_PASSWORD:root.REDIS_PASSWORD, REVERB_APP_KEY:secret(), REVERB_APP_SECRET:secret(),
  AWS_ACCESS_KEY_ID:root.MINIO_ROOT_USER, AWS_SECRET_ACCESS_KEY:root.MINIO_ROOT_PASSWORD})
const go = create('services/production-engine/',{PGPASSWORD:root.ENGINE_PASSWORD})
const web = create('apps/web/',{})
if (Object.keys(web).some(k => /PASSWORD|SECRET|TOKEN|PRIVATE|APP_KEY/i.test(k)) ||
    web.VITE_API_PATH !== '/api/v1') throw Error('Review browser variables and API path')
if (api.APP_URL !== 'http://'+domain || !api.SANCTUM_STATEFUL_DOMAINS.split(',').includes(domain))
  throw Error('Gateway port, APP_URL and Sanctum domains disagree')
if (new Set([root.POSTGRES_PASSWORD,root.DB_PASSWORD,root.ENGINE_PASSWORD]).size !== 3 ||
    api.DB_USERNAME !== 'cineku_app' || go.PGUSER !== 'cineku_engine_app' ||
    api.DB_DATABASE !== 'cineku_studio' || go.PGDATABASE !== 'cineku_engine')
  throw Error('Review database identities and separation')
if (!api.APP_KEY || !root.POSTGRES_PASSWORD || !api.DB_PASSWORD || !api.REDIS_PASSWORD ||
    !go.PGPASSWORD || go.PGPASSWORD !== root.ENGINE_PASSWORD ||
    api.DB_PASSWORD !== root.DB_PASSWORD || api.REDIS_PASSWORD !== root.REDIS_PASSWORD)
  throw Error('Missing or inconsistent credentials. Review existing .env files.')
