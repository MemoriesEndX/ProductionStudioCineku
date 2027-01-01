<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { GitCompare, Plus } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import { schedulingApi } from '@/features/scheduling/services/schedulingApi'
import type { ScheduleBaseline, ScheduleVariance } from '@/features/scheduling/types'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('schedules.manage') ?? false)

const loading = ref(true)
const baselines = ref<ScheduleBaseline[]>([])
const selectedVariance = ref<ScheduleVariance | null>(null)
const name = ref('')
const creating = ref(false)

async function load() {
  loading.value = true
  try {
    baselines.value = await schedulingApi.baselines(workspaceId.value, projectId.value)
    if (baselines.value.length > 0 && !selectedVariance.value) {
      selectedVariance.value = await schedulingApi.variance(workspaceId.value, projectId.value, baselines.value[0].id)
    }
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([workspaceId, projectId], load)

async function create() {
  if (!name.value.trim()) return
  creating.value = true
  try {
    const b = await schedulingApi.createBaseline(workspaceId.value, projectId.value, name.value.trim())
    name.value = ''
    selectedVariance.value = await schedulingApi.variance(workspaceId.value, projectId.value, b.id)
    await load()
  } finally {
    creating.value = false
  }
}

async function inspect(id: string) {
  selectedVariance.value = await schedulingApi.variance(workspaceId.value, projectId.value, id)
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('scheduling.baselines.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('scheduling.baselines.subtitle') }}</p>
        </div>

        <div v-if="canManage" class="flex gap-2">
          <Input v-model="name" class="w-48" :placeholder="t('scheduling.baselines.namePlaceholder')" />
          <Button size="sm" variant="primary" :loading="creating" @click="create">
            <Plus class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('scheduling.baselines.create') }}</span>
          </Button>
        </div>
      </div>

      <div class="flex flex-wrap gap-2 text-xs">
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/timeline`" class="rounded-md border border-border px-2.5 py-1 hover:bg-muted">
          {{ t('scheduling.tabs.timeline') }}
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/gantt`" class="rounded-md border border-border px-2.5 py-1 hover:bg-muted">
          {{ t('scheduling.tabs.gantt') }}
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/baselines`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">
          {{ t('scheduling.tabs.baselines') }}
        </RouterLink>
      </div>

      <LoadingState v-if="loading && baselines.length === 0" :label="t('common.loading')" />

      <div v-else class="grid gap-6 lg:grid-cols-[280px_1fr]">
        <Card class="space-y-2 p-4">
          <p v-if="baselines.length === 0" class="text-xs text-muted-foreground">{{ t('scheduling.baselines.empty') }}</p>
          <button
            v-for="b in baselines"
            :key="b.id"
            type="button"
            class="w-full rounded-md border p-3 text-left text-sm transition-colors"
            :class="selectedVariance?.baseline.id === b.id ? 'border-primary bg-primary/10' : 'border-border hover:bg-muted'"
            @click="inspect(b.id)"
          >
            <div class="font-medium text-foreground">{{ b.name }}</div>
            <div class="mt-0.5 font-mono text-xs text-muted-foreground">v{{ b.schedule_version }} · {{ b.calculated_finish || '—' }}</div>
          </button>
        </Card>

        <Card v-if="selectedVariance" class="p-4">
          <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h3 class="flex items-center gap-2 font-semibold text-foreground">
              <GitCompare class="h-4 w-4" aria-hidden="true" />
              {{ selectedVariance.baseline.name }}
            </h3>
            <div class="flex gap-2 text-xs">
              <Badge variant="success">{{ t('scheduling.baselines.ahead') }}: {{ selectedVariance.summary.ahead }}</Badge>
              <Badge variant="outline">{{ t('scheduling.baselines.onTrack') }}: {{ selectedVariance.summary.on_track }}</Badge>
              <Badge variant="destructive">{{ t('scheduling.baselines.delayed') }}: {{ selectedVariance.summary.delayed }}</Badge>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead class="bg-muted/50 text-muted-foreground">
                <tr>
                  <th class="px-3 py-2">{{ t('scheduling.gantt.taskColumn') }}</th>
                  <th class="px-3 py-2">{{ t('scheduling.baselines.baselineFinish') }}</th>
                  <th class="px-3 py-2">{{ t('scheduling.baselines.currentFinish') }}</th>
                  <th class="px-3 py-2">{{ t('scheduling.baselines.varianceDays') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in selectedVariance.items" :key="row.task_id" class="border-t border-border">
                  <td class="px-3 py-2 font-medium text-foreground">{{ row.task_code }} — {{ row.title }}</td>
                  <td class="px-3 py-2 font-mono text-muted-foreground">{{ row.baseline_finish || '—' }}</td>
                  <td class="px-3 py-2 font-mono text-foreground">{{ row.current_finish || '—' }}</td>
                  <td class="px-3 py-2 font-mono">
                    <span v-if="row.finish_variance_days === null">—</span>
                    <span v-else-if="row.finish_variance_days > 0" class="text-rose-600 dark:text-rose-400">+{{ row.finish_variance_days }}d</span>
                    <span v-else-if="row.finish_variance_days < 0" class="text-emerald-600 dark:text-emerald-400">{{ row.finish_variance_days }}d</span>
                    <span v-else class="text-muted-foreground">0d</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
