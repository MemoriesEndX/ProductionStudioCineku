export type CrewClassification = 'internal' | 'external'
export type AssignmentStatus =
  | 'proposed'
  | 'contacted'
  | 'pending_confirmation'
  | 'confirmed'
  | 'declined'
  | 'in_progress'
  | 'completed'
  | 'cancelled'
export type AvailabilityStatus = 'available' | 'tentative' | 'unavailable'
export type RateUnit = 'hour' | 'day' | 'week' | 'project'
export type ContractStatus =
  | 'draft'
  | 'sent'
  | 'under_review'
  | 'signed'
  | 'expired'
  | 'terminated'
  | 'cancelled'

export interface Department {
  id: string
  name: string
  code: string | null
  description: string | null
  color: string
  sort_order: number
  is_template: boolean
  positions_count?: number
  archived_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewPosition {
  id: string
  department_id: string
  name: string
  code: string | null
  description: string | null
  is_template: boolean
  department?: { id: string; name: string; color: string } | null
  archived_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewProfile {
  id: string
  classification: CrewClassification
  workspace_member_id: string | null
  display_name: string
  professional_name: string | null
  bio: string | null
  primary_department_id: string | null
  primary_position_id: string | null
  skills: string[]
  experience_summary: string | null
  location: string | null
  portfolio_url: string | null
  website_url: string | null
  can_view_contacts: boolean
  professional_email?: string | null
  phone?: string | null
  internal_notes?: string | null
  primary_department?: Department | null
  primary_position?: CrewPosition | null
  workspace_member?: {
    id: string
    user_id: number
    status: string
    name: string | null
  } | null
  assignments_count?: number
  assignments?: CrewAssignment[]
  archived_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewAssignment {
  id: string
  project_id: string
  crew_profile_id: string
  department_id: string
  crew_position_id: string
  status: AssignmentStatus
  is_department_head: boolean
  start_date: string | null
  end_date: string | null
  actual_start_date: string | null
  actual_end_date: string | null
  responsibilities: string | null
  notes: string | null
  can_view_rates: boolean
  negotiated_rate?: string | null
  rate_currency?: string | null
  rate_unit?: RateUnit | null
  crew_profile?: CrewProfile | null
  department?: Department | null
  position?: CrewPosition | null
  project?: { id: string; title: string; project_code: string } | null
  cancelled_at: string | null
  cancellation_reason: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewAvailability {
  id: string
  crew_profile_id: string
  project_id: string | null
  start_date: string
  end_date: string
  status: AvailabilityStatus
  reason: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewConflict {
  type: 'unavailable' | 'confirmed_assignment' | 'tentative_assignment'
  blocking: boolean
  start_date: string
  end_date: string
  status?: string
  reason?: string | null
  project_title?: string
  position_name?: string | null
}

export interface CrewRate {
  id: string
  crew_profile_id: string
  crew_position_id: string | null
  amount: string
  currency: string
  rate_unit: RateUnit
  effective_from: string
  effective_until: string | null
  notes: string | null
  position?: { id: string; name: string } | null
  archived_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewContract {
  id: string
  project_id: string
  crew_assignment_id: string
  reference_number: string
  title: string
  status: ContractStatus
  effective_date: string | null
  expiration_date: string | null
  signed_date: string | null
  agreed_amount?: string | null
  currency?: string | null
  rate_unit?: RateUnit | null
  notes: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrewSummary {
  active_crew_count: number
  internal_count: number
  external_count: number
  department_count: number
}

export interface CrewMemberCandidate {
  workspace_member_id: string
  user_id: number
  name: string | null
  email: string | null
}

export interface CrewListFilters {
  search?: string
  department_id?: string
  position_id?: string
  classification?: CrewClassification | ''
  archived?: boolean
  sort?: 'display_name' | 'created_at' | 'updated_at'
  direction?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}
