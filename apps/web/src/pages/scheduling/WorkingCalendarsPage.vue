<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Plus, Trash2 } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import Card from '@/components/ui/Card.vue'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import { schedulingApi } from '@/features/scheduling/services/schedulingApi'
import type { CalendarExceptionType, WorkingCalendar } from '@/features/scheduling/types'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const workspaceId = computed(() => String(route.params.workspace))
const canManage = computed(() => studio.current?.permissions.includes('schedules.manage') ?? false)

const calendars = ref<WorkingCalendar[]>([])
const newExDate = ref('')
const newExType = ref<CalendarExceptionType>('holiday')
const newExName = ref('')

async function load() {
  calendars.value = await schedulingApi.workingCalendars(workspaceId.value)
}

onMounted(load)

async function addException(calId: string) {
  if (!newExDate.value || !newExName.value.trim()) return
  await schedulingApi.addException(workspaceId.value, calId, {
    exception_date: newExDate.value,
    exception_type: newExType.value,
    name: newExName.value.trim(),
  })
  newExDate.value = ''
  newExName.value = ''
  await load()
}

async function removeException(calId: string, exId: string) {
  await schedulingApi.deleteException(workspaceId.value, calId, exId)
  await load()
}
</script>

<template>
  <PageContainer>
    <div class="space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-foreground">{{ t('scheduling.calendars.title') }}</h1>
        <p class="text-sm text-muted-foreground">{{ t('scheduling.calendars.subtitle') }}</p>
      </div>

      <Card v-for="cal in calendars" :key="cal.id" class="space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-lg font-semibold text-foreground">{{ cal.name }}</h2>
            <p class="font-mono text-xs text-muted-foreground">{{ cal.timezone }} · Days: {{ cal.working_days.join(', ') }}</p>
          </div>
          <Badge v-if="cal.is_default" variant="primary">Default</Badge>
        </div>

        <ul class="space-y-2 text-sm">
          <li
            v-for="ex in cal.exceptions"
            :key="ex.id"
            class="flex items-center justify-between rounded-md border border-border px-3 py-2"
          >
            <div class="flex items-center gap-3">
              <span class="font-mono text-xs text-muted-foreground">{{ ex.exception_date }}</span>
              <span class="text-foreground">{{ ex.name }}</span>
              <Badge :variant="ex.exception_type === 'holiday' ? 'destructive' : 'success'">
                {{ ex.exception_type }}
              </Badge>
            </div>
            <Button v-if="canManage" size="sm" variant="ghost" @click="removeException(cal.id, ex.id)">
              <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
            </Button>
          </li>
        </ul>

        <div v-if="canManage" class="flex flex-wrap gap-2 border-t border-border pt-3">
          <Input v-model="newExDate" type="date" class="w-40" />
          <select v-model="newExType" class="h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground">
            <option value="holiday">holiday</option>
            <option value="working_day">working_day</option>
          </select>
          <Input v-model="newExName" class="w-56" :placeholder="t('scheduling.calendars.exceptionName')" />
          <Button size="sm" variant="outline" @click="addException(cal.id)">
            <Plus class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('common.add') }}</span>
          </Button>
        </div>
      </Card>
    </div>
  </PageContainer>
</template>
