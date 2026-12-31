import type { Currency } from './currency'
import type { Customer } from './customer'
import type { Unit } from './item'

export type ProjectBillingType = 'hourly' | 'fixed' | 'retainer'
export type ProjectStatus = 'active' | 'on_hold' | 'completed'

export interface ProjectSummary {
  invoice_count: number
  billed: number
  paid: number
  due: number
  /** Null when the project has no budget. */
  budget_remaining: number | null
  logged_minutes: number
  unbilled_minutes: number
  /** Billable, not yet billed time at each entry's own rate, in the project's currency. */
  unbilled_amount: number
}

export interface ProjectMilestone {
  id?: number
  name: string
  description: string | null
  /** Expected time, in days. */
  duration_days: number | null
  /** Working hours, for the budget. */
  estimated_hours?: number | null
}

export interface Project {
  id: number
  name: string
  description: string | null
  customer_id: number
  billing_type: ProjectBillingType
  /** Hourly rate, fixed fee or retainer amount, in minor units. */
  rate: number | null
  currency_id: number | null
  unit_id: number | null
  /** In the company's base currency, minor units. */
  budget_amount: number | null
  /** What the budget was worked out from; money in the project's currency, minor units. */
  budget_hours: number | null
  budget_hourly_rate: number | null
  budget_costs: number | null
  budget_buffer_percent: number | null
  budget_periods: number | null
  budget_exchange_rate: number | null
  /** Terms for the agreement: hours, percentages, and hourly rates in minor units. */
  daily_hour_limit: number | null
  rush_fee_percent: number | null
  out_of_scope_rate: number | null
  minimum_hours: number | null
  weekend_rate: number | null
  late_fee_percent: number | null
  status: ProjectStatus
  start_date: string | null
  end_date: string | null
  estimate_id: number | null
  /** The stages added up, or the time between the dates without stages. */
  duration_days?: number | null
  /** The stages' hours added up, or the project's own without stages. */
  estimated_hours?: number | null
  milestones?: ProjectMilestone[]
  estimate?: { id: number; estimate_number: string; total: number; consumables_total: number } | null
  company_id: number
  creator_id: number | null
  created_at: string
  customer?: Customer
  currency?: Currency
  unit?: Unit
}
