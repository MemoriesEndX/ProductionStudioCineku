import { api } from '@/services/api'

export interface FinanceSummary {
  budget_id: string
  active_version_id: string | null
  active_version_number: number | null
  currency: string
  approved_budget: string
  actual_expenses: string
  gross_recognized_expenses: string
  total_reversals: string
  outstanding_commitments: string
  additional_approved_reservations: string
  pending_submitted_requests: string
  available_budget: string
  actual_utilization_percent: string | null
  combined_utilization_percent: string | null
}

export interface BudgetCategory {
  id: string
  code: string
  name: string
  sort_order: number
}

export interface BudgetVersionSummary {
  id: string
  version_number: number
  title: string
  status: string
  currency: string
  total_amount: string
  amendment_reason: string | null
  rejection_reason: string | null
  version: number
  lines_count?: number
}

export interface BudgetLineItem {
  id: string
  logical_key: string
  cost_code: string
  description: string
  unit: string
  quantity: string
  unit_cost: string
  estimated_amount: string
  category?: { id: string; code: string; name: string }
}

export interface BudgetVersionDetail extends BudgetVersionSummary {
  lines: BudgetLineItem[]
}

export interface CommitmentItem {
  id: string
  commitment_number: string
  description: string
  vendor_name: string | null
  currency: string
  original_amount: string
  consumed_amount: string
  released_amount: string
  outstanding_amount: string
  status: string
  category?: { id: string; code: string; name: string }
}

export interface ExpenseItem {
  id: string
  expense_number: string
  expense_date: string
  description: string
  currency: string
  amount: string
  status: string
  version: number
  commitment_id: string | null
  category?: { id: string; code: string; name: string }
  commitment?: { id: string; commitment_number: string; status: string } | null
  reversals?: { id: string; amount: string; reason: string }[]
}

export interface PettyCashFund {
  id: string
  name: string
  code: string
  currency: string
  opening_balance: string
  current_balance: string
  status: string
  transactions: {
    id: string
    transaction_number: string
    transaction_type: string
    amount: string
    balance_after: string
    description: string
    occurred_at: string
  }[]
}

export const financeApi = {
  async overview(ws: string, pid: string): Promise<FinanceSummary> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/finance/overview`)
    return data.data
  },
  async categories(ws: string, pid: string): Promise<BudgetCategory[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/budget-categories`)
    return data.data
  },
  async versions(ws: string, pid: string): Promise<BudgetVersionSummary[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/budget-versions`)
    return data.data
  },
  async showVersion(ws: string, pid: string, versionId: string): Promise<BudgetVersionDetail> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/budget-versions/${versionId}`)
    return data.data
  },
  async createVersion(ws: string, pid: string, payload: { title: string; amendment_reason?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/budget-versions`, payload)
    return data.data
  },
  async amendVersion(ws: string, pid: string, sourceVersionId: string, payload: { title?: string; amendment_reason: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/budget-versions/${sourceVersionId}/amend`, payload)
    return data.data
  },
  async addLine(ws: string, pid: string, versionId: string, payload: { budget_category_id: string; cost_code: string; description: string; unit?: string; quantity: string; unit_cost: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/budget-versions/${versionId}/lines`, payload)
    return data.data
  },
  async submitVersion(ws: string, pid: string, versionId: string, expectedVersion: number) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/budget-versions/${versionId}/submit`, { expected_version: expectedVersion })
    return data.data
  },
  async approveVersion(ws: string, pid: string, versionId: string, expectedVersion: number, selfApprovalReason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/budget-versions/${versionId}/approve`, {
      expected_version: expectedVersion,
      self_approval_reason: selfApprovalReason,
    })
    return data.data
  },
  async rejectVersion(ws: string, pid: string, versionId: string, expectedVersion: number, reason: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/budget-versions/${versionId}/reject`, {
      expected_version: expectedVersion,
      reason,
    })
    return data.data
  },
  async commitments(ws: string, pid: string): Promise<CommitmentItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/commitments`)
    return data.data
  },
  async createCommitment(ws: string, pid: string, payload: { budget_category_id: string; description: string; vendor_name?: string; amount: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/commitments`, payload)
    return data.data
  },
  async releaseCommitment(ws: string, pid: string, commitmentId: string, amount: string, reason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/commitments/${commitmentId}/release`, { amount, reason })
    return data.data
  },
  async expenses(ws: string, pid: string): Promise<ExpenseItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/expenses`)
    return data.data.data ?? data.data
  },
  async createExpense(ws: string, pid: string, payload: { budget_category_id: string; expense_date: string; description: string; amount: string; commitment_id?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/expenses`, payload)
    return data.data
  },
  async submitExpense(ws: string, pid: string, expenseId: string, expectedVersion: number) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/expenses/${expenseId}/submit`, { expected_version: expectedVersion })
    return data.data
  },
  async approveExpense(ws: string, pid: string, expenseId: string, expectedVersion: number, selfApprovalReason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/expenses/${expenseId}/approve`, {
      expected_version: expectedVersion,
      self_approval_reason: selfApprovalReason,
    })
    return data.data
  },
  async recognizeExpense(ws: string, pid: string, expenseId: string, expectedVersion: number, settlementReference?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/expenses/${expenseId}/recognize`, {
      expected_version: expectedVersion,
      settlement_reference: settlementReference,
    })
    return data.data
  },
  async reverseExpense(ws: string, pid: string, expenseId: string, amount: string, reason: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/expenses/${expenseId}/reverse`, { amount, reason })
    return data.data
  },
  async pettyCash(ws: string, pid: string): Promise<PettyCashFund[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/petty-cash`)
    return data.data
  },
  async createFund(ws: string, pid: string, payload: { name: string; code: string; opening_balance: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/petty-cash`, payload)
    return data.data
  },
  async recordPettyTx(ws: string, pid: string, fundId: string, payload: { transaction_type: string; amount: string; description: string; expense_request_id?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/petty-cash/${fundId}/transactions`, payload)
    return data.data
  },
  async reconcileFund(ws: string, pid: string, fundId: string, notes?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/petty-cash/${fundId}/reconcile`, { notes })
    return data.data
  },
}