<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { FileText, Plus, Upload } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import Textarea from '@/components/ui/Textarea.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import { preproductionApi, type ScreenplayImportPreview, type ScreenplayItem } from '@/features/preproduction/services/preproductionApi'
import { ApiError } from '@/services/api'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('scripts.manage') ?? false)

const loading = ref(true)
const error = ref('')
const list = ref<ScreenplayItem[]>([])
const newTitle = ref('')
const newAuthor = ref('')
const creating = ref(false)

// Import preview modal
const activeSp = ref<ScreenplayItem | null>(null)
const sourceText = ref('')
const sourceFormat = ref<'fountain' | 'plain_text'>('fountain')
const revLabel = ref('Draft 1')
const preview = ref<ScreenplayImportPreview | null>(null)
const applying = ref(false)
const toast = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    list.value = await preproductionApi.screenplays(wsId.value, projectId.value)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function create() {
  if (!newTitle.value.trim()) return
  creating.value = true
  try {
    await preproductionApi.createScreenplay(wsId.value, projectId.value, {
      title: newTitle.value.trim(),
      author_name: newAuthor.value.trim() || undefined,
    })
    newTitle.value = ''
    newAuthor.value = ''
    toast.value = t('preprod.toasts.screenplayCreated')
    await load()
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    creating.value = false
  }
}

async function runPreview() {
  if (!activeSp.value || !sourceText.value.trim()) return
  error.value = ''
  try {
    preview.value = await preproductionApi.importPreview(wsId.value, projectId.value, activeSp.value.id, sourceText.value, sourceFormat.value)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  }
}

async function applyImport() {
  if (!activeSp.value || !preview.value) return
  applying.value = true
  try {
    await preproductionApi.importApply(wsId.value, projectId.value, activeSp.value.id, {
      expected_version: preview.value.screenplay_version,
      preview_fingerprint: preview.value.preview_fingerprint,
      revision_label: revLabel.value.trim() || `Rev ${activeSp.value.next_revision_number}`,
      source_text: sourceText.value,
      source_format: sourceFormat.value,
    })
    activeSp.value = null
    preview.value = null
    sourceText.value = ''
    toast.value = t('preprod.toasts.importApplied')
    await load()
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('common.error')
  } finally {
    applying.value = false
  }
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('preprod.screenplays.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('preprod.screenplays.subtitle') }}</p>
        </div>

        <div class="flex flex-wrap gap-2 text-xs">
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/screenplays`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">{{ t('preprod.tabs.screenplays') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/scenes`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.scenes') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/breakdown`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.breakdown') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/shots`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.shots') }}</RouterLink>
        </div>
      </div>

      <div v-if="toast" class="flex items-center justify-between rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300">
        <span>{{ toast }}</span>
        <button type="button" class="text-xs underline" @click="toast = ''">{{ t('common.close') }}</button>
      </div>

      <Card v-if="canManage" class="p-4">
        <div class="flex flex-col gap-3 sm:flex-row">
          <Input v-model="newTitle" :placeholder="t('preprod.screenplays.titlePlaceholder')" />
          <Input v-model="newAuthor" class="sm:max-w-xs" :placeholder="t('preprod.screenplays.authorPlaceholder')" />
          <Button variant="primary" :loading="creating" @click="create">
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('common.add') }}</span>
          </Button>
        </div>
      </Card>

      <LoadingState v-if="loading && list.length === 0" :label="t('common.loading')" />
      <ErrorState v-else-if="error && list.length === 0" :title="t('common.error')" :description="error" @retry="load" />

      <div v-else-if="list.length === 0" class="rounded-lg border border-border bg-surface p-8 text-center text-sm text-muted-foreground">
        <FileText class="mx-auto mb-2 h-6 w-6 opacity-60" aria-hidden="true" />
        {{ t('preprod.screenplays.empty') }}
      </div>

      <div v-else class="grid gap-4 md:grid-cols-2">
        <Card v-for="sp in list" :key="sp.id" class="space-y-3 p-5">
          <div class="flex items-start justify-between gap-2">
            <div>
              <h3 class="font-semibold text-foreground">{{ sp.title }}</h3>
              <p class="text-xs text-muted-foreground">{{ sp.author_name || '—' }} · {{ sp.language }}</p>
            </div>
            <Badge variant="outline">{{ sp.status }}</Badge>
          </div>
          <div class="flex gap-4 font-mono text-xs text-muted-foreground">
            <span>{{ sp.scenes_count }} {{ t('preprod.tabs.scenes') }}</span>
            <span>{{ sp.revisions_count }} rev</span>
            <span>v{{ sp.version }}</span>
          </div>
          <div v-if="canManage" class="flex gap-2">
            <Button size="sm" variant="outline" @click="activeSp = sp; preview = null">
              <Upload class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ t('preprod.screenplays.importButton') }}</span>
            </Button>
          </div>
        </Card>
      </div>

      <!-- Import Preview & Apply Modal -->
      <div v-if="activeSp" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true">
        <Card class="w-full max-w-3xl space-y-4 p-6">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="font-display text-lg font-semibold text-foreground">{{ t('preprod.screenplays.importTitle') }} — {{ activeSp.title }}</h3>
              <p class="text-xs text-muted-foreground">{{ t('preprod.screenplays.importHint') }}</p>
            </div>
            <button type="button" class="text-sm text-muted-foreground hover:text-foreground" @click="activeSp = null; preview = null">{{ t('common.close') }}</button>
          </div>

          <div class="flex flex-wrap gap-3">
            <select v-model="sourceFormat" class="h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground">
              <option value="fountain">Fountain</option>
              <option value="plain_text">Plain Text</option>
            </select>
            <Input v-model="revLabel" class="w-48" :placeholder="t('preprod.screenplays.revLabel')" />
          </div>

          <Textarea v-model="sourceText" :rows="8" class="font-mono text-xs" :placeholder="t('preprod.screenplays.pastePlaceholder')" />

          <div v-if="preview" class="rounded-md border border-border bg-surface p-3 text-xs">
            <div class="flex flex-wrap gap-4 font-medium text-foreground">
              <span>Total: {{ preview.summary.parsed_total }}</span>
              <span>New: {{ preview.summary.new }}</span>
              <span>Modified: {{ preview.summary.modified }}</span>
              <span>Unchanged: {{ preview.summary.unchanged }}</span>
              <span>Removed: {{ preview.summary.potentially_removed }}</span>
            </div>
            <ul v-if="preview.warnings.length" class="mt-2 list-disc pl-4 text-amber-500">
              <li v-for="(w, i) in preview.warnings" :key="i">{{ w }}</li>
            </ul>
          </div>

          <div class="flex justify-end gap-2">
            <Button variant="outline" @click="runPreview">{{ t('preprod.screenplays.previewButton') }}</Button>
            <Button v-if="preview" variant="primary" :loading="applying" @click="applyImport">{{ t('preprod.screenplays.applyButton') }}</Button>
          </div>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
