<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  FileText,
  Folder,
  FolderPlus,
  Grid2x2,
  HardDrive,
  Image as ImageIcon,
  List,
  Music,
  Search,
  Trash2,
  Upload,
  Video,
  X,
} from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import { useWorkspace } from '@/stores/workspace'
import {
  assetsApi,
  uploadBinaryWithProgress,
  type AssetFolderItem,
  type AssetItem,
  type StorageQuotaSummary,
} from '@/features/assets/services/assetsApi'
import {
  ASSET_CATEGORIES,
  assetLifecycleBadge,
  computePercent,
  formatBytesIec,
  validateUploadFile,
} from '@/features/assets/utils/assetHelpers'

interface UploadQueueItem {
  id: string
  file: File
  status: 'queued' | 'uploading' | 'verifying' | 'ready' | 'failed' | 'cancelled'
  progress: number
  error?: string
  sessionId?: string
  controller?: AbortController
}

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => studio.current?.id ?? String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canUpload = computed(() => studio.current?.permissions.includes('assets.upload') ?? false)
const canManage = computed(() => studio.current?.permissions.includes('assets.manage') ?? false)

const viewMode = ref<'grid' | 'list'>('grid')
const lifecycleFilter = ref<'active' | 'archived' | 'trashed'>('active')
const categoryFilter = ref('')
const searchQuery = ref('')
const currentFolderId = ref<string | null>(null)

const loading = ref(false)
const error = ref('')
const folders = ref<AssetFolderItem[]>([])
const assets = ref<AssetItem[]>([])
const quota = ref<StorageQuotaSummary | null>(null)

const newFolderName = ref('')
const showNewFolder = ref(false)
const uploadQueue = ref<UploadQueueItem[]>([])
const showUploadPanel = ref(false)
const fileInputRef = ref<HTMLInputElement | null>(null)

const visibleFolders = computed(() =>
  folders.value.filter((f) => f.parent_id === currentFolderId.value && !f.archived_at),
)

const breadcrumbs = computed(() => {
  const trail: AssetFolderItem[] = []
  let cursor = currentFolderId.value ? folders.value.find((f) => f.id === currentFolderId.value) : null
  while (cursor) {
    trail.unshift(cursor)
    cursor = cursor.parent_id ? folders.value.find((f) => f.id === cursor!.parent_id) : null
  }
  return trail
})

async function loadData() {
  if (!wsId.value || !projectId.value) return
  loading.value = true
  error.value = ''
  try {
    const [folderList, assetRes, quotaRes] = await Promise.all([
      assetsApi.listFolders(wsId.value, projectId.value),
      assetsApi.listAssets(wsId.value, projectId.value, {
        lifecycle_state: lifecycleFilter.value,
        folder_id: lifecycleFilter.value === 'active' ? (currentFolderId.value ?? 'root') : undefined,
        category: categoryFilter.value || undefined,
        q: searchQuery.value.trim() || undefined,
      }),
      assetsApi.getQuota(wsId.value),
    ])
    folders.value = folderList
    assets.value = assetRes.items
    quota.value = quotaRes
  } catch (e: unknown) {
    const msg = (e as { response?: { data?: { message?: string } } })?.response?.data?.message
    error.value = msg || t('assets.loadError')
  } finally {
    loading.value = false
  }
}

async function handleCreateFolder() {
  const name = newFolderName.value.trim()
  if (!name) return
  error.value = ''
  try {
    await assetsApi.createFolder(wsId.value, projectId.value, {
      name,
      parent_id: currentFolderId.value,
    })
    newFolderName.value = ''
    showNewFolder.value = false
    await loadData()
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.folderError')
  }
}

function onFilesSelected(event: Event) {
  const input = event.target as HTMLInputElement
  const files = input.files ? Array.from(input.files) : []
  if (!files.length) return
  showUploadPanel.value = true
  for (const file of files) {
    const validationError = validateUploadFile(file.name, file.size)
    const entry: UploadQueueItem = {
      id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      file,
      status: validationError ? 'failed' : 'queued',
      progress: 0,
      error: validationError ? t(`assets.errors.${validationError}`) : undefined,
    }
    uploadQueue.value.unshift(entry)
    if (!validationError) {
      void runUpload(entry)
    }
  }
  input.value = ''
}

async function runUpload(item: UploadQueueItem) {
  const controller = new AbortController()
  item.controller = controller
  item.status = 'uploading'
  try {
    const isMultipart = item.file.size > 25 * 1024 * 1024
    const init = await assetsApi.initiateUpload(wsId.value, projectId.value, {
      original_filename: item.file.name,
      display_name: item.file.name.replace(/\.[^.]+$/, ''),
      declared_mime_type: item.file.type || '',
      expected_byte_size: item.file.size,
      upload_method: isMultipart ? 'multipart' : 'single_part',
      folder_id: currentFolderId.value,
      category: 'other',
    })
    item.sessionId = init.session.id

    if (!isMultipart && init.upload?.url) {
      await uploadBinaryWithProgress(
        init.upload.url,
        item.file,
        init.upload.headers?.['Content-Type'] ?? item.file.type ?? 'application/octet-stream',
        (loaded, total) => {
          item.progress = computePercent(loaded, total)
        },
        controller.signal,
      )
      item.status = 'verifying'
      await assetsApi.finalizeUpload(wsId.value, projectId.value, init.session.id)
    } else if (isMultipart && init.upload?.part_size_bytes && init.upload?.expected_part_count) {
      const partSize = init.upload.part_size_bytes
      const count = init.upload.expected_part_count
      const parts: { part_number: number; etag: string }[] = []
      let uploadedBytes = 0
      for (let i = 1; i <= count; i++) {
        const start = (i - 1) * partSize
        const chunk = item.file.slice(start, Math.min(start + partSize, item.file.size))
        const [signed] = await assetsApi.signParts(wsId.value, projectId.value, init.session.id, [i])
        const { etag } = await uploadBinaryWithProgress(
          signed.url,
          chunk,
          null,
          (loaded) => {
            item.progress = computePercent(uploadedBytes + loaded, item.file.size)
          },
          controller.signal,
        )
        uploadedBytes += chunk.size
        if (etag) parts.push({ part_number: i, etag })
      }
      item.status = 'verifying'
      await assetsApi.finalizeUpload(wsId.value, projectId.value, init.session.id, parts)
    }
    item.status = 'ready'
    item.progress = 100
    await loadData()
  } catch (e: unknown) {
    if (controller.signal.aborted) {
      item.status = 'cancelled'
      if (item.sessionId) {
        await assetsApi.abortUpload(wsId.value, projectId.value, item.sessionId, 'Cancelled by user').catch(() => {})
      }
    } else {
      item.status = 'failed'
      item.error = (e as { response?: { data?: { message?: string } }; message?: string })?.response?.data?.message
        || (e as Error)?.message
        || t('assets.uploadError')
    }
  }
}

function cancelUpload(item: UploadQueueItem) {
  item.controller?.abort()
}

function openAsset(asset: AssetItem) {
  router.push(`/w/${route.params.workspace}/projects/${projectId.value}/assets/${asset.id}`)
}

function mediaIcon(ext?: string) {
  if (!ext) return FileText
  if (['jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff', 'exr'].includes(ext)) return ImageIcon
  if (['mp4', 'mov', 'webm', 'mkv', 'mxf'].includes(ext)) return Video
  if (['wav', 'mp3', 'aac', 'flac', 'm4a'].includes(ext)) return Music
  return FileText
}

watch([currentFolderId, lifecycleFilter, categoryFilter], () => {
  void loadData()
})

watch(() => route.params.workspace, () => {
  uploadQueue.value = []
  void loadData()
})

onMounted(() => {
  void loadData()
})
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight">{{ t('assets.title') }}</h1>
          <p class="text-sm text-muted-foreground">{{ t('assets.subtitle') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <RouterLink
            :to="`/w/${route.params.workspace}/storage`"
            class="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-background px-3 text-sm hover:bg-muted"
          >
            <HardDrive class="h-4 w-4" />
            <span>{{ quota ? `${formatBytesIec(quota.committed_bytes)} / ${quota.is_unlimited ? '∞' : formatBytesIec(quota.quota_bytes)}` : t('assets.storage') }}</span>
          </RouterLink>
          <Button v-if="canManage && lifecycleFilter === 'active'" variant="outline" size="sm" @click="showNewFolder = !showNewFolder">
            <FolderPlus class="mr-1.5 h-4 w-4" />
            {{ t('assets.newFolder') }}
          </Button>
          <input
            ref="fileInputRef"
            type="file"
            multiple
            class="sr-only"
            :aria-label="t('assets.uploadFiles')"
            @change="onFilesSelected"
          />
          <Button v-if="canUpload && lifecycleFilter === 'active'" size="sm" @click="fileInputRef?.click()">
            <Upload class="mr-1.5 h-4 w-4" />
            {{ t('assets.uploadFiles') }}
          </Button>
        </div>
      </div>

      <div v-if="error" role="alert" class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-2 text-sm text-destructive">
        {{ error }}
      </div>

      <form v-if="showNewFolder" class="flex items-center gap-2 rounded-lg border border-border bg-card p-3" @submit.prevent="handleCreateFolder">
        <Input v-model="newFolderName" :placeholder="t('assets.folderNamePlaceholder')" class="max-w-xs" required />
        <Button type="submit" size="sm">{{ t('assets.create') }}</Button>
        <Button type="button" variant="ghost" size="sm" @click="showNewFolder = false">{{ t('common.cancel') }}</Button>
      </form>

      <div v-if="showUploadPanel && uploadQueue.length" class="space-y-2 rounded-lg border border-border bg-card p-4" aria-live="polite">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-medium">{{ t('assets.uploadQueue') }}</h2>
          <Button variant="ghost" size="sm" :aria-label="t('common.cancel')" @click="showUploadPanel = false"><X class="h-4 w-4" /></Button>
        </div>
        <div v-for="item in uploadQueue" :key="item.id" class="flex items-center gap-3 rounded border border-border/60 p-2 text-sm">
          <div class="min-w-0 flex-1">
            <div class="truncate font-medium">{{ item.file.name }}</div>
            <div class="mt-1 h-1.5 w-full overflow-hidden rounded bg-muted">
              <div class="h-full bg-primary transition-all" :style="{ width: `${item.progress}%` }" />
            </div>
            <p v-if="item.error" class="mt-1 text-xs text-destructive">{{ item.error }}</p>
          </div>
          <Badge :variant="item.status === 'ready' ? 'success' : item.status === 'failed' ? 'destructive' : 'info'">
            {{ t(`assets.uploadStatus.${item.status}`) }}
          </Badge>
          <Button v-if="item.status === 'uploading'" variant="ghost" size="sm" @click="cancelUpload(item)">
            {{ t('common.cancel') }}
          </Button>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-3">
        <div class="flex flex-wrap items-center gap-2">
          <div class="relative">
            <Search class="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
            <Input
              v-model="searchQuery"
              :placeholder="t('assets.searchPlaceholder')"
              class="w-56 pl-8"
              @keyup.enter="loadData"
            />
          </div>
          <select v-model="categoryFilter" class="h-9 rounded-md border border-border bg-background px-2 text-sm" :aria-label="t('assets.category')">
            <option value="">{{ t('assets.allCategories') }}</option>
            <option v-for="cat in ASSET_CATEGORIES" :key="cat" :value="cat">{{ cat.replace(/_/g, ' ') }}</option>
          </select>
          <select v-model="lifecycleFilter" class="h-9 rounded-md border border-border bg-background px-2 text-sm" :aria-label="t('assets.lifecycle')">
            <option value="active">{{ t('assets.state.active') }}</option>
            <option value="archived">{{ t('assets.state.archived') }}</option>
            <option value="trashed">{{ t('assets.state.trashed') }}</option>
          </select>
        </div>
        <div class="flex items-center gap-1">
          <Button :variant="viewMode === 'grid' ? 'primary' : 'ghost'" size="sm" :aria-label="t('assets.gridView')" @click="viewMode = 'grid'">
            <Grid2x2 class="h-4 w-4" />
          </Button>
          <Button :variant="viewMode === 'list' ? 'primary' : 'ghost'" size="sm" :aria-label="t('assets.listView')" @click="viewMode = 'list'">
            <List class="h-4 w-4" />
          </Button>
        </div>
      </div>

      <nav v-if="lifecycleFilter === 'active'" aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1 text-sm text-muted-foreground">
        <button type="button" class="rounded px-1.5 py-0.5 hover:bg-muted hover:text-foreground" @click="currentFolderId = null">
          {{ t('assets.rootFolder') }}
        </button>
        <template v-for="crumb in breadcrumbs" :key="crumb.id">
          <span>/</span>
          <button type="button" class="rounded px-1.5 py-0.5 hover:bg-muted hover:text-foreground" @click="currentFolderId = crumb.id">
            {{ crumb.name }}
          </button>
        </template>
      </nav>

      <div v-if="loading" class="py-12 text-center text-sm text-muted-foreground">{{ t('common.loading') }}</div>

      <div v-else-if="!visibleFolders.length && !assets.length" class="rounded-lg border border-dashed border-border py-14 text-center">
        <p class="text-sm font-medium">{{ t('assets.emptyTitle') }}</p>
        <p class="mt-1 text-xs text-muted-foreground">{{ t('assets.emptySubtitle') }}</p>
      </div>

      <div v-else-if="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <button
          v-for="folder in lifecycleFilter === 'active' ? visibleFolders : []"
          :key="folder.id"
          type="button"
          class="flex items-center gap-3 rounded-lg border border-border bg-card p-3 text-left transition hover:border-primary"
          @click="currentFolderId = folder.id"
        >
          <Folder class="h-5 w-5 shrink-0 text-primary" />
          <span class="truncate text-sm font-medium">{{ folder.name }}</span>
        </button>

        <button
          v-for="asset in assets"
          :key="asset.id"
          type="button"
          class="flex flex-col gap-2 rounded-lg border border-border bg-card p-3 text-left transition hover:border-primary"
          @click="openAsset(asset)"
        >
          <div class="flex items-center justify-between gap-2">
            <component :is="mediaIcon(asset.current_version?.extension)" class="h-5 w-5 text-muted-foreground" />
            <Badge :variant="assetLifecycleBadge(asset.lifecycle_state)">{{ t(`assets.state.${asset.lifecycle_state}`) }}</Badge>
          </div>
          <div class="truncate text-sm font-medium">{{ asset.display_name }}</div>
          <div class="flex items-center justify-between text-xs text-muted-foreground">
            <span>{{ formatBytesIec(asset.current_version?.byte_size) }}</span>
            <span>v{{ asset.current_version?.version_number ?? 1 }}</span>
          </div>
        </button>
      </div>

      <div v-else class="overflow-x-auto rounded-lg border border-border bg-card">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-2">{{ t('assets.name') }}</th>
              <th class="px-4 py-2">{{ t('assets.category') }}</th>
              <th class="px-4 py-2">{{ t('assets.size') }}</th>
              <th class="px-4 py-2">{{ t('assets.status') }}</th>
              <th class="px-4 py-2 text-right">{{ t('assets.version') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="folder in lifecycleFilter === 'active' ? visibleFolders : []"
              :key="folder.id"
              class="cursor-pointer border-b border-border/50 hover:bg-muted/30"
              @click="currentFolderId = folder.id"
            >
              <td class="flex items-center gap-2 px-4 py-2.5 font-medium"><Folder class="h-4 w-4 text-primary" />{{ folder.name }}</td>
              <td class="px-4 py-2.5 text-muted-foreground">{{ t('assets.folder') }}</td>
              <td class="px-4 py-2.5">—</td>
              <td class="px-4 py-2.5">—</td>
              <td class="px-4 py-2.5 text-right">—</td>
            </tr>
            <tr
              v-for="asset in assets"
              :key="asset.id"
              class="cursor-pointer border-b border-border/50 hover:bg-muted/30"
              @click="openAsset(asset)"
            >
              <td class="px-4 py-2.5 font-medium">{{ asset.display_name }}</td>
              <td class="px-4 py-2.5 text-muted-foreground">{{ asset.category.replace(/_/g, ' ') }}</td>
              <td class="px-4 py-2.5">{{ formatBytesIec(asset.current_version?.byte_size) }}</td>
              <td class="px-4 py-2.5">
                <Badge :variant="assetLifecycleBadge(asset.lifecycle_state)">{{ t(`assets.state.${asset.lifecycle_state}`) }}</Badge>
              </td>
              <td class="px-4 py-2.5 text-right">v{{ asset.current_version?.version_number ?? 1 }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
        <Trash2 class="h-3.5 w-3.5" />
        {{ t('assets.retentionNote') }}
      </p>
    </div>
  </ProjectShellLayout>
</template>
