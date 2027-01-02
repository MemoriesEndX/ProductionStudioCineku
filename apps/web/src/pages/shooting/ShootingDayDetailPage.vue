<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Check, FileCheck2, Printer } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import AssetVersionPicker from '@/features/assets/components/AssetVersionPicker.vue'
import { shootingApi } from '@/features/shooting/services/shootingApi'
import { shootingDayVariant, takeResultLabel, takeResultVariant } from '@/features/shooting/utils/shootingHelpers'
import { formatDurationSeconds } from '@/features/preproduction/utils/preproductionHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const dayId = computed(() => String(route.params.day))
const canManage = computed(() => studio.current?.permissions.includes('shooting.manage') ?? false)

const loading = ref(true)
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const day = ref<any>(null)
const csTitle = ref('')
const issueDesc = ref('')
const contBody = ref('')
const toast = ref('')

async function load() {
  loading.value = true
  try {
    day.value = await shootingApi.showDay(wsId.value, projectId.value, dayId.value)
    csTitle.value = day.value.call_sheet?.title || `Call Sheet Day ${day.value.day_number}`
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId, dayId], load)

async function saveAndPublishCallSheet() {
  const sheet = await shootingApi.upsertCallSheet(wsId.value, projectId.value, dayId.value, {
    title: csTitle.value.trim() || `Call Sheet Day ${day.value.day_number}`,
  })
  await shootingApi.publishCallSheet(wsId.value, projectId.value, dayId.value, sheet.version, sheet.state_fingerprint)
  toast.value = t('shooting.toasts.callSheetPublished')
  await load()
}

async function logTake(execId: string, result: string) {
  await shootingApi.createTake(wsId.value, projectId.value, execId, { result, duration_seconds: 15 })
  await load()
}

async function addContinuity() {
  if (!contBody.value.trim()) return
  await shootingApi.createContinuityNote(wsId.value, projectId.value, dayId.value, { category: 'general', body: contBody.value.trim() })
  contBody.value = ''
  await load()
}

async function addIssue() {
  if (!issueDesc.value.trim()) return
  await shootingApi.createIssue(wsId.value, projectId.value, dayId.value, { category: 'schedule', severity: 'medium', description: issueDesc.value.trim() })
  issueDesc.value = ''
  await load()
}

async function finalizeDpr() {
  await shootingApi.finalizeReport(wsId.value, projectId.value, dayId.value, 'Daily wrap report')
  toast.value = t('shooting.toasts.dprFinalized')
  await load()
}

function printSheet() {
  window.print()
}
</script>

<template>
  <ProjectShellLayout>
    <LoadingState v-if="loading && !day" :label="t('common.loading')" />

    <div v-else-if="day" class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div class="flex items-center gap-2">
            <h2 class="font-display text-xl font-semibold text-foreground">Day {{ day.day_number }} — {{ day.unit?.name }}</h2>
            <Badge :variant="shootingDayVariant(day.status)">{{ day.status }}</Badge>
          </div>
          <p class="font-mono text-xs text-muted-foreground">{{ day.shooting_date?.slice(0, 10) }} · {{ day.timezone }}</p>
        </div>

        <div class="flex flex-wrap gap-2 print:hidden">
          <Button size="sm" variant="outline" @click="printSheet">
            <Printer class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('shooting.detail.print') }}</span>
          </Button>
          <Button v-if="canManage" size="sm" variant="secondary" @click="finalizeDpr">
            <FileCheck2 class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('shooting.detail.finalizeDpr') }}</span>
          </Button>
        </div>
      </div>

      <div v-if="toast" class="flex items-center justify-between rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300 print:hidden">
        <span class="inline-flex items-center gap-2"><Check class="h-4 w-4" aria-hidden="true" /> {{ toast }}</span>
        <button type="button" class="text-xs underline" @click="toast = ''">{{ t('common.close') }}</button>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <!-- Call Sheet Publication -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('shooting.detail.callSheet') }}</h3>
          <div v-if="canManage" class="flex gap-2 print:hidden">
            <Input v-model="csTitle" :placeholder="t('shooting.detail.callSheetTitle')" />
            <Button size="sm" variant="outline" @click="saveAndPublishCallSheet">{{ t('shooting.detail.publish') }}</Button>
          </div>
          <ul v-if="day.call_sheet?.revisions?.length" class="space-y-1 text-xs">
            <li v-for="rev in day.call_sheet.revisions" :key="rev.id" class="flex items-center justify-between rounded border border-border px-3 py-1.5">
              <span class="font-mono text-foreground">Rev {{ rev.revision_number }}</span>
              <Badge :variant="rev.status === 'published' ? 'success' : 'outline'">{{ rev.status }}</Badge>
            </li>
          </ul>
          <p v-else class="text-xs text-muted-foreground">{{ t('shooting.detail.noCallSheet') }}</p>
        </Card>

        <!-- Take Logging -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('shooting.detail.executions') }}</h3>
          <p v-if="!day.executions?.length" class="text-xs text-muted-foreground">{{ t('shooting.detail.noExecutions') }}</p>
          <div v-for="ex in day.executions" :key="ex.id" class="space-y-2 rounded border border-border p-3">
            <div class="flex items-center justify-between">
              <span class="font-mono text-sm font-semibold text-foreground">{{ ex.shot?.shot_code }}</span>
              <Badge variant="outline">{{ ex.status }}</Badge>
            </div>
            <div v-if="canManage" class="flex gap-2 print:hidden">
              <Button size="sm" variant="outline" @click="logTake(ex.id, 'good')">OK</Button>
              <Button size="sm" variant="outline" @click="logTake(ex.id, 'no_good')">NG</Button>
              <Button size="sm" variant="outline" @click="logTake(ex.id, 'hold')">HOLD</Button>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <div v-for="tk in ex.takes" :key="tk.id" class="flex flex-wrap items-center gap-1.5">
                <Badge :variant="takeResultVariant(tk.result)">
                  T{{ tk.take_number }} {{ takeResultLabel(tk.result) }} · {{ formatDurationSeconds(tk.duration_seconds) }}
                </Badge>
                <AssetVersionPicker :workspace-id="wsId" :project-id="projectId" entity-type="take" :entity-id="tk.id" role="footage" />
              </div>
            </div>
          </div>
        </Card>

        <!-- Continuity Notes -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('shooting.detail.continuity') }}</h3>
          <div v-if="canManage" class="flex gap-2 print:hidden">
            <Input v-model="contBody" :placeholder="t('shooting.detail.continuityPlaceholder')" />
            <Button size="sm" variant="outline" @click="addContinuity">{{ t('common.add') }}</Button>
          </div>
          <ul class="space-y-1.5 text-sm">
            <li v-for="n in day.continuity_notes" :key="n.id" class="rounded border border-border px-3 py-2 text-foreground">{{ n.body }}</li>
          </ul>
        </Card>

        <!-- Production Issues -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('shooting.detail.issues') }}</h3>
          <div v-if="canManage" class="flex gap-2 print:hidden">
            <Input v-model="issueDesc" :placeholder="t('shooting.detail.issuePlaceholder')" />
            <Button size="sm" variant="outline" @click="addIssue">{{ t('common.add') }}</Button>
          </div>
          <ul class="space-y-1.5 text-sm">
            <li v-for="iss in day.issues" :key="iss.id" class="flex items-center justify-between rounded border border-border px-3 py-2">
              <span class="text-foreground">{{ iss.description }}</span>
              <Badge variant="outline">{{ iss.severity }}</Badge>
            </li>
          </ul>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
