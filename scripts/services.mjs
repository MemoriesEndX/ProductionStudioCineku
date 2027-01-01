const probed = ['api', 'web', 'nginx', 'postgres', 'redis', 'production-engine', 'reverb']
const processes = ['production-worker', 'api-scheduler', 'api-worker']

export function checkServices(output, gatewayPort) {
  const rows = output.trimStart().startsWith('[')
    ? JSON.parse(output)
    : output.split('\n').filter(line => line.trim()).map(line => JSON.parse(line))
  for (const name of [...probed, ...processes]) {
    const current = rows.filter(row => row.Service === name && row.State === 'running')
    if (!current.length) throw Error(name+' is not running')
    if (probed.includes(name) && current.some(row => row.Health !== 'healthy'))
      throw Error(name+' has not passed its health check')
  }
  for (const row of rows) {
    const ports = (row.Publishers ?? []).filter(p => p.PublishedPort > 0)
    if (row.Service === 'nginx' && row.State === 'running') {
      if (ports.length !== 1 || ports[0].URL !== '127.0.0.1' ||
          Number(ports[0].PublishedPort) !== Number(gatewayPort) || Number(ports[0].TargetPort) !== 8080)
        throw Error('Unexpected gateway binding')
    } else if (ports.length) throw Error('Unexpected host binding on '+row.Service)
  }
}
