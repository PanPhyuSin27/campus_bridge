<script setup lang="ts">
import { computed, ref, type Component } from "vue";
import { RouterLink, useRouter, type RouteLocationRaw } from "vue-router";
import {
  Bell,
  BookOpen,
  Building2,
  Calendar,
  ChevronDown,
  FileTextIcon,
  GraduationCap,
  Handshake,
  Inbox,
  LucideBell,
  LucideFileText,
  LucidePackage,
  MapPin,
  PackagePlus,
  Sparkles,
  Upload,
} from "@lucide/vue";
import campusHeroArt from "../../assets/campus-hero.svg";
import BaseButton from "../../components/ui/BaseButton.vue";
import BaseCard from "../../components/ui/BaseCard.vue";
import BaseEmptyState from "../../components/ui/BaseEmptyState.vue";
import {
  useCampusLocations,
  useMyListings,
} from "../../features/marketplace/composables/useMarketplace";
import { useMyStudyMaterials } from "../../features/study-materials/queries/useMyStudyMaterials";
import { useStudyMaterials } from "../../features/study-materials/queries/useStudyMaterials";
import { usePeerLearningRequests } from "../../features/peer-learning/queries/usePeerLearningRequests";
import {
  useNotifications,
  useUnreadNotificationCount,
} from "../../features/notifications/queries/useNotifications";
import { useLearnerMatches } from "../../features/peer-learning/queries/useMentoringBooking";
import { useOpenNotification } from "../../features/notifications/mutations/useNotificationActions";
import type { LearnerMatch } from "../../features/peer-learning/interfaces/mentoringBooking.interface";
import NotificationBell from "@/features/notifications/components/NotificationBell.vue";

const router = useRouter();
const { data: myListings } = useMyListings();
const {
  data: campusLocationsResponse,
  isPending: isCampusLocationsPending,
  isError: isCampusLocationsError,
  refetch: refetchCampusLocations,
} = useCampusLocations();
const { data: myUploads } = useMyStudyMaterials({ per_page: 1 });
const { data: myLearningRequests } = usePeerLearningRequests({ per_page: 1 });
const { data: unreadNotificationCount } = useUnreadNotificationCount();
const openNotification = useOpenNotification();
const {
  data: learnerMatchesData,
  isPending: isLearnerMatchesPending,
  isError: isLearnerMatchesError,
} = useLearnerMatches();
const {
  data: recentNotificationsPage,
  isPending: isRecentNotificationsPending,
  isError: isRecentNotificationsError,
} = useNotifications(5);
const {
  data: recentMaterialsPage,
  isPending: isRecentMaterialsPending,
  isError: isRecentMaterialsError,
  refetch: refetchRecentMaterials,
} = useStudyMaterials({ per_page: 5 });

const recentMaterials = computed(() => recentMaterialsPage.value?.data ?? []);
const recentNotifications = computed(() => recentNotificationsPage.value?.data ?? []);
const learnerMatches = computed(() => learnerMatchesData.value ?? []);
const campusLocations = computed(() =>
  (campusLocationsResponse.value?.data ?? []).filter((location) => location.is_active),
);
const areAllLocationsVisible = ref(false);
const visibleCampusLocations = computed(() =>
  areAllLocationsVisible.value ? campusLocations.value : campusLocations.value.slice(0, 5),
);

function formatNotificationDate(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "";

  return new Intl.DateTimeFormat(undefined, {
    timeZone: "Asia/Yangon",
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
    hour12: true,
  }).format(date);
}

function learnerMatchDestination(match: LearnerMatch): RouteLocationRaw {
  if (match.booking) {
    return {
      name: "peer-learning-bookings",
      query: { booking: String(match.booking.id) },
    };
  }

  return {
    name: "matched-mentors",
    query: { match: String(match.id) },
  };
}

const statistics = computed(() => [
  {
    icon: LucidePackage,
    label: "My marketplace items",
    value: myListings.value?.meta.total ?? "—",
    to: { name: "seller-requests-list" },
  },
  {
    icon: BookOpen,
    label: "My study uploads",
    value: myUploads.value?.meta.total ?? "—",
    to: { name: "my-uploads" },
  },
  {
    icon: FileTextIcon,
    label: "My learning needs",
    value: myLearningRequests.value?.meta.total ?? "—",
    to: { name: "peer-learning-requests" },
  },
  {
    icon: Calendar,
    label: "My Bookings",
    value: isLearnerMatchesPending.value ? "—" : learnerMatches.value.length,
    to: { name: "matched-mentors" },
  },
  // {
  //   icon: Bell,
  //   label: "Unread notifications",
  //   value: unreadNotificationCount.value ?? "—",
  //   to: { name: "notifications", query: { filter: "unread" } },
  // },
]);

const quickActions: {
  icon: Component;
  title: string;
  description: string;
  to?: RouteLocationRaw;
}[] = [
  {
    icon: LucidePackage,
    title: "Create item",
    description: "Sell, donate or post a needed item",
    to: { name: "marketplace", query: { create: "1" } },
  },
  {
    icon: Upload,
    title: "Upload Material",
    description: "Share class notes and lecture files",
    to: { name: "study-materials", query: { upload: "1" } },
  },
  {
    icon: LucideFileText,
    title: "Create Learning Needs",
    description: "Choose a topic; time is optional",
    to: { name: "peer-learning-requests", query: { create: "1" } },
  },
  {
    icon: GraduationCap,
    title: "Become a Mentor",
    description: "Create your profile and publish mentor posts",
    to: { name: "profile", query: { section: "mentor" } },
  },
];
</script>

<template>
  <section class="dashboard" aria-labelledby="dashboard-title">
    <header class="dashboard-hero" aria-labelledby="dashboard-title">
      <div class="dashboard-hero__copy">
        <p class="dashboard-hero__eyebrow"><span aria-hidden="true"></span> UCS (Pyay, Yangon, Taungoo) · CAMPUSBRIDGE</p>
        <h1 id="dashboard-title">Welcome to <span>CampusBridge</span></h1>
        <p class="dashboard-hero__description">
          Exchange resources, learn from peers, and make the most of your campus community.
        </p>

      </div>

      <div class="dashboard-hero__art" aria-hidden="true">
        <img :src="campusHeroArt" alt="" />
      </div>
    </header>

    <section class="grid4" aria-label="Dashboard statistics">
      <BaseCard
        v-for="stat in statistics"
        :key="stat.label"
        as="article"
        :class="['stat', { 'stat-link': Boolean(stat.to) }]"
        :role="stat.to ? 'link' : undefined"
        :tabindex="stat.to ? 0 : undefined"
        @click="stat.to && router.push(stat.to)"
        @keydown.enter="stat.to && router.push(stat.to)"
      >
        <span class="stat-icon">
          <component :is="stat.icon" :size="26" aria-hidden="true" />
        </span>
        <div>
          <strong>{{ stat.value }}</strong>
          <div class="small">{{ stat.label }}</div>
        </div>
      </BaseCard>
    </section>

    <div class="bar">
      <h2>Quick actions</h2>
    </div>

    <section class="grid4" aria-label="Quick actions">
      <template v-for="action in quickActions" :key="action.title">
        <RouterLink v-if="action.to" :to="action.to" class="quick">
          <component
            :is="action.icon"
            class="quick-icon"
            :size="23"
            aria-hidden="true"
          />
          <strong>{{ action.title }}</strong>
          <small>{{ action.description }}</small>
        </RouterLink>
        <button
          v-else
          class="quick quick-unavailable"
          type="button"
          disabled
        >
          <component
            :is="action.icon"
            class="quick-icon"
            :size="23"
            aria-hidden="true"
          />
          <strong>{{ action.title }}</strong>
          <small>{{ action.description }}</small>
        </button>
      </template>
    </section>

    <div class="layout2">
      <div class="card-column">
          <BaseCard as="section" padded>
            <div class="card-head">
              <h2>Recently approved bookings</h2>
              <RouterLink :to="{ name: 'matched-mentors' }" class="dashboard-matches-link">
              <span class="section-link">
                View matches <span aria-hidden="true">>></span>
              </span>
              </RouterLink>
            </div>
            <BaseEmptyState
              v-if="isLearnerMatchesPending"
              title="Loading mentor matches..."
              description="Please wait while we load your matches."
            >
              <template #icon><Inbox :size="42" /></template>
            </BaseEmptyState>
            <BaseEmptyState
              v-else-if="isLearnerMatchesError"
              title="Mentor matches could not be loaded"
              description="Open Sent Learning Requests to retry loading your requests."
            >
              <template #icon><Inbox :size="42" /></template>
            </BaseEmptyState>
            <BaseEmptyState
              v-else-if="learnerMatches.length === 0"
              title="No mentor matches yet"
              description="When a mentor accepts one of your learning requests, they will appear here."
            >
              <template #icon><Calendar :size="38" /></template>
            </BaseEmptyState>
            <ul v-else class="dashboard-match-list">
              <li v-for="match in learnerMatches.slice(0, 3)" :key="match.id">
                <RouterLink class="dashboard-match-link" :to="learnerMatchDestination(match)">
                  <span class="dashboard-match-icon" aria-hidden="true">
                    <Calendar :size="16" />
                  </span>
                  <span class="dashboard-match-copy">
                    <strong>{{ match.mentor?.name || 'Mentor' }}</strong>
                    <small>
                      {{ match.mentor_post?.title || 'Mentoring session' }}
                      <template v-if="match.topic_title"> · {{ match.topic_title }}</template>
                    </small>
                  </span>
                  <span class="dashboard-match-status">{{ match.status }}</span>
                </RouterLink>
              </li>
            </ul>
          </BaseCard>


        <BaseCard as="section" padded>
          <div class="card-head">
            <h2>
              Recently shared study materials
            </h2>
            <RouterLink class="section-link" :to="{ name: 'study-materials' }">
              Browse all <span aria-hidden="true"> >> </span>
            </RouterLink>
          </div>
          <BaseEmptyState
            v-if="isRecentMaterialsPending"
            title="Loading recent materials..."
            description="Please wait while we find the latest shared resources."
          >
            <template #icon><Inbox :size="42" /></template>
          </BaseEmptyState>
          <BaseEmptyState
            v-else-if="isRecentMaterialsError"
            title="Recent materials could not be loaded"
            description="Try again or browse all study materials."
          >
            <template #icon><Inbox :size="42" /></template>
            <template #action>
              <BaseButton size="sm" variant="outline" @click="refetchRecentMaterials()">
                Try Again
              </BaseButton>
            </template>
          </BaseEmptyState>
          <BaseEmptyState
            v-else-if="recentMaterials.length === 0"
            title="No study materials yet"
            description="Shared notes and course resources will appear here."
          >
            <template #icon><Inbox :size="42" /></template>
          </BaseEmptyState>
          <ul v-else class="recent-material-list">
            <li v-for="material in recentMaterials" :key="material.id">
              <RouterLink
                :to="{ name: 'study-materials', query: { preview: String(material.id) } }"
                class="recent-material-link"
              >
                <span class="recent-file-icon"><BookOpen :size="18" aria-hidden="true" /></span>
                <span class="recent-material-copy">
                  <strong>{{ material.title }}</strong>
                  <small>
                    {{ material.subject_offering?.subject.subject_name || 'Custom material' }}
                    · {{ material.uploader?.name || 'Campus learner' }}
                  </small>
                </span>
                <span class="recent-material-arrow" aria-hidden="true"> ></span>
              </RouterLink>
            </li>
          </ul>
        </BaseCard>
      </div>

      <div class="card-column">
          <BaseCard as="section" padded>
            <div class="card-head">
              <h2>Recent notifications</h2>
              <RouterLink :to="{ name: 'notifications' }" class="dashboard-notification-link">
              <span class="section-link">
                View all <span aria-hidden="true"> >> </span>
              </span>
              </RouterLink>
            </div>
            <BaseEmptyState
              v-if="isRecentNotificationsPending"
              title="Loading notifications..."
              description="Please wait while we load your latest activity."
            >
              <template #icon><Inbox :size="42" /></template>
            </BaseEmptyState>
            <BaseEmptyState
              v-else-if="isRecentNotificationsError"
              title="Recent notifications could not be loaded"
              description="Open notifications to try again."
            >
              <template #icon><Inbox :size="42" /></template>
            </BaseEmptyState>
            <BaseEmptyState
              v-else-if="recentNotifications.length === 0"
              title="No notifications yet"
              description="Your latest campus activity will appear here."
            >
              <template #icon><Inbox :size="42" /></template>
            </BaseEmptyState>
            <ul v-else class="dashboard-notification-list">
              <li
                v-for="notification in recentNotifications"
                :key="notification.id"
              >
                <button
                  type="button"
                  class="dashboard-notification-item"
                  :class="{ 'dashboard-notification-item--unread': !notification.read_at }"
                  @click="openNotification(notification)"
                >
                  <span class="dashboard-notification-icon" aria-hidden="true">
                    <Bell :size="16" />
                  </span>
                  <span class="dashboard-notification-copy">
                    <strong>{{ notification.data.title || 'CampusBridge update' }}</strong>
                    <small>{{ notification.data.message || 'You have a new notification.' }}</small>
                  </span>
                  <time v-if="notification.created_at" :datetime="notification.created_at">
                    {{ formatNotificationDate(notification.created_at) }}
                  </time>
                </button>
              </li>
            </ul>
          </BaseCard>

        <BaseCard as="section" padded>
          <div class="card-head">
            <h2>
             Approved campus exchange locations
            </h2>
            <BaseButton
              v-if="campusLocations.length > 5"
              type="button"
              variant="ghost"
              size="sm"
              :aria-expanded="areAllLocationsVisible"
              aria-controls="approved-campus-locations"
              @click="areAllLocationsVisible = !areAllLocationsVisible"
            >
              {{ areAllLocationsVisible ? 'Less ' : `More (${campusLocations.length})` }}
              <ChevronDown
                :size="15"
                aria-hidden="true"
                :class="{ 'location-toggle-icon--expanded': areAllLocationsVisible }"
              />
            </BaseButton>
          </div>

          <BaseEmptyState
            v-if="isCampusLocationsPending"
            title="Loading approved locations..."
            description="Please wait while we load campus exchange locations."
          >
            <template #icon><MapPin :size="35" aria-hidden="true" /></template>
          </BaseEmptyState>
          <BaseEmptyState
            v-else-if="isCampusLocationsError"
            title="Locations could not be loaded"
            description="Try again in a moment."
          >
            <template #icon><MapPin :size="35" aria-hidden="true" /></template>
            <template #action>
              <BaseButton size="sm" variant="outline" @click="refetchCampusLocations()">
                Try Again
              </BaseButton>
            </template>
          </BaseEmptyState>
          <BaseEmptyState
            v-else-if="campusLocations.length === 0"
            title="No approved locations yet"
            description="Approved exchange locations will appear here when available."
          >
            <template #icon><MapPin :size="35" aria-hidden="true" /></template>
          </BaseEmptyState>
          <ul v-else id="approved-campus-locations" class="location-list">
            <li v-for="location in visibleCampusLocations" :key="location.id" class="location-item">
              <span class="location-item-icon"><MapPin :size="17" aria-hidden="true" /></span>
              <span class="location-copy">
                <strong>{{ location.name }}</strong>
                <small v-if="location.building">{{ location.building }}</small>
              </span>
              <span class="approved-badge">Approved</span>
            </li>
          </ul>
        </BaseCard>
      </div>
    </div>
  </section>
</template>

<style scoped>
.dashboard {
  color: var(--text);
}

.dashboard-hero {
  position: relative;
  display: flex;
  min-height: 190px;
  align-items: center;
  justify-content: space-between;
  gap: 28px;
  isolation: isolate;
  overflow: hidden;
  margin-bottom: 22px;
  padding: 30px 36px;
  border: 1px solid #e1d8ff;
  border-radius: 22px;
  background:
    radial-gradient(ellipse at 79% 18%, rgb(255 255 255 / 56%), transparent 32%),
    linear-gradient(112deg, #f6f0ff 0%, #eee7ff 46%, #dcd4ff 100%);
  box-shadow: 0 12px 32px rgb(57 36 107 / 7%);
}

.dashboard-hero__copy {
  position: relative;
  z-index: 1;
  max-width: 690px;
}

.dashboard-hero__eyebrow {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0 0 10px;
  color: #6840c4;
  font-size: 10px;
  font-weight: 850;
  letter-spacing: .16em;
}

.dashboard-hero__eyebrow span {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #7d42e8;
  box-shadow: 0 0 0 4px rgb(125 66 232 / 12%);
}

.dashboard-hero h1 {
  margin: 0;
  color: #1a2144;
  font-size: clamp(28px, 3vw, 37px);
  font-weight: 820;
  letter-spacing: -.045em;
  line-height: 1.12;
}

.dashboard-hero h1 span {
  color: #6f35dc;
}

.dashboard-hero__description {
  max-width: 340px;
  margin: 12px 0 0;
  color: #5f5b79;
  font-size: 14px;
  line-height: 1.65;
}

.dashboard-hero__signature {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-top: 19px;
  color: #5a468b;
  font-size: 11px;
  font-weight: 700;
}

.dashboard-hero__signature svg {
  color: #7140d5;
}

.dashboard-hero__art {
  position: absolute;
  z-index: 0;
  top: 0;
  right: 0;
  width: 64%;
  height: 100%;
  opacity: .94;
  pointer-events: none;
  -webkit-mask-image: linear-gradient(90deg, transparent 0%, #000 27%);
  mask-image: linear-gradient(90deg, transparent 0%, #000 27%);
}

.dashboard-hero__art img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: right bottom;
}

.grid4 {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 15px;
}

.stat {
  display: flex;
  align-items: center;
  gap: 13px;
  padding: 19px;
  cursor: pointer;
  transition: transform .18s ease, border-color .18s ease;
}

.stat-link:hover { transform: translateY(-2px); border-color: #c9b8f3; }
.stat-link:focus-visible, .quick:focus-visible, .section-link:focus-visible, .recent-material-link:focus-visible { outline: 3px solid #a98af0; outline-offset: 3px; }

.stat-icon {
  display: grid;
  flex: none;
  place-items: center;
  padding: 12px;
  border-radius: 14px;
  background: #f3edff;
  color: var(--purple);
}

.stat strong {
  font-size: 27px;
  line-height: 1.1;
}

.small {
  color: var(--muted);
  font-size: 12px;
}

.bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 13px;
  margin: 15px 0;
  flex-wrap: wrap;
}

.bar h2 {
  font-size: 20px;
}

.fine {
  color: var(--muted);
  font-size: 12px;
}

.quick {
  display: block;
  width: 100%;
  padding: 17px;
  border: 1px solid #e6e0fa;
  border-radius: 14px;
  background: linear-gradient(155deg, #fff, #f6f1ff);
  color: var(--text);
  text-align: left;
  text-decoration: none;
  transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
}

.quick:hover { transform: translateY(-2px); border-color: #c9b8f3; box-shadow: 0 8px 20px #2413440d; }
.quick-unavailable { cursor: not-allowed; opacity: .7; }

.quick-icon {
  display: block;
  margin-bottom: 6px;
  color: var(--purple);
}

.quick strong,
.quick small {
  display: block;
}

.quick strong {
  font-size: 13px;
}

.quick small {
  margin-top: 5px;
  color: var(--muted);
}

.layout2 {
  display: grid;
  grid-template-columns: minmax(0, 1.6fr) minmax(270px, 0.9fr);
  gap: 17px;
  margin-top: 18px;
}

.card-column {
  display: flex;
  flex-direction: column;
  gap: 17px;
}

.card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
  flex-wrap: wrap;
}

.card-head h2 {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 19px;
}

.card-head h2 svg {
  flex: none;
  color: var(--purple);
}

.section-link { display: inline-flex; align-items: center; gap: 5px; color: var(--purple); font-size: 12px; font-weight: 700; text-decoration: none; white-space: nowrap; }
.dashboard-matches-link, .dashboard-notification-link { display: block; color: inherit; text-decoration: none; }
.dashboard-matches-link:focus-visible, .dashboard-notification-link:focus-visible { outline: 3px solid #a98af0; outline-offset: 3px; border-radius: 16px; }
.dashboard-matches-link :deep(.base-card), .dashboard-notification-link :deep(.base-card) { height: 100%; transition: border-color .16s ease, box-shadow .16s ease; }
.dashboard-matches-link:hover :deep(.base-card), .dashboard-notification-link:hover :deep(.base-card) { border-color: #c9b8f3; box-shadow: 0 8px 20px #2413440d; }
.dashboard-notification-list { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.dashboard-match-list { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.dashboard-match-link { display: flex; min-width: 0; align-items: center; gap: 10px; padding: 10px; border: 1px solid #efebf7; border-radius: 12px; color: inherit; text-decoration: none; transition: background .15s ease, border-color .15s ease; }
.dashboard-match-link:hover { border-color: #d7c9f3; background: #faf8ff; }
.dashboard-match-link:focus-visible, .dashboard-notification-item:focus-visible { outline: 3px solid #a98af0; outline-offset: 2px; }
.dashboard-match-icon { display: grid; width: 34px; height: 34px; flex: none; place-items: center; border-radius: 10px; background: #f2ebff; color: var(--purple); }
.dashboard-match-copy { display: grid; min-width: 0; flex: 1; gap: 3px; }
.dashboard-match-copy strong, .dashboard-match-copy small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dashboard-match-copy strong { color: var(--text); font-size: 12px; }
.dashboard-match-copy small { color: var(--muted); font-size: 11px; }
.dashboard-match-status { flex: none; padding: 4px 8px; border-radius: 999px; background: #f2ebff; color: var(--purple); font-size: 10px; font-weight: 700; text-transform: capitalize; }
.dashboard-notification-item { display: flex; width: 100%; min-width: 0; align-items: center; gap: 10px; padding: 10px; border: 1px solid #efebf7; border-radius: 12px; background: #fff; color: inherit; font: inherit; text-align: left; cursor: pointer; transition: background .15s ease, border-color .15s ease; }
.dashboard-notification-item:hover { border-color: #d7c9f3; background: #faf8ff; }
.dashboard-notification-item--unread { background: #faf8ff; }
.dashboard-notification-icon { display: grid; width: 32px; height: 32px; flex: none; place-items: center; border-radius: 9px; background: #f2ebff; color: var(--purple); }
.dashboard-notification-item--unread .dashboard-notification-icon { background: #eae0ff; }
.dashboard-notification-copy { display: grid; min-width: 0; flex: 1; gap: 3px; }
.dashboard-notification-copy strong, .dashboard-notification-copy small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dashboard-notification-copy strong { color: var(--text); font-size: 12px; }
.dashboard-notification-copy small { color: var(--muted); font-size: 11px; }
.dashboard-notification-item time { flex: none; color: var(--muted); font-size: 10px; }
.recent-material-list { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.recent-material-link { display: flex; min-width: 0; align-items: center; gap: 11px; padding: 10px; border: 1px solid #efebf7; border-radius: 12px; color: inherit; text-decoration: none; transition: background .15s ease, border-color .15s ease; }
.recent-material-link:hover { border-color: #d7c9f3; background: #faf8ff; }
.recent-file-icon { display: grid; width: 38px; height: 38px; flex: none; place-items: center; border-radius: 11px; background: #f2ebff; color: var(--purple); }
.recent-material-copy { display: grid; min-width: 0; flex: 1; gap: 4px; }
.recent-material-copy strong { overflow: hidden; color: var(--text); font-size: 13px; text-overflow: ellipsis; white-space: nowrap; }
.recent-material-copy small { overflow: hidden; color: var(--muted); font-size: 11px; text-overflow: ellipsis; white-space: nowrap; }
.recent-material-arrow { flex: none; color: #8a5be0; font-size: 18px; }

.muted {
  color: var(--muted);
}

.location-list { display: grid; gap: 9px; margin: 12px 0 0; padding: 0; list-style: none; }
.location-toggle-icon--expanded { transform: rotate(180deg); }
.location-item { display: flex; min-width: 0; align-items: center; gap: 10px; padding: 10px; border: 1px solid #efebf7; border-radius: 12px; background: #fff; }
.location-item-icon { display: grid; width: 36px; height: 36px; flex: none; place-items: center; border-radius: 10px; background: #f2ebff; color: var(--purple); }
.location-copy { display: grid; min-width: 0; flex: 1; gap: 3px; }
.location-copy strong { color: var(--text); font-size: 12px; overflow-wrap: anywhere; }
.location-copy small { color: var(--muted); font-size: 11px; overflow-wrap: anywhere; }
.approved-badge { flex: none; padding: 4px 8px; border-radius: 999px; background: #e9f8f1; color: #16734f; font-size: 10px; font-weight: 750; }

@media (max-width: 1150px) {
  .grid4 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .layout2 {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 700px) {
  .dashboard-hero {
    min-height: 0;
    padding: 25px 22px;
  }

  .dashboard-hero__art {
    width: 59%;
    opacity: .75;
  }
}

@media (max-width: 520px) {
  .dashboard-hero {
    padding: 24px 20px;
  }

  .dashboard-hero__art {
    width: 56%;
    opacity: .35;
    -webkit-mask-image: linear-gradient(90deg, transparent 0%, #000 46%);
    mask-image: linear-gradient(90deg, transparent 0%, #000 46%);
  }

  .dashboard-hero__description {
    font-size: 13px;
  }
}
</style>
