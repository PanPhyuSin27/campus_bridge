import assert from 'node:assert/strict'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'
import test from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createServer } from 'vite'
import { openBrowser, until } from './chrome-fixture.mjs'

const baseline = Boolean(process.env.MARKETPLACE_BASELINE_ROOT)
const root = process.env.MARKETPLACE_BASELINE_ROOT ?? fileURLToPath(new URL('..', import.meta.url))
const requestPath = '/marketplace/my-listings/101/requests'
const receivedPath = '/marketplace/my-listings/103/requests?view=received-offers'
const sentPath = '/marketplace/my-listings/104/requests?view=sent-offers'
const workflowReceivedPath = '/marketplace/my-listings/114/requests?view=received-offers'
const workflowSentPath = '/marketplace/my-listings/113/requests?view=sent-offers'
const created = '2026-11-02T04:00:00Z'
const campus = { id: 1, name: 'Main Library', display_name: 'Main Library', is_active: true }
const owner = { id: 1, name: 'Alex Lin', role: 'student', status: 'active' }
const requester = { id: 2, name: 'Dana Chen', role: 'student', status: 'active' }

function listing(id, title, listing_type = 'sale', user = owner, status = 'pending') {
  return {
    id, title, listing_type, status, user, terms_version: 1, created_at: created,
    category: { id: 1, name: 'Textbooks' }, images: [], condition: 'good',
    price: listing_type === 'sale' ? '12000' : null, description: 'A listing for the next semester.',
  }
}

function transaction(id, intent, source_listing, target_listing, initiator, recipient, allowed_actions) {
  return {
    id, intent, source_listing, target_listing, initiator, recipient, allowed_actions,
    viewer_side: initiator === owner ? 'outgoing' : 'incoming',
    viewer_role: (intent === 'matched_offer') === (initiator === owner) ? 'provider' : 'buyer',
    pending_stage: intent === 'matched_offer' ? 'awaiting_buyer_confirmation' : 'awaiting_schedule',
    message: 'Can we meet at the library?', status: 'pending', state_version: 1, created_at: created,
  }
}

function fixture() {
  const reserved = listing(101, 'Linear Algebra Textbook', 'sale', owner, 'reserved')
  const wanted = listing(103, 'Wanted: Lab Coat', 'wanted')
  const supply = listing(104, 'Scientific Calculator (current listing)', 'donation')
  const active = listing(105, 'Campus Atlas')
  const otherWanted = listing(110, 'Wanted: Calculator', 'wanted', requester)
  const otherSupply = { ...listing(111, 'Lab Coat, Size M', 'sale', requester), price: '13500.25' }
  const otherItem = listing(112, 'Organic Chemistry Textbook', 'sale', requester, 'reserved')
  const browse = {
    id: 71, intent: 'browse_request', status: 'accepted', state_version: 7, listing: reserved, requester,
    confirmation: true, created_at: created, message: 'I can meet on campus.',
    meeting_at: new Date(Date.now() + 3_600_000).toISOString(), campus_location: campus, seller_phone: '0900000000',
  }
  const outgoingBrowse = { ...browse, id: 72, listing: otherItem, requester: owner }
  const updatedBrowse = {
    ...browse,
    id: 74,
    listing: { ...reserved, title: 'Linear Algebra Textbook — Revised', price: '12500' },
    requester: owner,
    status: 'pending',
    confirmation: false,
    meeting_at: null,
  }
  const queuedBrowse = { ...browse, id: 73, requester: { id: 3, name: 'Jordan Lee' }, status: 'pending', confirmation: false, meeting_at: null }
  const incomingMatch = transaction(81, 'matched_request', otherWanted, reserved, requester, owner, ['accept', 'reject'])
  incomingMatch.viewer_role = 'provider'
  const outgoingMatch = transaction(82, 'matched_request', wanted, otherSupply, owner, requester, ['cancel'])
  const received = transaction(83, 'matched_offer', otherSupply, wanted, requester, owner, ['confirm', 'reject'])
  const sent = transaction(84, 'matched_offer', { ...supply, title: 'Scientific Calculator' }, otherWanted, owner, requester, ['cancel'])
  const previousOffer = { ...received, id: 85, status: 'completed', allowed_actions: [] }
  const laterOffer = { ...received, id: 86, pending_stage: 'awaiting_schedule', allowed_actions: ['reject'] }
  const byId = new Map([incomingMatch, outgoingMatch, received, sent, previousOffer, laterOffer].map((entry) => [entry.id, entry]))
  const workflow = transaction(87, 'matched_offer', listing(113, 'Physics Lab Manual', 'sale', requester),
    listing(114, 'Wanted: Physics Lab Manual', 'wanted'), requester, owner, [])
  const workflowInbox = { owner: [], other: [] }
  const workflowWrites = []
  function notifyWorkflow(account, event, title) {
    const path = account === 'owner' ? workflowReceivedPath : workflowSentPath
    workflowInbox[account].unshift({
      id: 'workflow-' + event, type: 'marketplace_transaction', created_at: created, read_at: null,
      data: { title, action_url: path + '&transaction=87' },
    })
  }
  notifyWorkflow('owner', 'created', 'New Physics Lab Manual offer')

  function workflowOffer(account) {
    const buyer = account === 'owner'
    let actions = []
    if (workflow.status === 'pending') {
      if (buyer) actions = workflow.pending_stage === 'awaiting_buyer_confirmation' ? ['confirm', 'reject'] : ['reject']
      else actions = workflow.pending_stage === 'awaiting_schedule' ? ['cancel', 'accept'] : ['cancel']
    } else if (workflow.status === 'accepted' && !buyer) {
      actions = ['release', 'complete']
    }
    return { ...workflow, viewer_side: buyer ? 'incoming' : 'outgoing', viewer_role: buyer ? 'buyer' : 'provider', allowed_actions: actions }
  }
  const notifications = [
    ['offer', 'Matched offer received', receivedPath + '&transaction=83'],
    ['sent', 'Offer terms confirmed', sentPath + '&transaction=84'],
    ['request', 'Matched request received', requestPath + '?transaction=81'],
    ['browse', 'Browse request scheduled', requestPath + '?request=71'],
    ['buyer', 'Your request was scheduled', '/my-requests?request=72'],
    ['matched-buyer', 'Your matched request was updated', '/my-requests?transaction=82'],
    ['match-item', 'New Matching Item Found', '/marketplace/matched-items?direction=items'],
    ['match-wanted', 'New Matching Wanted Post', '/marketplace/matched-items?direction=wanted'],
  ].map(([id, title, action_url]) => ({
    id, type: id.startsWith('match-') ? 'marketplace_match' : 'marketplace_transaction',
    data: { title, action_url }, read_at: null, created_at: created,
  }))
  const state = {
    browse, outgoingBrowse, updatedBrowse, incomingMatch, outgoingMatch, received, sent, supply, writes: [], matchedWrites: [], reads: [], closeRequests: [],
    failure: '', failPage: false, loading: false,
    paginateIncoming: false, incomingReads: [], historyReads: [], transactionReads: [], forcedHistoryCount: null, workflow, workflowWrites,
  }
  const own = [reserved, wanted, supply, active]
  const earlierRequests = Array.from({ length: 12 }, (_, index) => ({
    ...queuedBrowse, id: 90 + index, status: 'rejected',
  }))

  function filter(entries, params) {
    const status = params.get('status')
    const id = params.get('request_id')
    const term = params.get('search')?.toLowerCase()
    return entries.filter((entry) =>
      (!status || (status === 'waiting'
        ? entry.status === 'pending' && entry.intent === 'browse_request' && entry.listing?.status === 'reserved'
        : status === 'pending'
          ? entry.status === 'pending'
          : entry.status === status)) &&
      (!id || String(entry.id) === id) &&
      (!term || [entry.message, entry.requester?.name, entry.initiator?.name, entry.listing?.title]
        .some((value) => value?.toLowerCase().includes(term))),
    )
  }

  function pageResponse(entries, params) {
    const page = Number(params.get('page') ?? 1)
    const perPage = Number(params.get('per_page') ?? 10)
    const rows = state.forcedHistoryCount === null
      ? entries
      : Array.from({ length: state.forcedHistoryCount }, (_, index) => ({
        ...entries[index % Math.max(entries.length, 1)],
        id: index < entries.length ? entries[index].id : 1000 + index,
      })).filter((row) => row.id !== undefined)
    const filtered = filter(rows, params)
    const total = filtered.length
    const lastPage = Math.max(1, Math.ceil(total / perPage))
    return {
      data: filtered.slice((page - 1) * perPage, page * perPage),
      links: {
        first: '?page=1',
        last: '?page=' + lastPage,
        prev: page > 1 ? '?page=' + (page - 1) : null,
        next: page < lastPage ? '?page=' + (page + 1) : null,
      },
      meta: { current_page: page, last_page: lastPage, per_page: perPage, total },
    }
  }

  async function readPayload(request) {
    const chunks = []
    for await (const chunk of request) chunks.push(chunk)
    return JSON.parse(Buffer.concat(chunks).toString())
  }

  async function api(request, response, next) {
    const url = new URL(request.url, 'http://127.0.0.1')
    if (!url.pathname.startsWith('/api/v1/')) return next()
    const path = url.pathname.slice('/api/v1'.length)
    const account = request.headers.authorization?.replace(/^Bearer /, '')
    const isOwner = account === 'owner'
    const inbox = [...(workflowInbox[account] ?? []), ...(isOwner ? notifications : [])]
    const send = (code, body) => {
      response.writeHead(code, { 'Content-Type': 'application/json' })
      response.end(JSON.stringify(body))
    }
    if (path === '/auth/me') return send(200, { data: isOwner ? owner : requester })
    if (path === '/notifications/unread-count') {
      return send(200, { data: { unread_count: inbox.filter(({ read_at }) => !read_at).length } })
    }
    if (path === '/notifications') return send(200, {
      data: inbox, meta: { total: inbox.length, current_page: 1, last_page: 1 },
    })
    const read = /^\/notifications\/([^/]+)\/read$/.exec(path)
    if (read && request.method === 'PATCH') {
      const item = inbox.find(({ id }) => id === read[1])
      if (!item) return send(404, {})
      item.read_at = created
      state.reads.push(item.id)
      return send(200, {})
    }
    if (path === '/marketplace/my-listings') {
      return send(200, { data: isOwner ? own : [], meta: { current_page: 1, last_page: 1 } })
    }
    if (path === '/campus/locations/active') return send(200, { data: [campus] })
    if (path === '/marketplace/my-requests') {
      const entries = isOwner ? [outgoingBrowse, updatedBrowse, outgoingMatch] : [browse]
      const needsReview = entry =>
        entry.intent === 'browse_request' &&
        entry.status === 'pending' &&
        entry.confirmation === false

      entries.sort((a, b) => Number(needsReview(b)) - Number(needsReview(a)))
      const responseBody = pageResponse(entries, url.searchParams)
      state.historyReads.push({
        path, page: responseBody.meta.current_page, perPage: responseBody.meta.per_page,
        status: url.searchParams.get('status'), search: url.searchParams.get('search'),
        total: responseBody.meta.total, forced: state.forcedHistoryCount,
      })
      return send(200, responseBody)
    }
    if (path === '/marketplace/listings/101/requests') {
      if (!isOwner) return send(422, { message: 'Unauthorized listing history.' })
      if (state.loading) await delay(500)
      if (state.failPage) return send(403, { message: 'Fixture for unavailable request history.' })
      const page = Number(url.searchParams.get('page') ?? 1)
      state.incomingReads.push({ page, requestId: url.searchParams.get('request_id') })
      const entries = state.paginateIncoming
        ? [...earlierRequests, browse, incomingMatch, queuedBrowse]
        : [browse, incomingMatch, queuedBrowse]
      const responseBody = pageResponse(entries, url.searchParams)
      state.historyReads.push({
        path, page: responseBody.meta.current_page, perPage: responseBody.meta.per_page,
        status: url.searchParams.get('status'), search: url.searchParams.get('search'),
        total: responseBody.meta.total, forced: state.forcedHistoryCount,
      })
      return send(200, responseBody)
    }
    if (path === '/marketplace/transactions') {
      const params = url.searchParams
      const page = Number(params.get('page'))
      const matchesWorkflow = isOwner
        ? params.get('box') === 'incoming' && params.get('target_listing_id') === '114'
        : account === 'other' && params.get('box') === 'outgoing' && params.get('source_listing_id') === '113'
      const entries = matchesWorkflow ? [workflowOffer(account)]
        : isOwner && params.get('target_listing_id') === '103' ? [received, previousOffer, laterOffer]
          : isOwner && params.get('source_listing_id') === '104' ? [sent] : []
      state.transactionReads.push({
        page,
        perPage: Number(params.get('per_page') ?? 0),
        status: params.get('status'),
        search: params.get('search'),
        box: params.get('box'),
        sourceListingId: params.get('source_listing_id'),
        targetListingId: params.get('target_listing_id'),
      })
      return send(200, pageResponse(entries, params))
    }
    const confirmBrowse = /^\/marketplace\/requests\/74\/confirm$/.exec(path)
    if (confirmBrowse && request.method === 'PATCH') {
      if (account !== 'other') return send(403, { code: 'action_forbidden' })
      updatedBrowse.confirmation = true
      return send(200, { data: updatedBrowse })
    }
    const detail = /^\/marketplace\/transactions\/(\d+)$/.exec(path)
    if (detail) {
      const entry = detail[1] === '87' && (isOwner || account === 'other')
        ? workflowOffer(account)
        : isOwner && byId.get(Number(detail[1]))
      return entry ? send(200, { data: entry }) : send(404, { message: 'Not found.' })
    }
    const workflowAction = /^\/marketplace\/transactions\/87\/(confirm|accept|complete)$/.exec(path)?.[1]
    if (workflowAction && request.method === (workflowAction === 'accept' ? 'POST' : 'PATCH')) {
      if ((account !== 'owner' && account !== 'other') || !workflowOffer(account).allowed_actions.includes(workflowAction)) {
        return send(403, { code: 'action_forbidden' })
      }
      const payload = await readPayload(request)
      if (payload.expected_state_version !== workflow.state_version) return send(409, { code: 'stale_transaction' })
      workflowWrites.push([account, workflowAction, payload.expected_state_version])
      workflow.state_version++
      if (workflowAction === 'confirm') {
        workflow.pending_stage = 'awaiting_schedule'
        workflow.confirmation = true
        notifyWorkflow('other', 'confirmed', 'Physics Lab Manual terms confirmed')
      } else if (workflowAction === 'accept') {
        workflow.status = 'accepted'
        workflow.pending_stage = null
        workflow.schedule = { meeting_at: payload.meeting_at, campus_location: campus, seller_phone: payload.seller_phone }
        workflow.source_listing.status = workflow.target_listing.status = 'reserved'
        notifyWorkflow('owner', 'scheduled', 'Physics Lab Manual meeting scheduled')
      } else {
        workflow.status = 'completed'
        workflow.source_listing.status = 'sold'
        workflow.target_listing.status = 'closed'
        workflow.schedule.seller_phone = null
        notifyWorkflow('owner', 'completed', 'Physics Lab Manual handover recorded')
      }
      return send(200, { data: workflowOffer(account) })
    }
    const matchedAction = /^\/marketplace\/transactions\/(81|84)\/(release|complete)$/.exec(path)
    if (matchedAction && request.method === 'PATCH' && isOwner) {
      const entry = byId.get(Number(matchedAction[1]))
      const action = matchedAction[2]
      const payload = await readPayload(request)
      state.matchedWrites.push({ id: entry.id, action, payload })
      if (payload.expected_state_version !== entry.state_version) return send(409, { code: 'stale_transaction' })
      if (!entry.allowed_actions.includes(action)) return send(409, { code: 'invalid_transition' })
      await delay(350)
      entry.status = action === 'release' ? 'rejected' : 'completed'
      entry.state_version++
      entry.allowed_actions = []
      entry.source_listing.status = entry.target_listing.status = action === 'release' ? 'pending' : 'closed'
      if (entry === sent) supply.status = entry.source_listing.status
      return send(200, { data: entry })
    }
    const schedule = /^\/marketplace\/listings\/101\/(complete|release-schedule)$/.exec(path)
    if (schedule && request.method === 'PATCH' && isOwner) {
      const payload = await readPayload(request)
      state.writes.push({ action: schedule[1], payload })
      if (payload.listing_request_id !== browse.id || payload.expected_state_version !== browse.state_version) {
        return send(409, { code: 'stale_transaction' })
      }
      if (schedule[1] === 'complete' && (state.failure || baseline)) {
        if (state.failure === 'stale_transaction') browse.state_version++
        return send(409, { code: state.failure || 'legacy_time_gate', message: 'Internal fixture message' })
      }
      await delay(350)
      browse.state_version++
      if (schedule[1] === 'release-schedule') {
        browse.status = 'rejected'
        reserved.status = 'pending'
      } else {
        browse.status = 'completed'
        queuedBrowse.status = 'rejected'
        reserved.status = 'sold'
      }
      return send(200, { data: reserved })
    }
    const listingDetail = /^\/marketplace\/listings\/(\d+)$/.exec(path)
    if (listingDetail) {
      const item = own.find(({ id }) => id === Number(listingDetail[1]))
      if (!item) return send(404, {})
      if (request.method === 'DELETE' && isOwner) {
        state.closeRequests.push(item.id)
        item.status = 'closed'
        return send(200, {})
      }
      return send(200, { data: item })
    }
    return send(200, { data: [], meta: { current_page: 1, last_page: 1 } })
  }

  return { api, state, reserved }
}

test('Marketplace history, listing permissions and notification routes work in Chrome', { timeout: 100_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-marketplace-browser-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true })]
  t.after(async () => {
    for (const close of cleanup.reverse()) await close()
  })
  const { api, state, reserved } = fixture()
  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: {
      'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1'),
      'import.meta.env.VITE_REVERB_APP_KEY': JSON.stringify('fixture-key'),
    },
    optimizeDeps: { exclude: ['laravel-echo'] },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [
      vue(),
      {
        name: 'marketplace-fixture',
        enforce: 'pre',
        configureServer(vite) { vite.middlewares.use(api) },
        resolveId(id) { if (id === 'laravel-echo') return '\0marketplace-echo' },
        load(id) {
          if (id !== '\0marketplace-echo') return
          return `
            export default class Echo {
              private() {
                return {
                  subscribed: (ready) => queueMicrotask(ready),
                  notification: (receive) => { window.receiveMarketplaceNotification = receive },
                }
              }
              leave() {}
              disconnect() {}
            }
          `
        },
      },
    ],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = 'http://127.0.0.1:' + server.httpServer.address().port
  const tab = await openBrowser(directory, cleanup)
  const { evaluate } = tab
  const capture = async (name) => {
    if (!process.env.MARKETPLACE_SCREENSHOTS) return
    const output = join(process.env.MARKETPLACE_SCREENSHOTS, baseline ? 'before' : 'after')
    await mkdir(output, { recursive: true })
    await tab.screenshot(join(output, name + '.png'))
  }
  const has = (selector, content, browser = tab) => browser.evaluate('[...document.querySelectorAll(' + JSON.stringify(selector) + ')].some(element => element.innerText.includes(' + JSON.stringify(content) + '))')
  const go = (path, browser = tab) => browser.evaluate("import('/src/router/index.ts').then(({default: router}) => router.push(" + JSON.stringify(path) + ").then(() => true))")
  const waitText = (selector, content, browser = tab) => until(() => has(selector, content, browser), 'Missing ' + content + ' in ' + selector)
  const button = (label, selector = 'body') => '[...document.querySelectorAll(' + JSON.stringify(selector + ' button') + ')].find(button => button.textContent.trim() === ' + JSON.stringify(label) + ')'
  async function click(label, selector, browser = tab) {
    const target = button(label, selector)
    await until(() => browser.evaluate('Boolean((' + target + ') && !(' + target + ').disabled)'), 'Unavailable button ' + label)
    await browser.evaluate('(' + target + ').focus(); (' + target + ').click()')
  }
  async function checkCompletionConfirmation() {
    await waitText('.confirm-dialog[open] h2', 'Complete Transaction?')
    await waitText('.confirm-dialog[open] p', 'Please confirm that the item has already been handed over. This will complete the transaction and close the associated listing(s).')
    assert.equal(await evaluate("Array.from(document.querySelectorAll('.confirm-dialog[open] .confirm-dialog__actions button'), button => button.textContent.trim()).join('|')"), 'Cancel|Mark as Done')
  }
  const setField = (selector, value, event = 'input', browser = tab) => browser.evaluate('(() => { const field = document.querySelector(' + JSON.stringify(selector) + '); field.value = ' + JSON.stringify(value) + '; field.dispatchEvent(new Event(' + JSON.stringify(event) + ', { bubbles: true })); })()')
  const dialogActions = () => evaluate("[...document.querySelectorAll('[role=dialog] .transaction-actions button')].map(button => button.textContent.trim())")
  async function closeModal() {
    const closeButton = "document.querySelector('[role=dialog] button[aria-label=\"Close modal\"]:enabled')"
    await until(() => evaluate('Boolean(' + closeButton + ')'), 'Could not close the transaction dialog')
    await evaluate(closeButton + '.click()')
    await until(() => evaluate('!document.querySelector("[role=dialog]")'), 'Modal did not close')
  }
  async function checkReadOnlySchedule(title, listingTitle, phone = '0900000000') {
    await waitText('[role=dialog] h2', title)
    await waitText('[role=dialog]', listingTitle)
    await waitText('[role=dialog]', 'Main Library')
    await waitText('[role=dialog]', phone)
    assert.deepEqual(await dialogActions(), [])
    assert.deepEqual(await evaluate(`[...document.querySelectorAll('[role=dialog] button')].map(button => button.textContent.trim()).filter(Boolean)`), [])
    assert.equal(await evaluate("Boolean(document.querySelector('[role=dialog] form'))"), false)
  }
  const historyView = () => evaluate(`({
    headers: [...document.querySelectorAll('.requests-table th')].map(cell => cell.textContent.trim()),
    rows: [...document.querySelectorAll('.requests-table tbody tr')].map(row => row.innerText),
    controls: [...document.querySelectorAll('.history-toolbar input, .history-toolbar select, .history-toolbar button, .history-pagination button')]
      .map(control => [control.tagName, control.value, control.innerText, control.disabled]),
  })`)
  async function openIncomingManually() {
    await go('/seller/requests')
    await waitText('.listing-grid', 'Linear Algebra Textbook')
    await evaluate(`(() => {
      const card = [...document.querySelectorAll('.listing-card')].find(card => card.querySelector('h2')?.textContent.trim() === 'Linear Algebra Textbook')
      card.querySelector('.listing-view-trigger').click()
      ;[...card.querySelectorAll('button')].find(button => button.textContent.trim() === 'View Requests').click()
    })()`)
    await until(() => evaluate('location.pathname + location.search === ' + JSON.stringify(requestPath)), 'View Requests did not open normal Incoming Requests')
  }
  const workspaces = [
    ['/my-requests', 'Request History', 'Organic Chemistry Textbook', 'request-history'],
    [requestPath, 'Incoming Requests', 'Dana Chen', 'incoming-requests'],
    [receivedPath, 'Received Offers', 'Lab Coat, Size M', 'received-offers'],
    [sentPath, 'Sent Offers', baseline ? 'Wanted: Calculator' : 'Scientific Calculator', 'sent-offers'],
  ]

  await tab.resize(1440, 900)
  await tab.navigate(origin + '/login')
  await until(() => evaluate('location.pathname === "/login" && !!document.querySelector("form")'), 'Login did not load')
  await evaluate('localStorage.setItem("campusbridge_token", "owner")')
  await tab.navigate(origin + '/my-requests')
  await waitText('h1', 'Request History')

  const presentations = []
  const statusStyles = new Map()
  const headers = ['ID', 'Listing', 'Student', 'Message', 'Type', 'Price', 'Status', 'Date', 'Actions']
  const filterLabels = ['All statuses', 'Pending', 'Accepted', 'Completed', 'Rejected', 'Cancelled']
  const firstRows = [
    ['74', 'Linear Algebra Textbook — Revised', 'Browse Request', 'Alex Lin', 'Sale', '12,500 MMK', 'Waiting'],
    ['71', 'Linear Algebra Textbook', 'Browse Request', 'Dana Chen', 'Sale', '12,000 MMK', 'Accepted'],
    ['83', 'Lab Coat, Size M', 'Matched Offer', 'Dana Chen', 'Sale', '13,500.25 MMK', 'Pending'],
    ['84', 'Scientific Calculator', 'Matched Offer', 'Dana Chen', 'Donation', 'Free', 'Pending'],
  ]
  for (const [index, [path, title, record, screenshot]] of workspaces.entries()) {
    await go(path)
    await waitText('h1', title)
    await waitText('.requests-table', record)
    await capture(screenshot)
    if (!baseline) {
      assert.deepEqual(await evaluate("[...document.querySelectorAll('.requests-table th')].map(cell => cell.textContent.trim())"), headers)
      assert.deepEqual(await evaluate("[...document.querySelectorAll('.history-toolbar select option')].map(option => option.textContent.trim())"), filterLabels)
      const row = await evaluate(`(() => {
        const cells = document.querySelector('.requests-table tbody tr').cells
        const text = (cell, selector) => cells[cell].querySelector(selector).textContent.trim()
        return [text(0, '.id-badge'), text(1, 'a'), text(1, '.request-origin'), text(2, '.student-name'),
          text(4, '.listing-type-badge'), cells[5].textContent.trim(),
          text(6, '.history-status'), text(7, 'time')]
      })()`)
      assert.deepEqual(row, [...firstRows[index], '02 Nov 2026, 10:30 am'])
      const badges = await evaluate(`[...document.querySelectorAll('.history-status')].map(badge => {
        const style = getComputedStyle(badge)
        return [badge.dataset.status, badge.textContent.trim(), style.color, style.backgroundColor, style.borderColor]
      })`)
      for (const [status, ...appearance] of badges) {
        if (statusStyles.has(status)) assert.deepEqual(appearance, statusStyles.get(status))
        statusStyles.set(status, appearance)
      }
      const reviewRows = await evaluate("[...document.querySelectorAll('.requests-table tbody tr.review-row')].map(row => row.id)")
      assert.deepEqual(reviewRows, index === 0 ? ['my-browse-request-74'] : [])

      presentations.push(await evaluate(`(() => {
        const normalRow = document.querySelector(${JSON.stringify(index === 0 ? '#my-browse-request-72' : '.requests-table tbody tr')})
        const styleOf = (selector) => {
          const element = selector === '.history-action--view'
            ? document.querySelector('.requests-table tbody tr:not(.review-row) .history-action--view')
            : ['td', '.id-badge'].includes(selector)
              ? normalRow.querySelector(selector)
              : document.querySelector(selector)

          if (!element) throw new Error('Missing presentation element: ' + selector)
          const style = getComputedStyle(element)
          return [style.fontSize, style.fontWeight, style.padding, style.borderRadius, style.backgroundColor, style.color]
        }
        return {
          table: ['.history-toolbar', '.history-scroll', 'th', 'td', '.id-badge', '.history-action--view'].map(styleOf),
          rowHeight: Math.round(normalRow.getBoundingClientRect().height),
          widths: [...document.querySelectorAll('.requests-table th, .history-action--view')].slice(0, 10)
            .map(element => Math.round(element.getBoundingClientRect().width)),
        }
      })()`))
    }
  }
  await go('/seller/requests')
  await until(() => evaluate('Boolean(document.querySelector(\'[aria-label="Close Linear Algebra Textbook"]\'))'), 'Reserved listing card did not load')
  await capture('reserved-listing')
  await go(requestPath)
  await waitText('.requests-table', 'Mark as Done')
  if (baseline) {
    assert.equal(await evaluate('(' + button('Mark as Done') + ').disabled'), false)
    await click('Mark as Done')
    await capture('completion-confirmation')
    await click('Mark as sold')
    const alert = await until(() => tab.dialogs[0], 'The original completion alert was not reproduced')
    assert.equal(alert.message, 'Failed to complete listing. Please try again.')
    await tab.dismissDialog()
    assert.deepEqual(state.writes, [{ action: 'complete', payload: { listing_request_id: 71, expected_state_version: 7 } }])
    t.diagnostic('Original native alert reproduced for a rejected completion.')
    return
  }

  for (const presentation of presentations) assert.deepEqual(presentation, presentations[0])
  const scheduleStyles = await evaluate("(() => { const badge = document.querySelector('.history-status[data-status=accepted]'); return [badge.textContent, getComputedStyle(badge).color] })()")
  await go('/my-requests')
  await waitText('.requests-table', 'Accepted')
  assert.deepEqual(await evaluate("(() => { const badge = document.querySelector('.history-status[data-status=accepted]'); return [badge.textContent, getComputedStyle(badge).color] })()"), scheduleStyles)
  await openIncomingManually()
  assert.ok(Date.parse(state.browse.meeting_at) > Date.now())
  await click('Mark as Done')
  await checkCompletionConfirmation()
  await click('Cancel', '.confirm-dialog[open]')
  assert.equal(state.writes.length, 0)
  const browseActions = () => evaluate("[...document.querySelectorAll('#browse-request-71 button')].map(button => [button.textContent.trim(), button.disabled])")
  const manualBrowseActions = await browseActions()
  const manualHistory = await historyView()

  async function openNotification(inbox, title, expected, browser = tab) {
    await go(inbox, browser)
    const row = '[...document.querySelectorAll(".notification-row, .notification-item")].find(row => row.innerText.includes(' + JSON.stringify(title) + '))'
    await until(() => browser.evaluate('Boolean(' + row + ')'), 'Missing notification ' + title)
    await browser.evaluate('(' + row + ').click()')
    await until(() => browser.evaluate('location.pathname + location.search === ' + JSON.stringify(expected)), 'Incorrect destination for ' + title)
  }
  async function assertPlainRows(browser = tab) {
    const view = await browser.evaluate(`({
      specialRows: [...document.querySelectorAll('.requests-table tbody tr')].filter(row => {
        const style = getComputedStyle(row)
        const background = style.backgroundColor
        const amber = background === 'rgb(255, 251, 235)' || background === 'rgb(254, 243, 199)'
        const review = row.classList.contains('review-row')
        if (review && amber) return false // genuine updated-listing review required
        if (!review && !amber) return style.outlineStyle !== 'none' || (background !== 'rgba(0, 0, 0, 0)' &&
          !(row.matches(':hover') && background === 'rgb(252, 251, 255)'))
        return true
      }).map(row => row.id),
      disabledFilters: document.querySelectorAll('.history-toolbar :is(input, select):disabled').length,
      showAll: [...document.querySelectorAll('.history-toolbar button')].some(button => /Show all requests/i.test(button.textContent)),
    })`)
    assert.deepEqual(view, { specialRows: [], disabledFilters: 0, showAll: false })
  }
  await openNotification('/notifications', 'Browse request scheduled', requestPath + '?request=71')
  await waitText('#browse-request-71', 'Mark as Done')
  assert.deepEqual(await browseActions(), manualBrowseActions)
  assert.deepEqual(await historyView(), manualHistory)
  await assertPlainRows()
  assert.equal(await evaluate("location.search"), '?request=71')

  for (const [path, label, inbox, title, destination, actions] of [
    [requestPath, 'View Request', '/notifications/marketplace', 'Matched request received', requestPath + '?transaction=81', ['Schedule meeting', 'Decline']],
    [receivedPath, 'View Offer', '/notifications', 'Matched offer received', receivedPath + '&transaction=83', ['Confirm terms', 'Decline']],
    [sentPath, 'View Offer', '/notifications/marketplace', 'Offer terms confirmed', sentPath + '&transaction=84', ['Cancel transaction']],
    ['/my-requests', 'View Request', '/notifications/marketplace', 'Your matched request was updated', '/my-requests?transaction=82', ['Cancel transaction']],
  ]) {
    await go(path)
    await click(label, '.requests-table')
    await until(async () => (await dialogActions()).length, 'Manual transaction dialog did not load')
    assert.deepEqual(await dialogActions(), actions)
    await closeModal()
    await openNotification(inbox, title, destination)
    await until(async () => (await dialogActions()).length, 'Notification transaction dialog did not load')
    assert.deepEqual(await dialogActions(), actions)
    await assertPlainRows()
    await closeModal()
  }
  await go('/my-requests')
  await waitText('#my-browse-request-74', 'Review Listing')
  await click('Review Listing', '#my-browse-request-74')
  await waitText('[role=dialog]', 'Listing updated.')
  await waitText('[role=dialog]', 'Field-by-field previous-value comparisons are unavailable')
  assert.deepEqual(await evaluate("[...document.querySelectorAll('[role=dialog] .review-action-buttons button')].map(button => button.textContent.trim())"), ['Cancel', 'Confirm'])
  await capture('requester-review-dialog')
  await closeModal()
  await click('View Schedule', '#my-browse-request-72')
  await checkReadOnlySchedule('Seller Schedule', 'Organic Chemistry Textbook')
  await closeModal()
  const manualBuyerHistory = await historyView()
  state.outgoingBrowse.seller_phone = '0900000001'
  await openNotification('/notifications', 'Your request was scheduled', '/my-requests?request=72')
  await checkReadOnlySchedule('Seller Schedule', 'Organic Chemistry Textbook', '0900000001')
  assert.deepEqual(await historyView(), manualBuyerHistory)
  await assertPlainRows()
  await closeModal()
  for (const [title, direction] of [['New Matching Item Found', 'items'], ['New Matching Wanted Post', 'wanted']]) {
    await openNotification('/notifications/marketplace', title, '/marketplace/matched-items?direction=' + direction)
    await until(() => evaluate('document.getElementById("matches-tab-' + direction + '")?.getAttribute("aria-selected") === "true"'), 'Wrong matching tab')
  }
  assert.equal(state.reads.length, 8)

  await go(receivedPath)
  await waitText('.requests-table', 'Completed')
  assert.equal(await evaluate("document.querySelector('.history-count').textContent.trim()"), '3 offers')
  await setField('.history-toolbar select', 'pending', 'change')
  await waitText('#transaction-83 .history-status', 'Pending')
  assert.equal(await has('.requests-table', 'Completed'), false)
  await waitText('#transaction-86 .history-status', 'Pending')
  assert.deepEqual(await evaluate("[...document.querySelectorAll('.requests-table tbody .id-badge')].map(badge => badge.textContent.trim())"), ['83', '86'])
  await setField('.history-toolbar select', 'rejected', 'change')
  await waitText('main', 'No matching offers')
  assert.equal(await evaluate("Boolean(document.querySelector('.history-pagination'))"), false)
  await setField('.history-toolbar select', 'completed', 'change')
  await until(() => evaluate("document.querySelectorAll('.requests-table tbody tr').length === 1"), 'Completed offer filter did not apply')
  await waitText('.requests-table', 'Completed')
  await go(requestPath)
  await waitText('.requests-table', 'Dana Chen')
  assert.equal(await evaluate("Boolean(document.querySelector('#browse-request-73 .seller-confirmation-hourglass'))"), true)
  assert.equal(await evaluate("document.querySelector('#browse-request-73 .seller-confirmation-hourglass').getAttribute('title')"), 'Waiting for requester to confirm the updated listing')
  assert.equal(await evaluate("document.querySelector('#browse-request-73 .seller-confirmation-hourglass').tagName"), 'SPAN')
  await capture('seller-hourglass')
  await setField('.history-toolbar select', 'pending', 'change')
  await waitText('#browse-request-73 .history-status', 'Waiting')
  await waitText('#transaction-81 .history-status', 'Pending')
  assert.equal(await has('.requests-table', 'Waiting'), true)
  assert.equal(await has('.requests-table', 'Accepted'), false)
  await click('Clear filters')
  await waitText('.requests-table', 'Dana Chen')
  await setField('.history-search input', 'nonexistent requester')
  await waitText('main', 'No matching requests')
  await click('Clear filters')
  await waitText('.requests-table', 'Dana Chen')
  state.loading = true
  state.failPage = true
  await setField('.history-search input', 'Dana')
  await waitText('main', 'Loading requests…')
  await waitText('main', 'Could not load requests')
  state.loading = false
  state.failPage = false
  await click('Try again')
  await waitText('.requests-table', 'Dana Chen')
  await click('Clear filters')
  await tab.resize(430, 820)
  await until(() => evaluate("(() => { const area = document.querySelector('.history-scroll'); return area.scrollWidth > area.clientWidth && document.documentElement.scrollWidth === innerWidth })()"), 'Table did not scroll independently at narrow width')
  assert.equal(await evaluate("getComputedStyle(document.querySelector('.requests-table th.actions-column')).textAlign"), 'center')
  assert.equal(await evaluate("[...document.querySelectorAll('.requests-table tbody td.actions-column')].every(cell => getComputedStyle(cell).textAlign === 'center')"), true)
  await capture('incoming-requests-narrow')
  await tab.resize(1440, 900)

  await go('/seller/requests')
  const cardButton = (label) => 'document.querySelector(' + JSON.stringify('[aria-label="' + label + '"]') + ')'
  await until(() => evaluate(cardButton('Edit Linear Algebra Textbook') + '?.disabled'), 'Reserved Edit was missing or enabled')
  assert.equal(await evaluate(cardButton('Close Linear Algebra Textbook') + '.disabled'), true)
  assert.equal(await evaluate(cardButton('Edit Campus Atlas') + '.disabled'), false)
  await evaluate(cardButton('Edit Linear Algebra Textbook') + '.click();' + cardButton('Close Linear Algebra Textbook') + '.click()')
  assert.equal(await evaluate("Boolean(document.querySelector('[role=dialog], dialog[open]'))"), false)
  assert.deepEqual(state.closeRequests, [])
  await go('/marketplace/101')
  await until(() => evaluate('(' + button('Edit Listing') + ')?.disabled'), 'Reserved edit missing from details')
  assert.equal(await evaluate('(' + button('Close Listing') + ').disabled'), true)
  await go(requestPath)
  await click('Release Schedule')
  await click('Release schedule', 'dialog[open]')
  await waitText('.toast', 'Schedule released successfully.')
  await evaluate("document.querySelector('.toast--success button[aria-label=\"Dismiss notification\"]').click()")
  await go('/seller/requests')
  await until(() => evaluate(cardButton('Edit Linear Algebra Textbook') + ' && !' + cardButton('Edit Linear Algebra Textbook') + '.disabled'), 'Released listing cannot be edited')
  assert.equal(await evaluate(cardButton('Close Linear Algebra Textbook') + '.disabled'), false)

  reserved.status = 'reserved'
  state.browse.status = 'accepted'
  state.browse.meeting_at = new Date(Date.now() + 3_600_000).toISOString()
  state.failure = 'stale_transaction'
  await go(requestPath)
  await until(() => evaluate('typeof window.receiveMarketplaceNotification === "function"'), 'Marketplace Echo fixture did not subscribe')
  await evaluate('window.receiveMarketplaceNotification({ id: "fixture-scheduled", type: "marketplace_transaction" })')
  await click('Mark as Done')
  await checkCompletionConfirmation()
  assert.equal(await evaluate("document.activeElement.closest('.confirm-dialog[open]') !== null"), true)
  await tab.pressEscape()
  await until(() => evaluate("!document.querySelector('.confirm-dialog[open]') && document.activeElement.textContent.trim() === 'Mark as Done'"), 'Escape did not restore focus to Mark as Done')
  await click('Mark as Done')
  await checkCompletionConfirmation()
  await capture('completion-confirmation')
  await click('Mark as Done', '.confirm-dialog[open]')
  await waitText('.toast--error', 'This request has changed.')
  await capture('completion-error')
  state.failure = ''
  await click('Mark as Done')
  await click('Mark as Done', '.confirm-dialog[open]')
  await waitText('.requests-table', 'Completing…')
  await waitText('.requests-table', 'Completed')
  assert.ok(Date.parse(state.browse.meeting_at) > Date.now())
  assert.deepEqual(state.writes, [
    { action: 'release-schedule', payload: { listing_request_id: 71, expected_state_version: 7 } },
    { action: 'complete', payload: { listing_request_id: 71, expected_state_version: 8 } },
    { action: 'complete', payload: { listing_request_id: 71, expected_state_version: 9 } },
  ])

  const scheduleMatched = (entry, allowedActions) => {
    entry.status = 'accepted'
    entry.state_version = 3
    entry.allowed_actions = allowedActions
    entry.schedule = { meeting_at: new Date(Date.now() + 3_600_000).toISOString(), campus_location: campus, seller_phone: '0900000000' }
    entry.source_listing.status = entry.target_listing.status = 'reserved'
  }
  const notifyScheduleChange = (id) => evaluate(`window.receiveMarketplaceNotification({
    id: 'fixture-scheduled-${id}', type: 'marketplace_transaction',
  })`)

  for (const [entry, path, title, listingTitle] of [
    [state.outgoingMatch, '/my-requests', 'Your matched request was updated', 'Lab Coat, Size M'],
    [state.received, receivedPath, 'Matched offer received', 'Lab Coat, Size M'],
  ]) {
    scheduleMatched(entry, [])
    await go(path)
    await notifyScheduleChange(entry.id)
    await click('View Schedule', '#transaction-' + entry.id)
    await checkReadOnlySchedule('Meeting Schedule', listingTitle)
    await closeModal()
    await openNotification('/notifications', title, path + (path.includes('?') ? '&' : '?') + 'transaction=' + entry.id)
    await checkReadOnlySchedule('Meeting Schedule', listingTitle)
    await closeModal()
  }

  await tab.resize(390, 820)
  const scheduledButtons = (id) => evaluate(`[...document.querySelectorAll('#transaction-${id} .history-actions button')].map(button => [button.textContent.trim(), button.disabled])`)
  for (const [entry, path, title] of [
    [state.incomingMatch, requestPath, 'Matched request received'],
    [state.sent, sentPath, 'Offer terms confirmed'],
  ]) {
    const expected = [['Release Schedule', false], ['Mark as Done', false]]
    await go(path)
    await waitText('#transaction-' + entry.id, entry === state.incomingMatch ? 'View Request' : 'View Offer')
    scheduleMatched(entry, ['release', 'complete'])
    await openNotification('/notifications', title, path + (path.includes('?') ? '&' : '?') + 'transaction=' + entry.id)
    await until(() => evaluate(`(() => {
      const button = document.querySelector('#transaction-${entry.id} .history-actions button')
      const rect = button?.getBoundingClientRect()
      return !!rect && rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight
        && !document.querySelector('[role=dialog]') && document.documentElement.scrollWidth === innerWidth
    })()`), 'Notification did not reveal the table controls at a narrow viewport')
    assert.deepEqual(await scheduledButtons(entry.id), expected)
    await go(path)
    await waitText('#transaction-' + entry.id, 'Mark as Done')
    assert.deepEqual(await scheduledButtons(entry.id), expected)
    if (entry === state.incomingMatch) {
      await click('Release Schedule', '#transaction-81')
      await waitText('.confirm-dialog[open]', 'Release the reservations for both listings.')
      await click('Release schedule', '.confirm-dialog[open]')
      await waitText('#transaction-81', 'Releasing…')
      await waitText('#transaction-81', 'Rejected')
    }
  }
  await click('Mark as Done', '#transaction-84')
  await checkCompletionConfirmation()
  await capture('matched-completion-confirmation')
  await click('Mark as Done', '.confirm-dialog[open]')
  await until(() => evaluate('(' + button('Completing…', '#transaction-84') + ')?.disabled'), 'Matched completion did not show its disabled pending action')
  await waitText('#transaction-84', 'Completed')
  assert.ok(Date.parse(state.sent.schedule.meeting_at) > Date.now())
  assert.deepEqual(state.matchedWrites, [
    { id: 81, action: 'release', payload: { expected_state_version: 3 } },
    { id: 84, action: 'complete', payload: { expected_state_version: 3 } },
  ])
  await tab.resize(1440, 900)
  await go('/seller/requests')
  await until(async () => await has('.listing-grid', 'Campus Atlas')
    && !await has('.listing-grid', 'Scientific Calculator (current listing)'), 'My Listings did not refresh after matched completion')

  await go('/marketplace/105')
  await click('Close Listing')
  await click('Close listing', 'dialog[open]')
  await until(() => evaluate('(' + button('Close Listing') + ')?.disabled'), 'Closed detail action remained enabled')
  assert.deepEqual(state.closeRequests, [105])

  state.paginateIncoming = true
  const clearIncomingCache = () => evaluate(`import('/src/services/queryClient.ts').then(({queryClient}) =>
    queryClient.removeQueries({ queryKey: ['marketplace', 'listing-requests', 101] }))`)
  await clearIncomingCache()
  await openIncomingManually()
  await waitText('.requests-table', '90')
  assert.equal(await evaluate("Boolean(document.querySelector('#browse-request-71'))"), false)
  assert.equal(await evaluate("document.querySelector('.history-count').textContent.trim()"), '15 requests')
  await click('2', '.history-pagination')
  await until(() => evaluate("Boolean(document.querySelector('#browse-request-71'))"),
    'Numbered pagination did not load page two; reads=' + JSON.stringify(state.incomingReads.slice(-3)))
  assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 5)
  const manualPaginatedHistory = await historyView()

  await go('/notifications')
  await clearIncomingCache()
  const firstNotificationRead = state.incomingReads.length
  await openNotification('/notifications', 'Browse request scheduled', requestPath + '?request=71')
  await waitText('#browse-request-71', 'Completed')
  await until(() => evaluate(`(() => {
    const row = document.querySelector('#browse-request-71').getBoundingClientRect()
    return scrollY > 0 && row.top >= 0 && row.bottom <= innerHeight
  })()`), 'The request on page two did not scroll into view')
  assert.deepEqual(state.incomingReads.slice(firstNotificationRead), [
    { page: 1, requestId: null }, { page: 2, requestId: null },
  ])
  assert.deepEqual(await historyView(), manualPaginatedHistory)
  await waitText('.requests-table', 'Jordan Lee')
  await assertPlainRows()
  assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 5)
  assert.equal(state.historyReads.some(({ page, perPage }) => page === 2 && perPage === 10), true)
  assert.equal(state.reads.filter(id => id === 'browse').length, 1)

  await t.test('buyer and provider keep plain rows through offer confirmation, scheduling, and completion', async () => {
    const providerDir = await mkdtemp(join(directory, 'provider-'))
    const provider = await openBrowser(providerDir, cleanup)
    await provider.navigate(origin + '/login')
    await until(() => provider.evaluate('Boolean(document.querySelector("form"))'), 'Provider login did not load')
    await provider.evaluate('localStorage.setItem("campusbridge_token", "other")')
    await provider.navigate(origin + workflowSentPath)

    const offerRow = '#transaction-87'
    const badge = offerRow + ' .history-status'
    const rowActions = (browser) => browser.evaluate(`[...document.querySelectorAll('${offerRow} button')]
      .map(button => button.textContent.trim())`)
    const statusColor = (browser) => browser.evaluate(`getComputedStyle(document.querySelector('${badge}')).color`)
    const filterStatus = (browser, status) => setField('.history-toolbar select', status, 'change', browser)
    const receive = (browser, event) => browser.evaluate(`window.receiveMarketplaceNotification({
      id: 'workflow-${event}', type: 'marketplace_transaction',
    })`)
    const inbox = '/notifications'

    await waitText(badge, 'Pending', provider)
    await openNotification(inbox, 'New Physics Lab Manual offer', workflowReceivedPath + '&transaction=87')
    await waitText(badge, 'Pending')
    for (const browser of [tab, provider]) {
      assert.equal(await statusColor(browser), 'rgb(133, 77, 14)')
      await assertPlainRows(browser)
    }
    await click('Confirm terms', '[role=dialog]')
    await click('Confirm action', '[role=dialog]')
    await waitText('[role=dialog]', 'Transaction updated.')
    await waitText(badge, 'Pending')
    await assertPlainRows()
    await closeModal()
    await evaluate("[...document.querySelectorAll('.toast button[aria-label=\"Dismiss notification\"]')].forEach(button => button.click())")

    await receive(provider, 'confirmed')
    await openNotification(inbox, 'Physics Lab Manual terms confirmed', workflowSentPath + '&transaction=87', provider)
    await waitText(badge, 'Pending', provider)
    await assertPlainRows(provider)
    await click('Schedule meeting', '[role=dialog]', provider)
    await until(() => provider.evaluate("Boolean(document.querySelector('[role=dialog] select option[value=\"1\"]'))"), 'Meeting location did not load')
    await setField('[role=dialog] select', '1', 'change', provider)
    const tomorrowInYangon = new Date(Date.now() + 30.5 * 3_600_000).toISOString().slice(0, 16)
    await setField('[role=dialog] input[type=datetime-local]', tomorrowInYangon, 'input', provider)
    await setField('[role=dialog] input[type=tel]', '0900000000', 'input', provider)
    await click('Confirm schedule', '[role=dialog]', provider)
    await waitText(badge, 'Accepted', provider)
    await receive(tab, 'scheduled')
    await waitText(badge, 'Accepted')
    assert.equal(await has('.toast', 'meeting scheduled'), false)
    assert.deepEqual(await rowActions(provider), ['Release Schedule', 'Mark as Done'])
    assert.deepEqual(await rowActions(tab), ['View Schedule'])
    await until(() => provider.evaluate("!document.querySelector('[role=dialog]')"), 'Provider schedule actions stayed inside a dialog')
    for (const browser of [tab, provider]) {
      assert.equal(await statusColor(browser), 'rgb(22, 101, 52)')
      await assertPlainRows(browser)
      await filterStatus(browser, 'pending')
      await waitText('main', 'No matching offers', browser)
      await filterStatus(browser, 'accepted')
      await waitText(badge, 'Accepted', browser)
    }

    await openNotification(inbox, 'Physics Lab Manual meeting scheduled', workflowReceivedPath + '&transaction=87')
    await checkReadOnlySchedule('Meeting Schedule', 'Physics Lab Manual')
    await assertPlainRows()
    await closeModal()
    await filterStatus(provider, '')
    await click('Mark as Done', offerRow, provider)
    await click('Mark as Done', '.confirm-dialog[open]', provider)
    await waitText(badge, 'Completed', provider)
    await receive(tab, 'completed')
    await waitText(badge, 'Completed')
    assert.equal(await has('.toast', 'handover recorded'), false)
    assert.ok(Date.parse(state.workflow.schedule.meeting_at) > Date.now())
    assert.deepEqual(state.workflowWrites, [['owner', 'confirm', 1], ['other', 'accept', 2], ['other', 'complete', 3]])
    for (const browser of [tab, provider]) {
      await assertPlainRows(browser)
      assert.equal(await statusColor(browser), 'rgb(22, 101, 52)')
      await filterStatus(browser, 'accepted')
      await waitText('main', 'No matching offers', browser)
      await filterStatus(browser, 'completed')
      await waitText(badge, 'Completed', browser)
    }
    assert.deepEqual(provider.dialogs, [])
  })

  await evaluate("import('/src/modules/auth/authToken.ts').then(({saveToken}) => saveToken('other'))")
  await go(receivedPath + '&transaction=83')
  await waitText('[role=dialog]', 'This transaction is unavailable.')
  assert.deepEqual(await dialogActions(), [])
  await closeModal()
  await go(requestPath + '?request=71')
  await waitText('main', 'Could not load requests')
  assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 0)
  await go('/my-requests')
  await waitText('#my-browse-request-71', 'Completed')
  assert.deepEqual(tab.dialogs, [])

  const historyCases = [
    ['/my-requests', 'requests', 'request-history'],
    [requestPath, 'requests', 'incoming-requests'],
    [receivedPath, 'offers', 'received-offers'],
    [sentPath, 'offers', 'sent-offers'],
  ]
  const clearHistoryCaches = () => evaluate(`import('/src/services/queryClient.ts').then(({queryClient}) =>
    queryClient.removeQueries({ queryKey: ['marketplace'] }))`)
  await evaluate("import('/src/modules/auth/authToken.ts').then(({saveToken}) => saveToken('owner'))")
  for (const [path, label, name] of historyCases) {
    for (const count of [0, 1, 10, 11, 21, 61]) {
      state.forcedHistoryCount = count
      await go('/marketplace')
      await clearHistoryCaches()
      await go(path)
      await evaluate(`(() => {
        const search = document.querySelector('.history-toolbar input')
        const status = document.querySelector('.history-toolbar select')
        if (search?.value) {
          search.value = ''
          search.dispatchEvent(new Event('input', { bubbles: true }))
        }
        if (status?.value) {
          status.value = ''
          status.dispatchEvent(new Event('change', { bubbles: true }))
        }
      })()`)
      await until(
        () => has('.history-count', `${count} ${count === 1 ? label.slice(0, -1) : label}`),
        `Expected ${count} ${label} in ${path}`,
      )
      if (count === 0) {
        assert.equal(await evaluate("Boolean(document.querySelector('.history-pagination'))"), false)
        assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 0)
        continue
      }

      const expectedRows = Math.min(count, 10)
      await until(
        () => evaluate(`document.querySelectorAll('.requests-table tbody tr').length === ${expectedRows}`),
        `Expected ${expectedRows} visible rows in ${path}`,
      )
      const initialRange = `Showing 1–${Math.ceil(count / 10)} of ${count} ${label}`
      assert.equal(await has('.history-pagination', initialRange), true)
      if (count === 1) {
        assert.equal(await evaluate(`document.querySelector('.pagination-buttons button[aria-label="Previous page"]').disabled`), true)
        assert.equal(await evaluate(`document.querySelector('.pagination-buttons button[aria-label="Next page"]').disabled`), true)
      }

      if (count === 11) {
        await capture('numbered-' + name + '-page-one')
        await click('2', '.history-pagination')
        await until(() => has('.history-pagination', `Showing 2–2 of 11 ${label}`), 'Page two range did not update')
        assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 1)
        await capture('numbered-' + name + '-page-two')
        assert.equal(
          state.historyReads.some(({ page, perPage }) => page === 2 && perPage === 10)
            || state.transactionReads.some(({ page, perPage }) => page === 2 && perPage === 10),
          true,
        )
        await evaluate(`document.querySelector('.history-pagination button[aria-label="Previous page"]').click()`)
        await until(() => has('.history-pagination', 'Showing 1–2 of 11 ' + label), 'Previous page did not return to page one')
        await click('2', '.history-pagination')
        await until(() => has('.history-pagination', `Showing 2–2 of 11 ${label}`), 'Could not return to page two before filtering')
        await setField('.history-toolbar select', 'pending', 'change')
        await until(() => (
          state.historyReads.at(-1)?.page === 1 && state.historyReads.at(-1)?.status === 'pending'
        ) || (
          state.transactionReads.at(-1)?.page === 1 && state.transactionReads.at(-1)?.status === 'pending'
        ), 'Status filter did not reset the API request to page one')
        await setField('.history-toolbar input', 'no matching fixture', 'input')
        await until(() => (
          state.historyReads.at(-1)?.page === 1 && state.historyReads.at(-1)?.search === 'no matching fixture'
        ) || (
          state.transactionReads.at(-1)?.page === 1 && state.transactionReads.at(-1)?.search === 'no matching fixture'
        ), 'Search filter did not reset the API request to page one')
        await click('Clear filters')
        await until(() => has('.history-pagination', `Showing 1–2 of 11 ${label}`), 'Clearing filters did not restore page one')
      } else if (count === 21) {
        await click('3', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 3–3 of 21 ' + label), 'Direct last-page selection failed')
        assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 1)
        await evaluate(`document.querySelector('.history-pagination button[aria-label="Next page"]').click()`)
        await until(() => evaluate("document.querySelector('.pagination-buttons button[aria-label=\"Next page\"]').disabled"), 'Last-page Next button was not disabled')
      } else if (count === 61) {
        assert.equal(await evaluate("document.querySelectorAll('.pagination-buttons button:not([aria-label])').length"), 5)
        await click('5', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 5–7 of 61 ' + label), 'Page five selection failed')
        await click('7', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 7–7 of 61 ' + label), 'Last page selection failed')
        assert.equal(await evaluate("document.querySelectorAll('.pagination-buttons button:not([aria-label])').length"), 5)
        await evaluate(`document.querySelector('.history-pagination button[aria-label="Next page"]').click()`)
        await until(() => evaluate("document.querySelector('.pagination-buttons button[aria-label=\"Next page\"]').disabled"), 'Last-page Next button was not disabled')
      }
    }
  }
})
