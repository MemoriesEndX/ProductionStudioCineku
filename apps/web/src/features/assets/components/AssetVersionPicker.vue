<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Link2 } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import { assetsApi, type AssetItem, type AssetVersionItem } from '@/features/assets/services/assetsApi'
import { formatBytesIec } from '@/features/assets/utils/assetHelpers'
import { useWorkspace } from '@/stores/workspace'

const props = defineProps<{
  workspaceId: string
  projectId: string
  entityType: 'take' | 'postproduction_version' | 'postproduction_work_item' | 'deliverable'
  entityId: string
  role?: string
  label?: string
}>()

const emit = defineEmits<{ linked: [versionId: string] }>()

const { t } = useI18n()
const studio = useWorkspace()
const canLink = computed(
  () => (studio.current?.permissions.includes('assets.view') && studio.current?.permissions.includes('assets.manage')) ?? false,
)

const open = ref(false)
const assets = ref<AssetItem[]>([])
const selectedAssetId = ref('')
const versions = ref<AssetVersionItem[]>([])
const selectedVersionId = ref('')
const busy = ref(false)
const error = ref('')
const linkedMsg = ref('')

async function loadAssets() {
  if (!canLink.value) return
  try {
    const res = await assetsApi.listAssets(props.workspaceId, props.projectId, { lifecycle_state: 'active', per_page: 50 })
    assets.value = res.items.filter((a) => Boolean(a.current_version_id))
  } catch {
    error.value = t('assets.loadError')
  }
}

async function onAssetChange() {
  versions.value = []
  selectedVersionId.value = ''
  if (!selectedAssetId.value) return
  try {
    const detail = await assetsApi.getAsset(props.workspaceId, props.projectId, selectedAssetId.value)
    versions.value = detail.versions ?? []
    if (detail.current_version_id) {
      selectedVersionId.value = detail.current_version_id
    }
  } catch {
    error.value = t('assets.loadError')
  }
}

async function handleLink() {
  if (!selectedAssetId.value || !selectedVersionId.value) return
  busy.value = true
  error.value = ''
  linkedMsg.value = ''
  try {
    await assetsApi.addLink(props.workspaceId, props.projectId, selectedAssetId.value, {
      asset_version_id: selectedVersionId.value,
      entity_type: props.entityType,
      entity_id: props.entityId,
      role: props.role ?? 'reference',
    })
    linkedMsg.value = t('assets.linkedSuccess')
    emit('linked', selectedVersionId.value)
    open.value = false
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  if (open.value) void loadAssets()
})

function toggle() {
  open.value = !open.value
  if (open.value && !assets.value.length) void loadAssets()
}
</script>

<template>
  <div v-if="canLink" class="inline-flex flex-col gap-1.5">
    <Button variant="outline" size="sm" @click="toggle">
      <Link2 class="mr-1.5 h-3.5 w-3.5" />
      {{ label || t('assets.linkAsset') }}
    </Button>

    <div v-if="open" class="flex flex-wrap items-center gap-2 rounded-md border border-border bg-card p-2 text-xs">
      <select
        v-model="selectedAssetId"
        class="h-8 rounded border border-border bg-background px-2"
        :aria-label="t('assets.title')"
        @change="onAssetChange"
      >
        <option value="">{{ t('assets.selectAsset') }}</option>
        <option v-for="a in assets" :key="a.id" :value="a.id">{{ a.display_name }}</option>
      </select>

      <select
        v-if="versions.length"
        v-model="selectedVersionId"
        class="h-8 rounded border border-border bg-background px-2"
        :aria-label="t('assets.version')"
      >
        <option v-for="v in versions" :key="v.id" :value="v.id">
          v{{ v.version_number }} ({{ formatBytesIec(v.byte_size) }})
        </option>
      </select>

      <Button size="sm" :disabled="busy || !selectedVersionId" @click="handleLink">
        {{ t('assets.confirmLink') }}
      </Button>
      <p v-if="error" role="alert" class="w-full text-destructive">{{ error }}</p>
    </div>
    <span v-if="linkedMsg" class="text-xs text-emerald-500">{{ linkedMsg }}</span>
  </div>
</template>
