<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowLeft, Save } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import FormField from '@/components/common/FormField.vue'
import SectionHeader from '@/components/common/SectionHeader.vue'
import Card from '@/components/ui/Card.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Input from '@/components/ui/Input.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Select from '@/components/ui/Select.vue'
import Button from '@/components/ui/Button.vue'
import Alert from '@/components/ui/Alert.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import { useProjects } from '@/features/projects/stores/projects'
import {
  LIFECYCLE_STAGES,
  PROJECT_TYPES,
  type LifecycleStage,
  type ProjectType,
  type ProjectVisibility,
} from '@/features/projects/types'
import { TAG_COLOR_CLASSES } from '@/features/projects/utils/projectHelpers'
import { extractFieldErrors, problem } from '@/services/api'
import { useToast } from '@/composables/useToast'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const toast = useToast()
const studio = useWorkspace()
const projectsStore = useProjects()

const workspaceId = computed(() => String(route.params.workspace))
const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})
const idempotencyKey = ref(
  typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
    ? crypto.randomUUID()
    : `proj-${Date.now()}-${Math.random().toString(36).slice(2)}`,
)

const form = reactive({
  title: '',
  project_type: 'feature_film' as ProjectType,
  logline: '',
  synopsis: '',
  lifecycle_stage: 'development' as LifecycleStage,
  visibility: 'workspace' as ProjectVisibility,
  start_date: '',
  target_completion_date: '',
  frame_rate: '24',
  aspect_ratio: '16:9',
  tag_ids: [] as string[],
})

const isDirty = computed(
  () =>
    !submitted.value &&
    (form.title.trim() !== '' ||
      form.logline.trim() !== '' ||
      form.synopsis.trim() !== '' ||
      form.start_date !== '' ||
      form.target_completion_date !== '' ||
      form.tag_ids.length > 0),
)

onBeforeRouteLeave(() => {
  if (isDirty.value) {
    return window.confirm(t('projects.unsavedLeaveConfirm'))
  }
  return true
})

onMounted(() => {
  if (workspaceId.value) {
    projectsStore.fetchTags(workspaceId.value).catch(() => undefined)
  }
})

function toggleTag(tagId: string) {
  const idx = form.tag_ids.indexOf(tagId)
  if (idx >= 0) {
    form.tag_ids.splice(idx, 1)
  } else {
    form.tag_ids.push(tagId)
  }
}

async function submit() {
  if (submitting.value) return
  fieldErrors.value = {}
  formError.value = ''

  if (form.title.trim().length < 2) {
    fieldErrors.value.title = t('projects.validation.titleMin')
    return
  }
  if (form.start_date && form.target_completion_date && form.target_completion_date < form.start_date) {
    fieldErrors.value.target_completion_date = t('projects.validation.dateOrder')
    return
  }

  submitting.value = true
  try {
    const project = await projectApi.create(
      workspaceId.value,
      {
        title: form.title.trim(),
        project_type: form.project_type,
        logline: form.logline.trim() || null,
        synopsis: form.synopsis.trim() || null,
        lifecycle_stage: form.lifecycle_stage,
        visibility: form.visibility,
        start_date: form.start_date || null,
        target_completion_date: form.target_completion_date || null,
        frame_rate: Number(form.frame_rate) || 24,
        aspect_ratio: form.aspect_ratio.trim() || '16:9',
        tag_ids: form.tag_ids,
      },
      idempotencyKey.value,
    )
    submitted.value = true
    toast.success(t('projects.createdToast'))
    await router.push(`/w/${workspaceId.value}/projects/${project.id}`)
  } catch (err) {
    fieldErrors.value = extractFieldErrors(err)
    formError.value = problem(err, locale.value)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <PageContainer v-if="studio.current">
    <div class="mb-4">
      <RouterLink
        :to="`/w/${workspaceId}/projects`"
        class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
      >
        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
        <span>{{ t('projects.backToPortfolio') }}</span>
      </RouterLink>
    </div>

    <PageHeader
      :eyebrow="studio.current.name"
      :title="t('projects.createTitle')"
      :description="t('projects.createDesc')"
    />

    <form class="max-w-3xl space-y-6" @submit.prevent="submit">
      <Alert v-if="formError" variant="destructive">
        {{ formError }}
      </Alert>

      <Card>
        <CardContent class="space-y-4 p-6">
          <SectionHeader :title="t('projects.sections.basicInfo')" />

          <FormField
            id="project-title"
            :label="t('projects.fields.title')"
            :error="fieldErrors.title"
            required
          >
            <Input
              id="project-title"
              v-model="form.title"
              required
              maxlength="160"
              :placeholder="t('projects.placeholders.title')"
            />
          </FormField>

          <FormField
            id="project-type"
            :label="t('projects.fields.type')"
            :error="fieldErrors.project_type"
            required
          >
            <Select id="project-type" v-model="form.project_type">
              <option v-for="pt in PROJECT_TYPES" :key="pt" :value="pt">
                {{ t(`projects.types.${pt}`) }}
              </option>
            </Select>
          </FormField>

          <FormField
            id="project-logline"
            :label="t('projects.fields.logline')"
            :error="fieldErrors.logline"
          >
            <Input
              id="project-logline"
              v-model="form.logline"
              maxlength="500"
              :placeholder="t('projects.placeholders.logline')"
            />
          </FormField>

          <FormField
            id="project-synopsis"
            :label="t('projects.fields.synopsis')"
            :error="fieldErrors.synopsis"
          >
            <Textarea
              id="project-synopsis"
              v-model="form.synopsis"
              :rows="4"
              maxlength="5000"
              :placeholder="t('projects.placeholders.synopsis')"
            />
          </FormField>
        </CardContent>
      </Card>

      <Card>
        <CardContent class="space-y-4 p-6">
          <SectionHeader :title="t('projects.sections.productionDetails')" />

          <div class="grid gap-4 sm:grid-cols-2">
            <FormField
              id="project-lifecycle"
              :label="t('projects.fields.initialStage')"
              :error="fieldErrors.lifecycle_stage"
            >
              <Select id="project-lifecycle" v-model="form.lifecycle_stage">
                <option v-for="stage in LIFECYCLE_STAGES" :key="stage" :value="stage">
                  {{ t(`projects.lifecycle.${stage}`) }}
                </option>
              </Select>
            </FormField>

            <FormField
              id="project-visibility"
              :label="t('projects.fields.visibility')"
              :error="fieldErrors.visibility"
            >
              <Select id="project-visibility" v-model="form.visibility">
                <option value="workspace">{{ t('projects.visibility.workspace') }}</option>
                <option value="restricted">{{ t('projects.visibility.restricted') }}</option>
              </Select>
            </FormField>

            <FormField
              id="project-start-date"
              :label="t('projects.fields.startDate')"
              :error="fieldErrors.start_date"
            >
              <Input id="project-start-date" v-model="form.start_date" type="date" />
            </FormField>

            <FormField
              id="project-target-date"
              :label="t('projects.fields.targetDate')"
              :error="fieldErrors.target_completion_date"
            >
              <Input id="project-target-date" v-model="form.target_completion_date" type="date" />
            </FormField>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardContent class="space-y-4 p-6">
          <SectionHeader :title="t('projects.sections.organization')" />

          <div class="grid gap-4 sm:grid-cols-2">
            <FormField
              id="project-fps"
              :label="t('projects.fields.frameRate')"
              :error="fieldErrors.frame_rate"
            >
              <Input
                id="project-fps"
                v-model="form.frame_rate"
                type="number"
                step="0.001"
                min="1"
                max="240"
              />
            </FormField>

            <FormField
              id="project-aspect"
              :label="t('projects.fields.aspectRatio')"
              :error="fieldErrors.aspect_ratio"
            >
              <Input id="project-aspect" v-model="form.aspect_ratio" maxlength="20" />
            </FormField>
          </div>

          <div v-if="projectsStore.tags.length > 0" class="space-y-2">
            <p class="text-sm font-medium text-foreground">{{ t('projects.fields.tags') }}</p>
            <div class="flex flex-wrap gap-2">
              <button
                v-for="tag in projectsStore.tags"
                :key="tag.id"
                type="button"
                class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium transition-opacity"
                :class="[
                  TAG_COLOR_CLASSES[tag.color],
                  form.tag_ids.includes(tag.id) ? 'ring-2 ring-primary ring-offset-1' : 'opacity-70 hover:opacity-100',
                ]"
                :aria-pressed="form.tag_ids.includes(tag.id)"
                @click="toggleTag(tag.id)"
              >
                {{ tag.name }}
              </button>
            </div>
          </div>
        </CardContent>
      </Card>

      <div class="flex items-center justify-end gap-3">
        <RouterLink :to="`/w/${workspaceId}/projects`">
          <Button type="button" variant="outline">{{ t('common.cancel') }}</Button>
        </RouterLink>
        <Button type="submit" :disabled="submitting">
          <Save class="h-4 w-4" aria-hidden="true" />
          <span>{{ submitting ? t('common.saving') : t('projects.createSubmit') }}</span>
        </Button>
      </div>
    </form>
  </PageContainer>
</template>
