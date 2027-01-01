<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Archive, Film, LayoutGrid, List, Plus, Search, X } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import Select from '@/components/ui/Select.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import Badge from '@/components/ui/Badge.vue'
import ProjectCard from '@/features/projects/components/ProjectCard.vue'
import ProjectStatusBadge from '@/features/projects/components/ProjectStatusBadge.vue'
import { useProjects } from '@/features/projects/stores/projects'
import {
  LIFECYCLE_STAGES,
  PROJECT_STATUSES,
  PROJECT_TYPES,
  type ProjectFilters,
} from '@/features/projects/types'
import { getProjectInitials, TAG_COLOR_CLASSES } from '@/features/projects/utils/projectHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const studio = useWorkspace()
const projectsStore = useProjects()

const workspaceId = computed(() => String(route.params.workspace))
const isArchivedRoute = computed(() => route.path.endsWith('/projects/archived'))

const filters = reactive<ProjectFilters>({
  search: '',
  project_type: '',
  status: '',
  lifecycle_stage: '',
  tag_id: '',
  sort: 'updated_at',
  direction: 'desc',
  page: 1,
  per_page: 12,
})

const loadError = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | null = null

async function fetchPortfolio() {
  if (!workspaceId.value) return
  loadError.value = false
  try {
    await projectsStore.fetchList(workspaceId.value, {
      ...filters,
      archived: isArchivedRoute.value,
    })
  } catch {
    loadError.value = true
  }
}

async function init() {
  if (!workspaceId.value) return
  await Promise.allSettled([fetchPortfolio(), projectsStore.fetchTags(workspaceId.value)])
}

onMounted(init)
watch([workspaceId, isArchivedRoute], () => {
  filters.page = 1
  init()
})

function onSearchInput() {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    filters.page = 1
    fetchPortfolio()
  }, 300)
}

function applyFilter() {
  filters.page = 1
  fetchPortfolio()
}

function resetFilters() {
  filters.search = ''
  filters.project_type = ''
  filters.status = ''
  filters.lifecycle_stage = ''
  filters.tag_id = ''
  filters.sort = 'updated_at'
  filters.direction = 'desc'
  filters.page = 1
  fetchPortfolio()
}

const hasActiveFilters = computed(
  () =>
    Boolean(filters.search?.trim()) ||
    Boolean(filters.project_type) ||
    Boolean(filters.status) ||
    Boolean(filters.lifecycle_stage) ||
    Boolean(filters.tag_id),
)

function goPage(page: number) {
  filters.page = page
  fetchPortfolio()
}
</script>

<template>
  <PageContainer v-if="studio.current">
    <PageHeader
      :eyebrow="studio.current.name"
      :title="isArchivedRoute ? t('projects.archivedTitle') : t('projects.portfolioTitle')"
      :description="isArchivedRoute ? t('projects.archivedDesc') : t('projects.portfolioDesc')"
    >
      <template #actions>
        <RouterLink
          v-if="isArchivedRoute"
          :to="`/w/${workspaceId}/projects`"
        >
          <Button variant="outline" size="sm">
            <Film class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('projects.activeProjects') }}</span>
          </Button>
        </RouterLink>
        <RouterLink
          v-else
          :to="`/w/${workspaceId}/projects/archived`"
        >
          <Button variant="outline" size="sm">
            <Archive class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('projects.viewArchived') }}</span>
          </Button>
        </RouterLink>

        <PermissionGate permission="projects.create">
          <RouterLink :to="`/w/${workspaceId}/projects/new`">
            <Button size="sm">
              <Plus class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('projects.createAction') }}</span>
            </Button>
          </RouterLink>
        </PermissionGate>
      </template>
    </PageHeader>

    <!-- Toolbar -->
    <div class="mb-6 space-y-3 rounded-[var(--radius-lg)] border border-border bg-card p-4">
      <div class="flex flex-col gap-3">
        <div class="relative w-full">
          <Search
            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
          />
          <Input
            v-model="filters.search"
            type="search"
            class="pl-9"
            :placeholder="t('projects.searchPlaceholder')"
            :aria-label="t('projects.searchPlaceholder')"
            @input="onSearchInput"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <Select
            v-model="filters.project_type"
            class="w-full sm:w-40"
            :aria-label="t('projects.fields.type')"
            @change="applyFilter"
          >
            <option value="">{{ t('projects.filters.allTypes') }}</option>
            <option v-for="pt in PROJECT_TYPES" :key="pt" :value="pt">
              {{ t(`projects.types.${pt}`) }}
            </option>
          </Select>

          <Select
            v-if="!isArchivedRoute"
            v-model="filters.status"
            class="w-full sm:w-36"
            :aria-label="t('projects.fields.status')"
            @change="applyFilter"
          >
            <option value="">{{ t('projects.filters.allStatuses') }}</option>
            <option v-for="st in PROJECT_STATUSES" :key="st" :value="st">
              {{ t(`projects.status.${st}`) }}
            </option>
          </Select>

          <Select
            v-model="filters.lifecycle_stage"
            class="w-full sm:w-40"
            :aria-label="t('projects.fields.lifecycleStage')"
            @change="applyFilter"
          >
            <option value="">{{ t('projects.filters.allStages') }}</option>
            <option v-for="stage in LIFECYCLE_STAGES" :key="stage" :value="stage">
              {{ t(`projects.lifecycle.${stage}`) }}
            </option>
          </Select>

          <Select
            v-if="projectsStore.tags.length > 0"
            v-model="filters.tag_id"
            class="w-full sm:w-36"
            :aria-label="t('projects.fields.tags')"
            @change="applyFilter"
          >
            <option value="">{{ t('projects.filters.allTags') }}</option>
            <option v-for="tag in projectsStore.tags" :key="tag.id" :value="tag.id">
              {{ tag.name }}
            </option>
          </Select>

          <Select
            v-model="filters.sort"
            class="w-full sm:w-40"
            :aria-label="t('projects.filters.sortBy')"
            @change="applyFilter"
          >
            <option value="updated_at">{{ t('projects.sort.updatedAt') }}</option>
            <option value="created_at">{{ t('projects.sort.createdAt') }}</option>
            <option value="title">{{ t('projects.sort.title') }}</option>
            <option value="start_date">{{ t('projects.sort.startDate') }}</option>
            <option value="target_completion_date">{{ t('projects.sort.targetCompletion') }}</option>
          </Select>

          <div
            class="inline-flex rounded-[var(--radius-md)] border border-border bg-background p-0.5"
            role="group"
            :aria-label="t('projects.viewMode')"
          >
            <button
              type="button"
              class="rounded-[var(--radius-sm)] p-1.5 transition-colors"
              :class="
                projectsStore.viewMode === 'grid'
                  ? 'bg-primary text-primary-foreground'
                  : 'text-muted-foreground hover:text-foreground'
              "
              :aria-pressed="projectsStore.viewMode === 'grid'"
              :aria-label="t('projects.gridView')"
              @click="projectsStore.setViewMode('grid')"
            >
              <LayoutGrid class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
              type="button"
              class="rounded-[var(--radius-sm)] p-1.5 transition-colors"
              :class="
                projectsStore.viewMode === 'list'
                  ? 'bg-primary text-primary-foreground'
                  : 'text-muted-foreground hover:text-foreground'
              "
              :aria-pressed="projectsStore.viewMode === 'list'"
              :aria-label="t('projects.listView')"
              @click="projectsStore.setViewMode('list')"
            >
              <List class="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        </div>
      </div>

      <div v-if="hasActiveFilters" class="flex items-center justify-between border-t border-border/60 pt-2 text-xs">
        <span class="text-muted-foreground">
          {{ t('projects.showingCount', { count: projectsStore.meta.total }) }}
        </span>
        <Button variant="ghost" size="sm" @click="resetFilters">
          <X class="h-3.5 w-3.5" aria-hidden="true" />
          <span>{{ t('projects.filters.reset') }}</span>
        </Button>
      </div>
    </div>

    <!-- Loading Skeletons -->
    <div v-if="projectsStore.loadingList" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <Skeleton v-for="i in 6" :key="i" class="h-48 w-full rounded-[var(--radius-lg)]" />
    </div>

    <!-- Error State -->
    <ErrorState
      v-else-if="loadError"
      :title="t('projects.loadErrorTitle')"
      :description="t('projects.loadErrorDesc')"
      @retry="fetchPortfolio"
    />

    <!-- Empty State -->
    <EmptyState
      v-else-if="projectsStore.items.length === 0"
      :icon="isArchivedRoute ? Archive : Film"
      :title="
        hasActiveFilters
          ? t('projects.noSearchResultsTitle')
          : isArchivedRoute
            ? t('projects.noArchivedTitle')
            : t('projects.emptyTitle')
      "
      :description="
        hasActiveFilters
          ? t('projects.noSearchResultsDesc')
          : isArchivedRoute
            ? t('projects.noArchivedDesc')
            : t('projects.emptyDesc')
      "
    >
      <template v-if="hasActiveFilters" #action>
        <Button variant="outline" size="sm" @click="resetFilters">
          {{ t('projects.filters.reset') }}
        </Button>
      </template>
      <template v-else-if="!isArchivedRoute" #action>
        <PermissionGate permission="projects.create">
          <Button size="sm" @click="router.push(`/w/${workspaceId}/projects/new`)">
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('projects.createAction') }}</span>
          </Button>
        </PermissionGate>
      </template>
    </EmptyState>

    <!-- Grid View -->
    <div
      v-else-if="projectsStore.viewMode === 'grid'"
      class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
    >
      <ProjectCard
        v-for="project in projectsStore.items"
        :key="project.id"
        :project="project"
        :workspace-id="workspaceId"
      />
    </div>

    <!-- List View -->
    <div v-else class="overflow-x-auto rounded-[var(--radius-lg)] border border-border bg-card">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
          <tr>
            <th class="px-4 py-3 font-medium">{{ t('projects.fields.title') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('projects.fields.type') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('projects.fields.status') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('projects.fields.lifecycleStage') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('projects.fields.tags') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('projects.fields.targetDate') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border">
          <tr
            v-for="project in projectsStore.items"
            :key="project.id"
            class="transition-colors hover:bg-muted/30"
          >
            <td class="px-4 py-3">
              <RouterLink
                :to="`/w/${workspaceId}/projects/${project.id}`"
                class="flex items-center gap-3 font-medium text-foreground hover:text-primary"
              >
                <span
                  class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[var(--radius-sm)] border border-border bg-muted font-mono text-xs font-semibold"
                  aria-hidden="true"
                >
                  {{ getProjectInitials(project.title) }}
                </span>
                <div>
                  <div class="font-semibold">{{ project.title }}</div>
                  <div class="font-mono text-xs text-muted-foreground">{{ project.project_code }}</div>
                </div>
              </RouterLink>
            </td>
            <td class="px-4 py-3 text-muted-foreground">
              {{ t(`projects.types.${project.project_type}`) }}
            </td>
            <td class="px-4 py-3">
              <ProjectStatusBadge :status="project.status" />
            </td>
            <td class="px-4 py-3">
              <Badge variant="outline">{{ t(`projects.lifecycle.${project.lifecycle_stage}`) }}</Badge>
            </td>
            <td class="px-4 py-3">
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="tag in (project.tags ?? []).slice(0, 2)"
                  :key="tag.id"
                  class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium"
                  :class="TAG_COLOR_CLASSES[tag.color]"
                >
                  {{ tag.name }}
                </span>
              </div>
            </td>
            <td class="px-4 py-3 font-mono text-xs text-muted-foreground">
              {{ project.target_completion_date || '—' }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div
      v-if="projectsStore.meta.last_page > 1"
      class="mt-6 flex items-center justify-between border-t border-border pt-4 text-sm"
    >
      <span class="text-xs text-muted-foreground">
        {{ t('projects.pageOf', { page: projectsStore.meta.current_page, total: projectsStore.meta.last_page }) }}
      </span>
      <div class="flex gap-2">
        <Button
          variant="outline"
          size="sm"
          :disabled="projectsStore.meta.current_page <= 1"
          @click="goPage(projectsStore.meta.current_page - 1)"
        >
          {{ t('common.previous') }}
        </Button>
        <Button
          variant="outline"
          size="sm"
          :disabled="projectsStore.meta.current_page >= projectsStore.meta.last_page"
          @click="goPage(projectsStore.meta.current_page + 1)"
        >
          {{ t('common.next') }}
        </Button>
      </div>
    </div>
  </PageContainer>
</template>
