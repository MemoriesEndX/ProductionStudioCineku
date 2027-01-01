import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'

process.chdir(fileURLToPath(new URL('../', import.meta.url)))
const git = (...args) => execFileSync('git',args,{encoding:'utf8'}).trim()
const target = 'https://github.com/MemoriesEndX/ProductionStudioCineku.git'
if (git('branch','--show-current') !== 'main') throw Error('Check branch before proceeding')
if (git('remote').split('\n').includes('origin')) {
  for (const flags of [[], ['--push']]) {
    if (git('remote','get-url','--all',...flags,'origin') !== target)
      throw Error('Origin differs. Request approval before changing it.')
  }
} else {
  git('remote','add','origin',target)
}
console.log(git('remote','-v'))
if (git('ls-remote','origin')) throw Error('Remote refs exist. Inspect and synchronize history first.')
