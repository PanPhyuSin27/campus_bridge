import assert from 'node:assert/strict'
import { mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'
import test from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createServer } from 'vite'
import { openBrowser, until } from './chrome-fixture.mjs'

const root = fileURLToPath(new URL('..', import.meta.url))
const feedPath = '/peer-learning/feed'
const ownNeedsPath = '/peer-learning/requests'
const feedTitle = 'Calculus study group fixture'
const denialWarning = 'Learning Needs Feed is only available to active mentors.'
const profileError = 'Could not check your Mentor Profile. Please try again.'
const accountIds = { student: 1, mentor: 2, learner: 3, 'second-mentor': 4, admin: 5, suspended: 6 }

function fixtureApi(profiles, feed) {
  const details = new Map()

  function publishedPost(account, id) {
    return {
      id,
      title: `${account} published post ${id}`,
      description: 'Published catalogue fixture',
      topics: [],
      availability_slots: [],
      teaching_mode: 'online',
      max_participants: 3,
      occupied_participants_count: 1,
      remaining_capacity: 2,
      status: 'published',
    }
  }

  function user(account) {
    return {
      id: accountIds[account],
      name: account,
      email: `${account}@campus.example`,
      role: account === 'admin' ? 'admin' : 'student',
      status: account === 'suspended' ? 'suspended' : 'active',
    }
  }

  function fixtureRecommendationPost() {
    return {
      id: 107,
      title: 'Recommended Post Fixture',
      description: 'A post offered by the recommendation fixture.',
      mentor: {
        id: 7,
        name: 'Recommended Mentor Fixture',
        avatar_url: null,
        introduction: 'Mentor fixture introduction',
        experience: 'Mentor fixture experience',
        academic_summary: null,
        user_id: 8,
      },
      topics: [{ type: 'official', id: 1, title: 'Mathematics', subtitle: null }],
      teaching_mode: 'online',
      meeting_platform: 'Google Meet',
      campus_location: null,
      max_participants: 3,
      occupied_participants_count: 1,
      remaining_capacity: 2,
      is_full: false,
      availability_slots: [],
      has_upcoming_availability: false,
      next_available_at: null,
      status: 'published',
    }
  }

  function fixtureRecommendationCard() {
    const post = fixtureRecommendationPost()
    return {
      mentor: { mentor_profile_id: 7, user_id: 8, name: 'Recommended Mentor Fixture' },
      rank: [0],
      reasons: ['official_subject_match'],
      compatible_posts_count: 1,
      compatible_posts: [{
        id: post.id,
        title: post.title,
        teaching_mode: post.teaching_mode,
        topics: post.topics,
        availability_slots: post.availability_slots,
        next_available_at: post.next_available_at,
        max_participants: post.max_participants,
        occupied_participants_count: post.occupied_participants_count,
        remaining_capacity: post.remaining_capacity,
        is_full: post.is_full,
      }],
    }
  }

  return async (request, response, next) => {
    const url = new URL(request.url, 'http://127.0.0.1')
    const path = url.pathname.replace(/^\/api\/v1/, '')
    const account = request.headers.authorization?.replace(/^Bearer /, '')
    function send(status, data) {
      response.writeHead(status, { 'Content-Type': 'application/json' })
      response.end(JSON.stringify(data))
    }
    if (url.pathname === '/api/broadcasting/auth') {
      if (feed.deferBroadcastAuth) {
        feed.deferBroadcastAuth = false
        feed.releaseBroadcastAuth = () => send(401, { message: 'Retired broadcast token.' })
        return
      }
      return send(feed.broadcastAuthStatus ?? 200, { auth: 'fixture-channel-authorization' })
    }
    if (path === url.pathname) return next()

    if (path === '/auth/login' && request.method === 'POST') {
      let body = ''
      for await (const chunk of request) body += chunk
      const credentials = JSON.parse(body)
      const signingIn = credentials.email.split('@')[0]
      if (!profiles.has(signingIn)) return send(401, { message: 'Unauthenticated.' })
      return send(200, { user: user(signingIn), token: signingIn })
    }
    if (!profiles.has(account)) return send(401, { message: 'Unauthenticated.' })
    if (path === '/auth/me') {
      if (feed.expiredAccount === account) return send(401, { message: 'Account token expired.' })
      return send(200, { data: user(account) })
    }
    if (path === '/auth/logout') {
      feed.logoutAttempts = (feed.logoutAttempts ?? 0) + 1
      return send(feed.logoutStatus ?? 200, {})
    }
    const recommendationMatch = /^\/peer-learning\/requests\/(\d+)\/mentor-recommendations$/.exec(path)
    if (request.method === 'GET' && recommendationMatch) {
      const requestId = Number(recommendationMatch[1])
      const record = {
        account,
        requestId,
        limit: Number(url.searchParams.get('limit')),
        status: 200,
      }
      feed.recommendationRequests.push(record)
      if (feed.recommendationError === 'server_error') {
        record.status = 500
        return send(500, { message: 'Recommendation service unavailable.' })
      }
      if ((feed.learningNeedMatched && requestId === 88) || feed.recommendationError === 'request_not_open') {
        record.status = 409
        return send(409, {
          message: 'This learning request is no longer open for mentor recommendations.',
          code: 'request_not_open',
        })
      }
      return send(200, {
        meta: {
          peer_learning_request_id: requestId,
          generated_at: '2026-12-07T00:00:00Z',
          requested_limit: record.limit,
          returned_count: 1,
        },
        data: [fixtureRecommendationCard()],
      })
    }
    const mentorMatchWrite = /^\/peer-learning\/requests\/(\d+)\/matches$/.exec(path)
    if (request.method === 'POST' && mentorMatchWrite) {
      let body = ''
      for await (const chunk of request) body += chunk
      const payload = JSON.parse(body)
      const requestId = Number(mentorMatchWrite[1])
      feed.mentorRequestWrites.push({ account, requestId, ...payload })
      if (requestId === 88) feed.learningNeedMatched = true
      return send(201, {
        message: 'Mentor request sent successfully!',
        data: { id: 501, status: 'pending', mentor_post_id: payload.mentor_post_id },
      })
    }
    if (request.method === 'GET' && path === '/mentors/7') {
      return send(200, {
        data: {
          id: 7,
          name: 'Recommended Mentor Fixture',
          avatar_url: null,
          introduction: 'Mentor fixture introduction',
          experience: 'Mentor fixture experience',
          academic_summary: null,
          published_posts_count: 1,
          topics: [],
          teaching_modes: ['online'],
          next_available_at: null,
          has_upcoming_availability: false,
          posts: [fixtureRecommendationPost()],
        },
      })
    }
    if (request.method === 'POST' && (path === ownNeedsPath || path === '/marketplace/listings/90/requests')) {
      let body = ''
      for await (const chunk of request) body += chunk
      const payload = JSON.parse(body)
      const marker = payload.title ?? payload.message
      feed.writes.push({ account, path, marker })
      if (marker === 'retry') return send(503, { message: 'Retry fixture.' })
      return send(201, { data: { id: 90, ...payload } })
    }
    if (path === '/fixture/delayed-401') {
      feed.releaseDelayed401 = () => send(401, { message: 'Old token expired.' })
      return
    }
    if (path === '/mentor/profile' || path.startsWith('/mentor/profile/')) {
      if (request.method === 'GET' && feed.profileServiceUnavailable) {
        return send(503, { message: 'Profile service unavailable.' })
      }
      if (path.endsWith('/deactivate') || path.endsWith('/reactivate')) {
        if (feed.failNextStatusChange) {
          feed.failNextStatusChange = false
          return send(503, { message: 'Profile service unavailable.' })
        }
        const active = path.endsWith('/reactivate')
        feed.profileStatusChanges.push(active)
        profiles.set(account, active)
        if (feed.deferNextStatusChange) {
          feed.deferNextStatusChange = false
          feed.releaseStatusChange = () => send(200, {
            data: { id: accountIds[account], introduction: 'Retired profile response', is_active: active },
          })
          return
        }
      } else if (request.method === 'POST' || request.method === 'PATCH') {
        let body = ''
        for await (const chunk of request) body += chunk
        details.set(account, JSON.parse(body))
        if (request.method === 'POST') profiles.set(account, true)
      }
      const active = profiles.get(account)
      return active === null
        ? send(404, { message: 'Mentor profile not found.' })
        : send(200, { data: { id: accountIds[account], introduction: null, experience: null, ...details.get(account), is_active: active } })
    }
    const accountInbox = feed.inboxes.get(account)
    if (path === '/notifications/unread-count') {
      feed.unreadRequests.push(account)
      const unread_count = accountInbox
        ? accountInbox.filter(({ read_at }) => !read_at).length
        : feed.notificationScenario ? (account === 'mentor' ? 12 : 3) : (account === 'second-mentor' ? 2 : 0)
      const data = { unread_count }
      if (feed.holdUnreadCount === account) {
        feed.holdUnreadCount = undefined
        feed.releaseUnreadCount = () => send(200, { data })
        return
      }
      return send(200, { data })
    }
    if (request.method === 'GET' && /^\/notifications\/[^/]+$/.test(path)) {
      feed.notificationDetailRequests.push({ account, path })
      return send(404, {})
    }
    if (request.method === 'PATCH' && path === '/notifications/read-all' && accountInbox) {
      const unread = accountInbox.filter(({ read_at }) => !read_at)
      for (const item of unread) item.read_at = '2026-12-07T00:00:00Z'
      return send(200, { updated_count: unread.length })
    }
    const notificationRead = /^\/notifications\/([^/]+)\/read$/.exec(path)
    if (request.method === 'PATCH' && notificationRead && accountInbox) {
      const item = accountInbox.find(({ id }) => id === notificationRead[1])
      if (!item) return send(404, {})
      item.read_at = '2026-12-07T00:00:00Z'
      feed.inboxReads.push({ account, id: item.id })
      return send(200, { message: 'Notification marked as read.' })
    }
    if (path === '/notifications/fixture-delayed/read' && request.method === 'PATCH') {
      feed.notificationWrites.push(account)
      feed.releaseNotificationRead = () => send(200, {})
      return
    }
    if (path === '/notifications/fixture-unread/read' && request.method === 'PATCH') {
      feed.notificationWrites.push(account)
      return send(200, {})
    }
    if (path === '/notifications') {
      const page = Number(url.searchParams.get('page'))
      feed.notificationRequests.push({ account, page })
      if (accountInbox) {
        const perPage = Number(url.searchParams.get('per_page'))
        return send(200, {
          data: accountInbox.slice((page - 1) * perPage, page * perPage),
          meta: { total: accountInbox.length, current_page: page, last_page: Math.max(1, Math.ceil(accountInbox.length / perPage)) },
        })
      }
      if (feed.notificationScenario) {
        const item = (id, title, action_url, read_at = '2026-12-07T00:00:00Z') => ({
          id,
          type: 'fixture',
          data: { title, action_url },
          read_at,
          created_at: '2026-12-07T00:00:00Z',
        })
        const data = page === 1 ? [
          item('fixture-read', `${account} read notification`, '/peer-learning/mentors'),
          item('fixture-unread', 'Open unread notification', '/peer-learning/mentors', null),
          item('fixture-delayed', 'Delayed unread notification', '/peer-learning/mentors', null),
          item('fixture-external', 'External notification', 'https://outside.example/'),
          item('fixture-text', 'Notification without an action'),
        ] : [item('fixture-page-2', `${account} page two notification`)]
        return send(200, { data, meta: { total: 12, current_page: page, last_page: 2 } })
      }
      return send(200, {
        data: [{
          id: 'old-feed-link',
          data: { title: 'Learning Needs link from earlier activity', action_url: feedPath },
          read_at: '2026-12-07T00:00:00Z',
        }],
        meta: { total: 1, current_page: 1, last_page: 1 },
      })
    }
    if (path === '/mentors/published-posts') {
      const page = Number(url.searchParams.get('page'))
      const last = feed.lastPublishedPage ?? 2
      feed.publishedRequests.push({ account, ...Object.fromEntries(url.searchParams) })
      return send(200, {
        data: page <= last ? [publishedPost(account, page)] : [],
        meta: { total: last, current_page: page, last_page: last, per_page: 12 },
      })
    }
    if (path.startsWith('/mentors/posts/')) {
      if (path === '/mentors/posts/107') {
        return send(200, {
          data: {
            ...fixtureRecommendationPost(),
            viewer_request_status: feed.learningNeedMatched ? 'pending' : null,
          },
        })
      }
      return send(200, { data: publishedPost(account, Number(path.split('/').at(-1))) })
    }
    if (request.method === 'POST' && path === '/peer-learning/bookings/101/confirm') {
      return send(200, { data: { id: 101, status: 'confirmed' } })
    }
    if (request.method === 'PATCH' && path === '/mentor/posts/101'
      || request.method === 'POST' && /^\/mentor\/posts\/101\/(publish|pause|resume|archive)$/.test(path)
      || request.method === 'POST' && /^\/peer-learning\/matches\/101\/(accept|cancel)$/.test(path)) {
      return send(200, { data: publishedPost(account, 101) })
    }
    if (path === feedPath) {
      feed.requests.push(account)
      if (!profiles.get(account)) return send(403, { message: 'Forbidden.' })
      const sendFeed = () => send(200, {
        data: Array.from({ length: 8 }, (_, index) => ({
          id: index + 1,
          title: account === 'second-mentor' ? 'Second mentor feed fixture' : feedTitle,
          learner: { name: 'Fixture learner' },
          status: 'open',
        })),
        meta: { total: 8, current_page: 1, last_page: 1, per_page: 10 },
      })
      if (url.searchParams.get('search') === 'delayed') {
        feed.releaseDelayedResponse = sendFeed
        return
      }
      return sendFeed()
    }
    if (path === ownNeedsPath) {
      feed.ownNeedRequests.push(account)
      const data = feed.ownNeeds ?? Array.from({ length: 8 }, (_, index) => ({
        id: index + 1, title: `${account} own learning need ${index + 1}`, source: 'feed', status: 'open',
        matches_count: 0, created_at: '2026-12-07T00:00:00Z',
      }))
      return send(200, {
        data,
        meta: { total: data.length, current_page: 1, last_page: 1 },
      })
    }
    if (path === '/mentor/posts' && account === 'mentor') {
      return send(200, { data: [{
        id: 100,
        title: 'Published mentor fixture',
        description: 'A long description for a published Mentor Post. '.repeat(18),
        status: 'published',
        teaching_mode: 'online',
        availability_slots: [],
        max_participants: 1,
      }] })
    }
    if (path === '/marketplace/my-requests') feed.marketplaceRequests.push(account)
    if (path === '/marketplace/matches/items' || path === '/marketplace/matches/wanted') {
      return send(200, { data: [], meta: { matched_creation_enabled: false, pagination: null } })
    }

    return send(200, { data: [], meta: { total: 0, current_page: 1, last_page: 1 } })
  }
}

// Run with node --test tests/learning-needs-feed.test.mjs from frontend.
test('Learning Needs navigation and displayed data follow mentor eligibility and the current session', { timeout: 90_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-learning-feed-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => {
    for (const close of cleanup.reverse()) await close()
  })
  const accounts = new Map([
    ['student', null], ['mentor', true], ['learner', null], ['second-mentor', true],
    ['admin', true], ['suspended', true],
  ])
  const feed = {
    requests: [], profileStatusChanges: [], unreadRequests: [], marketplaceRequests: [], writes: [],
    notificationWrites: [], notificationRequests: [], publishedRequests: [], ownNeedRequests: [],
    recommendationRequests: [], mentorRequestWrites: [],
    inboxes: new Map(), inboxReads: [], notificationDetailRequests: [],
  }
  const server = await createServer({
    root,
    configFile: false,
    envDir: false,
    define: {
      'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1'),
      'import.meta.env.VITE_BACKEND_URL': JSON.stringify('/'),
      'import.meta.env.VITE_REVERB_APP_KEY': JSON.stringify('fixture-key'),
    },
    cacheDir: join(directory, 'vite'),
    optimizeDeps: { exclude: ['laravel-echo'] },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [
      vue(),
      {
        name: 'echo-fixture',
        enforce: 'pre',
        resolveId(id) { if (id === 'laravel-echo') return '\0echo-fixture' },
        load(id) {
          if (id !== '\0echo-fixture') return
          return `
            export default class Echo {
              constructor(options) {
                if (window.fixtureEchoUnavailable) throw new Error('Echo is unavailable')
                this.options = options
                ;(window.fixtureSockets ??= []).push(this)
              }
              private(channel) {
                this.channel = channel
                return {
                  notification: (handler) => { this.handler = handler },
                  subscribed: (handler) => { this.connected = handler; queueMicrotask(handler) },
                }
              }
              leave(channel) { this.left = channel }
              disconnect() { this.disconnected = true }
            }
          `
        },
      },
      {
        name: 'mutation-fixture',
        resolveId(id) { if (id === '/fixture-mutations.js') return '\0fixture-mutations' },
        load(id) {
          if (id !== '\0fixture-mutations') return
          return `
            import { createApp, effectScope } from 'vue'
            import { onlineManager, useMutation, VUE_QUERY_CLIENT } from '@tanstack/vue-query'
            import { queryClient } from '@/services/queryClient'
            import { createPeerLearningRequest } from '@/features/peer-learning/api/peerLearningRequest.api'
            import { marketplaceApi } from '@/features/marketplace/api/marketplaceApi'
            import { useSaveMentorPost, useTransitionMentorPost } from '@/features/mentor/queries/useMentor'
            import { useRespondToMentorRequest } from '@/features/mentor/queries/useIncomingMentorRequests'
            import { useCancelLearnerMatch, useConfirmBooking } from '@/features/peer-learning/queries/useMentoringBooking'
            import { useSendListingRequest } from '@/features/marketplace/composables/useMarketplace'

            export { onlineManager }

            export async function runDiscoveryMutation(action) {
              const app = createApp({})
              app.provide(VUE_QUERY_CLIENT, queryClient)
              const scope = effectScope()
              const run = scope.run(() => app.runWithContext(() => {
                if (action === 'edit') {
                  const { mutateAsync } = useSaveMentorPost()
                  return () => mutateAsync({ id: 101, payload: { title: 'Updated public post' } })
                }
                if (action === 'accept') {
                  const { mutateAsync } = useRespondToMentorRequest()
                  return () => mutateAsync({ matchId: 101, decision: action })
                }
                if (action === 'cancel') {
                  const { mutateAsync } = useCancelLearnerMatch()
                  return () => mutateAsync(101)
                }
                if (action === 'request-item') {
                  const { mutateAsync } = useSendListingRequest(90)
                  return () => mutateAsync({ message: 'Local request feedback' })
                }
                if (action === 'confirm-booking') {
                  const { mutateAsync } = useConfirmBooking()
                  return () => mutateAsync(101)
                }
                const { mutateAsync } = useTransitionMentorPost()
                return () => mutateAsync({ id: 101, action })
              }))
              try {
                await run()
              } finally {
                scope.stop()
              }
            }

            export function startMutation(area, marker, { prepare, direct, retry } = {}) {
              const scope = effectScope()
              const client = queryClient
              const result = { entered: false, errors: 0, successes: 0 }
              result.mutation = scope.run(() => useMutation({
                mutationKey: [marker],
                mutationFn: () => area === 'marketplace'
                  ? marketplaceApi.sendRequest(90, { message: marker })
                  : createPeerLearningRequest({
                    subject_offering_id: 1,
                    title: marker,
                    description: 'Synthetic browser regression need.',
                    preferred_mode: 'either',
                  }),
                onMutate: prepare ? async () => {
                  result.entered = true
                  await new Promise((resolve) => { result.release = resolve })
                } : undefined,
                retry: retry ? () => {
                  onlineManager.setOnline(false)
                  return true
                } : false,
                retryDelay: 0,
                onError: () => { result.errors++ },
                onSuccess: () => { result.successes++ },
              }, client))
              if (direct) result.mutation.mutate()
              else result.promise = result.mutation.mutateAsync().then(() => 'success', (error) => error.code)
              result.entry = client.getMutationCache().find({ mutationKey: [marker] })
              result.stop = () => scope.stop()
              return result
            }
          `
        },
      },
      { name: 'learning-feed-fixture', configureServer(vite) { vite.middlewares.use(fixtureApi(accounts, feed)) } },
    ],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const tab = await openBrowser(directory, cleanup)
  const feedLink = 'a[href="/peer-learning/feed"]'
  const at = (path) => tab.evaluate(`location.pathname === ${JSON.stringify(path)} && !!document.querySelector('#sidebar')`)
  const hasFeedLink = () => tab.evaluate(`!!document.querySelector('${feedLink}')`)
  const showsFeed = () => tab.evaluate(`document.body?.innerText.includes('${feedTitle}')`)
  const warningCount = () => tab.evaluate(`[...document.querySelectorAll('.toast--warning')].filter(toast => toast.textContent.includes('${denialWarning}')).length`)
  const hasToast = (text) => tab.evaluate(`[...document.querySelectorAll('.toast')].some(toast => toast.textContent.includes(${JSON.stringify(text)}))`)
  const hasText = (selector, text) => tab.evaluate(`document.querySelector(${JSON.stringify(selector)})?.textContent.includes(${JSON.stringify(text)}) ?? false`)
  async function clickButton(label, scope = 'body') {
    const selector = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
      .find(button => button.textContent.trim() === ${JSON.stringify(label)} && !button.disabled)`
    await until(() => tab.evaluate(`Boolean(${selector})`), `Button was not available: ${label}`)
    await tab.evaluate(`(${selector}).click()`)
  }
  // Dialogs close through the header close button (aria-label), not a footer Cancel button.
  async function clickCloseButton(label, scope = 'body') {
    const selector = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
      .find(button => button.getAttribute('aria-label') === ${JSON.stringify(label)} && !button.disabled)`
    await until(() => tab.evaluate(`Boolean(${selector})`), `Close button was not available: ${label}`)
    await tab.evaluate(`(${selector}).click()`)
  }
  const dialogIsOpen = (scope) => tab.evaluate(`!!document.querySelector(${JSON.stringify(scope + '[open]')})`)
  const navigateInApp = (path) => tab.evaluate(`import('/src/router/index.ts').then(({ default: router }) => router.push(${JSON.stringify(path)}).then(() => true))`)
  const switchAccount = (account) => tab.evaluate(`import('/src/modules/auth/authToken.ts').then(({ saveToken }) => saveToken(${JSON.stringify(account)}))`)
  const useStorageEvent = () => tab.evaluate(`window.dispatchEvent(new StorageEvent('storage', {
    key: 'campusbridge_token', storageArea: localStorage,
  }))`)
  const currentSocket = (id) => tab.evaluate(`window.fixtureSockets?.at(-1)?.channel === 'App.Models.User.${id}'
    && !window.fixtureSockets.at(-1).disconnected`)
  const search = (text) => tab.evaluate(`(() => { const input = document.querySelector('.learning-feed input[type="search"]'); input.value = ${JSON.stringify(text)}; input.dispatchEvent(new Event('input', { bubbles: true })) })()`)

  await tab.navigate(origin + feedPath)
  await until(() => tab.evaluate('location.pathname === "/login"'), 'A guest was not redirected to login')
  await tab.evaluate('localStorage.setItem("campusbridge_token", "student")')
  await tab.navigate(origin + feedPath)
  await until(() => at(ownNeedsPath), 'A student without a profile was not redirected')
  await until(async () => await warningCount() === 1, 'The direct navigation warning did not appear once')
  assert.equal(await hasFeedLink(), false)
  assert.equal(await tab.evaluate(`!!document.querySelector('a[href="/peer-learning/mentors"]')`), true)
  assert.deepEqual(feed.requests, [])
  await tab.evaluate('document.querySelector(".toast--warning button").click()')

  await navigateInApp('/notifications')
  await until(() => tab.evaluate('!!document.querySelector(".notification-row")'), 'Notification fixture did not load')
  await tab.evaluate('document.querySelector(".notification-row").click()')
  await until(() => at(ownNeedsPath), 'A notification link bypassed the feed guard')
  await until(async () => await warningCount() === 1, 'The notification navigation warning did not appear once')
  assert.deepEqual(feed.requests, [])
  await tab.evaluate('document.querySelector(".toast--warning button").click()')
  assert.equal(await hasText('#peer-learning-title', 'My Learning Needs'), true)
  await clickButton('Create Learning Need')
  await until(() => hasText('dialog[open] #request-dialog-title', 'Create Learning Need'), 'The learner could not open the create dialog')
  await clickCloseButton('Close form', '.create-dialog[open]')
  await until(async () => !(await dialogIsOpen('.create-dialog')), 'The create dialog was not dismissed')

  await navigateInApp('/peer-learning/mentor')
  await clickButton('Create Profile', '.mentor-profile-overview')
  await until(() => tab.evaluate(`!!document.querySelector('#mentor-profile-introduction')`), 'Mentor registration dialog did not open')
  await tab.evaluate(`document.querySelector('#mentor-profile-introduction').closest('form').requestSubmit()`)
  await until(hasFeedLink, 'The feed link did not appear after registration')
  await clickButton('Manage Profile', '.mentor-profile-overview')
  await until(() => hasText('.mentor-profile-dialog[open]', 'Save Profile'), 'The profile editor did not open')
  assert.equal(await hasText('.mentor-profile-dialog[open]', 'Deactivate Profile'), false)
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  await tab.evaluate(`(() => { const field = document.querySelector('#mentor-profile-introduction'); field.value = 'Fixture mentor introduction'; field.dispatchEvent(new Event('input', { bubbles: true })) })()`)
  await clickButton('Save Profile', '.mentor-profile-dialog[open]')
  await until(() => hasText('.mentor-profile-overview', 'Fixture mentor introduction'), 'Saving the profile did not update the overview')
  assert.deepEqual(feed.profileStatusChanges, [])

  await navigateInApp('/profile')
  await clickButton('Manage Mentor Profile')
  await clickButton('Deactivate Profile', '.mentor-profile-dialog[open]')
  await clickButton('Cancel', '.confirm-dialog[open]')
  assert.equal(await hasText('.mentor-profile-dialog[open]', 'Mentor status: Active'), true)
  await tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) => {
    queryClient.setQueryData(['mentor-discovery', 'mentors', {}], [])
    queryClient.setQueryData(['mentor-discovery', 'recommendations', 1, 5], [])
  })`)
  await clickButton('Deactivate Profile', '.mentor-profile-dialog[open]')
  await clickButton('Deactivate Profile', '.confirm-dialog[open]')
  await until(() => hasText('.mentor-profile-dialog[open]', 'Mentor status: Inactive'), 'My Profile did not reflect deactivation')
  await until(async () => !(await hasFeedLink()), 'My Profile deactivation did not hide the feed')
  assert.equal(await tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) =>
    queryClient.getQueryCache().findAll({ queryKey: ['mentor-discovery'] })
      .filter(({ state }) => state.isInvalidated).length
  )`), 2)
  await clickButton('Reactivate Profile', '.mentor-profile-dialog[open]')
  await until(hasFeedLink, 'My Profile reactivation did not restore feed access')
  await clickCloseButton('Close mentor profile form', '.mentor-profile-dialog[open]')
  await until(async () => !(await dialogIsOpen('.mentor-profile-dialog')), 'The mentor profile dialog was not dismissed')
  assert.deepEqual(feed.profileStatusChanges.splice(0), [false, true])
  await navigateInApp('/peer-learning/mentor')

  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  assert.equal(await hasText('.confirm-dialog[open]', 'pending requests and existing bookings'), true)
  await clickButton('Cancel', '.confirm-dialog[open]')
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  assert.deepEqual(feed.profileStatusChanges, [])

  feed.failNextStatusChange = true
  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  await clickButton('Deactivate Profile', '.confirm-dialog[open]')
  await until(() => hasToast('Something went wrong on the server. Please try again.'), 'The failed status change was not reported')
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  assert.equal(await hasFeedLink(), true)

  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  await clickButton('Deactivate Profile', '.confirm-dialog[open]')
  await until(() => hasText('.mentor-profile-overview', 'Mentor status: Inactive'), 'Deactivation did not update the status')
  await until(() => hasToast('Mentor profile deactivated.'), 'The deactivation success toast was missing')
  assert.equal(await hasFeedLink(), false)
  await navigateInApp(feedPath)
  await until(() => at(ownNeedsPath), 'An inactive mentor was not redirected')
  await until(async () => await warningCount() === 1, 'The inactive mentor warning did not appear once')
  assert.deepEqual(feed.requests, [])
  await tab.evaluate('document.querySelector(".toast--warning button").click()')

  await navigateInApp('/peer-learning/mentor')
  await clickButton('Reactivate Profile', '.mentor-profile-overview')
  await until(hasFeedLink, 'Reactivation did not restore feed access')
  await until(() => hasToast('Mentor profile reactivated.'), 'The reactivation success toast was missing')
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  assert.deepEqual(feed.profileStatusChanges, [false, true])
  await tab.evaluate(`document.querySelector('${feedLink}').click()`)
  await until(showsFeed, 'The registered mentor could not load the feed')
  assert.equal(await warningCount(), 0)

  const viewportWidths = [1440, 960, 768, 390]
  for (const width of viewportWidths) {
    await tab.resize(width, 700)
    const layout = await tab.evaluate(`(() => {
      const badge = document.querySelector('.feed-summary')
      const range = new Range()
      range.selectNodeContents(badge)
      return {
        badgeLines: range.getClientRects().length,
        searchWidth: document.querySelector('.search-field input').clientWidth,
        overflow: document.documentElement.scrollWidth > innerWidth,
      }
    })()`)
    assert.equal(layout.badgeLines, 1, `The count badge wrapped at ${width}px`)
    assert.ok(layout.searchWidth >= 150, `The search input narrowed to ${layout.searchWidth}px at ${width}px`)
    assert.equal(layout.overflow, false, `The feed overflowed at ${width}px`)
  }

  await tab.resize(900, 620)
  await tab.evaluate('window.scrollTo(0, 420)')
  await navigateInApp(ownNeedsPath)
  await until(() => tab.evaluate('scrollY === 0'), 'Fresh navigation retained the previous page scroll position')
  for (const width of viewportWidths) {
    await tab.resize(width, 620)
    const layout = await tab.evaluate(`(() => {
      const action = document.querySelector('.create-button').getBoundingClientRect()
      return {
        visible: action.top >= document.querySelector('.topbar').getBoundingClientRect().bottom
          && action.bottom <= innerHeight && action.right <= innerWidth,
        overflow: document.documentElement.scrollWidth > innerWidth,
      }
    })()`)
    assert.equal(layout.visible, true, `The create button was obscured at ${width}px`)
    assert.equal(layout.overflow, false, `My Learning Needs overflowed at ${width}px`)
  }
  await tab.resize(900, 620)
  await tab.evaluate('history.back()')
  await until(() => at(feedPath), 'Back did not return to the feed')
  await until(() => tab.evaluate('scrollY === 420'), 'Back did not restore the previous scroll position')
  await tab.evaluate('history.forward()')
  await until(() => at(ownNeedsPath), 'Forward did not return to My Learning Needs')
  await until(() => tab.evaluate('scrollY === 0'), 'Forward did not restore the My Learning Needs position')
  await navigateInApp(feedPath)
  await until(showsFeed, 'The feed did not load after returning from My Learning Needs')

  await navigateInApp(ownNeedsPath)
  const successfulRequests = feed.requests.length
  feed.profileServiceUnavailable = true
  await navigateInApp(feedPath)
  await until(() => hasText('.learning-feed [role="alert"]', profileError), 'A transient profile failure did not show retry feedback')
  assert.equal(await at(feedPath), true)
  assert.equal(await showsFeed(), false)
  assert.equal(await warningCount(), 0)
  assert.equal(feed.requests.length, successfulRequests)
  feed.profileServiceUnavailable = false
  await clickButton('Try again', '.learning-feed')
  await until(showsFeed, 'Retry did not restore the authorized feed')

  accounts.set('student', false)
  await search('access changed')
  await until(() => at(ownNeedsPath), 'A feed denial did not remove the mentor from the page')
  await until(async () => !(await hasFeedLink()), 'The feed link stayed visible after access was revoked')
  assert.equal(await showsFeed(), false)

  await switchAccount('mentor')
  await navigateInApp(feedPath)
  await until(showsFeed, 'An active mentor could not load the feed')
  await navigateInApp(ownNeedsPath)
  await until(() => hasText('body', 'mentor own learning need 1'), 'Mentor needs were not loaded before switching')
  await navigateInApp(feedPath)
  await until(showsFeed, 'The mentor feed did not reload')
  await tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) => { window.retiredClient = queryClient })`)
  await search('delayed')
  await until(() => feed.releaseDelayedResponse, 'The mentor request did not reach the fixture')
  await tab.evaluate(`(() => {
    localStorage.setItem('campusbridge_token', 'learner')
    window.dispatchEvent(new StorageEvent('storage', { key: 'campusbridge_token', storageArea: localStorage }))
  })()`)
  await until(() => at(ownNeedsPath), 'The cross-tab account switch did not close the feed')
  feed.releaseDelayedResponse()
  await until(() => hasText('body', 'learner own learning need 1'), 'The learner’s own needs did not load')
  assert.equal(await hasText('body', 'mentor own learning need 1'), false)
  assert.equal(await tab.evaluate('window.retiredClient.getQueryCache().getAll().length'), 0)
  await until(() => tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) =>
    queryClient.getQueriesData({ queryKey: ['peer-learning', 'feed'] }).length === 0
  )`), 'The previous mentor’s feed remained in the query cache')
  assert.equal(await hasFeedLink(), false)
  assert.equal(await showsFeed(), false)

  await switchAccount('mentor')
  await navigateInApp('/peer-learning/mentor')
  await until(() => hasText('.post-copy', 'Published mentor fixture'), 'The published Mentor Post did not render')
  const descriptionLines = await tab.evaluate(`(() => {
    const description = document.querySelector('.post-copy p')
    return Math.round(description.clientHeight / parseFloat(getComputedStyle(description).lineHeight))
  })()`)
  assert.equal(descriptionLines, 3)
  await until(() => currentSocket(2), 'The first mentor did not subscribe')

  await tab.evaluate(`import('/src/services/http.ts').then(({ http }) => {
    window.old401 = http.get('/fixture/delayed-401').catch((error) => error.code)
  })`)
  await until(() => feed.releaseDelayed401, 'The delayed HTTP request did not reach the fixture')
  await tab.evaluate("localStorage.setItem('campusbridge_token', 'second-mentor')")
  feed.releaseDelayed401()
  assert.equal(await tab.evaluate('window.old401'), 'ERR_CANCELED')
  assert.equal(await tab.evaluate("localStorage.getItem('campusbridge_token')"), 'second-mentor')
  await useStorageEvent()
  await until(() => currentSocket(4), 'The second mentor did not subscribe')
  assert.equal(await tab.evaluate(`window.fixtureSockets.some((socket) =>
    socket.left === 'App.Models.User.2' && socket.disconnected)
  `), true)
  assert.equal(await tab.evaluate('window.fixtureSockets.at(-1).options.auth.headers.Authorization'), 'Bearer second-mentor')
  assert.equal(await tab.evaluate('window.fixtureSockets.at(-1).options.authEndpoint'), '/api/broadcasting/auth')
  await until(() => tab.evaluate(`!!document.querySelector('[aria-label="Notifications, 2 unread"]')`), 'The second account unread count was not displayed')
  const secondMentorUnreadReads = () => feed.unreadRequests.filter((account) => account === 'second-mentor').length
  const readsBeforeEvent = secondMentorUnreadReads()
  await tab.evaluate(`window.fixtureSockets.findLast(({ channel }) => channel === 'App.Models.User.2').handler({ id: 'retired-event' })`)
  assert.equal(secondMentorUnreadReads(), readsBeforeEvent)
  await tab.evaluate("window.fixtureSockets.at(-1).handler({ id: 'current-event' })")
  await until(() => secondMentorUnreadReads() > readsBeforeEvent, 'A live event did not refresh the current unread count')

  await switchAccount('mentor')
  await until(() => currentSocket(2), 'The first mentor did not reconnect')
  await until(() => hasText('.mentor-profile-overview', 'Mentor status: Active'), 'The first mentor did not return')
  feed.deferNextStatusChange = true
  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  await clickButton('Deactivate Profile', '.confirm-dialog[open]')
  await until(() => feed.releaseStatusChange, 'The delayed profile mutation did not reach the fixture')
  await switchAccount('second-mentor')
  await until(() => currentSocket(4), 'The second mentor did not reconnect')
  feed.releaseStatusChange()
  await until(() => hasText('.mentor-profile-overview', 'Mentor status: Active'), 'A delayed status mutation affected the new mentor')
  assert.equal(await hasText('body', 'Retired profile response'), false)
  assert.equal(await hasToast('Mentor profile deactivated.'), false)
  await navigateInApp(feedPath)
  await until(() => hasText('body', 'Second mentor feed fixture'), 'The second account did not load its own feed')
  assert.equal(await showsFeed(), false)

  await navigateInApp('/my-requests')
  await until(() => at('/my-requests'), 'Marketplace Item Requests did not load')
  await until(() => feed.marketplaceRequests.includes('second-mentor'), 'Marketplace did not request the new account history')
  assert.equal(await tab.evaluate(`!!document.querySelector('a[href="/marketplace/matched-items"]')`), true)
  assert.equal(await tab.evaluate(`import('/src/router/index.ts').then(({ default: router }) =>
    router.options.scrollBehavior(router.resolve('/my-requests'), router.resolve('${feedPath}'), { top: 123 })
  )`), false)

  accounts.set('mentor', true)
  await switchAccount('mentor')
  await navigateInApp(feedPath)
  await until(showsFeed, 'The mentor could not reload the feed before signing out')
  await tab.evaluate(`[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Sign out').click()`)
  await until(() => tab.evaluate('location.pathname === "/login"'), 'The mentor was not logged out')
  await until(() => tab.evaluate('!!document.querySelector("#login-email")'), 'The sign-in form did not load')
  await tab.evaluate(`(() => {
    for (const [id, value] of [['login-email', 'learner@campus.example'], ['login-password', 'fixture-password']]) {
      const input = document.getElementById(id)
      input.value = value
      input.dispatchEvent(new Event('input', { bubbles: true }))
    }
  })()`)
  await clickButton('Sign in')
  await until(() => at('/dashboard'), 'The next account did not sign in through the form')
  await navigateInApp(feedPath)
  await until(() => at(ownNeedsPath), 'The next learner was not redirected')
  assert.equal(await hasFeedLink(), false)
  assert.equal(await showsFeed(), false)
  assert.equal(feed.requests.includes('learner'), false)

  await switchAccount('admin')
  await until(() => at('/admin/dashboard'), 'The administrator did not reach the admin area')
  await navigateInApp(feedPath)
  assert.equal(await at('/admin/dashboard'), true)
  assert.equal(feed.requests.includes('admin'), false)

  await switchAccount('suspended')
  await until(() => tab.evaluate('location.pathname === "/login"'), 'The suspended account was not redirected to login')
  assert.equal(feed.requests.includes('suspended'), false)

  await switchAccount('mentor')
  await navigateInApp(ownNeedsPath)
  await until(() => at(ownNeedsPath), 'The mutation fixture session did not load')
  await tab.evaluate(`import('/fixture-mutations.js').then((fixture) => {
    window.mutationFixture = fixture
    window.oldPeerWrite = fixture.startMutation('peer', 'old peer write', { prepare: true, direct: true })
    window.oldMarketplaceWrite = fixture.startMutation('marketplace', 'old marketplace write', { prepare: true })
  })`)
  await until(() => tab.evaluate('window.oldPeerWrite.entered && window.oldMarketplaceWrite.entered'), 'Both writes must reach the async preparation step')
  await tab.evaluate(`(() => {
    window.mutationFixture.onlineManager.setOnline(false)
    window.offlineWrite = window.mutationFixture.startMutation('peer', 'old offline write')
  })()`)
  await until(() => tab.evaluate('window.offlineWrite.mutation.isPaused.value'), 'The old write must be paused offline')

  await switchAccount('second-mentor')
  await until(() => at(ownNeedsPath), 'The new account did not load')
  await tab.evaluate(`(() => {
    window.oldPeerWrite.release()
    window.oldMarketplaceWrite.release()
    window.mutationFixture.onlineManager.setOnline(true)
  })()`)
  await until(() => tab.evaluate("window.oldPeerWrite.mutation.error.value?.code === 'ERR_CANCELED'"), 'Retired mutate call did not cancel')
  assert.equal(await tab.evaluate('window.oldMarketplaceWrite.promise'), 'ERR_CANCELED')
  assert.equal(await tab.evaluate('window.oldPeerWrite.errors + window.oldMarketplaceWrite.errors'), 0)
  assert.equal(await tab.evaluate('window.offlineWrite.mutation.isPaused.value'), true)
  assert.deepEqual(feed.writes, [])

  await tab.evaluate(`(() => {
    window.currentPeerWrite = window.mutationFixture.startMutation('peer', 'current peer write', { prepare: true })
  })()`)
  await until(() => tab.evaluate('window.currentPeerWrite.entered'), 'The current Peer Learning write did not prepare')
  await tab.evaluate('window.currentPeerWrite.release()')
  assert.equal(await tab.evaluate('window.currentPeerWrite.promise'), 'success')
  await tab.evaluate(`(() => {
    window.currentMarketplaceWrite = window.mutationFixture.startMutation('marketplace', 'current marketplace write', { direct: true })
  })()`)
  await until(() => tab.evaluate('window.currentMarketplaceWrite.successes === 1'), 'The current Marketplace write did not complete')
  assert.deepEqual(feed.writes, [
    { account: 'second-mentor', path: ownNeedsPath, marker: 'current peer write' },
    { account: 'second-mentor', path: '/marketplace/listings/90/requests', marker: 'current marketplace write' },
  ])

  await tab.evaluate(`(() => {
    window.retryingWrite = window.mutationFixture.startMutation('marketplace', 'retry', { retry: true })
  })()`)
  await until(() => tab.evaluate('window.retryingWrite.mutation.isPaused.value'), 'The retry did not pause after the first request')
  await switchAccount('mentor')
  await until(() => at(ownNeedsPath), 'The next account did not load')
  await tab.evaluate(`(() => {
    window.mutationFixture.onlineManager.setOnline(true)
    window.retryingWrite.entry.continue().catch(() => {})
  })()`)
  assert.equal(await tab.evaluate('window.retryingWrite.promise'), 'ERR_CANCELED')
  assert.deepEqual(feed.writes.slice(2), [
    { account: 'second-mentor', path: '/marketplace/listings/90/requests', marker: 'retry' },
  ])
  await tab.evaluate(`[
    window.oldPeerWrite, window.oldMarketplaceWrite, window.offlineWrite,
    window.currentPeerWrite, window.currentMarketplaceWrite, window.retryingWrite,
  ].forEach((handle) => handle.stop())`)

  await t.test('My Learning Needs shows For you only for currently eligible needs and refreshes on live match notifications', async () => {
    const need = (id, title, overrides = {}) => ({
      id,
      title,
      description: 'Recommendation eligibility fixture.',
      learning_goal: null,
      preferred_mode: 'online',
      preferred_availability: null,
      preferred_start_date: null,
      preferred_end_date: null,
      preferred_start_time: null,
      preferred_end_time: null,
      subject_offering_id: 1,
      custom_topic_id: null,
      custom_topic: null,
      learner_id: accountIds.mentor,
      source: 'feed',
      status: 'open',
      matches_count: 0,
      has_recommendations: false,
      created_at: '2026-12-07T00:00:00Z',
      updated_at: '2026-12-07T00:00:00Z',
      ...overrides,
    })
    const needs = [
      need(21, 'Eligible recommendation need', { has_recommendations: true }),
      need(22, 'No recommendation need'),
      need(23, 'Closed recommendation need', { status: 'closed', has_recommendations: true }),
      need(24, 'Missing flag need', {}),
      need(25, 'Direct recommendation need', { source: 'direct', has_recommendations: true }),
      need(26, 'Live match need'),
      need(27, 'Event-only match need'),
    ]
    delete needs[3].has_recommendations
    feed.ownNeeds = needs
    await tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) =>
      queryClient.invalidateQueries({ queryKey: ['peer-learning', 'requests', 'list'] }))`)
    await until(() => hasText('body', 'Eligible recommendation need'), 'Custom learning needs did not load')

    const cardForYou = (title) => tab.evaluate(`(() => {
      const card = [...document.querySelectorAll('.feed-card')]
        .find((item) => item.querySelector('h2')?.textContent.trim() === ${JSON.stringify(title)})
      return Boolean(card) && [...card.querySelectorAll('button')]
        .some((button) => button.textContent.trim() === 'For you')
    })()`)

    assert.equal(await cardForYou('Eligible recommendation need'), true)
    assert.equal(await cardForYou('No recommendation need'), false)
    assert.equal(await cardForYou('Closed recommendation need'), false)
    assert.equal(await cardForYou('Missing flag need'), false)
    assert.equal(await cardForYou('Direct recommendation need'), false)
    assert.equal(await cardForYou('Live match need'), false)
    assert.equal(await cardForYou('Event-only match need'), false)

    await tab.evaluate(`(() => {
      const card = [...document.querySelectorAll('.feed-card')]
        .find((item) => item.querySelector('h2')?.textContent.trim() === 'Eligible recommendation need')
      ;[...card.querySelectorAll('button')].find((button) => button.textContent.trim() === 'For you').click()
    })()`)
    await until(() => tab.evaluate(`location.pathname === '/peer-learning/mentors'
      && new URLSearchParams(location.search).get('learningRequest') === '21'`),
    'The For you action did not open that need’s recommendations')
    await navigateInApp(ownNeedsPath)
    await until(() => hasText('body', 'Eligible recommendation need'), 'My Learning Needs did not return')
    await until(() => currentSocket(2), 'The learner socket was not subscribed before live events')

    feed.ownNeeds = needs.map((item) =>
      item.id === 26 || item.id === 27 ? { ...item, has_recommendations: true } : item)
    const ownRequestsBefore = feed.ownNeedRequests.length
    await tab.evaluate(`window.fixtureSockets.at(-1).handler({
      id: 'live-learner-match',
      type: 'App\\\\Notifications\\\\PeerLearning\\\\LearnerMentorPostMatched',
      event: 'peer_learning.mentor_post_match_found',
    })`)
    await until(() => cardForYou('Live match need'), 'A live match notification did not reveal For you')
    await until(() => feed.ownNeedRequests.length > ownRequestsBefore,
      'A live match notification did not refresh the learning needs list')
    assert.equal(await cardForYou('No recommendation need'), false)

    const ownRequestsBeforeEventOnly = feed.ownNeedRequests.length
    await tab.evaluate(`window.fixtureSockets.at(-1).handler({
      id: 'live-learner-match-event-only',
      event: 'peer_learning.mentor_post_match_found',
    })`)
    await until(() => cardForYou('Event-only match need'), 'An event-only match notification did not reveal For you')
    await until(() => feed.ownNeedRequests.length > ownRequestsBeforeEventOnly,
      'An event-only match notification did not refresh the learning needs list')

    const ownRequestsBeforeUnrelated = feed.ownNeedRequests.length
    await tab.evaluate(`window.fixtureSockets.at(-1).handler({
      id: 'unrelated-peer-event',
      type: 'peer_learning.mentor_response',
    })`)
    await delay(150)
    assert.equal(feed.ownNeedRequests.length, ownRequestsBeforeUnrelated)
    delete feed.ownNeeds
  })

  await t.test('recommendation refetch after a successful mentor request treats request_not_open as a terminal state', async () => {
    feed.learningNeedMatched = false
    feed.recommendationError = undefined
    await switchAccount('mentor')
    await navigateInApp('/peer-learning/mentors?learningRequest=88')
    await until(() => hasText('.find-mentors', 'Recommended Post Fixture'), 'Recommendation fixture did not load')
    assert.equal(await tab.evaluate(`document.querySelectorAll('.rec-card').length`), 1)
    const request88 = () => feed.recommendationRequests.filter(({ requestId }) => requestId === 88)
    assert.equal(request88().length, 1)
    assert.equal(request88()[0].limit, 6)

    await clickButton('View Profile', '.rec-card')
    await until(() => hasText('.mentor-dialog--profile[open]', 'Recommended Post Fixture'),
      'Profile did not open for the recommended mentor')
    await clickButton('View', '.profile-post-card')
    await until(() => hasText('.mentor-dialog--post[open]', 'Request Mentor'),
      'Post detail did not open for the recommended post')
    await until(() => tab.evaluate(`[...document.querySelectorAll('.mentor-dialog--post[open] button')]
      .some(button => button.textContent.trim() === 'Send Request' && !button.disabled)`),
    'Send Request was not ready')

    const recBeforeSend = request88().length
    await clickButton('Send Request', '.mentor-dialog--post[open]')
    await until(() => feed.mentorRequestWrites.some(({ requestId, mentor_post_id }) =>
      requestId === 88 && mentor_post_id === 107), 'Mentor request POST did not reach the fixture')
    await until(() => hasText('.mentor-dialog--post[open]', 'Request sent.'),
      'Successful request did not update the post status')
    await until(() => request88().length > recBeforeSend,
      'Recommendation query was not invalidated and refetched after the request')
    await until(() => hasText('.mentor-notice', 'This learning request is no longer open for recommendations.'),
      'The terminal recommendation state was not displayed')
    const refetched = request88()
    assert.equal(refetched.length, recBeforeSend + 1)
    assert.equal(refetched.at(-1).status, 409)
    await delay(1300)
    assert.equal(request88().length, recBeforeSend + 1,
      'A request_not_open recommendation response was automatically retried')

    await clickCloseButton('Close mentor post details', '.mentor-dialog--post[open]')
    await until(async () => !(await dialogIsOpen('.mentor-dialog--post')), 'Post dialog did not close')
    assert.equal(await tab.evaluate(`document.querySelectorAll('.rec-card').length`), 0,
      'The requested mentor reappeared after the successful request')
    assert.equal(await hasText('.find-mentors', 'Recommended Mentor Fixture'), false,
      'The requested mentor remained visible after the successful request')
    assert.equal(await tab.evaluate(`Boolean(document.querySelector('.mentor-notice[role="status"]'))`), true)
    assert.equal(await tab.evaluate(`[...document.querySelectorAll('.mentor-notice button, .find-mentors .mentor-error button')]
      .some(button => button.textContent.trim() === 'Try again')`),
    false, 'The terminal recommendation state displayed a retry button')
    assert.equal(await hasText('.mentor-notice', 'could not be loaded'), false)

    feed.recommendationError = 'server_error'
    await navigateInApp('/peer-learning/mentors?learningRequest=89')
    await until(() => hasText('.mentor-error', 'Recommended mentors could not be loaded.'),
      'A generic recommendation error was not displayed')
    assert.equal(await hasText('.mentor-error', 'The server could not load recommended mentors. Check the Laravel log for details.'), true)
    const request89 = () => feed.recommendationRequests.filter(({ requestId }) => requestId === 89)
    await until(() => request89().length >= 2, 'A non-terminal recommendation error was not retried')
    assert.equal(await tab.evaluate(`[...document.querySelectorAll('.mentor-error button')]
      .some(button => button.textContent.trim() === 'Try again')`), true)
    assert.equal(await tab.evaluate(`document.querySelectorAll('.mentor-notice').length`), 0)

    feed.recommendationError = undefined
    await clickButton('Try again', '.mentor-error')
    await until(() => hasText('.find-mentors', 'Recommended Post Fixture'),
      'Retry did not recover from a transient recommendation error')
    delete feed.learningNeedMatched
  })

  await t.test('Marketplace inbox pages, navigation, and realtime are scoped to the current account', async () => {
    const path = '/notifications/marketplace'
    feed.notificationScenario = true
    await tab.navigate(origin + path)
    await until(() => hasText('.unread-count', '12 unread across your account'), 'Server total was missing')
    await until(() => currentSocket(2), 'Reload did not subscribe for the current user')
    assert.equal(await tab.evaluate('window.fixtureSockets.length'), 1)
    assert.equal(await hasText('.mark-all-button', 'Mark all account notifications as read'), true)
    assert.equal(await hasText('.notification-list', 'Notification without an action'), true)

    feed.logoutStatus = 503
    const logoutAttempts = feed.logoutAttempts
    await clickButton('Sign out')
    await until(() => feed.logoutAttempts > logoutAttempts, 'The logout request did not reach the fixture')
    assert.equal(await currentSocket(2), true)
    assert.equal(await tab.evaluate('window.fixtureSockets.length'), 1)
    assert.equal(await at(path), true)
    feed.logoutStatus = undefined

    await clickButton('Next', '.pagination')
    await until(() => hasText('.notification-list', 'mentor page two notification'), 'Page two did not load')
    assert.ok(feed.notificationRequests.some(({ account, page }) => account === 'mentor' && page === 2))
    assert.equal(await hasText('.unread-count', '12 unread'), true)
    await clickButton('Previous', '.pagination')
    await until(() => hasText('.notification-list', 'mentor read notification'), 'Page one did not reload')
    const clickNotification = (title) => tab.evaluate(`[...document.querySelectorAll('.notification-item')]
      .find((row) => row.querySelector('strong').textContent.trim() === ${JSON.stringify(title)}).click()`)

    await clickNotification('External notification')
    assert.equal(await at(path), true)
    await clickNotification('mentor read notification')
    await until(() => at('/peer-learning/mentors'), 'Read notification did not navigate')
    assert.deepEqual(feed.notificationWrites, [])

    const readsBeforeReopen = feed.notificationRequests.length
    await navigateInApp(path)
    await until(() => feed.notificationRequests.length > readsBeforeReopen, 'Reopening the Marketplace inbox did not refresh its list')
    await until(() => hasText('.notification-list', 'Open unread notification'), 'Unread row was missing')
    await clickNotification('Open unread notification')
    await until(() => at('/peer-learning/mentors'), 'Unread notification did not navigate after being marked read')
    assert.deepEqual(feed.notificationWrites, ['mentor'])
    await navigateInApp(path)
    await until(() => hasText('.notification-list', 'Delayed unread notification'), 'Delayed row was missing')

    await tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) => {
      window.notificationInvalidations = 0
      const invalidate = queryClient.invalidateQueries.bind(queryClient)
      queryClient.invalidateQueries = (filters, options) => {
        if (filters.queryKey?.[0] === 'notifications') window.notificationInvalidations++
        return invalidate(filters, options)
      }
      window.previousNotificationSocket = window.fixtureSockets.at(-1)
      const event = { id: 'transaction-1', type: 'marketplace_transaction', event: 'scheduled' }
      window.previousNotificationSocket.handler(event)
      window.previousNotificationSocket.handler(event)
    })`)
    await until(() => tab.evaluate('window.notificationInvalidations === 1'), 'The duplicate event did not refresh the inbox once')
    assert.equal(await hasToast('A marketplace meeting was scheduled.'), false)

    const authorize = `window.fixtureSockets.at(-1).options.channelAuthorization.customHandler`
    const authParams = "{ socketId: 'fixture.1', channelName: 'private-' + window.fixtureSockets.at(-1).channel }"
    feed.broadcastAuthStatus = 403
    const authError = await tab.evaluate(`new Promise((resolve) =>
      ${authorize}(${authParams}, (error) => resolve(error?.message)))`)
    assert.equal(authError, 'Broadcast authorization failed (403)')
    assert.equal(await currentSocket(2), true)
    feed.broadcastAuthStatus = undefined
    feed.deferBroadcastAuth = true
    await tab.evaluate(`window.retiredAuthCallbacks = 0;
      void ${authorize}(${authParams}, () => window.retiredAuthCallbacks++)`)
    await until(() => feed.releaseBroadcastAuth, 'Delayed channel auth did not reach the fixture')
    await clickNotification('Delayed unread notification')
    await until(() => feed.releaseNotificationRead, 'Delayed mark-read did not reach the fixture')

    await switchAccount('second-mentor')
    await until(() => hasText('.notification-list', 'second-mentor read notification'), 'Switched inbox was missing')
    await until(() => currentSocket(4), 'Switched account was not subscribed')
    feed.releaseNotificationRead()
    feed.releaseBroadcastAuth()
    await tab.evaluate("window.previousNotificationSocket.handler({ id: 'old-event', message: 'Retired toast fixture' })")
    assert.equal(await tab.evaluate('window.retiredAuthCallbacks'), 0)
    assert.equal(await tab.evaluate('window.previousNotificationSocket.disconnected'), true)
    assert.equal(await tab.evaluate('window.notificationInvalidations'), 1)
    assert.equal(await at(path), true)
    assert.equal(await hasToast('Retired toast fixture'), false)
    assert.equal(await hasText('.unread-count', '3 unread'), true)
    assert.deepEqual(feed.notificationWrites, ['mentor', 'mentor'])

    feed.broadcastAuthStatus = 401
    const unconfirmedExpiry = await tab.evaluate(`new Promise((resolve) =>
      ${authorize}(${authParams}, (error) => resolve(error?.message)))`)
    assert.equal(unconfirmedExpiry, 'Broadcast authorization failed (401)')
    assert.equal(await at(path), true)
    feed.expiredAccount = 'second-mentor'
    await tab.evaluate(`void ${authorize}(${authParams}, () => {})`)
    await until(() => tab.evaluate('location.pathname === "/login"'), 'Current channel auth 401 did not retire the session')
    assert.equal(await tab.evaluate('window.fixtureSockets.at(-1).disconnected'), true)
    feed.broadcastAuthStatus = undefined
    feed.expiredAccount = undefined
  })

  await t.test('published browsing preserves filters, capacity, pagination, and discovery invalidation', async () => {
    const path = '/peer-learning/published-posts'
    await switchAccount('mentor')
    await navigateInApp(path)
    await until(() => hasText('.post-list', 'mentor published post 1'), 'Published page did not load for a student')
    assert.equal(await hasText('.post-list', '1 / 3 learners'), true)
    await clickButton('View', '.post-list')
    await until(() => hasText('dialog[open]', 'Published catalogue fixture'), 'Public detail did not open')
    await tab.evaluate("document.querySelector('dialog[open]').close()")

    await tab.evaluate(`(() => {
      const search = document.querySelector('.post-search input')
      search.value = 'Algebra'
      search.dispatchEvent(new Event('input', { bubbles: true }))
      const mode = document.querySelector('#post-teaching-mode')
      mode.value = 'online'
      mode.dispatchEvent(new Event('change', { bubbles: true }))
    })()`)
    await until(() => feed.publishedRequests.some((request) =>
      request.page === '1' && request.search === 'Algebra' && request.teaching_mode === 'online'),
    'Search and filter were not sent together')
    await clickButton('Next', '.pagination')
    await until(() => hasText('.post-list', 'mentor published post 2'), 'Published page two did not load')
    assert.ok(feed.publishedRequests.some((request) => request.page === '2' && request.search === 'Algebra'))

    feed.lastPublishedPage = 1
    await tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) =>
      queryClient.invalidateQueries({ queryKey: ['mentor-discovery'] }))`)
    await until(() => hasText('.post-list', 'mentor published post 1'), 'A shrinking result set stranded the page')

    for (const action of ['edit', 'publish', 'pause', 'resume', 'archive', 'accept', 'cancel']) {
      const requestCount = feed.publishedRequests.length
      const invalidated = await tab.evaluate(`Promise.all([
        import('/src/services/queryClient.ts'), import('/fixture-mutations.js'),
      ]).then(async ([{ queryClient }, fixture]) => {
        const recommendation = ['mentor-discovery', 'recommendations', 99, 6]
        queryClient.setQueryData(recommendation, [])
        await fixture.runDiscoveryMutation(${JSON.stringify(action)})
        return queryClient.getQueryState(recommendation).isInvalidated
      })`)
      assert.equal(invalidated, true, `Recommendation cache survived ${action}`)
      assert.ok(feed.publishedRequests.length > requestCount, `Published list did not refresh after ${action}`)
    }

    await switchAccount('learner')
    await until(() => hasText('.post-list', 'learner published post 1'), 'Ordinary learner could not browse after switching')
    assert.equal(await hasText('.post-list', 'mentor published post 1'), false)
    assert.equal(await hasFeedLink(), false)
  })

  const toastCount = (text) => tab.evaluate(`[...document.querySelectorAll('.toast')]
    .filter(toast => toast.textContent.includes(${JSON.stringify(text)})).length`)
  const bellShows = (count) => tab.evaluate(`document.querySelector('.notification-bell')?.getAttribute('aria-label')
    === ${JSON.stringify(count ? 'Notifications, ' + count + ' unread' : 'Notifications')}`)
  const welcome = 'Welcome back, mentor!'
  const emitNotification = (id) => tab.evaluate(`window.fixtureSockets.at(-1).handler({ id: ${JSON.stringify(id)} })`)
  const addToInbox = (account, ...items) => feed.inboxes.get(account).unshift(...items)
  const notification = (id, type, title, data = {}) => ({
    id, type, read_at: null, created_at: '2026-12-07T00:00:00Z',
    data: { title, message: title, ...data },
  })

  async function openLogin() {
    await tab.evaluate('localStorage.removeItem("campusbridge_token")')
    await tab.navigate(origin + '/login')
    await until(() => tab.evaluate('!!document.querySelector("#login-email")'), 'The login form is missing')
  }

  async function submitLogin(account) {
    await tab.evaluate(`(() => {
      const values = ${JSON.stringify([['login-email', account + '@campus.example'], ['login-password', 'fixture-password']])};
      for (const [id, value] of values) {
        const field = document.getElementById(id);
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
      }
      document.querySelector('.login-form').requestSubmit();
    })()`)
  }

  async function watchPopups() {
    await tab.evaluate(`(() => {
      window.popupObserver?.disconnect()
      window.popups = []
      const observed = new WeakSet()
      window.popupObserver = new MutationObserver((changes) => {
        for (const change of changes) {
          for (const node of change.addedNodes) {
            if (!(node instanceof Element)) continue
            for (const popup of node.matches('.toast') ? [node] : node.querySelectorAll('.toast')) {
              if (observed.has(popup)) continue
              observed.add(popup)
              window.popups.push(popup.textContent)
            }
          }
        }
      })
      window.popupObserver.observe(document.body, { childList: true, subtree: true })
    })()`)
  }

  const clickInboxRow = (title) => tab.evaluate(`[...document.querySelectorAll('.notification-row')]
    .find(row => row.querySelector('.notification-title').textContent.trim() === ${JSON.stringify(title)}).click()`)

  await t.test('explicit login keeps the welcome and shows offline unread notifications only in the bell and inbox', async () => {
    const offlineMatch = notification('match-item', 'marketplace_matching_item_found', 'New Matching Item Found', {
      action_url: '/marketplace/matched-items?direction=items', action_label: 'View Match',
    })
    feed.inboxes.set('mentor', [offlineMatch])
    feed.inboxes.set('learner', [notification('learner-notice', 'booking_confirmed', 'Learner-only booking')])

    await openLogin()
    await watchPopups()
    await submitLogin('unknown')
    await until(() => hasText('.login-form', 'Unable to sign in.'), 'Login error was missing')
    assert.equal(await toastCount('Welcome back'), 0)

    await submitLogin('mentor')
    await until(() => at('/dashboard'), 'Successful login did not reach the dashboard')
    await until(() => bellShows(1), 'The bell did not display the authoritative offline unread count')
    await until(() => hasToast(welcome), 'Welcome toast did not survive navigation')
    assert.equal(await toastCount(welcome), 1)
    const popups = await tab.evaluate('window.popups')
    assert.equal(popups.length, 1)
    assert.match(popups[0], /Welcome back, mentor!/)
    await tab.evaluate('document.querySelector(".notification-bell").click()')
    await until(() => hasText('.notification-list', offlineMatch.data.title), 'Offline match was missing from the inbox')
    assert.equal(await hasText('.notification-list', 'View Match'), true)
    await clickInboxRow(offlineMatch.data.title)
    await until(() => tab.evaluate('document.querySelector("#matches-tab-items")?.ariaSelected === "true"'),
      'Opening the Wanted owner notification did not show Matching Items')
    assert.deepEqual(feed.inboxReads, [{ account: 'mentor', id: offlineMatch.id }])
    await until(() => bellShows(0), 'Opening the offline match did not update the bell')
    assert.deepEqual(feed.notificationDetailRequests, [])

    await tab.navigate(origin + '/dashboard')
    await until(() => currentSocket(2), 'Session restoration did not subscribe')
    assert.equal(await toastCount(welcome), 0)
    assert.equal(await toastCount('Unread Notifications'), 0)
  })

  await t.test('incoming Marketplace, Peer Learning and booking events refresh both inbox views without popups', async () => {
    await navigateInApp('/notifications/marketplace')
    await until(() => hasText('.notification-list', 'New Matching Item Found'), 'Marketplace inbox was missing')
    await watchPopups()

    const request = notification('marketplace-request', 'marketplace_transaction', 'New Marketplace request', { event: 'request_created' })
    const offer = notification('marketplace-offer', 'marketplace_transaction', 'New Marketplace offer', { event: 'offer_created' })
    addToInbox('mentor', request, offer)
    await emitNotification(request.id)
    await emitNotification(request.id)
    await emitNotification(offer.id)
    await until(() => hasText('.notification-list', offer.data.title), 'Marketplace inbox did not refresh for the offer')
    assert.equal(await hasText('.notification-list', request.data.title), true)
    await until(() => bellShows(2), 'Marketplace events did not refresh the bell with the server count')
    assert.equal(await tab.evaluate('document.querySelectorAll(".notification-item.unread").length'), 2)

    await navigateInApp('/notifications')
    await until(() => hasText('.notification-list', request.data.title), 'Global inbox was missing')
    const match = notification('match-wanted', 'marketplace_matching_wanted_found', 'New Matching Wanted Post', {
      message: 'A student is looking for your donation post "<b>Laptop</b>".',
      action_url: '/marketplace/matched-items?direction=wanted',
      action_label: 'View Match',
    })
    const incoming = [
      match,
      notification('request-accepted', 'marketplace_transaction', 'Marketplace meeting scheduled', { event: 'scheduled' }),
      notification('request-rejected', 'marketplace_transaction', 'Marketplace transaction declined', { event: 'rejected' }),
      notification('listing-saved', 'marketplace_listing_saved', 'A student saved your listing'),
      notification('mentor-request', 'peer_learning.mentor_request_received', 'New mentor request'),
      notification('mentor-response', 'peer_learning.mentor_request_responded', 'Mentor responded to your request'),
      notification('booking-confirmed', 'peer_learning.booking_confirmed', 'Your session was confirmed'),
      notification('booking-cancelled', 'peer_learning.booking_cancelled', 'Your session was cancelled'),
      notification('arrangement-updated', 'peer_learning.mentor_arrangement_changed', 'Mentor arrangement changed'),
    ]
    addToInbox('mentor', ...incoming)
    await tab.evaluate(`for (const id of ${JSON.stringify(incoming.map(({ id }) => id))}) {
      window.fixtureSockets.at(-1).handler({ id })
    }`)
    await until(() => bellShows(11), 'Incoming events did not refresh the authoritative count')
    for (const item of incoming) {
      await until(() => hasText('.notification-list', item.data.title), item.data.title + ' was missing from the global inbox')
    }
    assert.equal(await hasText('.notification-list', '<b>Laptop</b>'), true)
    assert.equal(await tab.evaluate('!!document.querySelector(".notification-message b")'), false)
    assert.deepEqual(await tab.evaluate('window.popups'), [])
    assert.deepEqual(feed.notificationDetailRequests, [])

    await navigateInApp('/notifications/marketplace')
    await until(() => hasText('.notification-list', 'New Matching Wanted Post'), 'Supply match was missing from Marketplace inbox')
    await tab.evaluate(`[...document.querySelectorAll('.notification-item')]
      .find(row => row.textContent.includes('New Matching Wanted Post') && row.textContent.includes('View Match')).click()`)
    await until(() => tab.evaluate('document.querySelector("#matches-tab-wanted")?.ariaSelected === "true"'),
      'Opening the supply owner notification did not show Matching Wanted Posts')
    assert.deepEqual(feed.inboxReads.at(-1), { account: 'mentor', id: match.id })
    await until(() => bellShows(10), 'Reading the match did not update the bell')
    assert.deepEqual(await tab.evaluate('window.popups'), [])
  })

  await t.test('local Marketplace and booking actions still display success toasts', async () => {
    await tab.evaluate(`import('/fixture-mutations.js').then(({ runDiscoveryMutation }) => runDiscoveryMutation('request-item'))`)
    assert.equal(await hasToast('Marketplace request sent successfully.'), true)
    await tab.evaluate(`import('/fixture-mutations.js').then(({ runDiscoveryMutation }) => runDiscoveryMutation('confirm-booking'))`)
    assert.equal(await hasToast('Booking confirmed!'), true)
  })

  await t.test('reconnect catches up and retired socket callbacks cannot refresh the next account', async () => {
    await navigateInApp('/notifications')
    await until(() => hasText('.notification-list', 'Marketplace meeting scheduled'), 'Inbox did not reopen')
    await watchPopups()

    const missed = notification('while-disconnected', 'peer_learning.booking_confirmed', 'Saved during socket disconnect')
    addToInbox('mentor', missed)
    await tab.evaluate('window.fixtureSockets.at(-1).connected()')
    await until(() => hasText('.notification-list', missed.data.title), 'Re-subscription did not catch up on saved events')
    await until(() => bellShows(11), 'Re-subscription did not refresh the bell')

    feed.holdUnreadCount = 'mentor'
    feed.releaseUnreadCount = undefined
    await emitNotification('hold-mentor-count')
    await until(() => feed.releaseUnreadCount, 'The previous account count request did not start')
    await tab.evaluate('window.retiredSocket = window.fixtureSockets.at(-1)')
    await switchAccount('learner')
    await until(() => currentSocket(3), 'The new account did not subscribe')
    await until(() => hasText('.notification-list', 'Learner-only booking'), 'The next account inbox was missing')
    await until(() => bellShows(1), 'The new account did not receive its unread count')
    feed.releaseUnreadCount()
    await delay(150)
    const previousCalls = feed.unreadRequests.length
    await tab.evaluate(`window.retiredSocket.handler({ id: 'retired-inbox-event' }); window.retiredSocket.connected();`)
    await delay(150)
    assert.equal(feed.unreadRequests.length, previousCalls)
    assert.equal(await hasText('.notification-list', missed.data.title), false)
    assert.equal(await bellShows(1), true)
    assert.deepEqual(await tab.evaluate('window.popups'), [])

    await clickButton('Mark all as read')
    await until(() => bellShows(0), 'Read All did not update the active account')
    assert.equal(feed.inboxes.get('mentor').filter(item => !item.read_at).length, 11)
  })

  await t.test('when Echo cannot start, login feedback and notification polling still work', async () => {
    feed.inboxes.set('learner', [])
    await openLogin()
    await watchPopups()
    await tab.evaluate(`(() => {
      window.fixtureEchoUnavailable = true
      const nativeSetInterval = window.setInterval.bind(window)
      window.setInterval = (callback, timeout, ...args) =>
        nativeSetInterval(callback, timeout === 30000 ? 200 : timeout, ...args)
    })()`)
    await submitLogin('learner')
    await until(() => at('/dashboard'), 'Learner login did not reach the dashboard')
    await until(() => hasToast('Welcome back, learner!'), 'Welcome was coupled to Echo startup')
    await tab.evaluate('document.querySelector(".notification-bell").click()')
    await until(() => hasText('.notifications-panel', 'No notifications yet'), 'Learner inbox did not load')
    const readsBeforePolling = feed.unreadRequests.length

    const polled = notification('offline-socket', 'peer_learning.mentor_response', 'New activity while Echo is down')
    addToInbox('learner', polled)
    await until(() => bellShows(1), 'Polling did not discover the new unread count')
    await until(() => hasText('.notification-list', polled.data.title), 'Polling did not update the inbox')
    assert.ok(feed.unreadRequests.slice(readsBeforePolling).includes('learner'))
    assert.equal(await tab.evaluate('window.fixtureSockets?.length ?? 0'), 0)
    assert.deepEqual(feed.notificationDetailRequests, [])
    const popups = await tab.evaluate('window.popups')
    assert.equal(popups.length, 1)
    assert.match(popups[0], /Welcome back, learner!/)
  })
})
