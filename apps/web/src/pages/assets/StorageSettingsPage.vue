<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { HardDrive, RefreshCw } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import { useWorkspace } from '@/stores/workspace'
import { assetsApi, type StorageQuotaSummary } from '@/features/assets/services/assetsApi'
import { formatBytesIec } from '@/features/assets/utils/assetHelpers'

const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => studio.current?.id ?? '')
const canManageQuota = computed(() => studio.current?.permissions.includes('storage.quotas.manage') ?? false)

const quota = ref<StorageQuotaSummary | null>(null)
const reconciliation = ref<{ dry_run: boolean; missing_objects: unknown[]; expired_sessions: unknown[]; failed_purges: unknown[]; quota_mismatch: unknown; has_issues: boolean } | null>(null)
const limitInput = ref('')
const unlimited = ref(false)
const error = ref('')

async function loadQuota() {
  if (!wsId.value) return
  error.value = ''
  try {
    const q = await assetsApi.getQuota(wsId.value)
    quota.value = q
    unlimited.value = q.is_unlimited
    limitInput.value = q.quota_bytes !== null ? String(q.quota_bytes) : ''
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  }
}

async function saveQuota() {
  error.value = ''
  try {
    quota.value = await assetsApi.updateQuota(wsId.value, {
      quota_bytes: unlimited.value ? null : Number(limitInput.value),
      is_unlimited: unlimited.value,
    })
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  }
}

async function runReconciliation() {
  error.value = ''
  try {
    reconciliation.value = await assetsApi.getReconciliation(wsId.value)
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message || t('assets.loadError')
  }
}

onMounted(() => {
  void loadQuota()
})
</script>

<template>
  <PageContainer>
    <div class="mx-auto max-w-4xl space-y-5 p-6">
      <div class="flex items-center gap-2">
        <HardDrive class="h-5 w-5 text-primary" />
        <h1 class="text-2xl font-semibold">{{ t('assets.storageSettingsTitle') }}</h1>
      </div>

      <div v-if="error" role="alert" class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-2 text-sm text-destructive">
        {{ error }}
      </div>

      <div v-if="quota" class="grid grid-cols-1 gap-4 sm:grid-cols-4">
        <div class="rounded-lg border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">{{ t('assets.quotaLimit') }}</div>
          <div class="mt-1 text-lg font-semibold">{{ quota.is_unlimited ? '∞' : formatBytesIec(quota.quota_bytes) }}</div>
        </div>
        <div class="rounded-lg border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">{{ t('assets.committedBytes') }}</div>
          <div class="mt-1 text-lg font-semibold">{{ formatBytesIec(quota.committed_bytes) }}</div>
        </div>
        <div class="rounded-lg border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">{{ t('assets.reservedBytes') }}</div>
          <div class="mt-1 text-lg font-semibold">{{ formatBytesIec(quota.reserved_bytes) }}</div>
        </div>
        <div class="rounded-lg border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">{{ t('assets.availableBytes') }}</div>
          <div class="mt-1 text-lg font-semibold">{{ quota.is_unlimited ? '∞' : formatBytesIec(quota.available_bytes) }}</div>
        </div>
      </div>

      <div v-if="canManageQuota" class="space-y-3 rounded-lg border border-border bg-card p-4">
        <h2 class="text-sm font-medium">{{ t('assets.updateQuota') }}</h2>
        <div class="flex flex-wrap items-center gap-3">
          <label class="flex items-center gap-2 text-sm">
            <input v-model="unlimited" type="checkbox" />
            {{ t('assets.unlimited') }}
          </label>
          <Input v-if="!unlimited" v-model="limitInput" type="number" min="0" class="w-56" :aria-label="t('assets.updateQuota')" />
          <Button size="sm" @click="saveQuota">{{ t('common.save') }}</Button>
        </div>
      </div>

      <div v-if="quota?.projects?.length" class="rounded-lg border border-border bg-card p-4">
        <h2 class="mb-3 text-sm font-medium">{{ t('assets.projectBreakdown') }}</h2>
        <div class="space-y-2 text-sm">
          <div v-for="proj in quota.projects" :key="proj.project_id" class="flex justify-between border-b border-border/50 pb-1.5">
            <span>{{ proj.title }}</span>
            <span class="font-medium">{{ formatBytesIec(proj.committed_bytes) }}</span>
          </div>
        </div>
      </div>

      <div v-if="canManageQuota" class="space-y-3 rounded-lg border border-border bg-card p-4">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-medium">{{ t('assets.reconciliationTitle') }}</h2>
          <Button variant="outline" size="sm" @click="runReconciliation">
            <RefreshCw class="mr-1.5 h-4 w-4" />{{ t('assets.runDryRun') }}
          </Button>
        </div>
        <div v-if="reconciliation" class="space-y-1 text-sm">
          <Badge :variant="reconciliation.has_issues ? 'destructive' : 'default'">
            {{ reconciliation.has_issues ? t('assets.reconcileIssues') : t('assets.reconcileClean') }}
          </Badge>
          <p class="text-xs text-muted-foreground">
            Missing: {{ reconciliation.missing_objects.length }} · Expired sessions: {{ reconciliation.expired_sessions.length }} · Failed purges: {{ reconciliation.failed_purges.length }}
          </p>
        </div>
      </div>
    </div>
  </PageContainer>
</template>
