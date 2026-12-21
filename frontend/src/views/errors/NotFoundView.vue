<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import { ArrowLeft, GraduationCap, House, ShieldCheck } from '@lucide/vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import { authSession } from '../../modules/auth/authToken'

const route = useRoute()
const router = useRouter()

/**
 * Authenticated users go through the protected home route so the existing
 * guard can resolve the student/admin dashboard. Unauthenticated users go to
 * the public login page without a stale ?redirect=/dashboard query.
 */
const homeDestination = computed<RouteLocationRaw>(() =>
  authSession.value.authenticated ? { path: '/' } : { name: 'login' },
)

function goHome() {
  void router.push(homeDestination.value)
}

function hasUsefulHistory(): boolean {
  const historyState = window.history.state as { back?: unknown } | null
  const previousPath = historyState?.back

  if (typeof previousPath !== 'string' || !previousPath || previousPath === route.fullPath) {
    return false
  }

  if (authSession.value.authenticated) return true

  // Unauthenticated users should not be sent back into a protected route,
  // which would redirect to login with a redirect query. Only allow history
  // back to another public page, not another missing route.
  const previousRoute = router.resolve(previousPath)
  if (previousRoute.name === 'not-found') return false

  return !previousRoute.matched.some((record) => record.meta.requiresAuth === true)
}

function goBack() {
  if (hasUsefulHistory()) {
    router.back()
    return
  }

  void router.replace(homeDestination.value)
}
</script>

<template>
  <main class="not-found-page">
    <div class="page-backdrop" aria-hidden="true">
      <span class="backdrop-grid" />
      <span class="backdrop-orb backdrop-orb--one" />
      <span class="backdrop-orb backdrop-orb--two" />
    </div>

    <div class="not-found-shell">
      <header class="not-found-header">
        <RouterLink :to="homeDestination" class="brand" aria-label="CampusBridge home">
          <span class="brand-icon" aria-hidden="true">
            <GraduationCap :size="25" />
          </span>
          <span>CampusBridge</span>
        </RouterLink>
      </header>

      <section class="not-found-content" aria-labelledby="not-found-heading">
        <div class="visual" aria-hidden="true" />

        <h1 id="not-found-heading" class="not-found-heading">
          <span class="error-code">404</span>
          <span class="error-title">Page Not Found</span>
        </h1>

        <p class="error-description">
          The page you're looking for doesn't exist or the URL may be incorrect.
          It may have been moved, removed, or never been here at all.
        </p>

        <div class="actions">
          <BaseButton class="action-button" variant="primary" @click="goHome">
            <House :size="18" aria-hidden="true" />
            Back to Home
          </BaseButton>
          <BaseButton class="action-button" variant="outline" @click="goBack">
            <ArrowLeft :size="18" aria-hidden="true" />
            Go Back
          </BaseButton>
        </div>
      </section>

      <footer class="not-found-footer">
        <ShieldCheck :size="16" aria-hidden="true" />
        <span>Campus life, connected</span>
      </footer>
    </div>
  </main>
</template>

<style scoped>
.not-found-page {
  position: relative;
  display: grid;
  width: 100%;
  min-height: 100vh;
  min-height: 100dvh;
  overflow: hidden;
  place-items: center;
  background:
    radial-gradient(ellipse at 12% 15%, #ece4ff 0, transparent 34%),
    radial-gradient(ellipse at 88% 85%, #e8e8ff 0, transparent 35%),
    var(--page-background);
}

.page-backdrop {
  position: absolute;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
}

.backdrop-grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgb(112 91 180 / 3%) 1px, transparent 1px),
    linear-gradient(90deg, rgb(112 91 180 / 3%) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: radial-gradient(ellipse at center, #000 30%, transparent 78%);
}

.backdrop-orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(4px);
}

.backdrop-orb--one {
  top: -240px;
  left: -160px;
  width: 520px;
  height: 520px;
  background: radial-gradient(circle, #ddd4ff 0%, transparent 70%);
}

.backdrop-orb--two {
  right: -190px;
  bottom: -260px;
  width: 560px;
  height: 560px;
  background: radial-gradient(circle, #dbe7ff 0%, transparent 70%);
}

.not-found-shell {
  position: relative;
  z-index: 1;
  display: flex;
  width: 100%;
  min-height: 100vh;
  min-height: 100dvh;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: clamp(14px, 2.5vh, 24px);
  padding: clamp(20px, 4vh, 40px) clamp(16px, 5vw, 48px);
  text-align: center;
}

.not-found-header {
  display: flex;
  justify-content: center;
}

.brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  color: #202344;
  font-size: 20px;
  font-weight: 800;
  letter-spacing: -0.5px;
  text-decoration: none;
}

.brand-icon {
  display: grid;
  width: 42px;
  height: 42px;
  place-items: center;
  border-radius: 12px;
  background: var(--button-primary-background);
  color: #fff;
  box-shadow: 0 8px 18px #6c2dea2e;
}

.brand:focus-visible {
  border-radius: 10px;
  outline: 2px solid var(--button-focus-outline);
  outline-offset: 4px;
}

.not-found-content {
  position: relative;
  display: flex;
  width: 100%;
  flex-direction: column;
  align-items: center;
  padding: clamp(8px, 2vh, 18px) 0;
}

.visual {
  position: absolute;
  top: 48%;
  left: 50%;
  width: min(520px, 88vw);
  height: min(300px, 62vw);
  transform: translate(-50%, -58%);
  border-radius: 50%;
  background: radial-gradient(ellipse, #8f50f82b 0%, #8f50f80d 42%, transparent 72%);
  filter: blur(6px);
  pointer-events: none;
}

.not-found-heading {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  margin: 0;
}

.error-code {
  background: linear-gradient(135deg, #8f50f8 5%, #6c2dea 48%, #48108f 95%);
  background-clip: text;
  color: #6c2dea;
  font-size: clamp(5rem, 17vw, 9.5rem);
  font-weight: 850;
  letter-spacing: -0.06em;
  line-height: 0.95;
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
}

.error-title {
  margin-top: 8px;
  color: #1c2040;
  font-size: clamp(1.45rem, 4vw, 2.05rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: 1.2;
}

.error-description {
  max-width: 460px;
  margin: 14px auto 0;
  color: var(--muted);
  font-size: 14px;
  line-height: 1.7;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
  margin-top: clamp(24px, 4vw, 32px);
}

.actions :deep(.base-button) {
  min-height: 46px;
  padding: 0 20px;
  border-radius: 12px;
  font-size: 13px;
  font-weight: 750;
  transition:
    transform 180ms ease,
    box-shadow 180ms ease,
    border-color 180ms ease,
    background-color 180ms ease,
    filter 180ms ease;
}

.actions :deep(.base-button:hover:not(:disabled)) {
  transform: translateY(-1px);
}

.actions :deep(.base-button--primary:hover:not(:disabled)) {
  box-shadow: 0 8px 20px #6c2dea33;
}

.action-button {
  min-width: 165px;
}

.not-found-footer {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: min(100%, 420px);
  padding-top: 16px;
  border-top: 1px solid #e9e5f4;
  color: #777b95;
  font-size: 12px;
  font-weight: 600;
}

.not-found-footer svg {
  color: #7a4adb;
  flex: none;
}

@media (max-width: 540px) {
  .not-found-shell {
    gap: 14px;
    padding: 20px 16px;
  }

  .brand {
    font-size: 18px;
  }

  .brand-icon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
  }

  .error-title {
    margin-top: 6px;
  }

  .error-description {
    font-size: 13px;
  }

  .actions {
    width: 100%;
    flex-direction: column;
    gap: 10px;
    margin-top: 22px;
  }

  .actions :deep(.base-button),
  .action-button {
    width: 100%;
    min-width: 0;
  }
}

@media (max-width: 350px) {
  .not-found-shell {
    padding-right: 12px;
    padding-left: 12px;
  }

  .error-code {
    font-size: 4.5rem;
  }

  .error-description {
    font-size: 12px;
  }
}

@media (max-height: 640px) and (min-width: 541px) {
  .not-found-shell {
    gap: 10px;
    padding-top: 16px;
    padding-bottom: 16px;
  }

  .error-code {
    font-size: clamp(4rem, 16vh, 6rem);
  }

  .error-description {
    margin-top: 8px;
  }

  .actions {
    margin-top: 18px;
  }

  .not-found-footer {
    padding-top: 10px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .actions :deep(.base-button) {
    transition: none;
  }

  .actions :deep(.base-button:hover:not(:disabled)) {
    transform: none;
  }
}
</style>
