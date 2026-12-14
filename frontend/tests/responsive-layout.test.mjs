import assert from 'node:assert/strict'
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import test from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createServer } from 'vite'
import { openBrowser, until } from './chrome-fixture.mjs'

const baseline = Boolean(process.env.RESPONSIVE_BASELINE_ROOT)
const root = process.env.RESPONSIVE_BASELINE_ROOT ?? fileURLToPath(new URL('..', import.meta.url))
const widths = [320, 375, 390, 640, 768, 800, 820, 1024, 1280, 1440, 1920]
const student = { id: 1, name: 'Alexandra Elizabeth Montgomery-Williams', role: 'student', status: 'active', email: 'learner@example.test' }
const admin = { ...student, id: 2, role: 'admin' }
const category = { id: 1, name: 'Textbooks and reference materials' }
const created = '2026-11-18T04:00:00Z'
const titles = ['Advanced Linear Algebra Textbook', 'Campus Reference Atlas', 'Wanted: Organic Chemistry Textbook', 'Scientific Calculator']
const listings = titles.map((title, index) => ({
  id: 101 + index, title, status: index === 0 ? 'reserved' : 'pending',
  listing_type: ['sale', 'sale', 'wanted', 'donation'][index],
  price: index < 2 ? '12345678' : null, category, user: student, images: [],
  description: 'A campus listing with enough detail to exercise a narrow card.',
  condition: 'good', terms_version: 1, created_at: created, updated_at: created,
}))
const request = {
  id: 71, intent: 'browse_request', status: 'accepted', confirmation: true, state_version: 3,
  listing: listings[0], requester: { id: 4, name: 'Dana Chen' },
  message: 'I can meet on campus in the afternoon.', created_at: created,
  meeting_at: '2090-01-01T00:00:00Z',
}
const material = {
  id: 12, title: 'Introduction to Applied Mathematics', description: 'Revision notes for the next semester.',
  uploader: { id: 1, name: student.name }, original_filename: 'applied-mathematics-notes.pdf',
  file_type: 'pdf', mime_type: 'application/pdf', file_size: 145600, status: 'active',
  subject_offering_id: null, is_bookmarked: true, created_at: created,
}
const offer = {
  id: 81, intent: 'matched_offer', status: 'pending', source_listing: listings[1], target_listing: listings[2],
  initiator: request.requester, recipient: student, viewer_side: 'incoming', pending_stage: 'awaiting_buyer_confirmation',
  allowed_actions: ['confirm', 'reject'], state_version: 1, message: 'Is this the edition you wanted?', created_at: created,
}
const publishedPost = {
  id: 31, title: 'Linear Algebra Revision', description: 'Work through matrices with a mentor.', topics: [],
  availability_slots: [], teaching_mode: 'online', max_participants: 4, occupied_participants_count: 1,
  remaining_capacity: 3, status: 'published', created_at: created,
}

function fixtureApi(req, res, next) {
  const url = new URL(req.url, 'http://localhost')
  if (!url.pathname.startsWith('/api/v1/')) return next()
  const path = url.pathname.slice('/api/v1'.length)
  const user = req.headers.authorization === 'Bearer admin' ? admin : student
  function json(body, status = 200) {
    res.writeHead(status, { 'Content-Type': 'application/json' })
    res.end(JSON.stringify(body))
  }
  const page = (data) => json({ data, links: { next: null }, meta: { total: data.length, current_page: 1, last_page: 1, per_page: 20 } })
  if (path === '/auth/me') return json({ data: user })
  if (path === '/admin/students') {
    return page(Array.from({ length: 13 }, (_, index) => ({
      ...student, id: index + 10, name: 'Fixture Student ' + (index + 1),
      email: 'student' + (index + 1) + '@example.test',
      student_number: 'TEST' + (index + 1), created_at: created,
    })))
  }
  if (path === '/mentor/profile') return json({ data: { id: 1, is_active: true, introduction: 'I tutor applied mathematics.', user: student } })
  if (path === '/mentors/published-posts' || path === '/mentor/posts') return page([publishedPost])
  if (path === '/mentors/filters') return json({ data: { year_levels: [], subjects: [], majors: [], academic_years: [], topics: [], teaching_modes: [] } })
  if (path === '/notifications/unread-count') return json({ data: { unread_count: 1 } })
  if (path === '/notifications') return page([{ id: 'layout-notice', type: 'fixture', data: { title: 'CampusBridge fixture notification', message: 'A longer notification summary for a narrow screen.' }, created_at: created }])
  if (path === '/marketplace/my-listings' && url.searchParams.get('search') === 'Tab fixture'
    && url.searchParams.get('category_id') === String(category.id) && url.searchParams.get('listing_type') === 'sale') {
    const currentPage = Number(url.searchParams.get('page') ?? 1)
    const perPage = Number(url.searchParams.get('per_page') ?? 10)
    const items = Array.from({ length: perPage + 1 }, (_, index) => ({
      ...listings[1], id: 300 + index, title: 'Tab fixture ' + (index + 1),
    }))
    return json({
      data: items.slice((currentPage - 1) * perPage, currentPage * perPage),
      meta: { total: items.length, current_page: currentPage, last_page: 2, per_page: perPage },
    })
  }
  if (['/marketplace/listings', '/marketplace/my-listings', '/marketplace/saved-listings'].includes(path)) return page(listings)
  if (path === '/marketplace/categories') return json({ data: [category] })
  if (path === '/marketplace/my-requests' || path === '/marketplace/listings/101/requests') {
    const perPage = Number(url.searchParams.get('per_page') ?? 10)
    return json({
      data: [request].slice(0, perPage),
      links: { first: '?page=1', last: '?page=1', prev: null, next: null },
      meta: { total: 1, current_page: 1, last_page: 1, per_page: perPage },
    })
  }
  if (path === '/marketplace/transactions') {
    const perPage = Number(url.searchParams.get('per_page') ?? 10)
    const sentRequest = { ...offer, intent: 'matched_request', source_listing: listings[2], target_listing: listings[1],
      viewer_side: 'outgoing', viewer_role: 'buyer', initiator: student, recipient: request.requester, allowed_actions: ['cancel'] }
    const sentOffer = { ...offer, viewer_side: 'outgoing', viewer_role: 'provider', source_listing: listings[1],
      target_listing: { ...listings[2], id: 203, user: request.requester }, recipient: request.requester, initiator: student }
    return json({
      data: (url.searchParams.get('intent') === 'matched_request' ? [sentRequest] : url.searchParams.get('box') === 'outgoing'
        ? [sentOffer] : [offer]).slice(0, perPage),
      links: { first: '?page=1', last: '?page=1', prev: null, next: null },
      meta: { total: 1, current_page: 1, last_page: 1, per_page: perPage },
    })
  }
  if (path === '/marketplace/transactions/81') return json({ data: offer })
  const listingId = /^\/marketplace\/(?:listings|matches\/listings)\/(\d+)$/.exec(path)?.[1]
  if (listingId) return json({ data: listings.find(({ id }) => id === Number(listingId)) }, 200)
  if (path === '/marketplace/matches/items' || path === '/marketplace/matches/wanted') {
    const wanted = path.endsWith('/wanted')
    const currentPage = Number(url.searchParams.get('page') ?? 1)
    const source = wanted ? listings[1] : listings[2]
    const candidates = listings.map((listing, index) => ({
      ...listing, id: 201 + index, status: 'pending', listing_type: wanted ? 'wanted' : 'sale', price: wanted ? null : listing.price ?? '8000',
    }))
    return json({
      data: [{
        source_listing: currentPage === 2 ? { ...source, id: 115, title: 'Second fixture source' } : source,
        matches: candidates.map((listing) => ({ listing, match: { score: 90, evidence: 'lexical', semantic_status: 'disabled', reasons: [] } })),
        match_count: candidates.length,
      }],
      meta: {
        source_count: wanted ? 1 : 2,
        returned_match_count: candidates.length,
        limit: 10,
        matched_creation_enabled: true,
        pagination: wanted ? null : { current_page: currentPage, per_page: 1, next_page: currentPage === 1 ? 2 : null },
      },
    })
  }
  if (['/study-materials', '/study-materials/mine', '/study-materials/bookmarks'].includes(path)) {
    return page(Array.from({ length: 4 }, (_, index) => ({ ...material, id: material.id + index })))
  }
  if (path.endsWith('/preview-url')) return json({ url: '/favicon.ico' })
  return page([])
}

const cardRoutes = [
  ['/marketplace', 'browse'],
  ['/seller/requests', 'my-listings'],
  ['/marketplace/matched-items?direction=items', 'matching-items'],
  ['/marketplace/matched-items?direction=wanted', 'matching-wanted'],
  ['/marketplace/saved', 'wishlist'],
]
const historyRoutes = [
  '/my-requests',
  '/seller/requests?tab=requests&item=101',
  '/seller/requests?tab=offers&direction=received&item=103',
  '/seller/requests?tab=offers&direction=sent&item=102',
]
const studentRoutes = [
  '/dashboard', '/notifications', '/notifications/marketplace', '/profile',
  '/peer-learning/mentors', '/peer-learning/feed', '/peer-learning/requests', '/peer-learning/mentor',
  '/peer-learning/published-posts', '/peer-learning/bookings', '/peer-learning/matched-mentors',
  '/study-materials', '/study-materials/my-uploads', '/study-materials/bookmarks',
  '/marketplace/101', '/marketplace/create', '/marketplace/102/edit',
]
const adminRoutes = [
  '/admin/dashboard', '/admin/notifications', '/admin/profile', '/admin/students',
  '/admin/marketplace-categories', '/admin/academics', '/admin/academic/academic-years',
  '/admin/academic/year-levels', '/admin/academic/semesters', '/admin/academic/majors',
  '/admin/academic/subjects', '/admin/academic/subject-offerings', '/admin/academic/student-enrollments',
  '/admin/academic/campus-locations',
]

test('CampusBridge stays usable at phone, split-screen, tablet, and desktop widths in Chrome', { timeout: 180_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-responsive-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => { for (const close of cleanup.reverse()) await close() })
  const vite = await createServer({
    root, envDir: false, configFile: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'responsive-fixture', configureServer(server) { server.middlewares.use(fixtureApi) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => vite.close())
  await vite.listen()
  const origin = 'http://127.0.0.1:' + vite.httpServer.address().port
  const tab = await openBrowser(directory, cleanup)
  const { evaluate } = tab
  const result = { cards: {}, overflow: [], dialogs: {}, opened: [] }

  async function visit(path, ready = '.content h1, .content h2') {
    await evaluate(`import('/src/router/index.ts').then(({default: router}) => router.push(${JSON.stringify(path)}).then(() => true))`)
    await until(() => evaluate(`location.pathname + location.search === ${JSON.stringify(path)} && Boolean(document.querySelector(${JSON.stringify(ready)}))`), 'Route or content unavailable: ' + path)
    result.opened.push(path)
  }

  const output = process.env.RESPONSIVE_SCREENSHOTS && join(process.env.RESPONSIVE_SCREENSHOTS, baseline ? 'before' : 'after')
  async function capture(name) {
    if (!output) return
    await mkdir(output, { recursive: true })
    await evaluate('document.fonts.ready.then(() => new Promise(resolve => setTimeout(resolve, 240)))')
    await tab.screenshot(join(output, name + '.png'))
  }

  async function clickButton(label, scope = 'body') {
    const button = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})].find(button =>
      !button.disabled && (button.textContent.trim() === ${JSON.stringify(label)} || button.getAttribute('aria-label') === ${JSON.stringify(label)}))`
    await until(() => evaluate(`Boolean(${button})`), 'Missing button: ' + label)
    await evaluate(`(${button}).click()`)
  }

  async function inspectDialog(name, selector) {
    await until(() => evaluate(`Boolean(document.querySelector(${JSON.stringify(selector)}))`), 'Dialog did not open: ' + name)
    const geometry = await evaluate(`(() => {
      const dialog = document.querySelector(${JSON.stringify(selector)})
      const buttons = [...dialog.querySelectorAll('button')].filter(button => button.getBoundingClientRect().height > 0)
      const rect = dialog.getBoundingClientRect()
      return { width: rect.width, height: rect.height, contained: rect.left >= 0 && rect.right <= innerWidth && rect.bottom <= innerHeight,
        outside: buttons.filter(button => button.getBoundingClientRect().right > innerWidth).map(button => button.getAttribute('aria-label') || button.textContent.trim()) }
    })()`)
    result.dialogs[name] = geometry
    if (!baseline) {
      assert.ok(geometry.contained, name + ' exceeded the viewport')
      assert.deepEqual(geometry.outside, [], name + ' put controls outside the viewport')
    }
  }

  async function checkOverflow(path, width) {
    const overflow = await evaluate(`(() => {
      if (document.documentElement.scrollWidth <= innerWidth + 1) return null
      const elements = [...document.querySelectorAll('.shell *, .auth-card *')].filter(element => {
        if (!(element instanceof HTMLElement)) return false
        const rect = element.getBoundingClientRect()
        if (!rect.height || rect.right <= innerWidth + 1) return false
        let parent = element.parentElement
        while (parent && parent !== document.body) {
          const overflow = getComputedStyle(parent).overflowX
          if (['auto', 'scroll', 'hidden', 'clip'].includes(overflow) && parent.clientWidth < rect.right - parent.getBoundingClientRect().left) return false
          parent = parent.parentElement
        }
        return true
      }).slice(0, 8).map(element => ({
        tag: element.tagName,
        classes: [...element.classList].join('.'),
        text: element.textContent.trim().slice(0, 100),
        parent: element.parentElement?.className,
        left: Math.round(element.getBoundingClientRect().left),
        right: Math.round(element.getBoundingClientRect().right),
        width: Math.round(element.getBoundingClientRect().width),
      }))
      return { scrollWidth: document.documentElement.scrollWidth, elements }
    })()`)
    if (overflow) result.overflow.push({ path, width, ...overflow })
  }

  async function checkCards(name, width) {
    const measures = await evaluate(`[...document.querySelectorAll('.listing-card')].map(card => {
      const rect = (selector) => card.querySelector(selector)?.getBoundingClientRect()
      const price = card.querySelector('.listing-price')
      const priceLine = price ? document.createRange() : null
      if (priceLine) priceLine.selectNodeContents(price)
      const credit = rect('.seller-name')
      const cardBox = card.getBoundingClientRect()
      const prices = priceLine ? [...priceLine.getClientRects()] : []
      const actionRow = rect('.card-actions')
      const buttons = [...card.querySelectorAll('.card-actions > button')]
        .map(button => button.getBoundingClientRect())
      const contentPadding = parseFloat(getComputedStyle(card.querySelector('.listing-content')).paddingBottom)
      const bottomBorder = parseFloat(getComputedStyle(card).borderBottomWidth)
      return {
        left: Math.round(cardBox.left), width: Math.round(cardBox.width),
        mediaRatio: +(rect('.listing-image-wrapper').width / rect('.listing-image-wrapper').height).toFixed(2),
        priceLineCount: prices.length,
        fits: (!prices.length || prices.every(line => line.right <= cardBox.right)) && credit.right < cardBox.right &&
          buttons.every(box => box.left >= cardBox.left && box.right <= cardBox.right),
        footerAligned: credit.bottom <= actionRow.top && Math.abs(credit.left - actionRow.left) <= 1 &&
          Math.abs((prices[0]?.left ?? credit.left) - credit.left) <= 1 &&
          Math.abs(buttons.at(-1).right - actionRow.right) <= 1 &&
          Math.abs(cardBox.bottom - actionRow.bottom - contentPadding - bottomBorder) <= 1,
        touchTargets: buttons.every(box => box.width >= 44 && box.height >= 44),
      }
    })`)
    result.cards[name + ':' + width] = measures
    if (baseline) return
    assert.ok(measures.length >= 4, name + ' did not show four fixtures')
    const gridWidth = await evaluate(`(() => {
      const grid = document.querySelector('.listing-card').parentElement
      const style = getComputedStyle(grid)
      return grid.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)
    })()`)
    for (const card of measures) {
      assert.ok(card.width >= Math.min(264, gridWidth) - 1, name + ' compressed a card at ' + width)
      assert.equal(card.mediaRatio, 1.5, name + ' changed the image aspect ratio')
      assert.ok(card.fits && card.priceLineCount <= 1, name + ' clipped its footer at ' + width)
      assert.ok(card.footerAligned, name + ' did not align its footer at ' + width)
      assert.ok(card.touchTargets, name + ' shrank its footer controls at ' + width)
    }
    const columns = new Set(measures.map(card => card.left)).size
    assert.equal(columns, Math.min(4, Math.max(1, Math.floor((gridWidth + 14) / 278))), name + ' chose the wrong column count at ' + width)
  }

  await tab.resize(320, 690)
  await tab.navigate(origin + '/login')
  await until(() => evaluate('!!document.querySelector("form")'), 'Login page did not render', 30_000)
  await checkOverflow('/login', 320)
  await visit('/forgot-password', 'form')
  await checkOverflow('/forgot-password', 320)
  await evaluate('localStorage.setItem("campusbridge_token", "student")')
  await tab.navigate(origin + '/dashboard')
  await until(() => evaluate('location.pathname === "/dashboard" && !!document.querySelector(".topbar")'), 'Student shell did not render')

  for (const [path, name] of cardRoutes) {
    await visit(path, '.listing-card')
    for (const width of widths) {
      await tab.resize(width, 850)
      await checkCards(name, width)
      await checkOverflow(path, width)
      if ((name === 'my-listings' && [320, 800, 1440].includes(width)) || width === 800) await capture(name + '-' + width)
    }
  }
  if (!baseline) {
    await visit('/marketplace/matched-items?direction=items', '.match-pagination button')
    await clickButton('Load more sources', '[aria-label="Matching listings pagination"]')
    await until(() => evaluate(`document.querySelector('#match-source-115')?.textContent.includes('Second fixture source') &&
      document.querySelectorAll('.source-group').length === 2 &&
      !document.querySelector('.match-pagination')`), 'Shared load more did not append the final matching source')
  }
  for (const path of historyRoutes) {
    await visit(path, '.requests-table')
    for (const width of widths) {
      await tab.resize(width, 800)
      await checkOverflow(path, width)
      if (!baseline && width === 320) {
        assert.equal(await evaluate(`(() => {
          const footer = document.querySelector('.history-pagination')
          const frame = document.querySelector('.marketplace-history')
          return footer && footer.parentElement === frame &&
            !document.querySelector('.history-scroll').contains(footer) &&
            footer.scrollWidth <= frame.clientWidth + 1
        })()`), true, path + ' rendered pagination inside the horizontal table scroller')
        assert.equal(await evaluate("document.querySelector('.history-scroll').scrollWidth > document.querySelector('.history-scroll').clientWidth"), true, path)
        assert.deepEqual(await evaluate("[...document.querySelectorAll('.requests-table th')].map(cell => cell.textContent.trim())"),
          ['No.', 'Listing', 'Student', 'Message', 'Type', 'Price', 'Status', 'Date', 'Actions'])
        assert.equal(await evaluate(`(() => {
          const rail = document.querySelector('.history-scroll')
          rail.scrollLeft = rail.scrollWidth
          const action = document.querySelector('.requests-table tbody td:last-child button').getBoundingClientRect()
          return action.left >= rail.getBoundingClientRect().left && action.right <= rail.getBoundingClientRect().right
        })()`), true, path + ' has an unreachable action column')
      }
    }
  }

  if (!baseline) {
    for (const path of [
      '/seller/requests?tab=requests',
      '/seller/requests?tab=offers',
      '/seller/requests?tab=offers&direction=received&item=103',
    ]) {
      await visit(path, '.marketplace-history .requests-table')
      assert.equal(await evaluate("Boolean(document.querySelector('.history-heading h2') && document.querySelector('.page-hero:has(#seller-requests-title) + .listing-tabs'))"), true)
      const requestTab = path.includes('tab=requests')
      assert.deepEqual(await evaluate(`[...document.querySelectorAll('.history-directions button')].map(button =>
        [button.textContent.trim(), button.getAttribute('aria-label')])`), requestTab
        ? []
        : [['Sent', 'Sent Offers'], ['Received', 'Received Offers']])
      for (const width of [320, 800]) {
        await tab.resize(width, 690)
        await checkOverflow(path, width)
        const layout = await evaluate(`(() => {
          const controls = document.querySelectorAll('.history-directions button, .history-item-trigger, .history-search input, .history-toolbar select')
          const table = document.querySelector('.history-scroll')
          table.scrollLeft = table.scrollWidth
          const actions = [...table.querySelectorAll('tbody tr:first-child .history-actions button')].map(button => button.getBoundingClientRect())
          const rail = table.getBoundingClientRect()
          const row = table.querySelector('tbody tr')
          return {
            controls: controls.length,
            clipped: [...controls].filter(control => {
              const rect = control.getBoundingClientRect()
              return rect.width <= 0 || rect.left < 0 || rect.right > innerWidth
            }).map(control => control.getAttribute('aria-label') ?? control.className),
            actionsVisible: actions.length > 0 && actions.every(action => action.left >= rail.left && action.right <= rail.right),
            originalCells: row.querySelectorAll('.row-number, .message-cell, .listing-type-badge').length,
            moreButtons: table.querySelectorAll('.history-more-trigger').length,
          }
        })()`)
        assert.deepEqual(layout, { controls: requestTab ? 3 : 5, clipped: [], actionsVisible: true, originalCells: 3, moreButtons: 0 }, path + ' at ' + width)
        await evaluate("document.querySelector('.history-item-trigger').click()")
        await until(() => evaluate("document.activeElement?.matches('.history-item-popup input')"), 'Item search did not get focus')
        assert.equal(await evaluate(`(() => {
          const popup = document.querySelector('.history-item-popup').getBoundingClientRect()
          const options = document.querySelector('.history-item-options')
          return popup.left >= 0 && popup.right <= innerWidth && options.clientHeight > 0
        })()`), true, 'Item picker was clipped at ' + width)
        await tab.pressKey('Escape', 27)
        assert.equal(await evaluate("document.activeElement?.matches('.history-item-trigger') && !document.querySelector('.history-item-popup')"), true)

      }
    }

    await tab.resize(320, 690)
    await evaluate(`import('/src/router/index.ts').then(({default: router}) =>
      router.push('/seller/requests?tab=requests&direction=sent&item=103'))`)
    await until(() => evaluate("location.pathname + location.search === '/my-requests?item=103' && !!document.querySelector('.requests-table')"),
      'Obsolete Sent Requests route did not redirect on mobile')
    await checkOverflow('/my-requests?item=103', 320)

    await t.test('My Posts tabs keep filters and support keyboard, history, and reload on mobile', async () => {
      await tab.resize(320, 690)
      await visit('/seller/requests?origin=responsive', '.listing-card')

      const waitForTab = (id, query = id) => until(() => evaluate(`(() => {
        const selected = document.querySelectorAll('.listing-tabs [aria-selected="true"]')
        const panels = [...document.querySelectorAll('.seller-page > [role="tabpanel"]')]
          .filter(panel => panel.getClientRects().length)
        const params = new URLSearchParams(location.search)
        return selected.length === 1 && selected[0].id === 'my-item-tab-${id}'
          && selected[0].tabIndex === 0 && panels.length === 1
          && panels[0].id === selected[0].getAttribute('aria-controls')
          && panels[0].getAttribute('aria-labelledby') === selected[0].id
          && params.get('origin') === 'responsive' && params.get('tab') === ${JSON.stringify(query)}
      })()`), 'Listing tab did not follow the URL: ' + id)

      await waitForTab('items', null)
      assert.deepEqual(await evaluate(`[...document.querySelectorAll('.listing-tabs [role="tab"]')]
        .map(button => button.textContent.trim())`), ['My Posts', 'Incoming Requests', 'Offers'])
      assert.equal(await evaluate(`(() => {
        const tabs = document.querySelector('.listing-tabs')
        return Boolean(tabs.previousElementSibling.querySelector('#seller-requests-title'))
          && [...tabs.children].every(button => {
            const rect = button.getBoundingClientRect()
            return rect.left >= 0 && rect.right <= innerWidth && rect.height >= 38
          })
      })()`), true, 'Listing tabs were misplaced or clipped on mobile')

      for (const width of [320, 800]) {
        await tab.resize(width, 420)
        await evaluate('scrollTo(0, 0)')
        const before = await evaluate("document.querySelector('.listing-tabs').getBoundingClientRect().top")
        await evaluate(`scrollTo(0, ${Math.ceil(before + 60)})`)
        await until(() => evaluate('scrollY > 50'), 'The My Posts page did not scroll')
        assert.equal(await evaluate(`(() => {
          const tabs = document.querySelector('.listing-tabs').getBoundingClientRect()
          const topbar = document.querySelector('.topbar').getBoundingClientRect()
          return Math.abs(tabs.top - (${before} - scrollY)) <= 1 && topbar.top === 0
        })()`), true, 'Listing tabs overlapped scrolling content at ' + width)
      }
      await tab.resize(320, 690)
      await evaluate('scrollTo(0, 0)')

      const bannerLayout = () => evaluate(`(() => {
        const banners = document.querySelectorAll('.seller-page .page-hero')
        const banner = banners[0]
        const rect = banner.getBoundingClientRect()
        const tabs = document.querySelector('.listing-tabs')
        return {
          count: banners.length,
          title: banner.querySelector('h1').textContent.trim(),
          width: rect.width,
          height: rect.height,
          tabTop: tabs.getBoundingClientRect().top + scrollY,
          aboveTabs: banner.nextElementSibling === tabs,
        }
      })()`)
      const itemsBanner = await bannerLayout()
      assert.equal(itemsBanner.count, 1)

      await evaluate(`(() => {
        const fields = document.querySelectorAll('.listings-toolbar select')
        fields[0].value = '1'
        fields[1].value = 'sale'
        fields.forEach(field => field.dispatchEvent(new Event('change', { bubbles: true })))
        const search = document.querySelector('.listing-search input')
        search.value = 'Tab fixture'
        search.dispatchEvent(new Event('input', { bubbles: true }))
      })()`)
      await clickButton('2', '.seller-pagination')
      await until(() => evaluate("document.querySelector('.seller-pagination [aria-current=page]')?.textContent.trim() === '2'"),
        'The filtered My Posts list did not reach page two')

      await evaluate("document.querySelector('#my-item-tab-items').focus()")
      await tab.pressKey('ArrowLeft', 37)
      assert.equal(await evaluate('document.activeElement?.id'), 'my-item-tab-offers')
      await tab.pressKey('Home', 36)
      assert.equal(await evaluate('document.activeElement?.id'), 'my-item-tab-items')
      await tab.pressKey('End', 35)
      assert.equal(await evaluate('document.activeElement?.id'), 'my-item-tab-offers')
      await tab.pressKey('ArrowRight', 39)
      await tab.pressKey('ArrowRight', 39)
      assert.equal(await evaluate('document.activeElement?.id'), 'my-item-tab-requests')
      await waitForTab('items', null)
      await tab.pressKey('Enter', 13)
      await waitForTab('requests')
      assert.equal(await evaluate("document.querySelector('.history-heading h2')?.textContent.trim()"), 'Incoming Requests')
      assert.deepEqual(await bannerLayout(), itemsBanner)

      await clickButton('Offers', '.listing-tabs')
      await waitForTab('offers')
      assert.deepEqual(await bannerLayout(), itemsBanner)
      await checkOverflow('/seller/requests?tab=offers', 320)

      await evaluate('history.back()')
      await waitForTab('requests')
      await evaluate('history.back()')
      await waitForTab('items', null)
      assert.deepEqual(await evaluate(`[
        ...[...document.querySelectorAll('.listings-toolbar input, .listings-toolbar select')].map(field => field.value),
        document.querySelector('.seller-pagination [aria-current=page]')?.textContent.trim(),
      ]`), ['Tab fixture', '1', 'sale', '2'])

      await evaluate('history.forward()')
      await waitForTab('requests')
      await evaluate('history.forward()')
      await waitForTab('offers')
      await evaluate('window.listingTabReloadMarker = true')
      await tab.navigate(origin + '/seller/requests?origin=responsive&tab=offers')
      await until(() => evaluate('window.listingTabReloadMarker === undefined'), 'The listing route did not reload')
      await waitForTab('offers')

      await visit('/seller/requests?origin=responsive&tab=unknown', '.listing-card')
      await waitForTab('items', 'unknown')
      await clickButton('View', '.listing-card:first-child')
      await inspectDialog('direct-listing-view-320', '.modal-container')
      assert.equal(await evaluate("Boolean(document.querySelector('.listing-view-menu'))"), false)
      await clickButton('Close modal', '.modal-container')
    })
  }

  await visit('/seller/requests', '.listing-card')
  for (const width of [320, 800, 1440]) {
    await tab.resize(width, 690)
    if (!baseline && width === 320) {
      assert.equal(await evaluate(`(() => {
        const card = document.querySelector('.listing-card')
        card.style.width = '170px'
        const row = card.querySelector('.card-actions').getBoundingClientRect()
        const buttons = [...card.querySelectorAll('.card-actions > button')]
          .map(button => button.getBoundingClientRect())
        card.style.removeProperty('width')
        return new Set(buttons.map(button => button.top)).size > 1 &&
          buttons.every(button => button.left >= row.left && button.right <= row.right) &&
          Math.abs(buttons.at(-1).right - row.right) <= 1
      })()`), true, 'My Posts actions did not wrap to the right in a constrained card')
    }
    await evaluate("document.querySelector('.listing-card:first-child .card-actions').scrollIntoView({ block: 'center' })")
    await clickButton('View', '.listing-card:first-child')
    await inspectDialog('my-listings-view-' + width, '.modal-container')
    if (!baseline) {
      assert.equal(await evaluate("['Edit', 'Close'].every(action => document.querySelector('[aria-label=\"' + action + ' Advanced Linear Algebra Textbook\"]').disabled)"), true)
    }
    await capture('listing-details-' + width)
    await clickButton('Close modal', '.modal-container')
    await evaluate('scrollTo(0, 0)')
  }

  if (!baseline) {
    await tab.positionWindow(0, 800, 850)
    await tab.resize(800, 850)
    const secondDirectory = await mkdtemp(join(directory, 'right-'))
    const second = await openBrowser(secondDirectory, cleanup)
    await second.positionWindow(800, 800, 850)
    await second.resize(800, 850)
    await second.navigate(origin + '/login')
    await until(() => second.evaluate('Boolean(document.querySelector("form"))'), 'Second Chrome window did not open')
    await second.evaluate('localStorage.setItem("campusbridge_token", "student")')
    await second.navigate(origin + '/marketplace')
    await until(() => second.evaluate('Boolean(document.querySelector(".listing-card"))'), 'Second window did not show Marketplace')
    assert.equal(await second.evaluate('innerWidth'), 800)
    assert.equal(await second.evaluate('new Set([...document.querySelectorAll(".listing-card")].map(card => card.offsetLeft)).size'), 2)
    assert.equal(await evaluate('new Set([...document.querySelectorAll(".listing-card")].map(card => card.offsetLeft)).size'), 2)
    if (output) await second.screenshot(join(output, 'split-screen-right-800.png'))

    await clickButton('Toggle navigation', '.topbar')
    await until(() => evaluate("document.querySelector('#sidebar').getBoundingClientRect().left === 0"), 'Sidebar did not expand at 800px')
    assert.equal(await evaluate("document.activeElement.classList.contains('brand')"), true)
    await capture('split-screen-sidebar-open-800')
    await tab.pressEscape()
    await until(() => evaluate("document.querySelector('#sidebar').inert && document.activeElement.classList.contains('menu-button')"), 'Escape did not close the sidebar and restore focus')
    await capture('split-screen-left-800')
  }

  await tab.resize(320, 420)
  await clickButton('Account menu', '.topbar')
  result.profileMenuFits = await evaluate("document.querySelector('#profile-menu').getBoundingClientRect().right <= innerWidth")
  if (!baseline) assert.equal(result.profileMenuFits, true)
  await capture('profile-menu-320')
  await clickButton('Account menu', '.topbar')

  await clickButton(baseline ? 'Create Listing' : 'Create Item', '.listing-toolbar, .listings-toolbar')
  await inspectDialog('create-listing-320', '.modal-container')
  result.createSubmitReachable = await evaluate(`(() => {
    const body = document.querySelector('.modal-body .listing-fields')
    body.scrollTop = body.scrollHeight
    const button = document.querySelector('.modal-body button[type=submit]')
    const submit = button.getBoundingClientRect()
    return body.scrollTop > 0 && submit.bottom <= innerHeight && submit.top >= 0
      && button.contains(document.elementFromPoint(submit.left + submit.width / 2, submit.top + submit.height / 2))
  })()`)
  if (!baseline) assert.equal(result.createSubmitReachable, true, 'The listing submit button could not be reached by scrolling')
  await clickButton('Close modal', '.modal-container')
  await clickButton('Edit Campus Reference Atlas', '.listing-grid')
  await inspectDialog('edit-listing-320', '.modal-container')
  if (!baseline) {
    await until(() => evaluate("Boolean(document.querySelector('.modal-body .locked-listing-type'))"), 'Edit listing type did not load')
    await until(() => evaluate(`(() => {
      const body = document.querySelector('.modal-body')
      const footer = document.querySelector('.modal-footer')
      const before = footer.getBoundingClientRect().top
      body.scrollTop = body.scrollHeight
      return body.scrollTop > 0 && footer.getBoundingClientRect().top === before
        && body.getBoundingClientRect().top + 1 >= document.querySelector('.modal-header').getBoundingClientRect().bottom
        && footer.getBoundingClientRect().bottom <= innerHeight + 1
        && footer.querySelector('button[type=submit]').form === body.querySelector('form')
    })()`), 'Edit controls or body were clipped by the modal frame')
  }
  await clickButton('Close modal', '.modal-container')

  await evaluate(`import('/src/composables/useConfirmationDialog.ts').then(({requestConfirmation}) => {
    void requestConfirmation({ title: 'Confirm this change', message: 'Review the details before going ahead. '.repeat(32) })
    return true
  })`)
  await inspectDialog('long-confirmation-320', 'dialog.confirm-dialog[open]')
  const cardTop = await evaluate(`(() => {
    const dialog = document.querySelector('dialog.confirm-dialog[open]')
    dialog.scrollTop = 0
    return dialog.querySelector('.confirm-dialog__card').getBoundingClientRect().top
  })()`)
  result.dialogs['long-confirmation-320'].cardTop = cardTop
  if (!baseline) assert.ok(cardTop >= 0, 'The beginning of the confirmation could not be scrolled into view')
  await capture('long-confirmation-320')
  await clickButton('Cancel', 'dialog.confirm-dialog[open]')

  await visit('/study-materials', '.material-card')
  await clickButton('Preview Introduction to Applied Mathematics', '.materials-grid')
  await inspectDialog('material-preview-320', 'dialog.preview-dialog[open]')
  result.previewTitleFits = await evaluate(`(() => {
    const title = document.querySelector('#material-preview-title')
    return title.scrollWidth === title.clientWidth
  })()`)
  if (!baseline) assert.equal(result.previewTitleFits, true)
  await capture('material-preview-320')
  await clickButton('Close preview', 'dialog.preview-dialog[open]')
  await clickButton('Upload Material', '.content')
  await inspectDialog('material-upload-320', 'dialog.upload-dialog[open]')
  await clickButton('Close upload form', 'dialog.upload-dialog[open]')
  await visit('/study-materials/my-uploads', '.uploads-grid')
  await clickButton('Edit or replace Introduction to Applied Mathematics', '.uploads-grid')
  await inspectDialog('material-edit-320', 'dialog.details-dialog[open]')
  await evaluate("document.querySelector('dialog.details-dialog[open]').close()")

  await visit('/peer-learning/requests')
  await clickButton('Create Learning Need', '.content')
  await inspectDialog('learning-need-form-320', 'dialog.create-dialog[open]')
  await evaluate("document.querySelector('dialog.create-dialog[open]').close()")
  await visit('/peer-learning/mentor')
  await clickButton('Manage Profile', '.content')
  await inspectDialog('mentor-profile-320', 'dialog[aria-labelledby="mentor-profile-dialog-title"][open]')
  await evaluate("document.querySelector('dialog[aria-labelledby=\"mentor-profile-dialog-title\"][open]').close()")
  await clickButton('Create Mentor Post', '.content')
  await inspectDialog('mentor-post-form-320', 'dialog.mentor-dialog[open]')
  await until(() => evaluate("Boolean(document.querySelector('dialog.mentor-dialog[open] .slot-row'))"), 'Availability fields were missing')
  assert.equal(await evaluate(`(() => {
    const first = document.querySelector('dialog.mentor-dialog[open] .slot-row input')
    const second = first.closest('.form-field').nextElementSibling.querySelector('input')
    return first.getBoundingClientRect().left === second.getBoundingClientRect().left
  })()`), true, 'Availability fields should stack at 320px')
  await evaluate("document.querySelector('dialog.mentor-dialog[open]').close()")
  for (const id of ['mentor-tab-incoming', 'mentor-tab-bookings']) {
    await evaluate(`document.getElementById(${JSON.stringify(id)}).click()`)
    await until(() => evaluate(`document.getElementById(${JSON.stringify(id)}).getAttribute('aria-pressed') === 'true'`), 'Mentor section did not open: ' + id)
    await checkOverflow('/peer-learning/mentor/' + id, 320)
  }

  await visit('/seller/requests?tab=offers&direction=received&item=103')
  await clickButton('View Offer', '.requests-table')
  await inspectDialog('transaction-details-320', '.modal-container')
  await clickButton('Close modal', '.modal-container')

  for (const path of studentRoutes) {
    await visit(path)
    for (const width of [320, 390, 800, 1024, 1440]) {
      await tab.resize(width, 800)
      await checkOverflow(path, width)
    }
  }
  await evaluate('localStorage.setItem("campusbridge_token", "admin")')
  await tab.navigate(origin + '/admin/dashboard')
  await until(() => evaluate('location.pathname === "/admin/dashboard" && !!document.querySelector(".topbar")'), 'Admin shell did not render')
  for (const path of adminRoutes) {
    await visit(path)
    for (const width of [320, 390, 800, 1024, 1440]) {
      await tab.resize(width, 800)
      await checkOverflow(path, width)
      if (path === '/admin/marketplace-categories' && width === 320) await capture('admin-marketplace-categories-320')
    }
  }
  if (!baseline) {
    await tab.resize(800, 800)
    await visit('/admin/students', '.student-table')
    const controls = '[aria-label="Student list pagination"]'
    assert.equal(await evaluate("document.querySelector('.student-table caption').textContent.trim()"), 'Students')
    assert.equal(await evaluate("document.querySelector('.base-pagination button[aria-label=\"Previous page\"]').disabled"), true)
    await clickButton('Next', controls)
    await until(() => evaluate("document.querySelector('.student-table tbody')?.textContent.includes('Fixture Student 13')"), 'Next page did not display the remaining students')
    assert.equal(await evaluate("document.querySelector('.base-pagination button[aria-label=\"Next page\"]').disabled"), true)
    await clickButton('Previous', controls)
    await until(() => evaluate("document.querySelector('.base-pagination [aria-current=page]')?.textContent.trim() === '1'"), 'Previous page did not restore the first page')
    await checkOverflow('/admin/students', 800)
  }
  if (output) await writeFile(join(output, 'layout-report.json'), JSON.stringify(result, null, 2))
  if (!baseline) assert.deepEqual(result.overflow, [])
  t.diagnostic('Audited ' + result.opened.length + ' routes at representative widths and all ' + widths.length + ' widths on Marketplace cards and tables.')
})
