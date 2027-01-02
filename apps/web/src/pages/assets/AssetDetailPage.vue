<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Archive, ArrowLeft, Download, RotateCcw, ShieldAlert, Trash2, Upload } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import { useWorkspace } from '@/stores/workspace'
import { assetsApi, uploadBinaryWithProgress, type AssetItem } from '@/features/assets/services/assetsApi'
import { assetLifecycleBadge, formatBytesIec, validateUploadFile } from '@/features/assets/utils/assetHelpers'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => studio.current?.id ?? String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const assetId = computed(() => String(route.params.asset))
const canDownload = computed(() => studio.current?.permissions.includes('assets.download') ?? false)
const canUpload = computed(() => studio.current?.permissions.includes('assets.upload') ?? false)
const canManage = computed(() => studio.current?.permissions.includes('assets.manage') ?? false)
const canArchive = computed(() => studio.current?.permissions.includes('assets.archive') ?? false)
const canPurge = computed(() => studio.current?.permissions.includes('assets.purge') ?? false)

const asset = ref<AssetItem | null>(null)
const preview = ref<{ previewable: boolean; preview_mode: string; stream_url?: string; reason?: string } | null>(null)
const loading = ref(false)
const error = ref('')
const purgeReason = ref('')
const versionInput = ref<HTMLInputElement | null>(null)

async function loadAsset() {
  loading.value = true
  error.value = ''
  try {
    asset.value = await assetsApi.getAsset(wsId.value, projectId.value, assetId.value)
    if (canDownload.value && asset.value.lifecycle_state !== 'purged' && asset.value.current_version_id) {
      preview.value = await assetsApi.getPreview(wsId.value, projectId.value, assetId.value)
    } else {
      preview.value = null
    }
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  } finally {
    loading.value = false
  }
}

async function handleDownload(versionId?: string) {
  error.value = ''
  try {
    const dl = await assetsApi.getDownload(wsId.value, projectId.value, assetId.value, versionId)
    window.open(dl.url, '_blank', 'noopener,noreferrer')
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.downloadError')
  }
}

async function handleNewVersion(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file || !asset.value) return
  const bad = validateUploadFile(file.name, file.size)
  if (bad) {
    error.value = t(`assets.errors.${bad}`)
    return
  }
  error.value = ''
  try {
    const init = await assetsApi.initiateUpload(wsId.value, projectId.value, {
      asset_id: asset.value.id,
      original_filename: file.name,
      declared_mime_type: file.type || '',
      expected_byte_size: file.size,
      upload_method: 'single_part',
    })
    if (init.upload?.url) {
      await uploadBinaryWithProgress(init.upload.url, file, init.upload.headers?.['Content-Type'] ?? null, () => {})
      await assetsApi.finalizeUpload(wsId.value, projectId.value, init.session.id)
      await loadAsset()
    }
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.uploadError')
  }
}

async function handlePromote(versionId: string) {
  error.value = ''
  try {
    await assetsApi.promoteVersion(wsId.value, projectId.value, assetId.value, versionId)
    await loadAsset()
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  }
}

async function handleLifecycle(action: 'archive' | 'trash' | 'restore') {
  error.value = ''
  try {
    await assetsApi.transitionLifecycle(wsId.value, projectId.value, assetId.value, action)
    await loadAsset()
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  }
}

async function handlePurge() {
  if (purgeReason.value.trim().length < 5) {
    error.value = t('assets.purgeReasonRequired')
    return
  }
  error.value = ''
  try {
    await assetsApi.purgeAsset(wsId.value, projectId.value, assetId.value, purgeReason.value.trim())
    purgeReason.value = ''
    await loadAsset()
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.purgeError')
  }
}

onMounted(() => {
  void loadAsset()
})
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <Button variant="ghost" size="sm" :aria-label="t('assets.title')" @click="router.push(`/w/${route.params.workspace}/projects/${projectId}/assets`)">
            <ArrowLeft class="h-4 w-4" />
          </Button>
          <div>
            <h1 class="text-xl font-semibold">{{ asset?.display_name || t('assets.title') }}</h1>
            <p v-if="asset" class="text-xs text-muted-foreground">{{ asset.original_filename }}</p>
          </div>
          <Badge v-if="asset" :variant="assetLifecycleBadge(asset.lifecycle_state)">{{ t(`assets.state.${asset.lifecycle_state}`) }}</Badge>
        </div>

        <div v-if="asset" class="flex flex-wrap items-center gap-2">
          <input ref="versionInput" type="file" class="sr-only" @change="handleNewVersion" />
          <Button v-if="canUpload && asset.lifecycle_state === 'active'" variant="outline" size="sm" @click="versionInput?.click()">
            <Upload class="mr-1.5 h-4 w-4" />{{ t('assets.uploadNewVersion') }}
          </Button>
          <Button v-if="canDownload && asset.lifecycle_state !== 'purged'" size="sm" @click="handleDownload()">
            <Download class="mr-1.5 h-4 w-4" />{{ t('assets.download') }}
          </Button>
          <Button v-if="canArchive && asset.lifecycle_state === 'active'" variant="outline" size="sm" @click="handleLifecycle('archive')">
            <Archive class="mr-1.5 h-4 w-4" />{{ t('assets.archive') }}
          </Button>
          <Button v-if="canArchive && asset.lifecycle_state !== 'active' && asset.lifecycle_state !== 'purged'" variant="outline" size="sm" @click="handleLifecycle('restore')">
            <RotateCcw class="mr-1.5 h-4 w-4" />{{ t('assets.restore') }}
          </Button>
        </div>
      </div>

      <div v-if="error" role="alert" class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-2 text-sm text-destructive">
        {{ error }}
      </div>

      <div v-if="loading" class="py-10 text-center text-sm text-muted-foreground">{{ t('common.loading') }}</div>

      <div v-else-if="asset" class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
          <div class="rounded-lg border border-border bg-card p-4">
            <h2 class="mb-3 text-sm font-medium">{{ t('assets.preview') }}</h2>
            <div v-if="preview?.previewable && preview.preview_mode === 'image'" class="flex justify-center rounded bg-muted/40 p-2">
              <img :src="preview.stream_url" :alt="asset.display_name" class="max-h-96 rounded object-contain" />
            </div>
            <video v-else-if="preview?.previewable && preview.preview_mode === 'video'" :src="preview.stream_url" controls class="max-h-96 w-full rounded bg-black" />
            <audio v-else-if="preview?.previewable && preview.preview_mode === 'audio'" :src="preview.stream_url" controls class="w-full" />
            <p v-else class="rounded border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
              {{ t('assets.previewUnavailable') }}
            </p>
          </div>

          <div class="rounded-lg border border-border bg-card p-4">
            <h2 class="mb-3 text-sm font-medium">{{ t('assets.versionHistory') }}</h2>
            <div class="space-y-2">
              <div v-for="ver in asset.versions || []" :key="ver.id" class="flex flex-wrap items-center justify-between gap-2 rounded border border-border/60 p-2.5 text-sm">
                <div>
                  <span class="font-medium">v{{ ver.version_number }}</span>
                  <span class="ml-2 text-muted-foreground">{{ ver.original_filename }} · {{ formatBytesIec(ver.byte_size) }}</span>
                  <div class="mt-0.5 text-xs text-muted-foreground">
                    SHA-256: <code>{{ ver.checksum_sha256 ? ver.checksum_sha256.slice(0, 16) + '…' : '—' }}</code>
                    · {{ ver.verification_status }} · {{ t('assets.scanLabel') }}: {{ ver.scan_status }}
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <Badge v-if="ver.id === asset.current_version_id">{{ t('assets.currentVersion') }}</Badge>
                  <Button v-else-if="canManage && asset.lifecycle_state === 'active'" variant="outline" size="sm" @click="handlePromote(ver.id)">
                    {{ t('assets.promote') }}
                  </Button>
                  <Button v-if="canDownload && asset.lifecycle_state !== 'purged'" variant="ghost" size="sm" :aria-label="t('assets.download')" @click="handleDownload(ver.id)">
                    <Download class="h-4 w-4" />
                  </Button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="space-y-4">
          <div class="space-y-2 rounded-lg border border-border bg-card p-4 text-sm">
            <h2 class="font-medium">{{ t('assets.metadata') }}</h2>
            <div class="flex justify-between"><span class="text-muted-foreground">{{ t('assets.category') }}</span><span>{{ asset.category.replace(/_/g, ' ') }}</span></div>
            <div class="flex justify-between"><span class="text-muted-foreground">{{ t('assets.size') }}</span><span>{{ formatBytesIec(asset.current_version?.byte_size) }}</span></div>
            <div class="flex justify-between"><span class="text-muted-foreground">{{ t('assets.mimeType') }}</span><span class="truncate">{{ asset.current_version?.mime_type || '—' }}</span></div>
            <div class="flex justify-between"><span class="text-muted-foreground">{{ t('assets.scanLabel') }}</span><span>{{ asset.current_version?.scan_status || 'not_scanned' }}</span></div>
          </div>

          <div v-if="canPurge && ['archived', 'trashed', 'purge_failed'].includes(asset.lifecycle_state)" class="space-y-3 rounded-lg border border-destructive/40 bg-destructive/5 p-4">
            <div class="flex items-center gap-2 text-sm font-medium text-destructive">
              <ShieldAlert class="h-4 w-4" />{{ t('assets.permanentPurge') }}
            </div>
            <p class="text-xs text-muted-foreground">{{ t('assets.purgeWarning') }}</p>
            <Input v-model="purgeReason" :placeholder="t('assets.purgeReasonPlaceholder')" />
            <Button variant="destructive" size="sm" class="w-full" @click="handlePurge">
              <Trash2 class="mr-1.5 h-4 w-4" />{{ t('assets.purgeAction') }}
            </Button>
          </div>
        </div>
      </div>
    </div>
  </ProjectShellLayout>
</template>
