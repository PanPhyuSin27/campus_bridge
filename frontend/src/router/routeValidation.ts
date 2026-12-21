import type { LocationQuery, RouteLocationNormalized } from 'vue-router'
import {
  historyStatusFilterLabels,
  requestLinkId,
} from '../features/marketplace/utils/marketplaceTransactionMessages'

export const NOT_FOUND_LOCATION = { path: '/404' } as const

export function isPositiveSafeIntegerRouteId(value: unknown): number | null {
  if (typeof value !== 'string' || !/^[1-9][0-9]*$/.test(value)) return null
  const parsed = Number(value)
  return Number.isSafeInteger(parsed) ? parsed : null
}

type QueryValidator = (value: unknown) => boolean

const oneOf = (...allowed: readonly string[]): QueryValidator =>
  (value) => typeof value === 'string' && allowed.includes(value)

const positiveInteger: QueryValidator = (value) =>
  typeof value === 'string' && requestLinkId(value) !== null

const freeText: QueryValidator = (value) => typeof value === 'string'

const internalRedirect: QueryValidator = (value) =>
  typeof value === 'string'
  && value.startsWith('/')
  && !value.startsWith('//')
  && !value.startsWith('/\\')

const historyStatus = oneOf(...Object.keys(historyStatusFilterLabels))
const yesFlag: QueryValidator = oneOf('1')

type QuerySchema = Record<string, QueryValidator>

const routeQuerySchemas: Record<string, QuerySchema> = {
  login: {
    redirect: internalRedirect,
    reason: oneOf('inactivity'),
  },
  notifications: { filter: oneOf('all', 'unread') },
  'admin-notifications': { filter: oneOf('all', 'unread') },
  profile: { section: oneOf('password', 'mentor') },
  'admin-profile': { section: oneOf('password', 'mentor') },
  'peer-learning-requests': { create: yesFlag },
  'peer-learning-bookings': { booking: positiveInteger },
  'matched-mentors': { match: positiveInteger },
  'find-mentors': { learningRequest: positiveInteger },
  'mentor-center': {
    section: oneOf('posts', 'incoming', 'learners', 'bookings'),
    booking: positiveInteger,
    create_profile: yesFlag,
    request: positiveInteger,
  },
  'study-materials': {
    upload: yesFlag,
    preview: positiveInteger,
  },
  marketplace: { create: yesFlag },
  'marketplace-matched-items': { direction: oneOf('items', 'wanted') },
  'seller-requests': {
    view: oneOf('incoming-requests', 'sent-offers', 'received-offers'),
    request: positiveInteger,
    transaction: positiveInteger,
    status: historyStatus,
    search: freeText,
    page: positiveInteger,
  },
  'seller-requests-list': {
    tab: oneOf('items', 'requests', 'offers'),
    item: positiveInteger,
    request: positiveInteger,
    transaction: positiveInteger,
    status: historyStatus,
    search: freeText,
    page: positiveInteger,
  },
  'my-requests': {
    request: positiveInteger,
    item: positiveInteger,
    transaction: positiveInteger,
    status: historyStatus,
    search: freeText,
    page: positiveInteger,
  },
  'admin-students': {
    status: oneOf('all', 'active', 'suspended', 'inactive'),
  },
  'admin-subject-offerings': {
    open: oneOf('create'),
    draft: yesFlag,
    subject_id: positiveInteger,
  },
}

const dynamicIdRouteNames = new Set([
  'marketplace-detail',
  'marketplace-edit',
  'seller-requests',
])

const sellerHistoryQueryValidators: QuerySchema = {
  item: positiveInteger,
  request: positiveInteger,
  transaction: positiveInteger,
  status: historyStatus,
  search: freeText,
  page: positiveInteger,
}

function hasQueryValue(query: LocationQuery, key: string): boolean {
  return Object.hasOwn(query, key) && query[key] !== undefined
}

function validateQueryKeys(query: LocationQuery, schema: QuerySchema): boolean {
  for (const [key, validate] of Object.entries(schema)) {
    if (hasQueryValue(query, key) && !validate(query[key])) return false
  }
  return true
}

function validateSellerRequestsListQuery(query: LocationQuery): boolean {
  if (!validateQueryKeys(query, sellerHistoryQueryValidators)) return false
  if (!hasQueryValue(query, 'tab')) {
    return !hasQueryValue(query, 'direction')
  }

  const tab = query.tab
  if (typeof tab !== 'string' || !['items', 'requests', 'offers'].includes(tab)) {
    return false
  }

  if (!hasQueryValue(query, 'direction')) return true
  const direction = query.direction

  if (tab === 'requests') return direction === 'incoming'
  if (tab === 'offers') return direction === 'sent' || direction === 'received'
  return false
}

/**
 * The obsolete `?tab=requests&direction=sent` URL is rewritten to Sent
 * Requests. It is valid only when it is the only direction/tab pair and every
 * other supported parameter is valid too.
 */
export function isLegacySentRequestsQueryValid(query: LocationQuery): boolean {
  if (query.tab !== 'requests' || query.direction !== 'sent') return false
  return validateQueryKeys(query, sellerHistoryQueryValidators)
}

/**
 * Legacy listing-scoped URLs use `?view=...` before being rewritten to the
 * current My Posts history URL. Validate every value before normalizing so
 * invalid values are never silently dropped.
 */
export function isLegacySellerRequestsQueryValid(query: LocationQuery): boolean {
  return validateQueryKeys(query, routeQuerySchemas['seller-requests']!)
}

export function isRouteQueryValid(
  routeName: unknown,
  query: LocationQuery,
): boolean {
  if (typeof routeName !== 'string') return true
  if (routeName === 'seller-requests-list') {
    return validateSellerRequestsListQuery(query)
  }
  const schema = routeQuerySchemas[routeName]
  return schema ? validateQueryKeys(query, schema) : true
}

export function hasValidDynamicRouteParams(
  to: Pick<RouteLocationNormalized, 'name' | 'params'>,
): boolean {
  if (typeof to.name !== 'string' || !dynamicIdRouteNames.has(to.name)) return true
  return isPositiveSafeIntegerRouteId(to.params.id) !== null
}

/**
 * Preserve unrelated query keys (for example a responsive test marker) while
 * replacing the supported keys with their normalized values.
 */
export function buildQueryPreservingUnknown(
  query: LocationQuery,
  excludedKeys: readonly string[],
  overrides: Record<string, string | undefined>,
): LocationQuery {
  const excluded = new Set(excludedKeys)
  const result: LocationQuery = {}
  for (const [key, value] of Object.entries(query)) {
    if (!excluded.has(key)) result[key] = value
  }
  for (const [key, value] of Object.entries(overrides)) {
    if (value !== undefined) result[key] = value
  }
  return result
}
