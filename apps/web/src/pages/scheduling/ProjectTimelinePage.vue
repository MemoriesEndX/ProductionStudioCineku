<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import { schedulingApi } from '@/features/scheduling/services/schedulingApi'
import type { TimelinePayload } from '@/features/scheduling/types'
import { ApiError } from '@/services/api'

const route = useRoute()
const { t } = useI18n()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const loading = ref(true)
const error = ref('')
const data = ref<TimelinePayload | null>(null)

async function load() {
  loading.value = true
  error.value = ''
  try {
    data.value = await schedulingApi.timeline(workspaceId.value, projectId.value)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([workspaceId, projectId], load)
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div>
        <h2 class="font-display text-xl font-semibold text-foreground">{{ t('scheduling.timeline.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('scheduling.timeline.subtitle') }}</p>
      </div>

      <div class="flex flex-wrap gap-2 text-xs">
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/timeline`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">
          {{ t('scheduling.tabs.timeline') }}
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/gantt`" class="rounded-md border border-border px-2.5 py-1 hover:bg-muted">
          {{ t('scheduling.tabs.gantt') }}
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/baselines`" class="rounded-md border border-border px-2.5 py-1 hover:bg-muted">
          {{ t('scheduling.tabs.baselines') }}
        </RouterLink>
      </div>

      <LoadingState v-if="loading && !data" :label="t('common.loading')" />
      <ErrorState v-else-if="error && !data" :title="t('common.error')" :description="error" @retry="load" />

      <div v-else-if="data" class="space-y-4">
        <Card v-for="phase in data.phases" :key="phase.id" class="p-4">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 class="font-semibold text-foreground">{{ phase.name }}</h3>
              <p class="font-mono text-xs text-muted-foreground">
                {{ phase.start_date || '—' }} → {{ phase.end_date || '—' }}
              </p>
            </div>
            <Badge variant="outline">{{ phase.status }}</Badge>
          </div>

          <ul class="space-y-2 border-l-2 border-border pl-4 text-sm">
            <li
              v-for="ms in data.milestones.filter((m) => m.production_phase_id === phase.id)"
              :key="ms.id"
              class="flex items-center justify-between gap-2"
            >
              <span class="font-medium text-amber-600 dark:text-amber-400">◆ {{ ms.title }}</span>
              <span class="font-mono text-xs text-muted-foreground">{{ ms.due_date || '—' }}</span>
            </li>
            <li
              v-for="tk in data.tasks.filter((x) => x.production_phase_id === phase.id)"
              :key="tk.id"
              class="flex items-center justify-between gap-2"
            >
              <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/tasks/${tk.id}`" class="hover:underline">
                <span class="mr-2 font-mono text-xs text-muted-foreground">{{ tk.task_code }}</span>
                <span class="text-foreground">{{ tk.title }}</span>
              </RouterLink>
              <span class="font-mono text-xs text-muted-foreground">{{ tk.start_date || '—' }} → {{ tk.due_date || '—' }}</span>
            </li>
          </ul>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
