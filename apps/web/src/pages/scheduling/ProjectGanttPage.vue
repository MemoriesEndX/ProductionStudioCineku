<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { AlertTriangle, Calendar, Check, Play, RefreshCw, Sparkles } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import Card from '@/components/ui/Card.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import { schedulingApi } from '@/features/scheduling/services/schedulingApi'
import { addDaysIso, computeBarPosition, daysBetween } from '@/features/scheduling/utils/schedulingHelpers'
import type {
  ScheduleConflict,
  SchedulePreview,
  TimelinePayload,
  TimelineTask,
} from '@/features/scheduling/types'
import { api, ApiError } from '@/services/api'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('schedules.manage') ?? false)

const loading = ref(true)
const error = ref('')
const data = ref<TimelinePayload | null>(null)
const conflicts = ref<ScheduleConflict[]>([])
const showCriticalOnly = ref(false)
const zoom = ref<'day' | 'week' | 'month'>('week')
const toastMsg = ref('')

// Preview / apply
const previewData = ref<SchedulePreview | null>(null)
const previewOpen = ref(false)
const applying = ref(false)

// Accessible non-drag date editor
const editingTask = ref<TimelineTask | null>(null)
const editStart = ref('')
const editDue = ref('')
const editDuration = ref<string>('')
const savingTask = ref(false)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const timelineRes = await schedulingApi.timeline(workspaceId.value, projectId.value)
    data.value = timelineRes
    const conflictRes = await schedulingApi.conflicts(workspaceId.value, projectId.value)
    conflicts.value = conflictRes.conflicts
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([workspaceId, projectId], load)

const visibleTasks = computed(() => {
  const list = data.value?.tasks ?? []
  return showCriticalOnly.value ? list.filter((tk) => tk.cpm?.is_critical) : list
})

const windowBounds = computed(() => {
  const dates: string[] = []
  if (data.value?.summary.calculated_start) dates.push(data.value.summary.calculated_start)
  if (data.value?.summary.calculated_finish) dates.push(data.value.summary.calculated_finish)
  for (const tk of data.value?.tasks ?? []) {
    if (tk.start_date) dates.push(tk.start_date)
    if (tk.due_date) dates.push(tk.due_date)
  }
  const today = new Date().toISOString().slice(0, 10)
  if (!dates.length) return { start: today, totalDays: 28 }
  dates.sort()
  const start = addDaysIso(dates[0], -2)
  const rawSpan = Math.max(14, daysBetween(start, dates[dates.length - 1]) + 4)
  const minSpan = zoom.value === 'day' ? 14 : zoom.value === 'week' ? 28 : 60
  return { start, totalDays: Math.max(minSpan, rawSpan) }
})

const dateTicks = computed(() => {
  const step = zoom.value === 'day' ? 2 : zoom.value === 'week' ? 7 : 14
  const ticks: { label: string; leftPct: number }[] = []
  for (let i = 0; i < windowBounds.value.totalDays; i += step) {
    const iso = addDaysIso(windowBounds.value.start, i)
    ticks.push({
      label: iso.slice(5),
      leftPct: Number(((i / windowBounds.value.totalDays) * 100).toFixed(2)),
    })
  }
  return ticks
})

function barFor(task: TimelineTask) {
  const s = task.start_date ?? task.due_date
  const e = task.due_date ?? task.start_date
  return computeBarPosition(windowBounds.value.start, windowBounds.value.totalDays, s, e)
}

async function openPreview() {
  if (!canManage.value) return
  try {
    previewData.value = await schedulingApi.preview(workspaceId.value, projectId.value)
    previewOpen.value = true
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  }
}

async function applySchedule() {
  if (!previewData.value) return
  applying.value = true
  try {
    await schedulingApi.apply(
      workspaceId.value,
      projectId.value,
      previewData.value.schedule_version,
      undefined,
      previewData.value.state_fingerprint,
    )
    previewOpen.value = false
    previewData.value = null
    toastMsg.value = t('scheduling.toasts.applied')
    await load()
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    applying.value = false
  }
}

function startEditDates(task: TimelineTask) {
  editingTask.value = task
  editStart.value = task.start_date ?? ''
  editDue.value = task.due_date ?? ''
  editDuration.value = task.duration_days !== null ? String(task.duration_days) : ''
}

async function saveTaskDates() {
  if (!editingTask.value) return
  savingTask.value = true
  try {
    await api.patch(`/workspaces/${workspaceId.value}/projects/${projectId.value}/tasks/${editingTask.value.id}`, {
      start_date: editStart.value || null,
      due_date: editDue.value || null,
      duration_days: editDuration.value === '' ? null : Number(editDuration.value),
      expected_version: editingTask.value.version,
    })
    editingTask.value = null
    toastMsg.value = t('scheduling.toasts.datesSaved')
    await load()
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    savingTask.value = false
  }
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('scheduling.gantt.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('scheduling.gantt.subtitle') }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <div class="inline-flex rounded-md border border-border bg-card p-0.5 text-xs">
            <button
              v-for="z in (['day', 'week', 'month'] as const)"
              :key="z"
              type="button"
              class="rounded px-2.5 py-1 font-medium transition-colors"
              :class="zoom === z ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'"
              @click="zoom = z"
            >
              {{ t(`scheduling.zoom.${z}`) }}
            </button>
          </div>

          <Button
            size="sm"
            :variant="showCriticalOnly ? 'primary' : 'outline'"
            @click="showCriticalOnly = !showCriticalOnly"
          >
            <Sparkles class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('scheduling.gantt.criticalOnly') }}</span>
          </Button>

          <Button size="sm" variant="outline" @click="load">
            <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('common.refresh') }}</span>
          </Button>

          <Button v-if="canManage && !data?.project.archived_at" size="sm" variant="primary" @click="openPreview">
            <Play class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('scheduling.gantt.previewApply') }}</span>
          </Button>
        </div>
      </div>

      <div v-if="toastMsg" class="flex items-center justify-between rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300">
        <span class="inline-flex items-center gap-2"><Check class="h-4 w-4" aria-hidden="true" /> {{ toastMsg }}</span>
        <button type="button" class="text-xs underline" @click="toastMsg = ''">{{ t('common.close') }}</button>
      </div>

      <div class="flex flex-wrap gap-2 text-xs">
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/timeline`" class="rounded-md border border-border px-2.5 py-1 hover:bg-muted">
          {{ t('scheduling.tabs.timeline') }}
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/gantt`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">
          {{ t('scheduling.tabs.gantt') }}
        </RouterLink>
        <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/baselines`" class="rounded-md border border-border px-2.5 py-1 hover:bg-muted">
          {{ t('scheduling.tabs.baselines') }}
        </RouterLink>
      </div>

      <LoadingState v-if="loading && !data" :label="t('common.loading')" />
      <ErrorState v-else-if="error && !data" :title="t('common.error')" :description="error" @retry="load" />

      <template v-else-if="data">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('scheduling.summary.calculatedFinish') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ data.summary.calculated_finish || '—' }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('scheduling.summary.criticalTasks') }}</p>
            <p class="mt-1 text-lg font-semibold text-foreground">{{ data.summary.critical_count }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('scheduling.summary.unscheduled') }}</p>
            <p class="mt-1 text-lg font-semibold text-foreground">{{ data.summary.unscheduled_count }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('scheduling.summary.conflicts') }}</p>
            <p class="mt-1 text-lg font-semibold" :class="data.summary.conflict_count > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-foreground'">
              {{ data.summary.conflict_count }}
            </p>
          </Card>
        </div>

        <!-- Gantt Chart Grid -->
        <Card class="overflow-hidden">
          <div class="overflow-x-auto">
            <div class="min-w-[760px]">
              <div class="grid grid-cols-[260px_1fr] border-b border-border bg-surface text-xs font-medium text-foreground">
                <div class="px-4 py-2.5">{{ t('scheduling.gantt.taskColumn') }}</div>
                <div class="relative h-9 border-l border-border">
                  <span
                    v-for="tick in dateTicks"
                    :key="tick.label + tick.leftPct"
                    class="absolute top-2.5 -translate-x-1/2 whitespace-nowrap font-mono text-[11px]"
                    :style="{ left: `${tick.leftPct}%` }"
                  >
                    {{ tick.label }}
                  </span>
                </div>
              </div>

              <div v-if="visibleTasks.length === 0" class="p-8 text-center text-sm text-muted-foreground">
                <Calendar class="mx-auto mb-2 h-6 w-6 opacity-50" aria-hidden="true" />
                {{ t('scheduling.gantt.empty') }}
              </div>

              <div
                v-for="task in visibleTasks"
                :key="task.id"
                class="grid grid-cols-[260px_1fr] items-center border-b border-border/60 text-sm last:border-b-0 hover:bg-muted/20"
              >
                <div class="flex flex-col gap-0.5 px-4 py-2.5">
                  <div class="flex items-center gap-1.5">
                    <span class="font-mono text-xs text-muted-foreground">{{ task.task_code }}</span>
                    <Badge v-if="task.cpm?.is_critical" variant="destructive" class="px-1.5 py-0 text-[10px]">
                      {{ t('scheduling.gantt.criticalBadge') }}
                    </Badge>
                    <button
                      v-if="canManage && !data.project.archived_at"
                      type="button"
                      class="ml-auto text-[11px] text-muted-foreground underline hover:text-foreground"
                      @click="startEditDates(task)"
                    >
                      {{ t('common.edit') }}
                    </button>
                  </div>
                  <RouterLink
                    :to="`/w/${workspaceId}/projects/${projectId}/tasks/${task.id}`"
                    class="truncate font-medium text-foreground hover:underline"
                  >
                    {{ task.title }}
                  </RouterLink>
                  <span v-if="task.cpm" class="text-[11px] text-muted-foreground">
                    {{ task.duration_days ?? 0 }}d · {{ t('scheduling.gantt.float') }}: {{ task.cpm.total_float }}d
                  </span>
                  <span v-else class="text-[11px] italic text-muted-foreground">
                    {{ t('scheduling.gantt.unscheduled') }}
                  </span>
                </div>

                <div class="relative h-12 border-l border-border">
                  <div
                    v-if="barFor(task)"
                    class="absolute top-3 h-6 rounded px-2 text-[11px] font-medium leading-6 text-white shadow-xs"
                    :class="task.cpm?.is_critical ? 'bg-rose-600' : 'bg-sky-600'"
                    :style="{
                      left: `${barFor(task)!.leftPct}%`,
                      width: `${Math.max(2, barFor(task)!.widthPct)}%`,
                    }"
                    :title="`${task.task_code}: ${task.start_date} → ${task.due_date}`"
                  >
                    <span class="block truncate">{{ task.is_milestone ? '◆' : task.task_code }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </Card>

        <!-- Conflicts Panel -->
        <Card v-if="conflicts.length > 0" class="p-4">
          <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold text-foreground">
            <AlertTriangle class="h-4 w-4 text-amber-500" aria-hidden="true" />
            <span>{{ t('scheduling.conflicts.title') }} ({{ conflicts.length }})</span>
          </h3>
          <ul class="space-y-2 text-sm">
            <li
              v-for="(c, idx) in conflicts"
              :key="idx"
              class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-muted/30 px-3 py-2"
            >
              <span class="text-foreground">{{ c.message }}</span>
              <Badge :variant="c.severity === 'high' ? 'destructive' : c.severity === 'medium' ? 'warning' : 'outline'">
                {{ c.severity }}
              </Badge>
            </li>
          </ul>
        </Card>

        <!-- Preview & Apply Modal -->
        <div
          v-if="previewOpen && previewData"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
          role="dialog"
          aria-modal="true"
        >
          <Card class="w-full max-w-2xl space-y-4 p-6">
            <div class="flex items-start justify-between">
              <div>
                <h3 class="font-display text-lg font-semibold text-foreground">{{ t('scheduling.preview.title') }}</h3>
                <p class="text-sm text-muted-foreground">
                  {{ t('scheduling.preview.subtitle', { version: previewData.schedule_version }) }}
                </p>
              </div>
              <button type="button" class="text-sm text-muted-foreground hover:text-foreground" @click="previewOpen = false">
                {{ t('common.close') }}
              </button>
            </div>

            <div v-if="previewData.proposed_changes.length === 0" class="rounded-md bg-muted/40 p-4 text-sm text-muted-foreground">
              {{ t('scheduling.preview.noChanges') }}
            </div>

            <div v-else class="max-h-72 overflow-y-auto rounded-md border border-border">
              <table class="w-full text-left text-xs">
                <thead class="bg-muted/50 text-muted-foreground">
                  <tr>
                    <th class="px-3 py-2">{{ t('scheduling.gantt.taskColumn') }}</th>
                    <th class="px-3 py-2">{{ t('scheduling.preview.current') }}</th>
                    <th class="px-3 py-2">{{ t('scheduling.preview.proposed') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="ch in previewData.proposed_changes" :key="ch.task_id" class="border-t border-border">
                    <td class="px-3 py-2 font-medium text-foreground">{{ ch.task_code }} — {{ ch.title }}</td>
                    <td class="px-3 py-2 font-mono text-muted-foreground">{{ ch.current_start || '—' }} → {{ ch.current_finish || '—' }}</td>
                    <td class="px-3 py-2 font-mono text-emerald-600 dark:text-emerald-400">{{ ch.proposed_start }} → {{ ch.proposed_finish }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="flex justify-end gap-2">
              <Button variant="outline" @click="previewOpen = false">{{ t('common.cancel') }}</Button>
              <Button
                v-if="previewData.proposed_changes.length > 0"
                variant="primary"
                :loading="applying"
                @click="applySchedule"
              >
                {{ t('scheduling.preview.confirmApply') }}
              </Button>
            </div>
          </Card>
        </div>

        <!-- Accessible Non-Drag Date Editor -->
        <div
          v-if="editingTask"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
          role="dialog"
          aria-modal="true"
        >
          <Card class="w-full max-w-md space-y-4 p-6">
            <h3 class="font-display text-lg font-semibold text-foreground">
              {{ editingTask.task_code }} — {{ editingTask.title }}
            </h3>
            <div class="grid gap-3">
              <label class="space-y-1 text-xs font-medium text-foreground">
                <span>{{ t('scheduling.editor.startDate') }}</span>
                <Input v-model="editStart" type="date" />
              </label>
              <label class="space-y-1 text-xs font-medium text-foreground">
                <span>{{ t('scheduling.editor.dueDate') }}</span>
                <Input v-model="editDue" type="date" />
              </label>
              <label class="space-y-1 text-xs font-medium text-foreground">
                <span>{{ t('scheduling.editor.durationDays') }}</span>
                <Input v-model="editDuration" type="number" min="0" max="3650" />
              </label>
            </div>
            <div class="flex justify-end gap-2">
              <Button variant="outline" @click="editingTask = null">{{ t('common.cancel') }}</Button>
              <Button variant="primary" :loading="savingTask" @click="saveTaskDates">{{ t('common.save') }}</Button>
            </div>
          </Card>
        </div>
      </template>
    </div>
  </ProjectShellLayout>
</template>
