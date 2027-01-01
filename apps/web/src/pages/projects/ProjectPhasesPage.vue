<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowDown, ArrowUp, Edit2, Plus, Trash2 } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import Select from '@/components/ui/Select.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Dialog from '@/components/ui/Dialog.vue'
import FormField from '@/components/common/FormField.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import { PHASE_STATUSES, type PhaseStatus, type ProductionPhase } from '@/features/projects/types'
import { problem } from '@/services/api'
import { useToast } from '@/composables/useToast'

const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const phases = ref<ProductionPhase[]>([])
const loading = ref(true)
const saving = ref(false)
const dialogOpen = ref(false)
const editingPhase = ref<ProductionPhase | null>(null)
const deleteTarget = ref<ProductionPhase | null>(null)

const form = reactive({
  name: '',
  status: 'pending' as PhaseStatus,
  start_date: '',
  end_date: '',
  notes: '',
})

async function loadPhases() {
  loading.value = true
  try {
    phases.value = await projectApi.listPhases(workspaceId.value, projectId.value)
  } finally {
    loading.value = false
  }
}

onMounted(loadPhases)
watch([workspaceId, projectId], loadPhases)

function openCreate() {
  editingPhase.value = null
  form.name = ''
  form.status = 'pending'
  form.start_date = ''
  form.end_date = ''
  form.notes = ''
  dialogOpen.value = true
}

function openEdit(phase: ProductionPhase) {
  editingPhase.value = phase
  form.name = phase.name ?? phase.code
  form.status = phase.status
  form.start_date = phase.start_date ?? ''
  form.end_date = phase.end_date ?? ''
  form.notes = phase.notes ?? ''
  dialogOpen.value = true
}

async function savePhase() {
  saving.value = true
  try {
    const payload = {
      name: form.name.trim(),
      status: form.status,
      start_date: form.start_date || null,
      end_date: form.end_date || null,
      notes: form.notes.trim() || null,
    }
    if (editingPhase.value) {
      await projectApi.updatePhase(workspaceId.value, projectId.value, editingPhase.value.id, payload)
      toast.success(t('projects.phases.updatedToast'))
    } else {
      await projectApi.createPhase(workspaceId.value, projectId.value, payload)
      toast.success(t('projects.phases.createdToast'))
    }
    dialogOpen.value = false
    await loadPhases()
  } catch (err) {
    toast.error(problem(err, locale.value))
  } finally {
    saving.value = false
  }
}

async function movePhase(index: number, delta: -1 | 1) {
  const nextIndex = index + delta
  if (nextIndex < 0 || nextIndex >= phases.value.length) return
  const reordered = [...phases.value]
  const [moved] = reordered.splice(index, 1)
  reordered.splice(nextIndex, 0, moved)
  try {
    phases.value = await projectApi.reorderPhases(
      workspaceId.value,
      projectId.value,
      reordered.map((p) => p.id),
    )
    toast.success(t('projects.phases.reorderedToast'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}

async function confirmDelete() {
  if (!deleteTarget.value) return
  try {
    await projectApi.deletePhase(workspaceId.value, projectId.value, deleteTarget.value.id)
    deleteTarget.value = null
    toast.success(t('projects.phases.deletedToast'))
    await loadPhases()
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}
</script>

<template>
  <ProjectShellLayout v-slot="{ project }">
    <div class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-semibold text-foreground">{{ t('projects.phases.title') }}</h2>
          <p class="text-xs text-muted-foreground">{{ t('projects.phases.subtitle') }}</p>
        </div>
        <PermissionGate v-if="!project.archived_at" permission="projects.update">
          <Button size="sm" @click="openCreate">
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('projects.phases.addCustom') }}</span>
          </Button>
        </PermissionGate>
      </div>

      <LoadingState v-if="loading" :label="t('common.loading')" />

      <div v-else class="space-y-3">
        <Card v-for="(phase, idx) in phases" :key="phase.id">
          <CardContent class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs text-muted-foreground">#{{ idx + 1 }}</span>
                <h3 class="font-semibold text-foreground">{{ phase.name || phase.code }}</h3>
                <Badge variant="outline">{{ t(`projects.phaseStatus.${phase.status}`) }}</Badge>
                <Badge v-if="phase.phase_type === 'custom'" variant="info">
                  {{ t('projects.phases.customBadge') }}
                </Badge>
              </div>
              <p class="text-xs text-muted-foreground">
                {{ phase.start_date || '—' }} → {{ phase.end_date || '—' }}
              </p>
              <p v-if="phase.notes" class="text-xs text-muted-foreground">{{ phase.notes }}</p>
            </div>

            <PermissionGate v-if="!project.archived_at" permission="projects.update">
              <div class="flex items-center gap-1.5">
                <Button
                  variant="outline"
                  size="sm"
                  :disabled="idx === 0"
                  :aria-label="t('projects.phases.moveUp')"
                  @click="movePhase(idx, -1)"
                >
                  <ArrowUp class="h-3.5 w-3.5" aria-hidden="true" />
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  :disabled="idx === phases.length - 1"
                  :aria-label="t('projects.phases.moveDown')"
                  @click="movePhase(idx, 1)"
                >
                  <ArrowDown class="h-3.5 w-3.5" aria-hidden="true" />
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  :aria-label="t('common.edit')"
                  @click="openEdit(phase)"
                >
                  <Edit2 class="h-3.5 w-3.5" aria-hidden="true" />
                </Button>
                <Button
                  v-if="phase.phase_type === 'custom'"
                  variant="outline"
                  size="sm"
                  :aria-label="t('common.delete')"
                  @click="deleteTarget = phase"
                >
                  <Trash2 class="h-3.5 w-3.5 text-destructive" aria-hidden="true" />
                </Button>
              </div>
            </PermissionGate>
          </CardContent>
        </Card>
      </div>
    </div>

    <Dialog
      v-model:open="dialogOpen"
      :title="editingPhase ? t('projects.phases.editTitle') : t('projects.phases.addCustom')"
    >
      <form class="space-y-4" @submit.prevent="savePhase">
        <FormField id="phase-name" :label="t('projects.phases.name')" required>
          <Input id="phase-name" v-model="form.name" required maxlength="100" />
        </FormField>
        <FormField id="phase-status" :label="t('projects.fields.status')">
          <Select id="phase-status" v-model="form.status">
            <option v-for="st in PHASE_STATUSES" :key="st" :value="st">
              {{ t(`projects.phaseStatus.${st}`) }}
            </option>
          </Select>
        </FormField>
        <div class="grid gap-3 sm:grid-cols-2">
          <FormField id="phase-start" :label="t('projects.fields.startDate')">
            <Input id="phase-start" v-model="form.start_date" type="date" />
          </FormField>
          <FormField id="phase-end" :label="t('projects.fields.targetDate')">
            <Input id="phase-end" v-model="form.end_date" type="date" />
          </FormField>
        </div>
        <FormField id="phase-notes" :label="t('projects.phases.notes')">
          <Textarea id="phase-notes" v-model="form.notes" :rows="3" maxlength="2000" />
        </FormField>
        <div class="flex justify-end gap-2">
          <Button type="button" variant="outline" @click="dialogOpen = false">
            {{ t('common.cancel') }}
          </Button>
          <Button type="submit" :disabled="saving">
            {{ saving ? t('common.saving') : t('common.save') }}
          </Button>
        </div>
      </form>
    </Dialog>

    <ConfirmActionDialog
      :open="Boolean(deleteTarget)"
      :title="t('projects.phases.deleteTitle')"
      :description="t('projects.phases.deleteDesc')"
      :confirm-label="t('common.delete')"
      destructive
      @update:open="(v) => !v && (deleteTarget = null)"
      @confirm="confirmDelete"
    />
  </ProjectShellLayout>
</template>
