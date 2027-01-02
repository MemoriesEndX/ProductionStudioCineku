<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Plus } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import AssetVersionPicker from '@/features/assets/components/AssetVersionPicker.vue'
import { postproductionApi, type DeliverableItem } from '@/features/postproduction/services/postproductionApi'
import { postStatusVariant } from '@/features/postproduction/utils/postproductionHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('deliverables.manage') ?? false)
const canQc = computed(() => studio.current?.permissions.includes('deliverables.qc') ?? false)
const canDeliver = computed(() => studio.current?.permissions.includes('deliverables.deliver') ?? false)

const loading = ref(true)
const deliverables = ref<DeliverableItem[]>([])
const newTitle = ref('')
const recipient = ref('')

async function load() {
  loading.value = true
  try {
    deliverables.value = await postproductionApi.deliverables(wsId.value, projectId.value)
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function addDeliverable() {
  if (!newTitle.value.trim()) return
  await postproductionApi.createDeliverable(wsId.value, projectId.value, { title: newTitle.value.trim() })
  newTitle.value = ''
  await load()
}

async function passCheck(delivId: string, checkId: string) {
  await postproductionApi.updateQc(wsId.value, projectId.value, delivId, checkId, 'passed')
  await load()
}

async function confirmDeliver(delivId: string) {
  await postproductionApi.deliver(wsId.value, projectId.value, delivId, recipient.value.trim() || 'Festival Desk')
  recipient.value = ''
  await load()
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('postprod.deliverables.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('postprod.deliverables.subtitle') }}</p>
        </div>
        <RouterLink
          :to="`/w/${wsId}/projects/${projectId}/postproduction`"
          class="inline-flex h-9 items-center rounded-md border border-border px-3 text-xs font-medium text-foreground hover:bg-accent"
        >
          {{ t('postprod.tabs.overview') }}
        </RouterLink>
      </div>

      <div v-if="canManage" class="flex gap-2">
        <Input v-model="newTitle" :placeholder="t('postprod.deliverables.placeholder')" aria-label="Deliverable title" class="max-w-sm" />
        <Button size="sm" variant="primary" @click="addDeliverable">
          <Plus class="h-3.5 w-3.5" aria-hidden="true" />
          <span>{{ t('common.add') }}</span>
        </Button>
      </div>

      <LoadingState v-if="loading && !deliverables.length" :label="t('common.loading')" />

      <div v-else class="space-y-4">
        <Card v-for="d in deliverables" :key="d.id" class="space-y-3 p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 class="text-sm font-semibold text-foreground">{{ d.deliverable_code }} — {{ d.title }}</h3>
              <p class="text-xs text-muted-foreground">{{ d.deliverable_type }} · Spec: {{ d.spec_verification_status }}</p>
            </div>
            <Badge :variant="postStatusVariant(d.status)">{{ d.status }}</Badge>
          </div>

          <div class="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="c in d.checks" :key="c.id" class="flex items-center justify-between rounded border border-border px-2.5 py-1.5 text-xs">
              <span class="text-foreground">{{ c.label }}</span>
              <div class="flex items-center gap-1.5">
                <Badge :variant="postStatusVariant(c.status)">{{ c.status }}</Badge>
                <Button v-if="canQc && c.status !== 'passed'" size="sm" variant="outline" @click="passCheck(d.id, c.id)">OK</Button>
              </div>
            </div>
          </div>

          <div v-if="canDeliver && d.status === 'ready_for_delivery'" class="flex gap-2">
            <Input v-model="recipient" placeholder="Recipient label" aria-label="Recipient label" class="max-w-xs" />
            <Button size="sm" variant="secondary" @click="confirmDeliver(d.id)">{{ t('postprod.actions.deliver') }}</Button>
          </div>
          <AssetVersionPicker :workspace-id="wsId" :project-id="projectId" entity-type="deliverable" :entity-id="d.id" role="master" />
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>