<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Archive, LayoutGrid, List, Plus, Search, Users } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import Card from '@/components/ui/Card.vue'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import { crewApi } from '@/features/crew/services/crewApi'
import { useCrew } from '@/features/crew/stores/crew'
import { crewInitials } from '@/features/crew/utils/crewHelpers'
import type { CrewClassification, CrewProfile } from '@/features/crew/types'

const route = useRoute()
const { t } = useI18n()
const crewStore = useCrew()

const workspaceId = computed(() => String(route.params.workspace))
const isArchived = computed(() => route.path.endsWith('/crew/archived'))

const rows = ref<CrewProfile[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const search = ref('')
const departmentId = ref('')
const classification = ref<CrewClassification | ''>('')
const viewMode = ref<'grid' | 'list'>((localStorage.getItem('cineku_crew_view') as 'grid' | 'list') || 'grid')
const page = ref(1)
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0 })

let requestToken = 0
let searchTimer: ReturnType<typeof setTimeout> | null = null

function setViewMode(mode: 'grid' | 'list') {
  viewMode.value = mode
  localStorage.setItem('cineku_crew_view', mode)
}

async function fetchCrew() {
  const token = ++requestToken
  loading.value = true
  error.value = null
  try {
    const res = await crewApi.list(workspaceId.value, {
      search: search.value,
      department_id: departmentId.value || undefined,
      classification: classification.value || undefined,
      archived: isArchived.value,
      page: page.value,
    })
    if (token !== requestToken) return
    rows.value = res.data
    meta.value = res.meta
  } catch (e: unknown) {
    if (token !== requestToken) return
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  } finally {
    if (token === requestToken) loading.value = false
  }
}

watch(search, () => {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void fetchCrew()
  }, 250)
})

watch([departmentId, classification, isArchived], () => {
  page.value = 1
  void fetchCrew()
})

watch(page, () => void fetchCrew())

watch(workspaceId, async () => {
  page.value = 1
  await crewStore.loadCatalog(workspaceId.value)
  await fetchCrew()
})

onMounted(async () => {
  await crewStore.loadCatalog(workspaceId.value)
  await fetchCrew()
})
</script>

<template>
  <PageContainer>
    <PageHeader
      :eyebrow="t('nav.groups.production')"
      :title="isArchived ? t('crew.archivedTitle') : t('crew.directoryTitle')"
      :description="isArchived ? t('crew.archivedDesc') : t('crew.directoryDesc')"
    >
      <template #actions>
        <RouterLink :to="isArchived ? `/w/${workspaceId}/crew` : `/w/${workspaceId}/crew/archived`">
          <Button variant="outline">
            <Archive class="size-4" />
            {{ isArchived ? t('crew.viewActive') : t('crew.viewArchived') }}
          </Button>
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/settings/departments`">
          <Button variant="outline">{{ t('crew.departmentsTitle') }}</Button>
        </RouterLink>
        <PermissionGate permission="crew.manage">
          <RouterLink v-if="!isArchived" :to="`/w/${workspaceId}/crew/new`">
            <Button>
              <Plus class="size-4" />
              {{ t('crew.createAction') }}
            </Button>
          </RouterLink>
        </PermissionGate>
      </template>
    </PageHeader>

    <Card class="p-4">
      <div class="flex flex-col gap-3 md:flex-row md:items-center">
        <div class="relative flex-1">
          <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            v-model="search"
            :placeholder="t('crew.searchPlaceholder')"
            class="pl-9"
            :aria-label="t('crew.searchPlaceholder')"
          />
        </div>
        <select
          v-model="departmentId"
          :aria-label="t('crew.filters.department')"
          class="h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
        >
          <option value="">{{ t('crew.filters.allDepartments') }}</option>
          <option v-for="dept in crewStore.departments" :key="dept.id" :value="dept.id">
            {{ dept.name }}
          </option>
        </select>
        <select
          v-model="classification"
          :aria-label="t('crew.filters.classification')"
          class="h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
        >
          <option value="">{{ t('crew.filters.allTypes') }}</option>
          <option value="internal">{{ t('crew.classification.internal') }}</option>
          <option value="external">{{ t('crew.classification.external') }}</option>
        </select>
        <div class="inline-flex rounded-md border border-border p-0.5" role="group" :aria-label="t('crew.viewToggle')">
          <Button
            size="sm"
            :variant="viewMode === 'grid' ? 'primary' : 'ghost'"
            :aria-label="t('crew.gridView')"
            @click="setViewMode('grid')"
          >
            <LayoutGrid class="size-4" />
          </Button>
          <Button
            size="sm"
            :variant="viewMode === 'list' ? 'primary' : 'ghost'"
            :aria-label="t('crew.listView')"
            @click="setViewMode('list')"
          >
            <List class="size-4" />
          </Button>
        </div>
      </div>
    </Card>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :description="error" @retry="fetchCrew" />
    <EmptyState
      v-else-if="rows.length === 0"
      :icon="Users"
      :title="isArchived ? t('crew.emptyArchivedTitle') : t('crew.emptyTitle')"
      :description="isArchived ? t('crew.emptyArchivedDesc') : t('crew.emptyDesc')"
    >
      <PermissionGate permission="crew.manage">
        <RouterLink v-if="!isArchived" :to="`/w/${workspaceId}/crew/new`">
          <Button>
            <Plus class="size-4" />
            {{ t('crew.createAction') }}
          </Button>
        </RouterLink>
      </PermissionGate>
    </EmptyState>

    <div v-else-if="viewMode === 'grid'" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <RouterLink
        v-for="member in rows"
        :key="member.id"
        :to="`/w/${workspaceId}/crew/${member.id}`"
        class="group block focus-visible:outline-2 focus-visible:outline-ring rounded-xl"
      >
        <Card class="h-full p-5 transition-colors group-hover:border-primary/60">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/15 text-sm font-semibold text-primary-text">
                {{ crewInitials(member.display_name) }}
              </div>
              <div class="min-w-0">
                <h3 class="truncate font-semibold text-foreground">{{ member.display_name }}</h3>
                <p class="truncate text-xs text-muted-foreground">
                  {{ member.primary_position?.name || t('crew.noPosition') }}
                </p>
              </div>
            </div>
            <Badge :variant="member.classification === 'internal' ? 'primary' : 'default'">
              {{ t(`crew.classification.${member.classification}`) }}
            </Badge>
          </div>
          <div class="mt-4 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
            <Badge v-if="member.primary_department" variant="outline">{{ member.primary_department.name }}</Badge>
            <span v-if="member.location">{{ member.location }}</span>
          </div>
        </Card>
      </RouterLink>
    </div>

    <Card v-else class="overflow-x-auto">
      <table class="w-full min-w-[640px] text-left text-sm">
        <thead class="border-b border-border text-xs uppercase text-muted-foreground">
          <tr>
            <th class="px-4 py-3 font-medium">{{ t('crew.fields.displayName') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('crew.fields.classification') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('crew.fields.department') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('crew.fields.position') }}</th>
            <th class="px-4 py-3 font-medium">{{ t('crew.fields.location') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border">
          <tr v-for="member in rows" :key="member.id" class="hover:bg-muted/30">
            <td class="px-4 py-3">
              <RouterLink :to="`/w/${workspaceId}/crew/${member.id}`" class="font-medium text-foreground hover:text-primary-text">
                {{ member.display_name }}
              </RouterLink>
            </td>
            <td class="px-4 py-3">
              <Badge :variant="member.classification === 'internal' ? 'primary' : 'default'">
                {{ t(`crew.classification.${member.classification}`) }}
              </Badge>
            </td>
            <td class="px-4 py-3 text-muted-foreground">{{ member.primary_department?.name || '—' }}</td>
            <td class="px-4 py-3 text-muted-foreground">{{ member.primary_position?.name || '—' }}</td>
            <td class="px-4 py-3 text-muted-foreground">{{ member.location || '—' }}</td>
          </tr>
        </tbody>
      </table>
    </Card>

    <div v-if="meta.last_page > 1" class="flex items-center justify-between">
      <span class="text-sm text-muted-foreground">
        {{ t('common.pageOf', { page: meta.current_page, total: meta.last_page }) }}
      </span>
      <div class="flex gap-2">
        <Button variant="outline" size="sm" :disabled="page <= 1" @click="page--">{{ t('common.prev') }}</Button>
        <Button variant="outline" size="sm" :disabled="page >= meta.last_page" @click="page++">{{ t('common.next') }}</Button>
      </div>
    </div>
  </PageContainer>
</template>
