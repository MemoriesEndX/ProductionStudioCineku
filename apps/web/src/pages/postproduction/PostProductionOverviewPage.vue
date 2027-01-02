<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Check, Film, Plus } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import AssetVersionPicker from '@/features/assets/components/AssetVersionPicker.vue'
import {
  postproductionApi,
  type PostProductionProgress,
  type PostStage,
  type PostWorkItem,
} from '@/features/postproduction/services/postproductionApi'
import { postStatusVariant } from '@/features/postproduction/utils/postproductionHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('postproduction.manage') ?? false)
const canSubmit = computed(() => studio.current?.permissions.includes('postproduction.submit') ?? false)

const loading = ref(true)
const progress = ref<PostProductionProgress | null>(null)
const stages = ref<PostStage[]>([])
const items = ref<PostWorkItem[]>([])

const selectedStage = ref('')
const newTitle = ref('')
const toast = ref('')

async function load() {
  loading.value = true
  try {
    // Provision pipeline & default stages sequentially before parallel reads
    progress.value = await postproductionApi.overview(wsId.value, projectId.value)
    const [st, wi] = await Promise.all([
      postproductionApi.stages(wsId.value, projectId.value),
      postproductionApi.workItems(wsId.value, projectId.value),
    ])
    stages.value = st
    if (!selectedStage.value && st.length) selectedStage.value = st[0].id
    items.value = wi
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function createItem() {
  if (!selectedStage.value || !newTitle.value.trim()) return
  await postproductionApi.createWorkItem(wsId.value, projectId.value, {
    stage_id: selectedStage.value,
    title: newTitle.value.trim(),
  })
  newTitle.value = ''
  toast.value = t('postprod.toasts.created')
  await load()
}

async function submitV1(item: PostWorkItem) {
  await postproductionApi.submitVersion(wsId.value, projectId.value, item.id, {
    title: `${item.title} cut`,
    fps_rate: '24',
    duration_frames: 1440,
  })
  toast.value = t('postprod.toasts.versionSubmitted')
  await load()
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('postprod.overview.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('postprod.overview.subtitle') }}</p>
        </div>
        <RouterLink
          :to="`/w/${wsId}/projects/${projectId}/postproduction/deliverables`"
          class="inline-flex h-9 items-center rounded-md border border-border px-3 text-xs font-medium text-foreground hover:bg-accent"
        >
          {{ t('postprod.tabs.deliverables') }}
        </RouterLink>
      </div>

      <div v-if="toast" class="flex items-center justify-between rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300">
        <span class="inline-flex items-center gap-2"><Check class="h-4 w-4" aria-hidden="true" /> {{ toast }}</span>
        <button type="button" class="text-xs underline" @click="toast = ''">{{ t('common.close') }}</button>
      </div>

      <LoadingState v-if="loading && !progress" :label="t('common.loading')" />

      <template v-else-if="progress">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('postprod.kpi.completion') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ progress.completion_percent ?? '0.0' }}%</p>
            <p class="text-xs text-muted-foreground">{{ progress.work_items_completed }} / {{ progress.work_items_total }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('postprod.kpi.approved') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ progress.approved_or_completed_percent ?? '0.0' }}%</p>
            <p class="text-xs text-muted-foreground">{{ progress.work_items_in_review }} {{ t('postprod.kpi.inReview') }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('postprod.kpi.delivery') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ progress.delivery_percent ?? '0.0' }}%</p>
            <p class="text-xs text-muted-foreground">{{ progress.deliverables_delivered }} / {{ progress.deliverables_total }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('postprod.kpi.accepted') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ progress.acceptance_percent ?? '0.0' }}%</p>
            <p class="text-xs text-muted-foreground">{{ progress.deliverables_qc_failed }} QC failed</p>
          </Card>
        </div>

        <Card class="space-y-3 p-4">
          <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <h3 class="text-sm font-semibold text-foreground">{{ t('postprod.workItems.title') }}</h3>
            <div v-if="canManage && stages.length" class="flex flex-wrap gap-2">
              <select v-model="selectedStage" aria-label="Pipeline stage" class="h-9 rounded-md border border-border bg-background px-2 text-xs text-foreground">
                <option v-for="s in stages" :key="s.id" :value="s.id">{{ s.name }}</option>
              </select>
              <Input v-model="newTitle" :placeholder="t('postprod.workItems.placeholder')" aria-label="Work item title" class="w-48" />
              <Button size="sm" variant="primary" @click="createItem">
                <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ t('common.add') }}</span>
              </Button>
            </div>
          </div>

          <p v-if="!items.length" class="py-6 text-center text-xs text-muted-foreground">
            <Film class="mx-auto mb-2 h-5 w-5 opacity-60" aria-hidden="true" />
            {{ t('postprod.workItems.empty') }}
          </p>
          <ul v-else class="space-y-2 text-xs">
            <li v-for="item in items" :key="item.id" class="flex flex-wrap items-center justify-between gap-2 rounded border border-border px-3 py-2">
              <div>
                <p class="font-medium text-foreground">{{ item.item_code }} — {{ item.title }}</p>
                <p class="text-muted-foreground">{{ item.stage?.name }} · {{ item.versions_count || 0 }} versions</p>
              </div>
              <div class="flex items-center gap-2">
                <Badge :variant="postStatusVariant(item.status)">{{ item.status }}</Badge>
                <Button v-if="canSubmit && item.status !== 'completed'" size="sm" variant="outline" @click="submitV1(item)">
                  {{ t('postprod.actions.submitVersion') }}
                </Button>
                <AssetVersionPicker :workspace-id="wsId" :project-id="projectId" entity-type="postproduction_work_item" :entity-id="item.id" role="source" />
              </div>
            </li>
          </ul>
        </Card>
      </template>
    </div>
  </ProjectShellLayout>
</template>