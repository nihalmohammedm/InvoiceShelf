import { client } from '../client'
import { API } from '../endpoints'
import type { TimeEntry, TimeEntryListMeta } from '@/scripts/types/domain/time-entry'
import type { ApiResponse, DeletePayload, ListParams } from '@/scripts/types/api'

export interface TimeEntryListParams extends ListParams {
  project_id?: number | string
  user_id?: number | string
  from_date?: string
  to_date?: string
  billable?: 0 | 1 | ''
  billed?: 0 | 1 | ''
  /** Entries no live invoice bills, plus the ones this invoice bills (0 for a new invoice). */
  available_for_invoice?: number
}

export interface TimeEntryListResponse {
  data: TimeEntry[]
  meta: TimeEntryListMeta
}

export interface TimeEntryPayload {
  project_id: number | null
  entry_date: string
  minutes: number
  note?: string | null
  billable?: boolean
  hourly_rate?: number | null
}

export const timeEntryService = {
  async list(params?: TimeEntryListParams): Promise<TimeEntryListResponse> {
    const { data } = await client.get(API.TIME_ENTRIES, { params })
    return data
  },

  async create(payload: TimeEntryPayload): Promise<ApiResponse<TimeEntry>> {
    const { data } = await client.post(API.TIME_ENTRIES, payload)
    return data
  },

  async update(id: number, payload: TimeEntryPayload): Promise<ApiResponse<TimeEntry>> {
    const { data } = await client.put(`${API.TIME_ENTRIES}/${id}`, payload)
    return data
  },

  async delete(payload: DeletePayload): Promise<{ success: boolean }> {
    const { data } = await client.post(API.TIME_ENTRIES_DELETE, payload)
    return data
  },
}
