import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { once } from 'node:events'
import { readFile, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'

export async function until(check, message, timeout = 10_000) {
  const deadline = Date.now() + timeout
  do {
    const result = await check()
    if (result) return result
    await delay(50)
  } while (Date.now() < deadline)
  assert.fail(message)
}

export async function openBrowser(directory, cleanup) {
  const chrome = spawn(process.env.CHROME_BIN || 'google-chrome', [
    '--headless', '--disable-dev-shm-usage',
    '--disable-background-networking', '--remote-debugging-port=0',
    `--user-data-dir=${join(directory, 'chrome')}`,
    ...(process.env.CHROME_NO_SANDBOX === '1' ? ['--no-sandbox'] : []),
    'about:blank',
  ], { stdio: 'ignore' })
  cleanup.push(async () => {
    if (chrome.exitCode === null && chrome.signalCode === null && chrome.pid) {
      const stopped = once(chrome, 'exit')
      chrome.kill()
      await stopped
    }
  })
  await once(chrome, 'spawn')
  const portFile = await until(async () => {
    if (chrome.exitCode !== null) assert.fail(`Chrome exited with code ${chrome.exitCode}`)
    return readFile(join(directory, 'chrome', 'DevToolsActivePort'), 'utf8').catch(() => null)
  }, 'Chrome did not publish a DevTools port')
  const [port] = portFile.split('\n')
  const targets = await fetch(`http://127.0.0.1:${port}/json/list`).then((response) => response.json())
  const socket = new WebSocket(targets.find((target) => target.type === 'page').webSocketDebuggerUrl)
  cleanup.push(() => socket.close())
  await once(socket, 'open')
  let sequence = 0
  const pending = new Map()
  const dialogs = []
  socket.addEventListener('message', ({ data }) => {
    const message = JSON.parse(data)
    if (message.method === "Page.javascriptDialogOpening") dialogs.push(message.params)
    const promise = pending.get(message.id)
    if (!promise) return
    pending.delete(message.id)
    if (message.error) promise.reject(new Error(message.error.message))
    else promise.resolve(message.result)
  })
  function command(method, params) {
    return new Promise((resolve, reject) => {
      const id = ++sequence
      pending.set(id, { resolve, reject })
      socket.send(JSON.stringify({ id, method, params }))
    })
  }
  await command('Page.enable')
  return {
    dialogs,
    dismissDialog: () => command('Page.handleJavaScriptDialog', { accept: true }),
    pressEscape: () => command('Input.dispatchKeyEvent', {
      type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27,
    }),
    async pressKey(key, windowsVirtualKeyCode, code = key) {
      const text = key === 'Enter' ? '\r' : key.length === 1 ? key : undefined
      await command('Input.dispatchKeyEvent', {
        type: text ? 'keyDown' : 'rawKeyDown', key, code, windowsVirtualKeyCode, text, unmodifiedText: text,
      })
      await command('Input.dispatchKeyEvent', { type: 'keyUp', key, code, windowsVirtualKeyCode })
    },
    screenshot: async (path) => {
      const { data } = await command('Page.captureScreenshot', { format: 'png' })
      await writeFile(path, Buffer.from(data, 'base64'))
    },
    navigate: (url) => command('Page.navigate', { url }),
    resize: (width, height) => command('Emulation.setDeviceMetricsOverride', {
      width, height, deviceScaleFactor: 1, mobile: false,
    }),
    async positionWindow(left, width, height) {
      const { windowId } = await command('Browser.getWindowForTarget')
      await command('Browser.setWindowBounds', { windowId, bounds: { left, top: 0, width, height } })
    },
    async evaluate(expression) {
      const result = await command('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
      assert.equal(result.exceptionDetails, undefined, result.exceptionDetails?.exception?.description)
      return result.result.value
    },
  }
}
