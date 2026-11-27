<script setup lang="ts">
import { computed, type Component } from "vue";
import { RouterLink, useRouter, type RouteLocationRaw } from "vue-router";
import {
  Bell,
  BookOpen,
  Building2,
  GraduationCap,
  Handshake,
  Inbox,
  MapPin,
  PackagePlus,
  School,
  Sparkles,
  Upload,
} from "@lucide/vue";
import BaseButton from "../../components/ui/BaseButton.vue";
import BaseCard from "../../components/ui/BaseCard.vue";
import BaseEmptyState from "../../components/ui/BaseEmptyState.vue";
import PageHero from "../../components/layout/PageHero.vue";
import { useMyListings } from "../../features/marketplace/composables/useMarketplace";
import { useMyStudyMaterials } from "../../features/study-materials/queries/useMyStudyMaterials";
import { useStudyMaterials } from "../../features/study-materials/queries/useStudyMaterials";
import { usePeerLearningRequests } from "../../features/peer-learning/queries/usePeerLearningRequests";

const router = useRouter();
const { data: myListings } = useMyListings();
const { data: myUploads } = useMyStudyMaterials({ per_page: 1 });
const { data: myLearningRequests } = usePeerLearningRequests({ per_page: 1 });
const {
  data: recentMaterialsPage,
  isPending: isRecentMaterialsPending,
  isError: isRecentMaterialsError,
  refetch: refetchRecentMaterials,
} = useStudyMaterials({ per_page: 5 });

const recentMaterials = computed(() => recentMaterialsPage.value?.data ?? []);

const statistics = computed(() => [
  {
    icon: PackagePlus,
    label: "My marketplace listings",
    value: myListings.value?.meta.total ?? "—",
    to: { name: "seller-requests" },
  },
  {
    icon: BookOpen,
    label: "My study uploads",
    value: myUploads.value?.meta.total ?? "—",
    to: { name: "my-uploads" },
  },
  {
    icon: Handshake,
    label: "My learning requests",
    value: myLearningRequests.value?.meta.total ?? "—",
    to: { name: "peer-learning-requests" },
  },
  {
    icon: Sparkles,
    label: "Mentor matches",
    value: "—",
  },
  {
    icon: Bell,
    label: "Unread alerts",
    value: "—",
  },
]);

const quickActions: {
  icon: Component;
  title: string;
  description: string;
  to?: RouteLocationRaw;
}[] = [
  {
    icon: PackagePlus,
    title: "Create Listing",
    description: "Sell, donate or post a wanted item",
    to: { name: "marketplace", query: { create: "1" } },
  },
  {
    icon: Upload,
    title: "Upload Material",
    description: "Share class notes and lecture files",
    to: { name: "study-materials", query: { upload: "1" } },
  },
  {
    icon: Handshake,
    title: "Request Learning Help",
    description: "Choose a topic; time is optional",
    to: { name: "peer-learning-requests", query: { create: "1" } },
  },
  {
    icon: GraduationCap,
    title: "Become a Mentor",
    description: "Create your profile and publish mentor posts",
    to: { name: "mentor-center", query: { create_profile: "1" } },
  },
];
</script>

<template>
  <section class="dashboard" aria-labelledby="dashboard-title">
    <PageHero
      class="dashboard-hero"
      eyebrow="UCS PYAY · CAMPUSBRIDGE"
      title="Welcome to CampusBridge!"
      title-id="dashboard-title"
      description="Exchange resources, learn from peers, and collaborate safely at UCS Pyay."
      :icon="School"
    />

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
      <span class="fine">Shortcuts to your campus activities</span>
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
            <h2><Sparkles :size="18" aria-hidden="true" /> Matched mentors</h2>
            <RouterLink class="section-link" :to="{ name: 'peer-learning-requests' }">
              All learning requests <span aria-hidden="true">→</span>
            </RouterLink>
          </div>
          <BaseEmptyState
            title="No live data available"
            description="Mentor suggestions will appear when dashboard data is connected."
          >
            <template #icon><Inbox :size="42" /></template>
          </BaseEmptyState>
        </BaseCard>

        <BaseCard as="section" padded>
          <div class="card-head">
            <h2>
              <BookOpen :size="18" aria-hidden="true" /> Recently shared study
              materials
            </h2>
            <RouterLink class="section-link" :to="{ name: 'study-materials' }">
              Browse all <span aria-hidden="true">→</span>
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
                <span class="recent-material-arrow" aria-hidden="true">→</span>
              </RouterLink>
            </li>
          </ul>
        </BaseCard>
      </div>

      <div class="card-column">
        <BaseCard as="section" padded>
          <div class="card-head">
            <h2><Bell :size="18" aria-hidden="true" /> Recent notifications</h2>
          </div>
          <BaseEmptyState
            title="No live data available"
            description="Recent notifications will appear here when data is connected."
          >
            <template #icon><Inbox :size="42" /></template>
          </BaseEmptyState>
        </BaseCard>

        <BaseCard as="section" padded>
          <div class="card-head">
            <h2>
              <Building2 :size="18" aria-hidden="true" /> Approved campus
              exchange locations
            </h2>
          </div>
          <p class="muted">
            Marketplace pickups and in-person mentoring use approved locations
            only.
          </p>
          <div class="location-empty">
            <MapPin :size="18" aria-hidden="true" />
            <span
              >Approved locations will appear here when live data is
              available.</span
            >
          </div>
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
  margin-bottom: 22px;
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

.location-empty {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 10px 0;
  border-bottom: 1px solid #f0ecfa;
  color: var(--muted);
  font-size: 12px;
}

.location-empty svg {
  flex: none;
  color: var(--purple);
}

@media (max-width: 1150px) {
  .grid4 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .layout2 {
    grid-template-columns: 1fr;
  }
}
</style>
