<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  PanelLeftClose,
  PanelLeftOpen,
  Menu,
  Search,
  ChevronRight,
  LogOut,
  X,
} from 'lucide-vue-next'
import CinekuLogo from '@/components/brand/CinekuLogo.vue'
import WorkspaceSwitcher from '@/components/navigation/WorkspaceSwitcher.vue'
import UserMenu from '@/components/navigation/UserMenu.vue'
import CommandPalette from '@/components/navigation/CommandPalette.vue'
import ThemeSwitcher from '@/components/common/ThemeSwitcher.vue'
import LanguageSwitcher from '@/components/common/LanguageSwitcher.vue'
import Tooltip from '@/components/ui/Tooltip.vue'
import Badge from '@/components/ui/Badge.vue'
import ToastContainer from '@/components/ui/ToastContainer.vue'
import { getVisibleNavigation } from '@/config/navigation'
import { useAuth } from '@/stores/auth'
import { useWorkspace } from '@/stores/workspace'
import { useProjects } from '@/features/projects/stores/projects'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { problem } from '@/services/api'

const SIDEBAR_KEY = 'cineku:sidebar-collapsed'

const route = useRoute()
const router = useRouter()
const auth = useAuth()
const studio = useWorkspace()
const projectsStore = useProjects()
const { can } = usePermissions()
const { t, locale } = useI18n()
const toast = useToast()

watchEffect(() => {
  if (typeof document !== 'undefined') {
    document.documentElement.lang = locale.value
  }
})

const collapsed = ref(
  typeof localStorage !== 'undefined' && localStorage.getItem(SIDEBAR_KEY) === 'true',
)
const mobileOpen = ref(false)
const commandOpen = ref(false)
const mobileMenuButtonRef = ref<HTMLButtonElement | null>(null)
const mobileCloseButtonRef = ref<HTMLButtonElement | null>(null)

watch(mobileOpen, async (open, prev) => {
  await nextTick()
  if (open) {
    mobileCloseButtonRef.value?.focus()
  } else if (prev) {
    mobileMenuButtonRef.value?.focus()
  }
})

function onWindowKeydown(e: KeyboardEvent) {
  if (e.key === 'Escape' && mobileOpen.value) {
    e.preventDefault()
    mobileOpen.value = false
  }
}

onMounted(() => window.addEventListener('keydown', onWindowKeydown))
onUnmounted(() => window.removeEventListener('keydown', onWindowKeydown))

function toggleCollapse() {
  collapsed.value = !collapsed.value
  if (typeof localStorage !== 'undefined') {
    localStorage.setItem(SIDEBAR_KEY, String(collapsed.value))
  }
}

const navGroups = computed(() =>
  getVisibleNavigation({
    workspaceId: studio.current?.id,
    can,
    includePlanned: true,
  }),
)

watch(
  () => studio.current?.id,
  (nextId, prevId) => {
    if (nextId !== prevId) {
      projectsStore.clear()
    }
  },
)

const breadcrumbs = computed(() => {
  const crumbs: { label: string; to?: string }[] = []
  if (studio.current) {
    crumbs.push({ label: studio.current.name, to: `/w/${studio.current.id}` })
    if (route.path.includes('/projects')) {
      crumbs.push({ label: t('nav.projects'), to: `/w/${studio.current.id}/projects` })
      if (route.path.endsWith('/projects/new')) {
        crumbs.push({ label: t('projects.createTitle') })
      } else if (route.path.endsWith('/projects/archived')) {
        crumbs.push({ label: t('projects.archivedTitle') })
      } else if (route.params.project) {
        crumbs.push({ label: projectsStore.current?.title ?? t('projects.nav.overview') })
      }
    } else if (route.path.endsWith('/settings')) {
      crumbs.push({ label: t('nav.workspaceSettings') })
    } else if (route.path.endsWith('/members')) {
      crumbs.push({ label: t('nav.members') })
    } else if (route.path.endsWith('/invitations')) {
      crumbs.push({ label: t('nav.invitations') })
    } else {
      crumbs.push({ label: t('nav.overview') })
    }
  } else if (route.path === '/settings/profile') {
    crumbs.push({ label: t('nav.profile') })
  } else if (route.path === '/settings/appearance') {
    crumbs.push({ label: t('nav.appearance') })
  } else if (route.path === '/workspaces/new') {
    crumbs.push({ label: t('spaces'), to: '/workspaces' })
    crumbs.push({ label: t('workspace.createTitle') })
  } else if (route.path === '/onboarding') {
    crumbs.push({ label: t('onboarding.title') })
  } else if (route.path === '/workspaces') {
    crumbs.push({ label: t('spaces') })
  }
  return crumbs
})

function isActive(target: string) {
  if (target.endsWith('/projects')) {
    return route.path.includes('/projects')
  }
  return route.path === target
}

async function quickLogout() {
  try {
    await auth.logout()
    mobileOpen.value = false
    await router.replace('/login')
  } catch (e) {
    toast.error(t('common.errorTitle'), problem(e, locale.value))
  }
}
</script>

<template>
  <div class="flex min-h-screen bg-background text-foreground">
    <a href="#main-content" class="skip-link">{{ t('a11y.skipToContent') }}</a>

    <!-- Desktop Sidebar -->
    <aside
      :aria-label="t('a11y.sidebarNavigation')"
      class="sticky top-0 hidden h-screen shrink-0 flex-col border-r border-border bg-sidebar transition-[width] duration-200 lg:flex"
      :class="collapsed ? 'w-[68px]' : 'w-[256px]'"
    >
      <!-- Brand & Collapse Toggle -->
      <div
        class="flex h-14 items-center border-b border-border px-3"
        :class="collapsed ? 'justify-center' : 'justify-between'"
      >
        <RouterLink
          to="/workspaces"
          class="rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          :aria-label="collapsed ? t('spaces') : undefined"
        >
          <CinekuLogo :compact="collapsed" size="sm" />
        </RouterLink>
        <button
          v-if="!collapsed"
          type="button"
          :aria-label="t('shell.collapseSidebar')"
          class="inline-flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          @click="toggleCollapse"
        >
          <PanelLeftClose class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <!-- Workspace Switcher -->
      <div class="border-b border-border p-2.5">
        <WorkspaceSwitcher :collapsed="collapsed" />
      </div>

      <!-- Navigation Groups -->
      <nav class="flex-1 space-y-5 overflow-y-auto px-2.5 py-3">
        <div v-for="group in navGroups" :key="group.id" class="space-y-1">
          <p
            v-if="!collapsed"
            class="px-2 pb-1 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase"
          >
            {{ t(group.labelKey) }}
          </p>
          <template v-for="item in group.items" :key="item.id">
            <!-- Operational Item -->
            <Tooltip
              v-if="!item.planned && item.to"
              :content="t(item.labelKey)"
              :disabled="!collapsed"
            >
              <RouterLink
                :to="item.to(studio.current?.id)"
                class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :class="[
                  collapsed && 'justify-center px-0',
                  isActive(item.to(studio.current?.id))
                    ? 'bg-primary-subtle text-primary-text'
                    : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                ]"
                :aria-current="isActive(item.to(studio.current?.id)) ? 'page' : undefined"
              >
                <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                <span v-if="!collapsed" class="truncate">{{ t(item.labelKey) }}</span>
              </RouterLink>
            </Tooltip>

            <!-- Planned Item (Explicitly Disabled) -->
            <Tooltip
              v-else
              :content="`${t(item.labelKey)} (${item.plannedPhase})`"
              :disabled="!collapsed"
            >
              <span
                aria-disabled="true"
                class="flex cursor-not-allowed items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-sm text-muted-foreground/55 select-none"
                :class="collapsed && 'justify-center px-0'"
              >
                <span class="flex min-w-0 items-center gap-2.5">
                  <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                  <span v-if="!collapsed" class="truncate">{{ t(item.labelKey) }}</span>
                </span>
                <Badge v-if="!collapsed && item.plannedPhase" variant="outline" class="px-1.5 py-0 text-[10px]">
                  {{ item.plannedPhase }}
                </Badge>
              </span>
            </Tooltip>
          </template>
        </div>
      </nav>

      <!-- Expand button when collapsed -->
      <div v-if="collapsed" class="flex justify-center border-t border-border py-2">
        <button
          type="button"
          :aria-label="t('shell.expandSidebar')"
          class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          @click="toggleCollapse"
        >
          <PanelLeftOpen class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <!-- User Menu & Quick Logout -->
      <div class="flex items-center gap-1 border-t border-border p-2">
        <div class="min-w-0 flex-1">
          <UserMenu :collapsed="collapsed" />
        </div>
        <Tooltip v-if="!collapsed" :content="t('logout')" side="top">
          <button
            type="button"
            :aria-label="t('logout')"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-destructive-subtle hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            @click="quickLogout"
          >
            <LogOut class="h-4 w-4" aria-hidden="true" />
          </button>
        </Tooltip>
      </div>
    </aside>

    <!-- Mobile Navigation Drawer -->
    <div
      v-if="mobileOpen"
      class="fixed inset-0 z-[50] flex lg:hidden"
      role="dialog"
      aria-modal="true"
      :aria-label="t('a11y.mobileNavigation')"
    >
      <div class="fixed inset-0 bg-overlay" @click="mobileOpen = false" />
      <aside class="relative z-10 flex h-full w-72 max-w-[85vw] flex-col border-r border-border bg-sidebar shadow-lg">
        <div class="flex h-14 items-center justify-between border-b border-border px-4">
          <RouterLink to="/workspaces" @click="mobileOpen = false">
            <CinekuLogo size="sm" />
          </RouterLink>
          <button
            ref="mobileCloseButtonRef"
            type="button"
            :aria-label="t('common.close')"
            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            @click="mobileOpen = false"
          >
            <X class="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        <div class="border-b border-border p-3">
          <WorkspaceSwitcher @switched="mobileOpen = false" />
        </div>

        <nav class="flex-1 space-y-5 overflow-y-auto p-3">
          <div v-for="group in navGroups" :key="group.id" class="space-y-1">
            <p class="px-2 pb-1 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase">
              {{ t(group.labelKey) }}
            </p>
            <template v-for="item in group.items" :key="item.id">
              <RouterLink
                v-if="!item.planned && item.to"
                :to="item.to(studio.current?.id)"
                class="flex items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-colors"
                :class="
                  isActive(item.to(studio.current?.id))
                    ? 'bg-primary-subtle text-primary-text'
                    : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="mobileOpen = false"
              >
                <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                <span class="truncate">{{ t(item.labelKey) }}</span>
              </RouterLink>
              <span
                v-else
                aria-disabled="true"
                class="flex items-center justify-between gap-2 rounded-md px-2.5 py-2 text-sm text-muted-foreground/55"
              >
                <span class="flex min-w-0 items-center gap-2.5">
                  <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                  <span class="truncate">{{ t(item.labelKey) }}</span>
                </span>
                <Badge v-if="item.plannedPhase" variant="outline" class="px-1.5 py-0 text-[10px]">
                  {{ item.plannedPhase }}
                </Badge>
              </span>
            </template>
          </div>
        </nav>

        <div class="border-t border-border p-3">
          <UserMenu @navigate="mobileOpen = false" />
        </div>
      </aside>
    </div>

    <!-- Main Column -->
    <div class="flex min-w-0 flex-1 flex-col">
      <!-- Topbar -->
      <header class="sticky top-0 z-[20] flex h-14 items-center justify-between gap-3 border-b border-border bg-background/95 px-4 backdrop-blur sm:px-6">
        <div class="flex min-w-0 items-center gap-2.5">
          <button
            ref="mobileMenuButtonRef"
            type="button"
            :aria-label="t('a11y.openMenu')"
            :aria-expanded="mobileOpen"
            class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-surface text-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring lg:hidden"
            @click="mobileOpen = true"
          >
            <Menu class="h-4 w-4" aria-hidden="true" />
          </button>

          <nav aria-label="Breadcrumb" class="flex min-w-0 items-center gap-1.5 text-sm">
            <template v-for="(crumb, idx) in breadcrumbs" :key="idx">
              <ChevronRight
                v-if="idx > 0"
                class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                aria-hidden="true"
              />
              <RouterLink
                v-if="crumb.to"
                :to="crumb.to"
                class="truncate text-muted-foreground transition-colors hover:text-foreground"
              >
                {{ crumb.label }}
              </RouterLink>
              <span v-else class="truncate font-medium text-foreground">
                {{ crumb.label }}
              </span>
            </template>
          </nav>
        </div>

        <div class="flex shrink-0 items-center gap-2">
          <button
            type="button"
            :title="t('commandPalette.trigger')"
            class="inline-flex h-8 items-center gap-2 rounded-md border border-border bg-surface px-2.5 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            @click="commandOpen = true"
          >
            <Search class="h-3.5 w-3.5" aria-hidden="true" />
            <span class="sr-only sm:not-sr-only">{{ t('commandPalette.searchShort') }}</span>
            <kbd class="hidden rounded border border-border bg-background px-1.5 py-0.5 font-mono text-[10px] sm:inline">
              Ctrl K
            </kbd>
          </button>
          <LanguageSwitcher compact />
          <ThemeSwitcher compact />
        </div>
      </header>

      <main id="main-content" class="min-w-0 flex-1">
        <slot />
      </main>
    </div>

    <CommandPalette v-model:open="commandOpen" />
    <ToastContainer />
  </div>
</template>
