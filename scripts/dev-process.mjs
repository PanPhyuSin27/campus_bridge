import { spawn } from 'node:child_process'
import { createHash, randomBytes } from 'node:crypto'
import { closeSync, lstatSync, mkdirSync, openSync, readFileSync, realpathSync, renameSync, rmSync, writeFileSync } from 'node:fs'
import { createConnection, createServer } from 'node:net'
import { tmpdir, userInfo } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { setTimeout as delay } from 'node:timers/promises'

export const windows = process.platform === 'win32'
const windowsHelper = fileURLToPath(new URL('./dev-windows-service.ps1', import.meta.url))

export function workspaceControl(root) {
  const checkout = realpathSync(root)
  const id = createHash('sha256')
    .update(userInfo().username + '\0' + (windows ? checkout.toLowerCase() : checkout)).digest('hex').slice(0, 20)
  const directory = join(tmpdir(), 'campusbridge-dev-' + id)
  const address = windows ? '\\\\.\\pipe\\campusbridge-dev-' + id : '\0campusbridge-dev-' + id
  const record = join(directory, 'control.json')
  return { directory, address, record }
}

export async function openControl(control, handle) {
  const token = randomBytes(32).toString('hex')
  const server = createServer((socket) => {
    socket.on('error', () => socket.destroy())
    socket.setTimeout(2000, () => socket.destroy())
    let input = ''
    socket.on('data', (data) => {
      input += data.toString()
      if (input.length > 1024) return socket.destroy()
      if (!input.endsWith('\n')) return
      try {
        const request = JSON.parse(input)
        if (request.token !== token || !['status', 'stop'].includes(request.action)) return socket.destroy()
        socket.end(JSON.stringify(handle(request.action)))
      } catch {
        socket.destroy()
      }
    })
  })

  await new Promise((resolve, reject) => {
    server.once('error', reject)
    server.listen({ path: control.address, exclusive: true }, resolve)
  }).catch((error) => {
    if (['EADDRINUSE', 'EACCES'].includes(error.code)) {
      throw new Error('CampusBridge is already starting or running for this checkout. Use status-dev or stop-dev.')
    }
    throw new Error('Could not create the local launcher control socket (' + error.code + ').')
  })

  const temporaryRecord = control.record + '.' + process.pid
  try {
    mkdirSync(control.directory, { recursive: true, mode: 0o700 })
    const directory = lstatSync(control.directory)
    if (!directory.isDirectory() || (!windows && (directory.uid !== process.getuid() || (directory.mode & 0o077) !== 0))) {
      throw new Error('The launcher runtime directory must be private to the current user.')
    }
    writeFileSync(temporaryRecord, token, { flag: 'wx', mode: 0o600 })
    renameSync(temporaryRecord, control.record)
  } catch (error) {
    rmSync(temporaryRecord, { force: true })
    server.close()
    throw error
  }

  return async () => {
    rmSync(control.record, { force: true })
    await new Promise((resolve) => server.close(resolve))
  }
}

export async function controlRequest(control, action) {
  let token
  try { token = readFileSync(control.record, 'utf8') } catch { return null }
  return new Promise((resolve, reject) => {
    const socket = createConnection(control.address)
    let response = ''
    socket.setEncoding('utf8')
    socket.setTimeout(2000, () => socket.destroy(new Error('The launcher did not respond.')))
    socket.on('connect', () => socket.write(JSON.stringify({ action, token }) + '\n'))
    socket.on('data', (data) => { response += data })
    socket.on('error', (error) => {
      if (['ENOENT', 'ECONNREFUSED'].includes(error.code)) resolve(null)
      else reject(error)
    })
    socket.on('end', () => {
      try { resolve(response ? JSON.parse(response) : null) } catch { reject(new Error('The launcher returned an invalid status.')) }
    })
  })
}

export function spawnService(command, args, cwd, env, log, graceMs) {
  const fd = openSync(log, 'wx', 0o600)
  try {
    if (!windows) {
      return spawn(command, args, { cwd, env, stdio: ['ignore', fd, fd], detached: true })
    }
    const child = spawn('powershell.exe', ['-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', windowsHelper], {
      cwd, env, windowsHide: true, stdio: ['pipe', fd, fd],
    })
    child.stdin.on('error', () => { /* The guard may have already exited. */ })
    child.stdin.write(JSON.stringify({ command, args, cwd, graceMs }) + '\n')
    return child
  } finally {
    closeSync(fd)
  }
}

export async function stopService(service) {
  const { child } = service
  if (!child.pid) return
  if (windows) {
    // Closing this owned pipe asks the guard to stop its own job object.
    child.stdin.end()
    const deadline = Date.now() + service.graceMs + 4000
    while (!service.finished && Date.now() < deadline) await delay(100)
    if (!service.finished) child.kill()
    return
  }

  function signalGroup(signal) {
    try {
      process.kill(-child.pid, signal)
      return true
    } catch (error) {
      if (error.code !== 'ESRCH') throw error
      return false
    }
  }

  if (!signalGroup('SIGTERM')) return
  const deadline = Date.now() + service.graceMs
  while (signalGroup(0) && Date.now() < deadline) await delay(100)
  if (signalGroup(0)) signalGroup('SIGKILL')
}
