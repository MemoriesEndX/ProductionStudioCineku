<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { CalendarDays, Plus, Settings2 } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import Card from '@/components/ui/Card.vue'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import { schedulingApi } from '@/features/scheduling/services/schedulingApi'
import { monthBounds } from '@/features/scheduling/utils/schedulingHelpers'
import type { CalendarEventCategory, UnifiedCalendarFeed } from '@/features/scheduling/types'
import { ApiError } from '@/services/api'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const workspaceId = computed(() => String(route.params.workspace))
const canManage = computed(() => studio.current?.permissions.includes('schedules.manage') ?? false)

const now = new Date()
const year = ref(now.getUTCFullYear())
const month = ref(now.getUTCMonth())
const loading = ref(true)
const error = ref('')
const feed = ref<UnifiedCalendarFeed | null>(null)

const showForm = ref(false)
const formTitle = ref('')
const formCategory = ref<CalendarEventCategory>('meeting')
const formStart = ref(`${now.toISOString().slice(0, 10)}T09:00`)
const formEnd = ref(`${now.toISOString().slice(0, 10)}T11:00`)
const formLocation = ref('')
const saving = ref(false)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { start, end } = monthBounds(year.value, month.value)
    feed.value = await schedulingApi.calendarFeed(workspaceId.value, start, end)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([workspaceId, year, month], load)

function shiftMonth(delta: number) {
  const next = new Date(Date.UTC(year.value, month.value + delta, 1))
  year.value = next.getUTCFullYear()
  month.value = next.getUTCMonth()
}

async function createEvent() {
  if (!formTitle.value.trim()) return
  saving.value = true
  try {
    await schedulingApi.createEvent(workspaceId.value, {
      title: formTitle.value.trim(),
      category: formCategory.value,
      starts_at: new Date(formStart.value).toISOString(),
      ends_at: new Date(formEnd.value).toISOString(),
      location: formLocation.value.trim() || undefined,
    })
    formTitle.value = ''
    formLocation.value = ''
    showForm.value = false
    await load()
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <PageContainer>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-foreground">{{ t('scheduling.calendar.title') }}</h1>
          <p class="text-sm text-muted-foreground">{{ t('scheduling.calendar.subtitle') }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <Button size="sm" variant="outline" @click="shiftMonth(-1)">‹</Button>
          <span class="min-w-[96px] text-center font-mono text-sm font-semibold text-foreground">
            {{ year }}-{{ String(month + 1).padStart(2, '0') }}
          </span>
          <Button size="sm" variant="outline" @click="shiftMonth(1)">›</Button>
          <RouterLink :to="`/w/${workspaceId}/settings/working-calendars`">
            <Button size="sm" variant="outline">
              <Settings2 class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ t('scheduling.calendars.title') }}</span>
            </Button>
          </RouterLink>
          <Button v-if="canManage" size="sm" variant="primary" @click="showForm = !showForm">
            <Plus class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('scheduling.calendar.newEvent') }}</span>
          </Button>
        </div>
      </div>

      <Card v-if="showForm" class="space-y-3 p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Input v-model="formTitle" :placeholder="t('scheduling.calendar.eventTitle')" />
          <select v-model="formCategory" class="h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground">
            <option v-for="cat in ['meeting','casting','rehearsal','scouting','equipment','production','review','delivery','other']" :key="cat" :value="cat">
              {{ cat }}
            </option>
          </select>
          <Input v-model="formStart" type="datetime-local" />
          <Input v-model="formEnd" type="datetime-local" />
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <Input v-model="formLocation" class="sm:max-w-xs" :placeholder="t('scheduling.calendar.location')" />
          <div class="flex gap-2">
            <Button size="sm" variant="outline" @click="showForm = false">{{ t('common.cancel') }}</Button>
            <Button size="sm" variant="primary" :loading="saving" @click="createEvent">{{ t('common.save') }}</Button>
          </div>
        </div>
      </Card>

      <LoadingState v-if="loading && !feed" :label="t('common.loading')" />
      <ErrorState v-else-if="error && !feed" :title="t('common.error')" :description="error" @retry="load" />

      <div v-else-if="feed" class="grid gap-6 lg:grid-cols-3">
        <Card class="space-y-3 p-4">
          <h2 class="flex items-center gap-2 text-sm font-semibold text-foreground">
            <CalendarDays class="h-4 w-4" aria-hidden="true" />
            {{ t('scheduling.calendar.events') }} ({{ feed.events.length }})
          </h2>
          <p v-if="feed.events.length === 0" class="text-xs text-muted-foreground">{{ t('scheduling.calendar.emptyEvents') }}</p>
          <div v-for="ev in feed.events" :key="ev.id" class="rounded-md border border-border p-3 text-sm">
            <div class="flex items-center justify-between gap-2">
              <span class="font-medium text-foreground">{{ ev.title }}</span>
              <Badge variant="outline">{{ ev.category }}</Badge>
            </div>
            <p class="mt-1 font-mono text-xs text-muted-foreground">{{ ev.starts_at.slice(0, 16).replace('T', ' ') }}</p>
          </div>
        </Card>

        <Card class="space-y-3 p-4">
          <h2 class="text-sm font-semibold text-foreground">{{ t('scheduling.calendar.tasks') }} ({{ feed.tasks.length }})</h2>
          <p v-if="feed.tasks.length === 0" class="text-xs text-muted-foreground">{{ t('scheduling.calendar.emptyTasks') }}</p>
          <div v-for="tk in feed.tasks" :key="tk.id" class="rounded-md border border-border p-3 text-sm">
            <div class="flex items-center justify-between gap-2">
              <span class="font-mono text-xs text-muted-foreground">{{ tk.task_code }}</span>
              <span class="font-mono text-xs text-muted-foreground">{{ tk.due_date }}</span>
            </div>
            <RouterLink :to="`/w/${workspaceId}/projects/${tk.project_id}/tasks/${tk.id}`" class="mt-1 block font-medium text-foreground hover:underline">
              {{ tk.title }}
            </RouterLink>
          </div>
        </Card>

        <Card class="space-y-3 p-4">
          <h2 class="text-sm font-semibold text-foreground">{{ t('scheduling.calendar.milestones') }} ({{ feed.milestones.length }})</h2>
          <p v-if="feed.milestones.length === 0" class="text-xs text-muted-foreground">{{ t('scheduling.calendar.emptyMilestones') }}</p>
          <div v-for="ms in feed.milestones" :key="ms.id" class="rounded-md border border-border p-3 text-sm">
            <div class="flex items-center justify-between gap-2">
              <span class="font-medium text-amber-600 dark:text-amber-400">◆ {{ ms.title }}</span>
              <span class="font-mono text-xs text-muted-foreground">{{ ms.due_date }}</span>
            </div>
          </div>
        </Card>
      </div>
    </div>
  </PageContainer>
</template>
