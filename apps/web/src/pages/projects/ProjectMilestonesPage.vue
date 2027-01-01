<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { AlertTriangle, CheckCircle2, Edit2, Plus, RotateCcw, Trash2 } from 'lucide-vue-next'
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
import EmptyState from '@/components/common/EmptyState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import {
  MILESTONE_STATUSES,
  type MilestoneStatus,
  type ProductionPhase,
  type ProjectMember,
  type ProjectMilestone,
} from '@/features/projects/types'
import { problem } from '@/services/api'
import { useToast } from '@/composables/useToast'
import { useProjects } from '@/features/projects/stores/projects'

const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()
const projectsStore = useProjects()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const milestones = ref<ProjectMilestone[]>([])
const phases = ref<ProductionPhase[]>([])
const members = ref<ProjectMember[]>([])
const loading = ref(true)
const saving = ref(false)
const dialogOpen = ref(false)
const editing = ref<ProjectMilestone | null>(null)
const deleteTarget = ref<ProjectMilestone | null>(null)

const filters = reactive({
  phase_id: '',
  status: '',
})

const form = reactive({
  title: '',
  description: '',
  due_date: '',
  production_phase_id: '',
  assigned_project_member_id: '',
})

async function loadAll() {
  loading.value = true
  try {
    const [mRes, pRes, memRes] = await Promise.all([
      projectApi.listMilestones(workspaceId.value, projectId.value, {
        phase_id: filters.phase_id || undefined,
        status: filters.status || undefined,
      }),
      projectApi.listPhases(workspaceId.value, projectId.value),
      projectApi.listMembers(workspaceId.value, projectId.value),
    ])
    milestones.value = mRes.data
    phases.value = pRes
    members.value = memRes.data
  } finally {
    loading.value = false
  }
}

async function loadMilestones() {
  loading.value = true
  try {
    const res = await projectApi.listMilestones(workspaceId.value, projectId.value, {
      phase_id: filters.phase_id || undefined,
      status: filters.status || undefined,
    })
    milestones.value = res.data
  } finally {
    loading.value = false
  }
}

onMounted(loadAll)
watch([workspaceId, projectId], loadAll)

function openCreate() {
  editing.value = null
  form.title = ''
  form.description = ''
  form.due_date = new Date().toISOString().slice(0, 10)
  form.production_phase_id = phases.value[0]?.id ?? ''
  form.assigned_project_member_id = ''
  dialogOpen.value = true
}

function openEdit(m: ProjectMilestone) {
  editing.value = m
  form.title = m.title
  form.description = m.description ?? ''
  form.due_date = m.due_date
  form.production_phase_id = m.production_phase_id ?? ''
  form.assigned_project_member_id = m.assigned_project_member_id ?? ''
  dialogOpen.value = true
}

async function saveMilestone() {
  saving.value = true
  try {
    const payload = {
      title: form.title.trim(),
      description: form.description.trim() || null,
      due_date: form.due_date,
      production_phase_id: form.production_phase_id || null,
      assigned_project_member_id: form.assigned_project_member_id || null,
    }
    if (editing.value) {
      await projectApi.updateMilestone(workspaceId.value, projectId.value, editing.value.id, payload)
      toast.success(t('projects.milestones.updatedToast'))
    } else {
      await projectApi.createMilestone(workspaceId.value, projectId.value, payload)
      toast.success(t('projects.milestones.createdToast'))
    }
    dialogOpen.value = false
    await Promise.all([loadMilestones(), projectsStore.fetchProject(workspaceId.value, projectId.value)])
  } catch (err) {
    toast.error(problem(err, locale.value))
  } finally {
    saving.value = false
  }
}

async function setStatus(m: ProjectMilestone, status: MilestoneStatus) {
  try {
    await projectApi.updateMilestone(workspaceId.value, projectId.value, m.id, { status })
    toast.success(
      status === 'completed'
        ? t('projects.milestones.completedToast')
        : t('projects.milestones.reopenedToast'),
    )
    await Promise.all([loadMilestones(), projectsStore.fetchProject(workspaceId.value, projectId.value)])
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}

async function confirmDelete() {
  if (!deleteTarget.value) return
  try {
    await projectApi.deleteMilestone(workspaceId.value, projectId.value, deleteTarget.value.id)
    deleteTarget.value = null
    toast.success(t('projects.milestones.deletedToast'))
    await Promise.all([loadMilestones(), projectsStore.fetchProject(workspaceId.value, projectId.value)])
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}
</script>

<template>
  <ProjectShellLayout v-slot="{ project }">
    <div class="space-y-4">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="text-lg font-semibold text-foreground">{{ t('projects.milestones.title') }}</h2>
          <p class="text-xs text-muted-foreground">{{ t('projects.milestones.subtitle') }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <Select
            v-model="filters.phase_id"
            class="w-40"
            :aria-label="t('projects.milestones.phaseFilter')"
            @change="loadMilestones"
          >
            <option value="">{{ t('projects.milestones.allPhases') }}</option>
            <option v-for="ph in phases" :key="ph.id" :value="ph.id">
              {{ ph.name || ph.code }}
            </option>
          </Select>

          <Select
            v-model="filters.status"
            class="w-36"
            :aria-label="t('projects.fields.status')"
            @change="loadMilestones"
          >
            <option value="">{{ t('projects.filters.allStatuses') }}</option>
            <option v-for="st in MILESTONE_STATUSES" :key="st" :value="st">
              {{ t(`projects.milestoneStatus.${st}`) }}
            </option>
          </Select>

          <PermissionGate v-if="!project.archived_at" permission="projects.update">
            <Button size="sm" @click="openCreate">
              <Plus class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('projects.milestones.createAction') }}</span>
            </Button>
          </PermissionGate>
        </div>
      </div>

      <LoadingState v-if="loading" :label="t('common.loading')" />

      <EmptyState
        v-else-if="milestones.length === 0"
        :icon="CheckCircle2"
        :title="t('projects.milestones.emptyTitle')"
        :description="t('projects.milestones.emptyDesc')"
      />

      <div v-else class="space-y-3">
        <Card v-for="m in milestones" :key="m.id">
          <CardContent class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-semibold text-foreground">{{ m.title }}</h3>
                <Badge :variant="m.status === 'completed' ? 'default' : 'outline'">
                  {{ t(`projects.milestoneStatus.${m.status}`) }}
                </Badge>
                <Badge v-if="m.is_overdue" variant="destructive" class="gap-1">
                  <AlertTriangle class="h-3 w-3" aria-hidden="true" />
                  <span>{{ t('projects.milestones.overdue') }}</span>
                </Badge>
              </div>
              <p v-if="m.description" class="text-xs text-muted-foreground">{{ m.description }}</p>
              <div class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                <span class="font-mono">{{ t('projects.milestones.due') }}: {{ m.due_date }}</span>
                <span v-if="m.phase">· {{ m.phase.name || m.phase.code }}</span>
                <span v-if="m.assignee?.name">· {{ m.assignee.name }}</span>
              </div>
            </div>

            <PermissionGate v-if="!project.archived_at" permission="projects.update">
              <div class="flex flex-wrap items-center gap-1.5">
                <Button
                  v-if="m.status !== 'completed'"
                  variant="outline"
                  size="sm"
                  @click="setStatus(m, 'completed')"
                >
                  <CheckCircle2 class="h-3.5 w-3.5 text-emerald-500" aria-hidden="true" />
                  <span>{{ t('projects.milestones.markComplete') }}</span>
                </Button>
                <Button
                  v-else
                  variant="outline"
                  size="sm"
                  @click="setStatus(m, 'in_progress')"
                >
                  <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                  <span>{{ t('projects.milestones.reopen') }}</span>
                </Button>
                <Button variant="outline" size="sm" :aria-label="t('common.edit')" @click="openEdit(m)">
                  <Edit2 class="h-3.5 w-3.5" aria-hidden="true" />
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  :aria-label="t('common.delete')"
                  @click="deleteTarget = m"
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
      :title="editing ? t('projects.milestones.editTitle') : t('projects.milestones.createAction')"
    >
      <form class="space-y-4" @submit.prevent="saveMilestone">
        <FormField id="ms-title" :label="t('projects.fields.title')" required>
          <Input id="ms-title" v-model="form.title" required maxlength="160" />
        </FormField>
        <FormField id="ms-due" :label="t('projects.milestones.due')" required>
          <Input id="ms-due" v-model="form.due_date" type="date" required />
        </FormField>
        <div class="grid gap-3 sm:grid-cols-2">
          <FormField id="ms-phase" :label="t('projects.milestones.phase')">
            <Select id="ms-phase" v-model="form.production_phase_id">
              <option value="">{{ t('common.none') }}</option>
              <option v-for="ph in phases" :key="ph.id" :value="ph.id">
                {{ ph.name || ph.code }}
              </option>
            </Select>
          </FormField>
          <FormField id="ms-assignee" :label="t('projects.milestones.assignee')">
            <Select id="ms-assignee" v-model="form.assigned_project_member_id">
              <option value="">{{ t('common.unassigned') }}</option>
              <option v-for="mem in members" :key="mem.id" :value="mem.id">
                {{ mem.user?.name || mem.workspace_member_id }}
              </option>
            </Select>
          </FormField>
        </div>
        <FormField id="ms-desc" :label="t('projects.milestones.description')">
          <Textarea id="ms-desc" v-model="form.description" :rows="3" maxlength="2000" />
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
      :title="t('projects.milestones.deleteTitle')"
      :description="t('projects.milestones.deleteDesc')"
      :confirm-label="t('common.delete')"
      destructive
      @update:open="(v) => !v && (deleteTarget = null)"
      @confirm="confirmDelete"
    />
  </ProjectShellLayout>
</template>
