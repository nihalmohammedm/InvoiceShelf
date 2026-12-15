export interface TimeEntry {
  id: number
  project_id: number
  user_id: number
  /** YYYY-MM-DD */
  entry_date: string
  minutes: number
  note: string | null
  billable: boolean
  /** Minor units of the project's currency; null when the project has no hourly rate. */
  hourly_rate: number | null
  /** The minutes at the stored rate, in minor units; null without a rate. */
  amount: number | null
  /** The live invoice billing this entry, if any. */
  invoice_id: number | null
  billed: boolean
  project?: { id: number; name: string; customer_id: number; currency_id: number | null }
  user?: { id: number; name: string }
  invoice?: { id: number; invoice_number: string } | null
}

export interface TimeEntryListMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  total_minutes: number
  billable_minutes: number
}
