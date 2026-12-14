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
const requestPath = '/seller/requests?tab=requests&item=101'
const receivedPath = '/seller/requests?tab=offers&direction=received&item=103'
const sentPath = '/seller/requests?tab=offers&direction=sent&item=104'
const workflowReceivedPath = '/seller/requests?tab=offers&direction=received&item=114'
const workflowSentPath = '/seller/requests?tab=offers&direction=sent&item=113'
const legacyRequestPath = '/marketplace/my-listings/101/requests'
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
  const active = { ...listing(105, 'Campus Atlas'), condition: 'like_new' }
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
  const tabSale = listing(201, 'History Phone', 'sale', owner, 'reserved')
  const tabDonation = listing(202, 'History Phone', 'donation', owner, 'closed')
  const tabLegacy = { ...listing(203, 'Legacy Wanted', 'wanted', owner, 'closed'), has_legacy_requests: true }
  const tabActive = listing(204, 'Desk Lamp', 'sale', owner, 'active')
  const editSample = {
    ...listing(205, 'Edit Fixture Calculator', 'sale', owner, 'active'),
    condition: 'like_new',
    images: [{ id: 501, url: '/edit-fixture-photo.png', sort_order: 0 }],
  }
  const editBrowse = { ...queuedBrowse, id: 219, listing: editSample, confirmation: true, message: 'Is this available for pickup?' }
  const tabWaiting = { ...queuedBrowse, id: 210, listing: tabSale, message: 'Superseded search' }
  const tabCompleted = { ...browse, id: 211, status: 'completed', listing: tabDonation, message: 'Archived pickup' }
  const tabPending = { ...tabWaiting, id: 212, confirmation: true, listing: tabActive }
  const tabNewRequest = { ...tabPending, id: 214, meeting_at: null, seller_phone: null, campus_location: null }
  const tabHistorical = { ...tabCompleted, id: 213, listing: tabLegacy, status: 'cancelled' }
  const tabIncoming = [
    tabWaiting, tabCompleted, tabPending, tabHistorical,
    ...Array.from({ length: 7 }, (_, index) => ({ ...tabWaiting, id: 220 + index, status: 'rejected' })),
  ]
  const tabSent = { ...outgoingMatch, id: 215, state_version: 4 }
  const tabEarlier = { ...outgoingMatch, id: 216, source_listing: tabLegacy, status: 'completed', allowed_actions: [] }
  const received = transaction(83, 'matched_offer', otherSupply, wanted, requester, owner, ['confirm', 'reject'])
  const sent = transaction(84, 'matched_offer', { ...supply, title: 'Scientific Calculator' }, otherWanted, owner, requester, ['cancel'])
  const previousOffer = { ...received, id: 85, status: 'completed', allowed_actions: [] }
  const laterOffer = { ...received, id: 86, pending_stage: 'awaiting_schedule', allowed_actions: ['reject'] }
  const byId = new Map([incomingMatch, outgoingMatch, received, sent, previousOffer, laterOffer, tabSent, tabEarlier]
    .map((entry) => [entry.id, entry]))
  const workflow = transaction(87, 'matched_offer', listing(113, 'Physics Lab Manual', 'sale', requester),
    listing(114, 'Wanted: Physics Lab Manual', 'wanted'), requester, owner, [])
  const archivedOffer = { ...transaction(227, 'matched_offer', tabDonation, otherWanted, owner, requester, []), status: 'completed' }
  const releasableOffer = {
    ...transaction(228, 'matched_offer', tabSale, listing(115, 'Wanted: Practice Phone', 'wanted', requester, 'reserved'),
      owner, requester, ['release', 'complete']),
    status: 'accepted', state_version: 2, confirmation: true,
    schedule: { meeting_at: browse.meeting_at, campus_location: campus, seller_phone: browse.seller_phone },
  }
  byId.set(releasableOffer.id, releasableOffer)
  const tabSentOffers = [archivedOffer, releasableOffer, ...Array.from({ length: 8 }, (_, index) => ({
    ...archivedOffer, id: 229 + index, source_listing: tabSale, status: 'rejected',
  }))]
  const secondPhone = { ...listing(300, 'History Phone'), category: { id: 2, name: 'Electronics' } }
  const catalogPadding = [secondPhone, ...Array.from({ length: 193 }, (_, index) => listing(301 + index, 'Catalog fixture ' + index))]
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
    ['request', 'Matched request received', requestPath + '&transaction=81'],
    ['browse', 'Browse request scheduled', requestPath + '&request=71'],
    ['legacy-browse', 'Previously stored request notification', legacyRequestPath + '?request=71'],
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
    paginateIncoming: false, paginateSent: false, incomingReads: [], historyReads: [], transactionReads: [],
    forcedHistoryCount: null, historyPageSize: null, workflow, workflowWrites,
    tabReads: [], tabCatalogPages: [], tabWrites: [], tabSlowComplete: false, tabFailure: false,
    includeNewRequest: false, listingPaginationFixture: false, editFixture: false, editError: false, edits: [],
  }
  const own = [reserved, wanted, supply, active]
  const electronics = { id: 2, name: 'Electronics' }
  const saved = [listing(701, 'Saved Book'), { ...listing(702, 'Saved Calculator', 'donation'), category: electronics }]
  const paginatedListings = [
    ...Array.from({ length: 22 }, (_, index) => listing(800 + index, index < 7 ? 'Selected item ' + index : 'Other item ' + index)),
    listing(822, 'Closed history item', 'sale', owner, 'closed'),
  ]

  function listingPage(items, params) {
    const page = Number(params.get('page') ?? 1)
    const perPage = Number(params.get('per_page') ?? 10)
    const search = params.get('search')?.toLowerCase()
    const category = params.get('category_id')
    const type = params.get('listing_type')
    const filtered = items.filter(item => (!search || item.title.toLowerCase().includes(search))
      && (!category || String(item.category.id) === category) && (!type || item.listing_type === type)
      && (params.get('exclude_closed') !== '1' || item.status !== 'closed'))
    return {
      data: filtered.slice((page - 1) * perPage, page * perPage),
      meta: { current_page: page, per_page: perPage, last_page: Math.max(1, Math.ceil(filtered.length / perPage)), total: filtered.length },
    }
  }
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
          : status === 'accepted'
            ? ['accepted', 'completed'].includes(entry.status)
            : entry.status === status)) &&
      (!id || String(entry.id) === id) &&
      (!term || [entry.message, entry.requester?.name, entry.initiator?.name, entry.listing?.title]
        .some((value) => value?.toLowerCase().includes(term))),
    )
  }

  function pageResponse(entries, params) {
    const page = Number(params.get('page') ?? 1)
    const perPage = state.historyPageSize ?? Number(params.get('per_page') ?? 10)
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
    if (path === '/marketplace/categories') return send(200, { data: [editSample.category, electronics] })
    if (path === '/marketplace/saved-listings') return send(200, listingPage(isOwner ? saved : [], url.searchParams))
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
      if (state.listingPaginationFixture && url.searchParams.get('exclude_closed') === '1') {
        return send(200, listingPage(isOwner ? paginatedListings : [], url.searchParams))
      }
      if (state.editFixture && url.searchParams.get('search') === 'Edit Fixture') {
        const page = Number(url.searchParams.get('page'))
        const items = Array.from({ length: 10 }, (_, index) => listing(600 + index, 'Edit Fixture Item ' + index))
        return send(200, {
          data: page === 2 ? [items[0], editSample, ...items.slice(1, 4)] : items,
          meta: { current_page: page, last_page: 2, per_page: 10, total: 15 },
        })
      }
      if (url.searchParams.get('per_page') === '100') {
        const page = Number(url.searchParams.get('page'))
        state.tabCatalogPages.push(page)
        const catalog = isOwner
          ? [...own, tabSale, tabActive, ...catalogPadding, tabDonation, tabLegacy, workflow.target_listing, ...(state.editFixture ? [editSample] : [])]
          : account === 'other' ? [workflow.source_listing] : []
        return send(200, {
          data: catalog.slice((page - 1) * 100, page * 100),
          meta: { current_page: page, last_page: Math.max(1, Math.ceil(catalog.length / 100)), per_page: 100 },
        })
      }
      return send(200, listingPage(isOwner ? own : [], url.searchParams))
    }
    if (path === '/campus/locations/active') return send(200, { data: [campus] })
    const tabListingId = /^\/marketplace\/listings\/(20[1-5])\/requests$/.exec(path)?.[1]
    if (tabListingId || (path === '/marketplace/my-requests' && url.searchParams.get('box') === 'incoming')) {
      if (!isOwner) return send(403, {})
      const params = url.searchParams
      const search = params.get('search')
      state.tabReads.push({ path, page: Number(params.get('page')), status: params.get('status'), search })
      if (search === 'Superseded search') {
        await delay(500)
        state.tabSlowComplete = true
      }
      if (state.tabFailure && search === 'Temporary error') return send(503, {})
      const rows = [...tabIncoming, ...(state.includeNewRequest ? [tabNewRequest] : []), ...(state.editFixture ? [editBrowse] : [])]
      const entries = tabListingId ? rows.filter((row) => String(row.listing.id) === tabListingId) : rows
      return send(200, pageResponse(entries, params))
    }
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
      if (isOwner && params.get('box') === 'outgoing' && params.get('intent') === 'matched_request') {
        const source = params.get('source_listing_id')
        state.tabReads.push({ path, page, source, status: params.get('status'), search: params.get('search') })
        if (source && ![wanted, tabLegacy].some((item) => String(item.id) === source)) return send(404, {})
        const entries = [tabSent, tabEarlier].filter((row) => !source || String(row.source_listing.id) === source)
        return send(200, pageResponse(entries, params))
      }
      const box = params.get('box')
      const sourceListingId = params.get('source_listing_id')
      const targetListingId = params.get('target_listing_id')
      let offers = []
      if (isOwner) {
        const earlierOffers = state.paginateSent && sourceListingId === '104'
          ? Array.from({ length: 12 }, (_, index) => ({ ...sent, id: 450 + index, status: 'rejected', allowed_actions: [] }))
          : []
        offers = box === 'outgoing' ? [...earlierOffers, sent, ...tabSentOffers] : [received, previousOffer, laterOffer, workflowOffer(account)]
      } else if (account === 'other' && box === 'outgoing') {
        offers = [workflowOffer(account)]
      }
      const entries = offers.filter((row) =>
        (!sourceListingId || String(row.source_listing.id) === sourceListingId)
        && (!targetListingId || String(row.target_listing.id) === targetListingId))
      state.transactionReads.push({
        page,
        perPage: Number(params.get('per_page') ?? 0),
        status: params.get('status'),
        search: params.get('search'),
        box, sourceListingId, targetListingId, intent: params.get('intent'),
      })
      return send(200, pageResponse(entries, params))
    }
    const confirmBrowse = /^\/marketplace\/requests\/74\/confirm$/.exec(path)
    if (confirmBrowse && request.method === 'PATCH') {
      if (account !== 'other') return send(403, { code: 'action_forbidden' })
      updatedBrowse.confirmation = true
      return send(200, { data: updatedBrowse })
    }
    if (isOwner && request.method === 'PATCH' && path === '/marketplace/transactions/215/cancel') {
      const payload = await readPayload(request)
      if (payload.expected_state_version !== tabSent.state_version) return send(409, { code: 'stale_transaction' })
      state.tabWrites.push({ path, payload })
      tabSent.status = 'cancelled'
      tabSent.allowed_actions = []
      tabSent.state_version++
      return send(200, { data: tabSent })
    }
    if (isOwner && request.method === 'PATCH' && path === '/marketplace/requests/212/status') {
      const payload = await readPayload(request)
      state.tabWrites.push({ path, payload })
      tabPending.status = payload.status
      return send(200, { data: tabPending })
    }
    if (isOwner && state.includeNewRequest && request.method === 'POST' && path === '/marketplace/requests/214/accept') {
      const payload = await readPayload(request)
      if (tabNewRequest.status !== 'pending' || payload.campus_location_id !== campus.id) return send(409, {})
      state.tabWrites.push({ path, payload })
      Object.assign(tabNewRequest, {
        status: 'accepted', seller_phone: payload.seller_phone, seller_message: payload.seller_message,
        meeting_at: payload.meeting_at, campus_location: campus, state_version: tabNewRequest.state_version + 1,
      })
      tabActive.status = 'reserved'
      return send(200, { data: tabNewRequest })
    }
    if (isOwner && state.includeNewRequest && request.method === 'PATCH' && path === '/marketplace/listings/204/complete') {
      const payload = await readPayload(request)
      if (payload.listing_request_id !== tabNewRequest.id || payload.expected_state_version !== tabNewRequest.state_version) {
        return send(409, { code: 'stale_transaction' })
      }
      state.tabWrites.push({ path, payload })
      tabNewRequest.status = 'completed'
      tabActive.status = 'sold'
      return send(200, { data: tabActive })
    }
    if (isOwner && request.method === 'PATCH' && path === '/marketplace/transactions/86/reject') {
      const payload = await readPayload(request)
      if (!laterOffer.allowed_actions.includes('reject') || payload.expected_state_version !== laterOffer.state_version) {
        return send(409, { code: 'stale_transaction' })
      }
      state.tabWrites.push({ path, payload })
      laterOffer.status = 'rejected'
      laterOffer.allowed_actions = []
      laterOffer.state_version++
      return send(200, { data: laterOffer })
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
    const matchedAction = /^\/marketplace\/transactions\/(81|84|228)\/(release|complete)$/.exec(path)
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
      const item = [...own, tabSale, tabDonation, editSample].find(({ id }) => id === Number(listingDetail[1]))
      if (!item) return send(404, {})
      if (request.method === 'POST' && item === editSample && isOwner) {
        const chunks = []
        for await (const chunk of request) chunks.push(chunk)
        const body = Buffer.concat(chunks).toString()
        const field = (name) => body.split('name="' + name + '"\r\n\r\n')[1]?.split('\r\n')[0]
        state.edits.push({
          title: field('title'), method: field('_method'), type: field('listing_type'),
          removed: field('removed_image_ids[]'), uploaded: body.includes('name="images[]"; filename="new-photo.png"'),
        })
        if (state.editError) return send(422, { errors: { title: ['This title was rejected by the server.'] } })
        editSample.title = field('title')
        editSample.terms_version++
        editSample.images = []
        editBrowse.confirmation = false
        editBrowse.state_version++
        return send(200, { data: editSample })
      }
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
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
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
  const closeItemLabel = baseline ? 'Close Listing' : 'Close Item'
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
  const rowNumbers = () => evaluate("[...document.querySelectorAll('.requests-table tbody tr')].map(row => Number(row.cells[0].textContent))")
  async function openIncomingManually() {
    await go(requestPath)
    await waitText('.history-heading h2', 'Incoming Requests')
  }
  const sentRequestsTitle = baseline ? 'Request History' : 'Sent Requests'
  const workspaces = [
    ['/my-requests', sentRequestsTitle, 'Organic Chemistry Textbook', 'request-history'],
    [requestPath, 'Incoming Requests', 'Dana Chen', 'incoming-requests'],
    [receivedPath, 'Offers', 'Lab Coat, Size M', 'received-offers'],
    [sentPath, 'Offers', baseline ? 'Wanted: Calculator' : 'Scientific Calculator', 'sent-offers'],
  ]

  await tab.resize(1440, 900)
  await tab.navigate(origin + '/login')
  await until(() => evaluate('location.pathname === "/login" && !!document.querySelector("form")'), 'Login did not load')
  await evaluate('localStorage.setItem("campusbridge_token", "owner")')
  await tab.navigate(origin + '/my-requests')
  await waitText('h1', sentRequestsTitle)

  if (!baseline) {
    await t.test('Marketplace sidebar labels match the page headings at the existing URLs', async () => {
      const expected = [
        ['/marketplace', 'Explore Marketplace', 'Explore Marketplace'],
        ['/seller/requests', 'My Posts', 'Manage My Posts'],
        ['/marketplace/matched-items', 'Find Matches', 'Find Matches'],
        ['/my-requests', 'Sent Requests', 'Sent Requests'],
        ['/marketplace/saved', 'Saved Posts', 'Saved Posts'],
      ]
      const links = await evaluate(`(() => {
        const group = [...document.querySelectorAll('#sidebar section')].find(
          section => section.querySelector('.side-label')?.textContent.trim() === 'MARKETPLACE',
        )
        return [...group.querySelectorAll('a')].map(link => [link.pathname, link.querySelector('.nav-text').textContent.trim()])
      })()`)
      assert.deepEqual(links, expected.map(([path, label]) => [path, label]))
      for (const [path, , heading] of expected) {
        await go(path)
        await waitText('h1', heading)
      }
    })
  }

  const presentations = []
  const statusStyles = new Map()
  const headers = ['No.', 'Listing', 'Student', 'Message', 'Type', 'Price', 'Status', 'Date', 'Actions']
  const filterLabels = ['All statuses', 'Pending', 'Accepted', 'Completed', 'Rejected', 'Cancelled']
  const firstRows = [
    ['my-browse-request-74', 'Linear Algebra Textbook — Revised', 'Browse Request', 'Alex Lin', 'Sale', '12,500 MMK', 'Waiting'],
    ['browse-request-71', 'Linear Algebra Textbook', 'Browse Request', 'Dana Chen', 'Sale', '12,000 MMK', 'Accepted'],
    ['transaction-83', 'Lab Coat, Size M', 'Matched Offer', 'Dana Chen', 'Sale', '13,500.25 MMK', 'Pending'],
    ['transaction-84', 'Scientific Calculator', 'Matched Offer', 'Dana Chen', 'Donation', 'Free', 'Pending'],
  ]
  for (const [index, [path, title, record, screenshot]] of workspaces.entries()) {
    await go(path)
    await waitText('h1, .history-heading h2', title)
    await waitText('.requests-table', record)
    await capture(screenshot)
    if (!baseline) {
      assert.deepEqual(await evaluate("[...document.querySelectorAll('.requests-table th')].map(cell => cell.textContent.trim())"), headers)
      assert.equal(await evaluate("Boolean(document.querySelector('.history-more-trigger, .history-more-menu'))"), false)
      assert.deepEqual(await evaluate("[...document.querySelectorAll('.history-toolbar select option')].map(option => option.textContent.trim())"), filterLabels)
      const row = await evaluate(`(() => {
        const row = document.querySelector('.requests-table tbody tr')
        const text = (selector) => row.querySelector(selector).textContent.trim()
        return [row.id, text('.listing-title-link'), text('.request-origin'), text('.student-name'), text('.listing-type-badge'),
          text('.price-cell'), text('.history-status'), text('time')]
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

      presentations.push(await evaluate(`['.history-search', '.history-toolbar select', '.requests-table th', '.requests-table td',
        '.history-action'].map(selector => {
        const style = getComputedStyle(document.querySelector(selector))
        return [style.fontSize, style.fontWeight, style.padding, style.borderRadius]
      })`))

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
  await openNotification('/notifications', 'Browse request scheduled', requestPath + '&request=71')
  await waitText('#browse-request-71', 'Mark as Done')
  assert.deepEqual(await browseActions(), manualBrowseActions)
  assert.deepEqual(await historyView(), manualHistory)
  await assertPlainRows()
  assert.equal(await evaluate("new URLSearchParams(location.search).get('request')"), '71')

  for (const [path, label, inbox, title, destination, actions] of [
    [requestPath, 'View Request', '/notifications/marketplace', 'Matched request received', requestPath + '&transaction=81', ['Schedule meeting', 'Decline']],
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
  assert.equal(await evaluate("Boolean(document.querySelector('[role=dialog] a[href^=\"tel:\"]'))"), false)
  assert.deepEqual(await evaluate("[...document.querySelectorAll('[role=dialog] .review-action-buttons button')].map(button => button.textContent.trim())"), ['Cancel', 'Confirm'])
  await capture('requester-review-dialog')
  await evaluate("document.querySelector('.modal-body .review-action-buttons button:last-child').focus()")
  await tab.pressKey('Tab', 9)
  assert.equal(await evaluate("document.activeElement?.getAttribute('aria-label')"), 'Close modal')
  await tab.pressKey('Escape', 27)
  assert.equal(await evaluate("Boolean(document.querySelector('[role=dialog] .review-action-buttons'))"), true)
  await closeModal()
  await until(() => evaluate("document.activeElement?.matches('#my-browse-request-74 .history-action')"), 'The transaction dialog did not restore focus')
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
  assert.deepEqual(await evaluate("[...document.querySelectorAll('.requests-table tbody tr')].map(row => row.id)"), ['transaction-83', 'transaction-86'])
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
  assert.equal(await evaluate('(' + button(closeItemLabel) + ').disabled'), true)
  await go(requestPath)
  await click('Release Schedule', '#browse-request-71')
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
  const scheduledButtons = (id) => evaluate(`[...document.querySelectorAll('#transaction-${id} .history-actions > button')].map(button => [button.textContent.trim(), button.disabled])`)
  for (const [entry, path, title] of [
    [state.incomingMatch, requestPath, 'Matched request received'],
    [state.sent, sentPath, 'Offer terms confirmed'],
  ]) {
    const expected = [['Release Schedule', false], ['Mark as Done', false]]
    await go(path)
    await waitText('#transaction-' + entry.id, entry === state.incomingMatch ? 'View Request' : 'View Offer')
    scheduleMatched(entry, ['release', 'complete'])
    if (entry === state.sent) {
      state.paginateSent = true
      await evaluate(`import('/src/services/queryClient.ts').then(({queryClient}) =>
        queryClient.removeQueries({ queryKey: ['marketplace', 'transactions'] }))`)
    }
    await openNotification('/notifications', title, path + (path.includes('?') ? '&' : '?') + 'transaction=' + entry.id)
    await until(() => evaluate(`(() => {
      const button = document.querySelector('#transaction-${entry.id} .history-actions button')
      const rect = button?.getBoundingClientRect()
      return !!rect && rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight
        && !document.querySelector('[role=dialog]') && document.documentElement.scrollWidth === innerWidth
    })()`), 'Notification did not reveal the table controls at a narrow viewport')
    assert.deepEqual(await scheduledButtons(entry.id), expected)
    if (entry === state.sent) {
      await waitText('.history-pagination', 'Showing 11–13 of 13 offers')
      state.paginateSent = false
    }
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
    && !await has('.listing-grid', 'Scientific Calculator (current listing)'), 'My Posts did not refresh after matched completion')

  await go('/marketplace/105')
  if (!baseline) {
    await waitText('.seller-label', 'Posted by')
    await waitText('.listing-meta', 'Like New')
    await waitText('.main-image [role=img]', 'Campus community')
    assert.equal(await evaluate('getComputedStyle(' + button('Edit Listing') + ').color'), 'rgb(100, 39, 212)')
  }
  await click(closeItemLabel)
  await click(baseline ? 'Close listing' : 'Close item', 'dialog[open]')
  await until(() => evaluate('(' + button(closeItemLabel) + ')?.disabled'), 'Closed detail action remained enabled')
  assert.deepEqual(state.closeRequests, [105])
  if (!baseline) {
    assert.equal(await evaluate('getComputedStyle(' + button(closeItemLabel) + ').color'), 'rgb(88, 82, 102)')
    assert.equal(await evaluate('getComputedStyle(' + button(closeItemLabel) + ').opacity'), '1')
  }

  state.paginateIncoming = true
  const clearIncomingCache = () => evaluate(`import('/src/services/queryClient.ts').then(({queryClient}) =>
    queryClient.removeQueries({ queryKey: ['marketplace', 'listing-requests', 101] }))`)
  await clearIncomingCache()
  await openIncomingManually()
  await until(() => evaluate("Boolean(document.querySelector('#browse-request-90'))"), 'Page one rows did not load')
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
  await tab.resize(1440, 530)
  await openNotification('/notifications', 'Previously stored request notification', requestPath + '&request=71')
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
  await tab.resize(1440, 900)

  await t.test('buyer and provider keep plain rows through offer confirmation, scheduling, and completion', async () => {
    const sentTab = '/seller/requests?tab=offers&direction=sent&item=113'
    const receivedTab = '/seller/requests?tab=offers&direction=received&item=114'
    const providerDir = await mkdtemp(join(directory, 'provider-'))
    const provider = await openBrowser(providerDir, cleanup)
    await provider.navigate(origin + '/login')
    await until(() => provider.evaluate('Boolean(document.querySelector("form"))'), 'Provider login did not load')
    await provider.evaluate('localStorage.setItem("campusbridge_token", "other")')
    await provider.navigate(origin + sentTab)

    const offerRow = '#transaction-87'
    const badge = offerRow + ' .history-status'
    const rowActions = (browser) => browser.evaluate(`[...document.querySelectorAll('${offerRow} .history-actions > button')]
      .map(button => button.textContent.trim())`)
    const statusColor = (browser) => browser.evaluate(`getComputedStyle(document.querySelector('${badge}')).color`)
    const filterStatus = (browser, status) => setField('.history-toolbar select[aria-label="Status"]', status, 'change', browser)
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
    await closeModal()
    await go(receivedTab)
    await click('View Offer', offerRow)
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
    await go(sentTab, provider)
    await click('View Offer', offerRow, provider)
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
    await go(receivedTab)
    await waitText(badge, 'Accepted')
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
      const beforeFilter = state.transactionReads.length
      await filterStatus(browser, 'accepted')
      await until(() => state.transactionReads.slice(beforeFilter).some(({ status }) => status === 'accepted'),
        'The Accepted filter did not request refreshed history')
      await waitText(badge, 'Completed', browser)
      await filterStatus(browser, 'completed')
      await waitText(badge, 'Completed', browser)
    }
    assert.deepEqual(provider.dialogs, [])
  })

  await evaluate("import('/src/modules/auth/authToken.ts').then(({saveToken}) => saveToken('other'))")
  await go(receivedPath + '&transaction=83')
  await waitText('.marketplace-history [role=alert]', 'Could not load offers')
  assert.equal(await evaluate("Boolean(document.querySelector('[role=dialog]'))"), false)
  await go(requestPath + '&request=71')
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
    for (const count of [0, 1, 3, 10, 11, 21, 61]) {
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
      const initialRange = `Showing 1–${expectedRows} of ${count} ${label}`
      assert.equal(await has('.history-pagination', initialRange), true)
      assert.deepEqual(await rowNumbers(), Array.from({ length: expectedRows }, (_, index) => index + 1))
      if (count === 1) {
        assert.equal(await evaluate(`document.querySelector('.history-pagination .pagination-buttons button[aria-label="Previous page"]').disabled`), true)
        assert.equal(await evaluate(`document.querySelector('.history-pagination .pagination-buttons button[aria-label="Next page"]').disabled`), true)
      }

      if (count === 11) {
        await capture('numbered-' + name + '-page-one')
        await click('2', '.history-pagination')
        await until(() => has('.history-pagination', `Showing 11–11 of 11 ${label}`), 'Page two range did not update')
        assert.deepEqual(await rowNumbers(), [11])
        await capture('numbered-' + name + '-page-two')
        assert.equal(
          state.historyReads.some(({ page, perPage }) => page === 2 && perPage === 10)
            || state.transactionReads.some(({ page, perPage }) => page === 2 && perPage === 10),
          true,
        )
        await evaluate(`document.querySelector('.history-pagination button[aria-label="Previous page"]').click()`)
        await until(() => has('.history-pagination', 'Showing 1–10 of 11 ' + label), 'Previous page did not return to page one')
        await click('2', '.history-pagination')
        await until(() => has('.history-pagination', `Showing 11–11 of 11 ${label}`), 'Could not return to page two before filtering')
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
        await until(() => has('.history-pagination', `Showing 1–10 of 11 ${label}`), 'Clearing filters did not restore page one')
      } else if (count === 21) {
        await click('2', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 11–20 of 21 ' + label), 'Page two range did not update')
        assert.deepEqual(await rowNumbers(), [11, 12, 13, 14, 15, 16, 17, 18, 19, 20])
        await click('3', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 21–21 of 21 ' + label), 'Direct last-page selection failed')
        assert.deepEqual(await rowNumbers(), [21])
        await evaluate(`document.querySelector('.history-pagination button[aria-label="Next page"]').click()`)
        await until(() => evaluate("document.querySelector('.history-pagination .pagination-buttons button[aria-label=\"Next page\"]').disabled"), 'Last-page Next button was not disabled')
      } else if (count === 61) {
        assert.equal(await evaluate("document.querySelectorAll('.history-pagination .pagination-buttons button:not([aria-label])').length"), 5)
        await click('5', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 41–50 of 61 ' + label), 'Page five selection failed')
        await click('7', '.history-pagination')
        await until(() => has('.history-pagination', 'Showing 61–61 of 61 ' + label), 'Last page selection failed')
        assert.equal(await evaluate("document.querySelectorAll('.history-pagination .pagination-buttons button:not([aria-label])').length"), 5)
        await evaluate(`document.querySelector('.history-pagination button[aria-label="Next page"]').click()`)
        await until(() => evaluate("document.querySelector('.history-pagination .pagination-buttons button[aria-label=\"Next page\"]').disabled"), 'Last-page Next button was not disabled')
      }
    }
  }

  await t.test('History row numbers use the page size returned by the server', async () => {
    state.historyPageSize = 4
    state.forcedHistoryCount = 11
    try {
      await go('/marketplace')
      await clearHistoryCaches()
      await go('/my-requests')
      await waitText('.history-pagination', 'Showing 1–4 of 11 requests')
      assert.deepEqual(await rowNumbers(), [1, 2, 3, 4])
      await click('2', '.history-pagination')
      await waitText('.history-pagination', 'Showing 5–8 of 11 requests')
      assert.deepEqual(await rowNumbers(), [5, 6, 7, 8])
    } finally {
      state.historyPageSize = null
      state.forcedHistoryCount = null
      await clearHistoryCaches()
    }
  })

  const waitDirection = (label) => until(() => evaluate(`document.querySelector('.history-directions [aria-pressed=true]')?.getAttribute('aria-label') === ${JSON.stringify(label)}`),
    'Direction did not change to ' + label)

  const itemTrigger = '.history-item-trigger'
  const itemInput = '.history-item-popup input'
  const itemChoices = '.history-item-popup [role=option]'
  const selectedItem = () => evaluate("new URLSearchParams(location.search).get('item') ?? ''")
  const triggerText = () => evaluate("document.querySelector('.history-item-trigger')?.innerText.replace(/\\s+/g, ' ').trim()")
  const pickerOptions = () => evaluate(`[...document.querySelectorAll('${itemChoices}')].map(node => node.innerText.replace(/\\s+/g, ' ').trim())`)
  async function openPicker() {
    await evaluate(`document.querySelector('${itemTrigger}').click()`)
    await until(() => evaluate(`document.activeElement?.matches('${itemInput}')`), 'Item picker search did not get focus')
  }
  async function chooseItem(text) {
    await evaluate(`[...document.querySelectorAll('${itemChoices}')].find(node => node.innerText.includes(${JSON.stringify(text)})).click()`)
    await until(() => evaluate(`!document.querySelector('${itemInput}')`), 'Item picker stayed open after selection')
  }
  const historyPhoneOptions = [
    'All My Items',
    'History Phone · Sale Textbooks · reserved · 2 Nov 2026',
    'History Phone · Sale Electronics · pending · 2 Nov 2026',
    'History Phone · Donation',
  ]

  await t.test('Incoming Requests keeps scoped history, original actions and the item picker', async () => {
    state.forcedHistoryCount = null
    const path = '/seller/requests?tab=requests'
    const historySearch = '.history-search input'
    const historyStatus = '.history-toolbar select[aria-label="Status"]'
    const tabRows = () => evaluate("[...document.querySelectorAll('.requests-table tbody tr')].map(row => row.id)")

    await go(path)
    await waitText('.history-heading h2', 'Incoming Requests')
    assert.equal(await evaluate("Boolean(document.querySelector('.history-directions'))"), false)
    await waitText('#browse-request-210 .history-status', 'Waiting')
    await waitText('#browse-request-210 .listing-title-link', 'History Phone')
    assert.equal(await evaluate("document.querySelectorAll('#browse-request-210 .history-actions button').length"), 0)
    await until(() => state.tabCatalogPages.includes(2), 'The item picker did not load a later owned-listings page')
    assert.ok(state.tabReads.some(({ path, page }) => path === '/marketplace/my-requests' && page === 1))
    await click('2', '.history-pagination')
    await waitText('#browse-request-226', 'Rejected')
    await setField(historyStatus, 'pending', 'change')
    await waitText('#browse-request-210 .history-status', 'Waiting')
    assert.deepEqual(await tabRows(), ['browse-request-210', 'browse-request-212'])
    assert.equal(state.tabReads.at(-1)?.page, 1)

    assert.deepEqual(await evaluate("[...document.querySelectorAll('#browse-request-212 .history-actions > button')].map(button => button.textContent.trim())"),
      ['Accept & Schedule', 'Reject'])
    await click('Reject', '#browse-request-212')
    await click('Reject request', '.confirm-dialog[open]')
    await until(async () => (await tabRows()).join() === 'browse-request-210', 'Reject did not refresh the pending history')
    assert.equal(state.tabWrites[0]?.payload.status, 'rejected')
    await setField(historyStatus, 'accepted', 'change')
    await waitText('#browse-request-211 .history-status', 'Completed')
    assert.deepEqual(await tabRows(), ['browse-request-211'])
    await click('Clear filters', '.marketplace-history')

    await setField(historySearch, 'Superseded search')
    await until(() => state.tabReads.some(({ search }) => search === 'Superseded search'), 'The slow search did not start')
    await waitText('.marketplace-history [role="status"]', 'Loading requests')
    await setField(historySearch, 'Archived pickup')
    await waitText('#browse-request-211 .history-status', 'Completed')
    await waitText('#browse-request-211 .message-cell', 'Archived pickup')
    assert.deepEqual(await evaluate("[...document.querySelectorAll('.requests-table th')].map(cell => cell.textContent.trim())"), headers)
    assert.equal(await evaluate("document.querySelectorAll('#browse-request-211 .actions-column button').length"), 0)
    await until(() => state.tabSlowComplete, 'The older search did not finish in the fixture')
    assert.deepEqual(await tabRows(), ['browse-request-211', 'browse-request-213'])

    state.tabFailure = true
    await setField(historySearch, 'Temporary error')
    await waitText('.marketplace-history [role="alert"]', 'Could not load requests')
    state.tabFailure = false
    await click('Try again', '.marketplace-history')
    await waitText('.marketplace-history', 'No matching requests')
    await click('Clear filters', '.marketplace-history')

    await openPicker()
    assert.ok((await pickerOptions()).includes('Legacy Wanted · Wanted'), 'Legacy Wanted listing was missing from Incoming')
    await setField(itemInput, 'history phone')
    assert.deepEqual(await pickerOptions(), historyPhoneOptions)
    assert.ok((await pickerOptions()).every(label => !/#\d+/.test(label)), 'Picker options exposed listing IDs')
    await tab.pressKey('ArrowDown', 40)
    await tab.pressKey('ArrowDown', 40)
    await tab.pressKey('Enter', 13)
    await until(() => state.tabReads.at(-1)?.path === '/marketplace/listings/202/requests', 'Archived item history did not use its listing endpoint')
    await waitText('#browse-request-211 .listing-title-link', 'History Phone')
    assert.deepEqual(await tabRows(), ['browse-request-211'])
    assert.equal(await evaluate("new URLSearchParams(location.search).get('item')"), '202')

  })

  await t.test('Obsolete sent request tab URLs open Sent Requests with authorized filters and notification context', async () => {
    await go('/seller/requests?tab=requests&direction=sent&item=103&status=pending&search=library&page=1&transaction=215')
    await until(() => evaluate(`(() => {
      const query = new URLSearchParams(location.search)
      return location.pathname === '/my-requests' && query.get('item') === '103' && query.get('status') === 'pending'
        && query.get('search') === 'library' && query.get('page') === '1' && query.get('transaction') === '215'
        && !query.has('tab') && !query.has('direction')
    })()`), 'Sent Requests did not redirect with the legacy scope and notification')
    await until(() => state.tabReads.some(({ source, status, search, page }) =>
      source === '103' && status === 'pending' && search === 'library' && page === 1), 'Redirect did not apply the scoped history query')
    await waitText('#transaction-215 .listing-title-link', 'Lab Coat, Size M')
    assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 1)
    await click('Cancel transaction', '[role=dialog]')
    await click('Confirm action', '[role=dialog]')
    await waitText('[role=dialog]', 'Transaction updated.')
    assert.deepEqual(state.tabWrites.at(-1), {
      path: '/marketplace/transactions/215/cancel', payload: { expected_state_version: 4 },
    })
    await closeModal()
    assert.equal(await evaluate("new URLSearchParams(location.search).get('transaction')"), null)
    await waitText('.marketplace-history', 'No matching requests')
    await click('Clear filters', '.marketplace-history')
    await waitText('#my-browse-request-72', 'Organic Chemistry Textbook')
    await waitText('#transaction-82', 'Lab Coat, Size M')
    assert.equal(await evaluate("new URLSearchParams(location.search).has('item')"), false)

    await go('/seller/requests?tab=requests&direction=sent&item=99999&status=invalid&transaction=bad')
    await waitText('.marketplace-history [role=alert]', 'Could not load requests')
    assert.equal(await evaluate("location.pathname + location.search"), '/my-requests?item=99999')
    assert.equal(await evaluate("document.querySelectorAll('.requests-table tbody tr').length"), 0)
  })

  await t.test('My Posts offers keep their direction and item scope across history navigation', async () => {
    const requestPath = '/seller/requests?tab=requests&direction=incoming&item=203'
    const offersPath = '/seller/requests?tab=offers'
    const currentScope = async () => [await evaluate(`document.querySelector('.history-directions [aria-pressed="true"]')?.dataset.direction`), await selectedItem()]
    const waitForScope = (direction, id) => until(async () => (await currentScope()).join(':') === direction + ':' + id,
      'Offer direction or item selection did not match history')

    await go(requestPath)
    await waitText('#browse-request-213 .listing-title-link', 'Legacy Wanted')
    await click('Offers', '.listing-tabs')
    await waitDirection('Sent Offers')
    await waitForScope('sent', '')
    assert.ok(state.transactionReads.some(({ box, intent, sourceListingId }) =>
      box === 'outgoing' && intent === 'matched_offer' && sourceListingId === null))
    await waitText('.history-pagination', 'Showing 1–10 of 11 offers')
    await click('2', '.history-pagination')
    await waitText('#transaction-236 .history-status', 'Rejected')
    assert.equal(state.transactionReads.at(-1)?.page, 2)

    await openPicker()
    await setField(itemInput, 'history phone')
    assert.ok(state.tabCatalogPages.includes(3), 'The item picker did not read the third API page')
    assert.deepEqual(await pickerOptions(), historyPhoneOptions)
    await chooseItem('History Phone · Donation')
    await waitText('#transaction-227 .listing-title-link', 'History Phone')
    await waitText('#transaction-227 .listing-title-link[href="/marketplace/110"]', 'Wanted: Calculator')
    assert.equal(state.transactionReads.at(-1)?.sourceListingId, '202')
    assert.equal(state.transactionReads.at(-1)?.targetListingId, null)
    assert.equal(state.transactionReads.at(-1)?.page, 1)

    await click('Received', '.history-directions')
    await waitDirection('Received Offers')
    await waitForScope('received', '')
    assert.equal(await evaluate("new URLSearchParams(location.search).get('item')"), null)
    await openPicker()
    assert.deepEqual(await pickerOptions(), ['All My Items', 'Wanted: Lab Coat · Wanted', 'Legacy Wanted · Wanted', 'Wanted: Physics Lab Manual · Wanted'])
    await chooseItem('Wanted: Physics Lab Manual')
    await waitText('#transaction-87 .request-origin', 'Wanted: Physics Lab Manual')
    await waitText('#transaction-87 .listing-title-link[href="/marketplace/113"]', 'Physics Lab Manual')
    assert.equal(state.transactionReads.at(-1)?.box, 'incoming')
    assert.equal(state.transactionReads.at(-1)?.targetListingId, '114')
    assert.equal(state.transactionReads.at(-1)?.sourceListingId, null)

    await evaluate('history.back()')
    await waitForScope('received', '')
    await evaluate('history.back()')
    await waitForScope('sent', '202')
    await waitText('#transaction-227', 'History Phone')
    await evaluate('history.forward()')
    await waitForScope('received', '')
    await evaluate('history.forward()')
    await waitForScope('received', '114')

    await click('Incoming Requests', '.listing-tabs')
    await waitText('.history-heading h2', 'Incoming Requests')
    await waitText('#browse-request-213 .listing-title-link', 'Legacy Wanted')
    assert.equal(await evaluate('location.pathname + location.search'), requestPath)
    await click('Offers', '.listing-tabs')
    await waitForScope('received', '114')
    await evaluate('window.offerReloadMarker = true')
    await tab.navigate(origin + offersPath + '&direction=received&item=114')
    await until(() => evaluate('window.offerReloadMarker === undefined'), 'The offer route did not reload')
    await waitForScope('received', '114')
    await waitText('#transaction-87 .history-status', 'Completed')

    await click('Sent', '.history-directions')
    await waitForScope('sent', '')
    await openPicker()
    await setField(itemInput, 'history phone')
    await chooseItem('Textbooks · reserved')
    await waitForScope('sent', '201')
    await waitText('#transaction-228 .message-cell', 'Can we meet at the library?')
    assert.equal(await has('#transaction-228 .price-cell', '12,000 MMK'), true)
    assert.deepEqual(await evaluate("[...document.querySelectorAll('#transaction-228 .history-actions > button')].map(node => node.textContent.trim())"),
      ['Release Schedule', 'Mark as Done'])
    await click('Release Schedule', '#transaction-228')
    await click('Release schedule', '.confirm-dialog[open]')
    await waitText('#transaction-228 .history-status', 'Rejected')
    assert.deepEqual(state.matchedWrites.at(-1), {
      id: 228, action: 'release', payload: { expected_state_version: 2 },
    })
    await until(async () => (await triggerText()).includes('Sale Textbooks · pending'),
      'Releasing the offer did not refresh the listing picker')
  })

  await t.test('Listing Details returns to the originating history filters and page', async () => {
    const path = '/seller/requests?tab=offers&direction=sent&item=201'
    const status = '.history-toolbar select[aria-label="Status"]'
    const search = '.history-search input'
    state.forcedHistoryCount = 24
    try {
      await go(path)
      await waitDirection('Sent Offers')
      await setField(search, 'Can we meet')
      await setField(status, 'rejected', 'change')
      await click('2', '.history-pagination')
      await until(() => state.transactionReads.some(({ page, search, status, sourceListingId }) =>
        page === 2 && search === 'Can we meet' && status === 'rejected' && sourceListingId === '201'), 'Filtered page two was not requested')
      await waitText('.requests-table tbody', 'History Phone')
      await waitText('.history-pagination', 'Showing 11–20 of 24 offers')
      assert.deepEqual(await rowNumbers(), [11, 12, 13, 14, 15, 16, 17, 18, 19, 20])

      await evaluate("document.querySelector('.listing-title-link[href=\"/marketplace/201\"]').click()")
      await waitText('.detail-page h1', 'History Phone')
      await click('Back to My Posts', '.detail-page')
      await until(() => evaluate('location.pathname + location.search === ' + JSON.stringify(path)), 'Back did not return to the originating tab')
      const readFilters = () => evaluate(`[
        document.querySelector('${search}')?.value,
        document.querySelector('${status}')?.value,
        document.querySelector('.history-pagination [aria-current="page"]')?.textContent.trim()
      ]`)
      await until(async () => (await readFilters()).join(':') === 'Can we meet:rejected:2', 'Back did not restore the history filters and page')

      await evaluate('history.forward()')
      await waitText('.detail-page h1', 'History Phone')
      await evaluate('history.back()')
      await until(async () => (await readFilters()).join(':') === 'Can we meet:rejected:2', 'Browser Back did not restore the history filters and page')
    } finally {
      state.forcedHistoryCount = null
    }
  })

  await t.test('Original Browse scheduling, completion and matched decline remain available', async () => {
    state.includeNewRequest = true
    try {
      await go('/seller/requests?tab=requests&direction=incoming&item=204')
      const row = '#browse-request-214'
      await click('Accept & Schedule', row)
      await waitText('[role=dialog] h2', 'Schedule Meeting')
      await until(() => evaluate("Boolean(document.querySelector('#campus-location option[value=\"1\"]'))"), 'Campus locations did not load')
      const tomorrowInYangon = new Date(Date.now() + 30.5 * 3_600_000).toISOString()
      await setField('#seller-phone', '0900000000')
      await setField('#campus-location', '1', 'change')
      await setField('#seller-message', 'Pickup at the main entrance')
      await setField('#meeting-date', tomorrowInYangon.slice(0, 10))
      await setField('#meeting-time', tomorrowInYangon.slice(11, 16))
      await click('Confirm Schedule', '[role=dialog]')
      await waitText(row + ' .history-status', 'Accepted')
      assert.equal(state.tabWrites.at(-1)?.path, '/marketplace/requests/214/accept')
      assert.equal(state.tabWrites.at(-1)?.payload.campus_location_id, 1)
      assert.deepEqual(await evaluate(`[...document.querySelectorAll('${row} .history-actions > button')].map(button => button.textContent.trim())`),
        ['Release Schedule', 'Mark as Done'])
      await click('Mark as Done', row)
      await checkCompletionConfirmation()
      await click('Mark as Done', '.confirm-dialog[open]')
      await waitText(row + ' .history-status', 'Completed')
      assert.deepEqual(state.tabWrites.at(-1), {
        path: '/marketplace/listings/204/complete', payload: { listing_request_id: 214, expected_state_version: 8 },
      })

      await go('/seller/requests?tab=offers&direction=received&item=103')
      await click('View Offer', '#transaction-86')
      await click('Decline', '[role=dialog]')
      await click('Confirm action', '[role=dialog]')
      await waitText('#transaction-86 .history-status', 'Rejected')
      assert.deepEqual(state.tabWrites.at(-1), {
        path: '/marketplace/transactions/86/reject', payload: { expected_state_version: 1 },
      })
      await closeModal()
    } finally {
      state.includeNewRequest = false
    }
  })

  await t.test('Legacy history links select the correct owned item, direction and filters', async () => {
    await go('/marketplace/my-listings/103/requests?view=received-offers&search=library&status=accepted&page=1&transaction=87')
    await until(() => evaluate(`(() => {
      const params = new URLSearchParams(location.search)
      return location.pathname === '/seller/requests' && params.get('tab') === 'offers'
        && params.get('direction') === 'received' && params.get('item') === '103'
        && params.get('search') === 'library' && params.get('status') === 'accepted'
        && params.get('page') === '1' && params.get('transaction') === '87'
    })()`), 'Received offer URL did not preserve its scope and filters')
    await waitText('[role=dialog]', 'This transaction is unavailable in this view.')
    assert.ok(state.transactionReads.some(({ box, intent, targetListingId, status, search }) =>
      box === 'incoming' && intent === 'matched_offer' && targetListingId === '103' && status === 'accepted' && search === 'library'))
    await closeModal()

    await go('/marketplace/my-listings/201/requests?view=sent-offers')
    await until(() => evaluate("location.pathname + location.search === '/seller/requests?tab=offers&direction=sent&item=201'"),
      'Sent offer URL did not use the owned source')
    await waitText('#transaction-228 .listing-title-link', 'History Phone')
    assert.ok(state.transactionReads.some(({ box, intent, sourceListingId }) =>
      box === 'outgoing' && intent === 'matched_offer' && sourceListingId === '201'))

    await go('/marketplace/my-listings/203/requests')
    await waitText('#browse-request-213 .listing-title-link', 'Legacy Wanted')
    assert.equal(await evaluate("location.pathname + location.search"), '/seller/requests?tab=requests&item=203')

    for (const [id, view] of [[103, 'sent-offers'], [201, 'received-offers'], [110, 'sent-offers']]) {
      const reads = state.transactionReads.length
      await go('/marketplace/my-listings/' + id + '/requests?view=' + view)
      await waitText('.marketplace-history [role=alert]', 'Could not load offers')
      assert.equal(await evaluate("new URLSearchParams(location.search).get('item')"), String(id))
      assert.equal(await evaluate("Boolean(document.querySelector('.requests-table, [role=dialog]'))"), false)
      assert.equal(state.transactionReads.length, reads)
    }
    await go('/marketplace/my-listings/201/requests?view=invalid')
    await waitText('[role=alert]', 'Marketplace history link is unavailable')
  })

  await t.test('My Posts has a direct View action and paginates the visible cards', async () => {
    state.listingPaginationFixture = true
    try {
      await tab.navigate(origin + '/seller/requests')
      await waitText('.seller-pagination', 'Showing 1–10 of 22 listings')
      assert.equal(await evaluate("document.querySelectorAll('.listing-grid .listing-card').length"), 10)
      assert.equal(await evaluate("Boolean(document.querySelector('.listing-view-menu, .listing-history-shortcuts'))"), false)
      assert.deepEqual(await evaluate(`[...document.querySelector('.listing-grid .card-actions').querySelectorAll('button')]
        .map(button => button.getAttribute('aria-label')?.split(' ')[0] ?? button.textContent.trim())`), ['Edit', 'Close', 'View'])
      await click('View', '.listing-card:first-child')
      await waitText('[role=dialog] h2', 'Selected item 0')
      await closeModal()

      await click('2', '.seller-pagination')
      await waitText('.seller-pagination', 'Showing 11–20 of 22 listings')
      await click('3', '.seller-pagination')
      await waitText('.seller-pagination', 'Showing 21–22 of 22 listings')
      assert.equal(await evaluate("document.querySelectorAll('.listing-grid .listing-card').length"), 2)
      await setField('.listings-toolbar input', 'Selected')
      await waitText('.seller-pagination', 'Showing 1–7 of 7 listings')
      assert.equal(await evaluate("document.querySelectorAll('.listing-grid .listing-card').length"), 7)
      await setField('.listings-toolbar input', 'No fixture results')
      await waitText('.seller-panel', 'No matching posts')
      assert.equal(await evaluate("Boolean(document.querySelector('.seller-pagination'))"), false)
    } finally {
      state.listingPaginationFixture = false
    }
  })

  await t.test('Saved Posts category and type options stay available across filters', async () => {
    await go('/marketplace/saved')
    await waitText('#saved-listings-title', 'Saved Posts')
    await waitText('.wishlist-toolbar-actions', 'Explore Marketplace')
    await waitText('.wishlist-grid', 'Saved Calculator')
    const options = () => evaluate(`[...document.querySelectorAll('.wishlist-filters select')].map(select =>
      [...select.options].map(option => option.textContent.trim()))`)
    const expected = [['All Categories', 'Textbooks', 'Electronics'], ['All Types', 'For Sale', 'Donation', 'Wanted']]
    assert.deepEqual(await options(), expected)
    await setField('.wishlist-filters label:first-child select', '1', 'change')
    await waitText('.wishlist-grid', 'Saved Book')
    assert.equal(await has('.wishlist-grid', 'Saved Calculator'), false)
    assert.deepEqual(await options(), expected)
    await setField('.wishlist-filters label:first-child select', '2', 'change')
    await setField('.wishlist-filters label:nth-child(2) select', 'donation', 'change')
    await waitText('.wishlist-grid', 'Saved Calculator')
    assert.deepEqual(await options(), expected)
    await setField('.wishlist-search input', 'Not in wishlist')
    await waitText('.wishlist-panel', 'No saved posts found')
    assert.deepEqual(await options(), expected)
    await click('Clear Filters', '.wishlist-filters')
    await waitText('.wishlist-pagination', 'Showing 1–2 of 2 saved items')
  })

  await t.test('Edit Item preserves its draft on errors and refreshes the filtered grid and history after save', async () => {
    state.editFixture = true
    const gridPath = '/seller/requests?origin=edit'
    const historyPath = '/seller/requests?tab=requests&item=205'
    const editButton = '[aria-label="Edit Edit Fixture Calculator"]'
    const dialog = '[role=dialog]'
    const editTitle = dialog + ' #title'
    try {
      await clearHistoryCaches()
      await go(historyPath)
      await waitText('#browse-request-219 .listing-title-link', 'Edit Fixture Calculator')
      await waitText('#browse-request-219 .history-action', 'Accept & Schedule')
      await go(gridPath)
      await waitText('.listing-grid', 'Wanted: Lab Coat')
      await setField('.listings-toolbar .listing-search input', 'Edit Fixture')
      await until(() => evaluate("Boolean(document.querySelector('.listing-filters select option[value=\"1\"]'))"), 'Filter category did not load')
      await setField('.listing-filters select', '1', 'change')
      await setField('.listing-filters label:nth-child(2) select', 'sale', 'change')
      await click('2', '.seller-pagination')
      await waitText('.listing-grid', 'Edit Fixture Calculator')
      await tab.resize(390, 630)
      await evaluate(`(() => {
        const button = document.querySelector('${editButton}')
        button.scrollIntoView({ block: 'center' })
        button.focus({ preventScroll: true })
      })()`)
      const gridScroll = await evaluate('scrollY')
      await tab.pressKey('Enter', 13)
      await waitText(dialog + ' h2', 'Edit Item')
      await waitText('.locked-listing-type', 'For Sale')
      assert.equal(await evaluate('location.pathname + location.search'), gridPath)
      assert.equal(await evaluate("Boolean(document.querySelector('.listing-type-card'))"), false)
      assert.equal(await evaluate("document.activeElement?.getAttribute('aria-label')"), 'Close modal')

      await setField(editTitle, '   ')
      await click('Save Changes', '.modal-footer')
      await waitText(dialog + ' [role=alert]', 'Please enter the item title.')
      assert.deepEqual(state.edits, [])
      await setField(editTitle, 'Edit Fixture Calculator Updated')
      await evaluate("document.querySelector('[aria-label=\"Remove current image\"]').click()")
      await evaluate(`(() => {
        const photos = new DataTransfer()
        photos.items.add(new File(['fixture-photo'], 'new-photo.png', { type: 'image/png' }))
        const input = document.querySelector('${dialog} input[type=file]')
        input.files = photos.files
        input.dispatchEvent(new Event('change', { bubbles: true }))
      })()`)
      await until(() => evaluate("Boolean(document.querySelector('img[alt=\"New selected image\"]'))"), 'Edit photo preview did not render')

      await tab.pressKey('Escape', 27)
      await waitText('.confirm-dialog[open] h2', 'Discard unsaved changes?')
      await click('Keep editing', '.confirm-dialog[open]')
      await until(() => evaluate("!document.querySelector('.confirm-dialog[open]')"), 'Discard confirmation stayed open')
      assert.equal(await evaluate(`document.querySelector('${editTitle}').value`), 'Edit Fixture Calculator Updated')

      state.editError = true
      await click('Save Changes', '.modal-footer')
      await waitText(dialog + ' [role=alert]', 'This title was rejected by the server.')
      assert.equal(await evaluate(`document.querySelector('${editTitle}').value`), 'Edit Fixture Calculator Updated')
      assert.equal(await evaluate("Boolean(document.querySelector('img[alt=\"New selected image\"]'))"), true)

      state.editError = false
      await click('Save Changes', '.modal-footer')
      await until(() => evaluate(`!document.querySelector('${dialog}')`), 'Edit modal stayed open after save')
      await waitText('.listing-grid', 'Edit Fixture Calculator Updated')
      assert.deepEqual(state.edits.at(-1), {
        title: 'Edit Fixture Calculator Updated', method: 'PUT', type: 'sale', removed: '501', uploaded: true,
      })
      assert.deepEqual(await evaluate(`[
        ...[...document.querySelectorAll('.listings-toolbar input, .listing-filters select')].map(field => field.value),
        document.querySelector('.seller-pagination [aria-current=page]')?.textContent.trim()
      ]`), ['Edit Fixture', '1', 'sale', '2'])
      assert.ok(Math.abs((await evaluate('scrollY')) - gridScroll) < 3)
      assert.equal(await evaluate("document.activeElement?.getAttribute('aria-label')"), 'Edit Edit Fixture Calculator Updated')

      await go(historyPath)
      await waitText('#browse-request-219 .listing-title-link', 'Edit Fixture Calculator Updated')
      await until(() => evaluate("Boolean(document.querySelector('#browse-request-219 .seller-confirmation-hourglass'))"), 'Updated terms did not refresh the affected history')
      await go('/marketplace/205/edit')
      await waitText('h1', 'Edit Item')
      await waitText('.locked-listing-type', 'For Sale')
      assert.equal(await evaluate("document.querySelector('input#title').value"), 'Edit Fixture Calculator Updated')
    } finally {
      state.editFixture = false
      await tab.resize(1440, 900)
    }
  })
})
