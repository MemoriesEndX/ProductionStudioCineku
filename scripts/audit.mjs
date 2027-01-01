import { execFileSync, spawnSync } from 'node:child_process'
import { lstatSync, readFileSync, readdirSync } from 'node:fs'
import { parseEnv } from 'node:util'
import { fileURLToPath } from 'node:url'

process.chdir(fileURLToPath(new URL('../', import.meta.url)))
const staged = process.argv.includes('--staged')
const git = (...args) => execFileSync('git', args, { maxBuffer: 16 * 1024 * 1024 })
const names = git(...(staged
  ? ['diff', '--cached', '--name-only', '--diff-filter=ACMRT', '-z']
  : ['ls-files', '--cached', '--others', '--exclude-standard', '-z']))
  .toString().split('\0').filter(Boolean)
if (!names.length) throw Error('No files to audit')

const paths = ['.env', 'apps/api/.env', 'apps/web/.env', 'services/production-engine/.env']
const secrets = paths.flatMap(path => Object.entries(parseEnv(readFileSync(path, 'utf8')))
  .filter(([key, value]) => key !== 'PASSWORD_MIN_LENGTH' && /PASSWORD|_PASS$|_KEY$|SECRET|TOKEN/.test(key) && value)
  .map(([, value]) => value))
const forbidden = /(^|\/)(node_modules|vendor|dist|coverage|\.env(?!\.example$)(?:\..*)?)(\/|$)|\.(pem|p12|key|dump|exe|log)$/i
const sensitive = /-----BEGIN (?:[A-Z0-9 ]+ )?PRIVATE KEY-----|gh[pousr]_[a-zA-Z0-9]{36,}|github_pat_[\w]{40,}|AKIA[A-Z0-9]{16}|[a-z]+:\/\/[^\s/:]+:[^\s/@]+@/i
const assigned = /^[ \t]*(?:APP_KEY|\w*(?:PASSWORD|SECRET|TOKEN|_PASS))[ \t]*=[ \t]*["']?[\w+/=-]{8,}/im
const locks = ['apps/api/composer.lock', 'apps/web/package-lock.json', 'services/production-engine/go.sum']
const missing = locks.filter(path => !git('ls-files','--',path).length)
if (staged && missing.length) throw Error('Missing from index: '+missing.join(', '))
let issues = 0
for (const path of names) {
  const report = reason => {
    console.error(path, reason)
    issues++
  }
  if (forbidden.test(path)) {
    report('excluded path')
    continue
  }
  if (!staged && !lstatSync(path).isFile()) {
    report('unexpected file type')
    continue
  }
  const bytes = staged ? git('show', ':'+path) : readFileSync(path)
  if (bytes.length > 5 * 1024 * 1024 || bytes.includes(0)) report('large or binary')
  const content = bytes.toString()
  if (sensitive.test(content) || assigned.test(content) || secrets.some(s => content.includes(s)))
    report('possible credential')
}
if (process.argv.includes('--runtime')) {
  const check = (label, data) => {
    if (secrets.some(s => data.includes(s))) {
      console.error(label, 'contains a local credential')
      issues++
    }
  }
  const logs = spawnSync('docker', ['compose','--profile','extras','logs','--no-color'],
    {maxBuffer: 64 * 1024 * 1024})
  if (logs.status !== 0) throw Error('Cannot inspect Compose logs')
  check('Compose logs', logs.stdout)
  check('Compose diagnostics', logs.stderr)
  const dist = 'apps/web/dist/'
  const assets = readdirSync(dist, {recursive:true}).filter(p => lstatSync(dist+p).isFile())
  if (!assets.includes('index.html')) throw Error('Build the web app first')
  for (const path of assets) check(path, readFileSync(dist+path))
  const { GATEWAY_PORT } = parseEnv(readFileSync('.env','utf8'))
  for (const path of ['/', '/api/v1/health', '/api/v1/version', '/api/v1/unknown', '/sanctum/csrf-cookie']) {
    const response = await fetch('http://127.0.0.1:'+GATEWAY_PORT+path,
      {redirect:'manual', signal:AbortSignal.timeout(10000)})
    check(path, JSON.stringify([...response.headers])+await response.text())
  }
  console.log('Checked Compose logs,', assets.length, 'web assets and 5 gateway responses')
}
console.log(staged ? 'index' : 'workspace', names.length, 'files,', issues, 'findings')
if (issues) process.exitCode = 1
