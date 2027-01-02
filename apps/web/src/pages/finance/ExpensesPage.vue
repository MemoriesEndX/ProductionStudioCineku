<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Check } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import {
  financeApi,
  type BudgetCategory,
  type CommitmentItem,
  type ExpenseItem,
  type PettyCashFund,
} from '@/features/finance/services/financeApi'
import { financeStatusVariant, formatMoneyDisplay } from '@/features/finance/utils/financeHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t, locale } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canCreateExp = computed(() => studio.current?.permissions.includes('expenses.create') ?? false)
const canApproveExp = computed(() => studio.current?.permissions.includes('expenses.approve') ?? false)
const canRecognizeExp = computed(() => studio.current?.permissions.includes('expenses.recognize') ?? false)
const canCommit = computed(() => studio.current?.permissions.includes('commitments.manage') ?? false)
const canPetty = computed(() => studio.current?.permissions.includes('petty_cash.manage') ?? false)

const loading = ref(true)
const categories = ref<BudgetCategory[]>([])
const commitments = ref<CommitmentItem[]>([])
const expenses = ref<ExpenseItem[]>([])
const funds = ref<PettyCashFund[]>([])

const expCat = ref('')
const expDesc = ref('')
const expAmount = ref('')
const expDate = ref(new Date().toISOString().slice(0, 10))
const commDesc = ref('')
const commAmount = ref('')
const fundName = ref('')
const fundCode = ref('PC-MAIN')
const fundOpening = ref('')
const toast = ref('')
const errorMsg = ref('')

async function load() {
  loading.value = true
  errorMsg.value = ''
  try {
    const cats = await financeApi.categories(wsId.value, projectId.value)
    const [comms, exps, pcs] = await Promise.all([
      financeApi.commitments(wsId.value, projectId.value),
      financeApi.expenses(wsId.value, projectId.value),
      financeApi.pettyCash(wsId.value, projectId.value),
    ])
    categories.value = cats
    if (!expCat.value && cats.length) expCat.value = cats[0].id
    commitments.value = comms
    expenses.value = exps
    funds.value = pcs
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

function money(val: string | null | undefined) {
  return formatMoneyDisplay(val, 'IDR', locale.value)
}

async function addCommitment() {
  const amt = String(commAmount.value ?? '').trim()
  if (!expCat.value || !commDesc.value.trim() || !amt) return
  errorMsg.value = ''
  try {
    await financeApi.createCommitment(wsId.value, projectId.value, {
      budget_category_id: expCat.value,
      description: commDesc.value.trim(),
      amount: amt,
    })
    commDesc.value = ''
    commAmount.value = ''
    toast.value = t('finance.toasts.commitmentCreated')
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

async function addExpense() {
  const amt = String(expAmount.value ?? '').trim()
  if (!expCat.value || !expDesc.value.trim() || !amt) return
  errorMsg.value = ''
  try {
    await financeApi.createExpense(wsId.value, projectId.value, {
      budget_category_id: expCat.value,
      expense_date: expDate.value,
      description: expDesc.value.trim(),
      amount: amt,
    })
    expDesc.value = ''
    expAmount.value = ''
    toast.value = t('finance.toasts.expenseCreated')
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

async function submitExp(e: ExpenseItem) {
  errorMsg.value = ''
  await financeApi.submitExpense(wsId.value, projectId.value, e.id, e.version)
  await load()
}

async function approveExp(e: ExpenseItem) {
  errorMsg.value = ''
  try {
    await financeApi.approveExpense(wsId.value, projectId.value, e.id, e.version, 'Approved by owner')
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

async function recognizeExp(e: ExpenseItem) {
  errorMsg.value = ''
  try {
    await financeApi.recognizeExpense(wsId.value, projectId.value, e.id, e.version)
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}

async function openFund() {
  const opening = String(fundOpening.value ?? '').trim()
  if (!fundName.value.trim() || !opening) return
  errorMsg.value = ''
  try {
    await financeApi.createFund(wsId.value, projectId.value, {
      name: fundName.value.trim(),
      code: fundCode.value.trim() || 'PC-MAIN',
      opening_balance: opening,
    })
    fundName.value = ''
    fundOpening.value = ''
    toast.value = t('finance.toasts.fundCreated')
    await load()
  } catch (err: unknown) {
    errorMsg.value = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || t('common.error')
  }
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('finance.expenses.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('finance.expenses.subtitle') }}</p>
        </div>
        <RouterLink
          :to="`/w/${wsId}/projects/${projectId}/finance`"
          class="inline-flex h-9 items-center rounded-md border border-border px-3 text-xs font-medium text-foreground hover:bg-accent"
        >
          {{ t('finance.tabs.overview') }}
        </RouterLink>
      </div>

      <div v-if="toast" class="flex items-center justify-between rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300">
        <span class="inline-flex items-center gap-2"><Check class="h-4 w-4" aria-hidden="true" /> {{ toast }}</span>
        <button type="button" class="text-xs underline" @click="toast = ''">{{ t('common.close') }}</button>
      </div>
      <div v-if="errorMsg" class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-2 text-sm text-destructive">
        {{ errorMsg }}
      </div>

      <LoadingState v-if="loading && !categories.length" :label="t('common.loading')" />

      <div v-else class="grid gap-6 lg:grid-cols-2">
        <!-- Commitments -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('finance.commitments.title') }}</h3>
          <div v-if="canCommit" class="flex flex-wrap gap-2">
            <Input v-model="commDesc" placeholder="Description" aria-label="Commitment description" class="flex-1" />
            <Input v-model="commAmount" type="text" inputmode="decimal" placeholder="Amount" aria-label="Commitment amount" class="w-36" />
            <Button size="sm" variant="secondary" @click="addCommitment">{{ t('common.add') }}</Button>
          </div>
          <ul class="space-y-1.5 text-xs">
            <li v-for="c in commitments" :key="c.id" class="flex items-center justify-between rounded border border-border px-3 py-2">
              <div>
                <p class="font-medium text-foreground">{{ c.commitment_number }} — {{ c.description }}</p>
                <p class="font-mono text-muted-foreground">{{ money(c.outstanding_amount) }} / {{ money(c.original_amount) }}</p>
              </div>
              <Badge :variant="financeStatusVariant(c.status)">{{ c.status }}</Badge>
            </li>
          </ul>
        </Card>

        <!-- Petty Cash -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('finance.pettyCash.title') }}</h3>
          <div v-if="canPetty" class="flex flex-wrap gap-2">
            <Input v-model="fundName" placeholder="Fund name" aria-label="Petty cash fund name" class="flex-1" />
            <Input v-model="fundOpening" type="text" inputmode="decimal" placeholder="Opening" aria-label="Opening balance" class="w-36" />
            <Button size="sm" variant="secondary" @click="openFund">{{ t('common.add') }}</Button>
          </div>
          <ul class="space-y-1.5 text-xs">
            <li v-for="f in funds" :key="f.id" class="flex items-center justify-between rounded border border-border px-3 py-2">
              <div>
                <p class="font-medium text-foreground">{{ f.code }} — {{ f.name }}</p>
                <p class="font-mono text-muted-foreground">{{ money(f.current_balance) }}</p>
              </div>
              <Badge :variant="financeStatusVariant(f.status)">{{ f.status }}</Badge>
            </li>
          </ul>
        </Card>

        <!-- Expense Requests -->
        <Card class="space-y-3 p-4 lg:col-span-2">
          <h3 class="text-sm font-semibold text-foreground">{{ t('finance.expenses.requests') }}</h3>
          <div v-if="canCreateExp" class="grid gap-2 sm:grid-cols-5">
            <select v-model="expCat" aria-label="Expense category" class="h-10 rounded-md border border-border bg-background px-2 text-xs text-foreground">
              <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.code }} — {{ c.name }}</option>
            </select>
            <Input v-model="expDate" type="date" aria-label="Expense date" />
            <Input v-model="expDesc" placeholder="Description" aria-label="Expense description" />
            <Input v-model="expAmount" type="text" inputmode="decimal" placeholder="Amount" aria-label="Expense amount" />
            <Button size="sm" variant="primary" @click="addExpense">{{ t('common.add') }}</Button>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead class="border-b border-border text-muted-foreground">
                <tr>
                  <th class="py-2 pr-2">#</th>
                  <th class="py-2 pr-2">{{ t('finance.table.description') }}</th>
                  <th class="py-2 pr-2 text-right">{{ t('finance.table.amount') }}</th>
                  <th class="py-2 pr-2">Status</th>
                  <th class="py-2 text-right">{{ t('finance.table.actions') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="e in expenses" :key="e.id" class="border-b border-border/60">
                  <td class="py-2 pr-2 font-mono text-foreground">{{ e.expense_number }}</td>
                  <td class="py-2 pr-2 text-foreground">{{ e.description }}</td>
                  <td class="py-2 pr-2 text-right font-mono font-medium text-foreground">{{ money(e.amount) }}</td>
                  <td class="py-2 pr-2"><Badge :variant="financeStatusVariant(e.status)">{{ e.status }}</Badge></td>
                  <td class="py-2 text-right">
                    <div class="flex justify-end gap-1">
                      <Button v-if="canCreateExp && e.status === 'draft'" size="sm" variant="outline" @click="submitExp(e)">{{ t('finance.actions.submit') }}</Button>
                      <Button v-if="canApproveExp && e.status === 'submitted'" size="sm" variant="secondary" @click="approveExp(e)">{{ t('finance.actions.approve') }}</Button>
                      <Button v-if="canRecognizeExp && e.status === 'approved'" size="sm" variant="primary" @click="recognizeExp(e)">{{ t('finance.actions.recognize') }}</Button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>