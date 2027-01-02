<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  Activity,
  ArrowLeft,
  CalendarRange,
  CheckSquare,
  Clapperboard,
  FileText,
  Film,
  FolderOpen,
  GitBranch,
  LayoutDashboard,
  Lock,
  Settings,
  Users,
  Wallet,
} from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import Badge from '@/components/ui/Badge.vue'
import ProjectStatusBadge from './ProjectStatusBadge.vue'
import { useProjects } from '../stores/projects'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const projectsStore = useProjects()
const studio = useWorkspace()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const project = computed(() =>
  projectsStore.current?.id === projectId.value ? projectsStore.current : null,
)

async function loadProject() {
  if (!workspaceId.value || !projectId.value) return
  try {
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
  } catch {
    // handled by store/error state
  }
}

onMounted(loadProject)
watch([workspaceId, projectId], loadProject)

const tabs = computed(() => {
  const base = `/w/${workspaceId.value}/projects/${projectId.value}`
  return [
    { id: 'overview', to: base, label: t('projects.nav.overview'), icon: LayoutDashboard, exact: true },
    { id: 'phases', to: `${base}/phases`, label: t('projects.nav.phases'), icon: GitBranch },
    { id: 'milestones', to: `${base}/milestones`, label: t('projects.nav.milestones'), icon: CheckSquare },
    ...(studio.current?.permissions.includes('tasks.view')
      ? [{ id: 'tasks', to: `${base}/tasks`, label: t('nav.tasks'), icon: CheckSquare }]
      : []),
    ...(studio.current?.permissions.includes('schedules.view')
      ? [{ id: 'gantt', to: `${base}/gantt`, label: t('scheduling.tabs.gantt'), icon: CalendarRange }]
      : []),
    ...(studio.current?.permissions.includes('scripts.view')
      ? [{ id: 'screenplays', to: `${base}/screenplays`, label: t('preprod.tabs.screenplays'), icon: FileText }]
      : []),
    ...(studio.current?.permissions.includes('shooting.view')
      ? [{ id: 'shooting', to: `${base}/shooting`, label: t('shooting.tab'), icon: Clapperboard }]
      : []),
    ...(studio.current?.permissions.includes('budgets.view')
      ? [{ id: 'finance', to: `${base}/finance`, label: t('finance.tab'), icon: Wallet }]
      : []),
    ...(studio.current?.permissions.includes('postproduction.view')
      ? [{ id: 'postproduction', to: `${base}/postproduction`, label: t('postprod.tab'), icon: Film }]
      : []),
    ...(studio.current?.permissions.includes('assets.view')
      ? [{ id: 'assets', to: `${base}/assets`, label: t('assets.tab'), icon: FolderOpen }]
      : []),
    { id: 'members', to: `${base}/members`, label: t('projects.nav.members'), icon: Users },
    ...(studio.current?.permissions.includes('crew.view')
      ? [{ id: 'crew', to: `${base}/crew`, label: t('nav.crew'), icon: Users }]
      : []),
    { id: 'activity', to: `${base}/activity`, label: t('projects.nav.activity'), icon: Activity },
    { id: 'settings', to: `${base}/settings`, label: t('projects.nav.settings'), icon: Settings },
  ]
})

function isTabActive(tab: { to: string; exact?: boolean }) {
  return tab.exact ? route.path === tab.to : route.path.startsWith(tab.to)
}
</script>

<template>
  <PageContainer v-if="studio.current">
    <div class="mb-4">
      <RouterLink
        :to="`/w/${workspaceId}/projects`"
        class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
      >
        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
        <span>{{ t('projects.backToPortfolio') }}</span>
      </RouterLink>
    </div>

    <LoadingState v-if="projectsStore.loadingCurrent && !project" :label="t('common.loading')" />

    <ErrorState
      v-else-if="!project"
      :title="t('projects.notFoundTitle')"
      :description="t('projects.notFoundDesc')"
      @retry="loadProject"
    />

    <template v-else>
      <header class="mb-6 space-y-4 border-b border-border pb-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div class="space-y-1.5">
            <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <span class="font-mono font-semibold text-foreground">{{ project.project_code }}</span>
              <span aria-hidden="true">·</span>
              <span>{{ t(`projects.types.${project.project_type}`) }}</span>
              <span v-if="project.visibility === 'restricted'" class="inline-flex items-center gap-1 text-amber-600 dark:text-amber-400">
                <Lock class="h-3 w-3" aria-hidden="true" />
                <span>{{ t('projects.visibility.restricted') }}</span>
              </span>
            </div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
              {{ project.title }}
            </h1>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <ProjectStatusBadge :status="project.status" />
            <Badge variant="outline">
              {{ t(`projects.lifecycle.${project.lifecycle_stage}`) }}
            </Badge>
          </div>
        </div>

        <nav
          :aria-label="t('projects.nav.ariaLabel')"
          class="-mb-4 flex gap-1 overflow-x-auto pb-px"
        >
          <RouterLink
            v-for="tab in tabs"
            :key="tab.id"
            :to="tab.to"
            class="inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            :class="
              isTabActive(tab)
                ? 'border-primary text-[var(--primary-text)]'
                : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground'
            "
          >
            <component :is="tab.icon" class="h-4 w-4" aria-hidden="true" />
            <span>{{ tab.label }}</span>
          </RouterLink>
        </nav>
      </header>

      <slot :project="project" :reload="loadProject" />
    </template>
  </PageContainer>
</template>
