<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useWorkspace } from '@/stores/workspace'
import { processingApi } from '../services/processingApi'
import type { ProcessingJobItem, ProcessingOverview, ProcessingStatus } from '../types'
import { formatDerivedBytes, isTerminalStatus, statusBadgeVariant } from '../utils/processingHelpers'

const { t } = useI18n()
const route = useRoute()
const workspaceStore = useWorkspace()

const workspaceId = computed(() => workspaceStore.current?.id || '')
const projectId = computed(() => String(route.params.projectId || ''))

const overview = ref<ProcessingOverview | null>(null)
const jobs = ref<ProcessingJobItem[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const statusFilter = ref<ProcessingStatus | ''>('')
const busyJobId = ref<string | null>(null)
let pollTimer: ReturnType<typeof setInterval> | null = null

async function load() {
  if (!workspaceId.value) return
  loading.value = true
  error.value = null
  try {
    overview.value = await processingApi.overview(workspaceId.value)
    if (projectId.value) {
      const res = await processingApi.listJobs(workspaceId.value, projectId.value, {
        status: statusFilter.value,
        per_page: 50,
      })
      jobs.value = res.data
    }
  } catch {
    error.value = t('processing.loadError')
  } finally {
    loading.value = false
  }
}

async function handleRetry(job: ProcessingJobItem) {
  if (!workspaceId.value || !projectId.value) return
  busyJobId.value = job.id
  try {
    await processingApi.retryJob(workspaceId.value, projectId.value, job.id)
    await load()
  } catch {
    error.value = t('processing.retryError')
  } finally {
    busyJobId.value = null
  }
}

async function handleCancel(job: ProcessingJobItem) {
  if (!workspaceId.value || !projectId.value) return
  busyJobId.value = job.id
  try {
    await processingApi.cancelJob(workspaceId.value, projectId.value, job.id)
    await load()
  } catch {
    error.value = t('processing.cancelError')
  } finally {
    busyJobId.value = null
  }
}

onMounted(async () => {
  await load()
  pollTimer = setInterval(() => {
    if (jobs.value.some((j) => !isTerminalStatus(j.status))) {
      void load()
    }
  }, 8000)
})

onBeforeUnmount(() => {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
})
</script>

<template>
  <section class="space-y-6 p-4 md:p-6">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-semibold tracking-tight text-[var(--text-primary)]">
          {{ t('processing.title') }}
        </h1>
        <p class="text-sm text-[var(--text-muted)]">
          {{ t('processing.subtitle') }}
        </p>
      </div>
      <div class="flex items-center gap-2">
        <select
          v-model="statusFilter"
          class="rounded-md border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-sm text-[var(--text-primary)]"
          :aria-label="t('processing.filterStatus')"
          @change="load"
        >
          <option value="">{{ t('processing.allStatuses') }}</option>
          <option value="queued">{{ t('processing.status.queued') }}</option>
          <option value="running">{{ t('processing.status.running') }}</option>
          <option value="retry_scheduled">{{ t('processing.status.retry_scheduled') }}</option>
          <option value="succeeded">{{ t('processing.status.succeeded') }}</option>
          <option value="failed">{{ t('processing.status.failed') }}</option>
          <option value="cancelled">{{ t('processing.status.cancelled') }}</option>
        </select>
        <button
          type="button"
          class="rounded-md border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-sm font-medium text-[var(--text-primary)] hover:bg-[var(--surface-muted)]"
          @click="load"
        >
          {{ t('common.refresh') }}
        </button>
      </div>
    </header>

    <div v-if="error" role="alert" class="rounded-md border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm text-red-400">
      {{ error }}
    </div>

    <div v-if="overview" class="grid grid-cols-2 gap-3 md:grid-cols-4">
      <div class="rounded-lg border border-[var(--border)] bg-[var(--surface)] p-4">
        <div class="text-xs text-[var(--text-muted)]">{{ t('processing.status.queued') }}</div>
        <div class="mt-1 text-2xl font-semibold text-[var(--text-primary)]">{{ overview.jobs_by_status.queued }}</div>
      </div>
      <div class="rounded-lg border border-[var(--border)] bg-[var(--surface)] p-4">
        <div class="text-xs text-[var(--text-muted)]">{{ t('processing.status.running') }}</div>
        <div class="mt-1 text-2xl font-semibold text-[var(--text-primary)]">{{ overview.jobs_by_status.running }}</div>
      </div>
      <div class="rounded-lg border border-[var(--border)] bg-[var(--surface)] p-4">
        <div class="text-xs text-[var(--text-muted)]">{{ t('processing.status.failed') }}</div>
        <div class="mt-1 text-2xl font-semibold text-[var(--text-primary)]">{{ overview.jobs_by_status.failed }}</div>
      </div>
      <div class="rounded-lg border border-[var(--border)] bg-[var(--surface)] p-4">
        <div class="text-xs text-[var(--text-muted)]">{{ t('processing.derivedStorage') }}</div>
        <div class="mt-1 text-2xl font-semibold text-[var(--text-primary)]">{{ formatDerivedBytes(overview.derived_bytes_total) }}</div>
      </div>
    </div>

    <div class="overflow-x-auto rounded-lg border border-[var(--border)] bg-[var(--surface)]">
      <table class="w-full min-w-[680px] text-left text-sm">
        <thead class="border-b border-[var(--border)] text-xs uppercase text-[var(--text-muted)]">
          <tr>
            <th class="px-4 py-3">{{ t('processing.columns.type') }}</th>
            <th class="px-4 py-3">{{ t('processing.columns.asset') }}</th>
            <th class="px-4 py-3">{{ t('processing.columns.status') }}</th>
            <th class="px-4 py-3">{{ t('processing.columns.attempts') }}</th>
            <th class="px-4 py-3">{{ t('processing.columns.progress') }}</th>
            <th class="px-4 py-3 text-right">{{ t('processing.columns.actions') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--border)]">
          <tr v-if="!loading && jobs.length === 0">
            <td colspan="6" class="px-4 py-8 text-center text-[var(--text-muted)]">
              {{ t('processing.empty') }}
            </td>
          </tr>
          <tr v-for="job in jobs" :key="job.id" class="hover:bg-[var(--surface-muted)]/40">
            <td class="px-4 py-3 font-medium text-[var(--text-primary)]">{{ job.job_type }}</td>
            <td class="px-4 py-3 text-[var(--text-primary)]">
              {{ job.asset?.display_name || job.asset_id }}
              <span v-if="job.asset_version" class="ml-1 text-xs text-[var(--text-muted)]">
                v{{ job.asset_version.version_number }}
              </span>
            </td>
            <td class="px-4 py-3">
              <span
                class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                :class="statusBadgeVariant(job.status) === 'destructive'
                  ? 'bg-red-500/15 text-red-400'
                  : statusBadgeVariant(job.status) === 'default'
                    ? 'bg-emerald-500/15 text-emerald-400'
                    : 'bg-[var(--surface-muted)] text-[var(--text-primary)]'"
              >
                {{ t(`processing.status.${job.status}`) }}
              </span>
            </td>
            <td class="px-4 py-3 tabular-nums text-[var(--text-muted)]">
              {{ job.attempt_count }} / {{ job.max_attempts }}
            </td>
            <td class="px-4 py-3 tabular-nums text-[var(--text-muted)]">
              <span v-if="job.progress_percent !== null">{{ job.progress_percent }}%</span>
              <span v-else>{{ job.status === 'running' ? t('processing.indeterminate') : '—' }}</span>
            </td>
            <td class="px-4 py-3 text-right">
              <div class="inline-flex gap-2">
                <button
                  v-if="job.status === 'failed'"
                  type="button"
                  :disabled="busyJobId === job.id"
                  class="rounded border border-[var(--border)] px-2 py-1 text-xs hover:bg-[var(--surface-muted)] disabled:opacity-50"
                  @click="handleRetry(job)"
                >
                  {{ t('processing.retry') }}
                </button>
                <button
                  v-if="!isTerminalStatus(job.status) && job.status !== 'cancellation_requested'"
                  type="button"
                  :disabled="busyJobId === job.id"
                  class="rounded border border-red-500/40 px-2 py-1 text-xs text-red-400 hover:bg-red-500/10 disabled:opacity-50"
                  @click="handleCancel(job)"
                >
                  {{ t('processing.cancel') }}
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
