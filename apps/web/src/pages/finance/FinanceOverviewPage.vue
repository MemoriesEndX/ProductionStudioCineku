<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Check, Plus, Printer, Wallet } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import {
  financeApi,
  type BudgetCategory,
  type BudgetVersionDetail,
  type BudgetVersionSummary,
  type FinanceSummary,
} from '@/features/finance/services/financeApi'
import { financeStatusVariant, formatMoneyDisplay, utilizationWidth } from '@/features/finance/utils/financeHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t, locale } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('budgets.manage') ?? false)
const canApprove = computed(() => studio.current?.permissions.includes('budgets.approve') ?? false)

const loading = ref(true)
const summary = ref<FinanceSummary | null>(null)
const categories = ref<BudgetCategory[]>([])
const versions = ref<BudgetVersionSummary[]>([])
const activeDetail = ref<BudgetVersionDetail | null>(null)

const newVersionTitle = ref('')
const lineCategory = ref('')
const lineCode = ref('')
const lineDesc = ref('')
const lineQty = ref('1')
const lineCost = ref('')
const toast = ref('')
const errorMsg = ref('')

async function load() {
  loading.value = true
  errorMsg.value = ''
  try {
    // Provision project budget & default categories sequentially to avoid parallel first-load races
    const sum = await financeApi.overview(wsId.value, projectId.value)
    const [cats, vers] = await Promise.all([
      financeApi.categories(wsId.value, projectId.value),
      financeApi.versions(wsId.value, projectId.value),
    ])
    summary.value = sum
    categories.value = cats
    if (!lineCategory.value && cats.length) lineCategory.value = cats[0].id
    versions.value = vers
    const targetId = activeDetail.value?.id || sum.active_version_id || vers[0]?.id
    if (targetId) {
      activeDetail.value = await financeApi.showVersion(wsId.value, projectId.value, targetId)
    } else {
      activeDetail.value = null
    }
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function selectVersion(id: string) {
  activeDetail.value = await financeApi.showVersion(wsId.value, projectId.value, id)
}

async function createVersion() {
  errorMsg.value = ''
  if (!newVersionTitle.value.trim()) return
  const v = await financeApi.createVersion(wsId.value, projectId.value, { title: newVersionTitle.value.trim() })
  newVersionTitle.value = ''
  activeDetail.value = v
  toast.value = t('finance.toasts.versionCreated')
  await load()
}

async function addLine() {
  const cost = String(lineCost.value ?? '').trim()
  const qty = String(lineQty.value ?? '1').trim() || '1'
  if (!activeDetail.value || !lineCategory.value || !lineCode.value.trim() || !lineDesc.value.trim() || !cost) return
  errorMsg.value = ''
  try {
    await financeApi.addLine(wsId.value, projectId.value, activeDetail.value.id, {
      budget_category_id: lineCategory.value,
      cost_code: lineCode.value.trim(),
      description: lineDesc.value.trim(),
      quantity: qty,
      unit_cost: cost,
    })
    lineCode.value = ''
    lineDesc.value = ''
    lineQty.value = '1'
    lineCost.value = ''
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

async function submitVersion() {
  if (!activeDetail.value) return
  errorMsg.value = ''
  try {
    await financeApi.submitVersion(wsId.value, projectId.value, activeDetail.value.id, activeDetail.value.version)
    toast.value = t('finance.toasts.submitted')
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

async function approveVersion() {
  if (!activeDetail.value) return
  errorMsg.value = ''
  try {
    await financeApi.approveVersion(wsId.value, projectId.value, activeDetail.value.id, activeDetail.value.version, 'Approved by owner')
    toast.value = t('finance.toasts.approved')
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

function money(val: string | null | undefined) {
  return formatMoneyDisplay(val, summary.value?.currency || 'IDR', locale.value)
}

function printReport() {
  window.print()
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('finance.overview.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('finance.overview.subtitle') }}</p>
        </div>
        <div class="flex flex-wrap gap-2 print:hidden">
          <RouterLink
            :to="`/w/${wsId}/projects/${projectId}/finance/expenses`"
            class="inline-flex h-9 items-center rounded-md border border-border px-3 text-xs font-medium text-foreground hover:bg-accent"
          >
            {{ t('finance.tabs.expenses') }}
          </RouterLink>
          <Button size="sm" variant="outline" @click="printReport">
            <Printer class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ t('finance.print') }}</span>
          </Button>
        </div>
      </div>

      <div v-if="toast" class="flex items-center justify-between rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300 print:hidden">
        <span class="inline-flex items-center gap-2"><Check class="h-4 w-4" aria-hidden="true" /> {{ toast }}</span>
        <button type="button" class="text-xs underline" @click="toast = ''">{{ t('common.close') }}</button>
      </div>

      <div v-if="errorMsg" class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-2 text-sm text-destructive print:hidden">
        {{ errorMsg }}
      </div>

      <LoadingState v-if="loading && !summary" :label="t('common.loading')" />

      <template v-else-if="summary">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('finance.kpi.approved') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ money(summary.approved_budget) }}</p>
            <p class="text-xs text-muted-foreground">
              {{ summary.active_version_number ? `v${summary.active_version_number}` : t('finance.noBaseline') }}
            </p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('finance.kpi.actual') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ money(summary.actual_expenses) }}</p>
            <p class="text-xs text-muted-foreground">{{ summary.actual_utilization_percent ?? '0.0' }}%</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('finance.kpi.committed') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ money(summary.outstanding_commitments) }}</p>
            <p class="text-xs text-muted-foreground">{{ t('finance.kpi.outstandingOnly') }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('finance.kpi.available') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ money(summary.available_budget) }}</p>
            <p class="text-xs text-muted-foreground">{{ summary.combined_utilization_percent ?? '0.0' }}% {{ t('finance.kpi.utilized') }}</p>
          </Card>
        </div>

        <Card class="space-y-2 p-4">
          <div class="flex items-center justify-between text-xs">
            <span class="font-medium text-foreground">{{ t('finance.kpi.utilization') }}</span>
            <span class="font-mono text-muted-foreground">{{ summary.combined_utilization_percent ?? '0.0' }}%</span>
          </div>
          <div class="h-2.5 w-full overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="Number(summary.combined_utilization_percent || 0)" aria-valuemin="0" aria-valuemax="100" :aria-label="t('finance.kpi.utilization')">
            <div class="h-full bg-primary transition-all" :style="{ width: utilizationWidth(summary.combined_utilization_percent) }" />
          </div>
        </Card>

        <div class="grid gap-6 lg:grid-cols-3">
          <Card class="space-y-3 p-4">
            <h3 class="text-sm font-semibold text-foreground">{{ t('finance.versions.title') }}</h3>
            <div v-if="canManage" class="flex gap-2 print:hidden">
              <Input v-model="newVersionTitle" :placeholder="t('finance.versions.placeholder')" aria-label="Budget version title" />
              <Button size="sm" variant="primary" @click="createVersion">
                <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ t('common.add') }}</span>
              </Button>
            </div>
            <p v-if="!versions.length" class="text-xs text-muted-foreground">
              <Wallet class="mb-1 h-4 w-4 opacity-60" aria-hidden="true" />
              {{ t('finance.versions.empty') }}
            </p>
            <ul v-else class="space-y-1.5">
              <li v-for="v in versions" :key="v.id">
                <button
                  type="button"
                  class="flex w-full items-center justify-between rounded border px-3 py-2 text-left text-xs transition-colors"
                  :class="activeDetail?.id === v.id ? 'border-primary bg-primary/10' : 'border-border hover:bg-accent'"
                  @click="selectVersion(v.id)"
                >
                  <div>
                    <p class="font-medium text-foreground">v{{ v.version_number }} — {{ v.title }}</p>
                    <p class="font-mono text-muted-foreground">{{ money(v.total_amount) }}</p>
                  </div>
                  <Badge :variant="financeStatusVariant(v.status)">{{ v.status }}</Badge>
                </button>
              </li>
            </ul>
          </Card>

          <Card class="space-y-3 p-4 lg:col-span-2">
            <template v-if="activeDetail">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h3 class="text-sm font-semibold text-foreground">v{{ activeDetail.version_number }} — {{ activeDetail.title }}</h3>
                  <p class="font-mono text-xs text-muted-foreground">{{ money(activeDetail.total_amount) }}</p>
                </div>
                <div class="flex items-center gap-2 print:hidden">
                  <Badge :variant="financeStatusVariant(activeDetail.status)">{{ activeDetail.status }}</Badge>
                  <Button v-if="canManage && activeDetail.status === 'draft'" size="sm" variant="secondary" @click="submitVersion">
                    {{ t('finance.actions.submit') }}
                  </Button>
                  <Button v-if="canApprove && activeDetail.status === 'submitted'" size="sm" variant="primary" @click="approveVersion">
                    {{ t('finance.actions.approve') }}
                  </Button>
                </div>
              </div>

              <div v-if="canManage && activeDetail.status === 'draft'" class="grid gap-2 sm:grid-cols-5 print:hidden">
                <select v-model="lineCategory" aria-label="Budget category" class="h-10 rounded-md border border-border bg-background px-2 text-xs text-foreground">
                  <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.code }} — {{ c.name }}</option>
                </select>
                <Input v-model="lineCode" placeholder="Code (CAM-01)" aria-label="Cost code" />
                <Input v-model="lineDesc" placeholder="Description" aria-label="Line description" />
                <Input v-model="lineCost" type="text" inputmode="decimal" placeholder="Unit cost" aria-label="Unit cost" />
                <Button size="sm" variant="outline" @click="addLine">{{ t('common.add') }}</Button>
              </div>

              <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                  <thead class="border-b border-border text-muted-foreground">
                    <tr>
                      <th class="py-2 pr-2">{{ t('finance.table.code') }}</th>
                      <th class="py-2 pr-2">{{ t('finance.table.description') }}</th>
                      <th class="py-2 pr-2 text-right">{{ t('finance.table.qty') }}</th>
                      <th class="py-2 text-right">{{ t('finance.table.amount') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="l in activeDetail.lines" :key="l.id" class="border-b border-border/60">
                      <td class="py-2 pr-2 font-mono text-foreground">{{ l.cost_code }}</td>
                      <td class="py-2 pr-2 text-foreground">{{ l.description }}</td>
                      <td class="py-2 pr-2 text-right font-mono text-muted-foreground">{{ l.quantity }}</td>
                      <td class="py-2 text-right font-mono font-medium text-foreground">{{ money(l.estimated_amount) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
            <p v-else class="text-sm text-muted-foreground">{{ t('finance.versions.empty') }}</p>
          </Card>
        </div>
      </template>
    </div>
  </ProjectShellLayout>
</template>