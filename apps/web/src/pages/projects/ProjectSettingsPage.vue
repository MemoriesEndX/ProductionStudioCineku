<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Archive, RotateCcw, Save, Tag } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Input from '@/components/ui/Input.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Select from '@/components/ui/Select.vue'
import Button from '@/components/ui/Button.vue'
import FormField from '@/components/common/FormField.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import { useProjects } from '@/features/projects/stores/projects'
import {
  LIFECYCLE_STAGES,
  PROJECT_TYPES,
  TAG_COLORS,
  type LifecycleStage,
  type Project,
  type ProjectStatus,
  type ProjectType,
  type ProjectVisibility,
  type TagColor,
} from '@/features/projects/types'
import {
  getAllowedStatusTransitions,
  TAG_COLOR_CLASSES,
} from '@/features/projects/utils/projectHelpers'
import { problem } from '@/services/api'
import { useToast } from '@/composables/useToast'

const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()
const projectsStore = useProjects()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const savingGeneral = ref(false)
const savingPrefs = ref(false)
const savingTransition = ref(false)
const archiveDialogOpen = ref(false)
const restoreDialogOpen = ref(false)

const general = reactive({
  title: '',
  project_type: 'feature_film' as ProjectType,
  logline: '',
  synopsis: '',
  visibility: 'workspace' as ProjectVisibility,
  start_date: '',
  target_completion_date: '',
})

const prefs = reactive({
  frame_rate: '24',
  aspect_ratio: '16:9',
})

const transitionForm = reactive({
  status: '' as ProjectStatus | '',
  lifecycle_stage: 'development' as LifecycleStage,
  reason: '',
})

const selectedTagIds = ref<string[]>([])
const newTag = reactive({
  name: '',
  color: 'violet' as TagColor,
})

function syncFromProject(p: Project | null) {
  if (!p) return
  general.title = p.title
  general.project_type = p.project_type
  general.logline = p.logline ?? ''
  general.synopsis = p.synopsis ?? ''
  general.visibility = p.visibility
  general.start_date = p.start_date ?? ''
  general.target_completion_date = p.target_completion_date ?? ''
  prefs.frame_rate = String(p.settings?.frame_rate ?? 24)
  prefs.aspect_ratio = p.settings?.aspect_ratio ?? '16:9'
  transitionForm.status = ''
  transitionForm.lifecycle_stage = p.lifecycle_stage
  transitionForm.reason = ''
  selectedTagIds.value = (p.tags ?? []).map((tag) => tag.id)
}

watch(() => projectsStore.current, syncFromProject, { immediate: true })

onMounted(() => {
  if (workspaceId.value) {
    projectsStore.fetchTags(workspaceId.value).catch(() => undefined)
  }
})

async function saveGeneral() {
  savingGeneral.value = true
  try {
    await projectApi.update(workspaceId.value, projectId.value, {
      title: general.title.trim(),
      project_type: general.project_type,
      logline: general.logline.trim() || null,
      synopsis: general.synopsis.trim() || null,
      visibility: general.visibility,
      start_date: general.start_date || null,
      target_completion_date: general.target_completion_date || null,
    })
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
    toast.success(t('projects.settings.generalSaved'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  } finally {
    savingGeneral.value = false
  }
}

async function savePrefs() {
  savingPrefs.value = true
  try {
    await projectApi.updateSettings(workspaceId.value, projectId.value, {
      frame_rate: Number(prefs.frame_rate) || 24,
      aspect_ratio: prefs.aspect_ratio.trim() || '16:9',
    })
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
    toast.success(t('projects.settings.prefsSaved'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  } finally {
    savingPrefs.value = false
  }
}

async function submitTransition() {
  savingTransition.value = true
  try {
    await projectApi.transition(workspaceId.value, projectId.value, {
      status: transitionForm.status || undefined,
      lifecycle_stage: transitionForm.lifecycle_stage,
      reason: transitionForm.reason.trim() || undefined,
    })
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
    toast.success(t('projects.settings.transitionSaved'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  } finally {
    savingTransition.value = false
  }
}

async function toggleTag(tagId: string) {
  const next = selectedTagIds.value.includes(tagId)
    ? selectedTagIds.value.filter((id) => id !== tagId)
    : [...selectedTagIds.value, tagId]
  try {
    await projectApi.syncProjectTags(workspaceId.value, projectId.value, next)
    selectedTagIds.value = next
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
    toast.success(t('projects.settings.tagsSaved'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}

async function createTag() {
  if (!newTag.name.trim()) return
  try {
    const created = await projectApi.createTag(workspaceId.value, {
      name: newTag.name.trim(),
      color: newTag.color,
    })
    newTag.name = ''
    await projectsStore.fetchTags(workspaceId.value)
    await toggleTag(created.id)
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}

async function confirmArchive() {
  try {
    await projectApi.archive(workspaceId.value, projectId.value)
    archiveDialogOpen.value = false
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
    toast.success(t('projects.settings.archivedToast'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}

async function confirmRestore() {
  try {
    await projectApi.restore(workspaceId.value, projectId.value)
    restoreDialogOpen.value = false
    await projectsStore.fetchProject(workspaceId.value, projectId.value)
    toast.success(t('projects.settings.restoredToast'))
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}
</script>

<template>
  <ProjectShellLayout v-slot="{ project }">
    <div class="max-w-3xl space-y-6">
      <!-- General Info -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('projects.settings.generalTitle') }}</CardTitle>
        </CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="saveGeneral">
            <FormField id="set-title" :label="t('projects.fields.title')" required>
              <Input id="set-title" v-model="general.title" :disabled="Boolean(project.archived_at)" required />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
              <FormField id="set-type" :label="t('projects.fields.type')">
                <Select id="set-type" v-model="general.project_type" :disabled="Boolean(project.archived_at)">
                  <option v-for="pt in PROJECT_TYPES" :key="pt" :value="pt">
                    {{ t(`projects.types.${pt}`) }}
                  </option>
                </Select>
              </FormField>
              <FormField id="set-vis" :label="t('projects.fields.visibility')">
                <Select id="set-vis" v-model="general.visibility" :disabled="Boolean(project.archived_at)">
                  <option value="workspace">{{ t('projects.visibility.workspace') }}</option>
                  <option value="restricted">{{ t('projects.visibility.restricted') }}</option>
                </Select>
              </FormField>
              <FormField id="set-start" :label="t('projects.fields.startDate')">
                <Input id="set-start" v-model="general.start_date" type="date" :disabled="Boolean(project.archived_at)" />
              </FormField>
              <FormField id="set-target" :label="t('projects.fields.targetDate')">
                <Input id="set-target" v-model="general.target_completion_date" type="date" :disabled="Boolean(project.archived_at)" />
              </FormField>
            </div>
            <FormField id="set-logline" :label="t('projects.fields.logline')">
              <Input id="set-logline" v-model="general.logline" :disabled="Boolean(project.archived_at)" />
            </FormField>
            <FormField id="set-synopsis" :label="t('projects.fields.synopsis')">
              <Textarea id="set-synopsis" v-model="general.synopsis" :rows="3" :disabled="Boolean(project.archived_at)" />
            </FormField>
            <PermissionGate v-if="!project.archived_at" permission="projects.update">
              <Button type="submit" size="sm" :disabled="savingGeneral">
                <Save class="h-4 w-4" aria-hidden="true" />
                <span>{{ savingGeneral ? t('common.saving') : t('common.save') }}</span>
              </Button>
            </PermissionGate>
          </form>
        </CardContent>
      </Card>

      <!-- Status & Lifecycle Transition -->
      <PermissionGate v-if="!project.archived_at" permission="projects.update">
        <Card>
          <CardHeader>
            <CardTitle>{{ t('projects.settings.transitionTitle') }}</CardTitle>
            <CardDescription>{{ t('projects.settings.transitionDesc') }}</CardDescription>
          </CardHeader>
          <CardContent>
            <form class="space-y-4" @submit.prevent="submitTransition">
              <div class="grid gap-4 sm:grid-cols-2">
                <FormField id="tr-status" :label="t('projects.fields.status')">
                  <Select id="tr-status" v-model="transitionForm.status">
                    <option value="">{{ t('projects.settings.keepStatus') }}</option>
                    <option
                      v-for="st in getAllowedStatusTransitions(project.status)"
                      :key="st"
                      :value="st"
                    >
                      {{ t(`projects.status.${st}`) }}
                    </option>
                  </Select>
                </FormField>
                <FormField id="tr-stage" :label="t('projects.fields.lifecycleStage')">
                  <Select id="tr-stage" v-model="transitionForm.lifecycle_stage">
                    <option v-for="stage in LIFECYCLE_STAGES" :key="stage" :value="stage">
                      {{ t(`projects.lifecycle.${stage}`) }}
                    </option>
                  </Select>
                </FormField>
              </div>
              <FormField id="tr-reason" :label="t('projects.settings.transitionReason')">
                <Input id="tr-reason" v-model="transitionForm.reason" maxlength="500" />
              </FormField>
              <Button type="submit" size="sm" :disabled="savingTransition">
                {{ savingTransition ? t('common.saving') : t('projects.settings.applyTransition') }}
              </Button>
            </form>
          </CardContent>
        </Card>
      </PermissionGate>

      <!-- Tags -->
      <Card>
        <CardHeader>
          <CardTitle class="flex items-center gap-2">
            <Tag class="h-4 w-4 text-primary" aria-hidden="true" />
            <span>{{ t('projects.fields.tags') }}</span>
          </CardTitle>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="flex flex-wrap gap-2">
            <button
              v-for="tag in projectsStore.tags"
              :key="tag.id"
              type="button"
              :disabled="Boolean(project.archived_at)"
              class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium transition-opacity"
              :class="[
                TAG_COLOR_CLASSES[tag.color],
                selectedTagIds.includes(tag.id) ? 'ring-2 ring-primary ring-offset-1' : 'opacity-65 hover:opacity-100',
              ]"
              :aria-pressed="selectedTagIds.includes(tag.id)"
              @click="toggleTag(tag.id)"
            >
              {{ tag.name }}
            </button>
          </div>
          <PermissionGate v-if="!project.archived_at" permission="projects.update">
            <form class="flex flex-wrap items-end gap-2 border-t border-border pt-3" @submit.prevent="createTag">
              <FormField id="new-tag-name" :label="t('projects.tags.newName')" class="flex-1">
                <Input id="new-tag-name" v-model="newTag.name" maxlength="40" />
              </FormField>
              <FormField id="new-tag-color" :label="t('projects.tags.color')">
                <Select id="new-tag-color" v-model="newTag.color" class="w-32">
                  <option v-for="c in TAG_COLORS" :key="c" :value="c">{{ c }}</option>
                </Select>
              </FormField>
              <Button type="submit" variant="outline" size="sm">
                {{ t('projects.tags.addAndAssign') }}
              </Button>
            </form>
          </PermissionGate>
        </CardContent>
      </Card>

      <!-- Production Preferences -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('projects.settings.prefsTitle') }}</CardTitle>
        </CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="savePrefs">
            <div class="grid gap-4 sm:grid-cols-2">
              <FormField id="pref-fps" :label="t('projects.fields.frameRate')">
                <Input id="pref-fps" v-model="prefs.frame_rate" type="number" step="0.001" :disabled="Boolean(project.archived_at)" />
              </FormField>
              <FormField id="pref-aspect" :label="t('projects.fields.aspectRatio')">
                <Input id="pref-aspect" v-model="prefs.aspect_ratio" :disabled="Boolean(project.archived_at)" />
              </FormField>
            </div>
            <PermissionGate v-if="!project.archived_at" permission="projects.update">
              <Button type="submit" variant="outline" size="sm" :disabled="savingPrefs">
                {{ savingPrefs ? t('common.saving') : t('common.save') }}
              </Button>
            </PermissionGate>
          </form>
        </CardContent>
      </Card>

      <!-- Archive / Restore -->
      <PermissionGate permission="projects.delete">
        <Card class="border-destructive/40">
          <CardHeader>
            <CardTitle>{{ project.archived_at ? t('projects.settings.restoreTitle') : t('projects.settings.archiveTitle') }}</CardTitle>
            <CardDescription>{{ project.archived_at ? t('projects.settings.restoreDesc') : t('projects.settings.archiveDesc') }}</CardDescription>
          </CardHeader>
          <CardContent>
            <Button
              v-if="project.archived_at"
              variant="outline"
              size="sm"
              @click="restoreDialogOpen = true"
            >
              <RotateCcw class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('projects.settings.restoreAction') }}</span>
            </Button>
            <Button
              v-else
              variant="destructive"
              size="sm"
              @click="archiveDialogOpen = true"
            >
              <Archive class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('projects.settings.archiveAction') }}</span>
            </Button>
          </CardContent>
        </Card>
      </PermissionGate>
    </div>

    <ConfirmActionDialog
      v-model:open="archiveDialogOpen"
      :title="t('projects.settings.archiveConfirmTitle')"
      :description="t('projects.settings.archiveConfirmDesc')"
      :confirm-label="t('projects.settings.archiveAction')"
      destructive
      @confirm="confirmArchive"
    />

    <ConfirmActionDialog
      v-model:open="restoreDialogOpen"
      :title="t('projects.settings.restoreConfirmTitle')"
      :description="t('projects.settings.restoreConfirmDesc')"
      :confirm-label="t('projects.settings.restoreAction')"
      @confirm="confirmRestore"
    />
  </ProjectShellLayout>
</template>
