import { defineStore } from 'pinia'
import { ref } from 'vue'
import { timeEntryService } from '../../../api/services/time-entry.service'
import type {
  TimeEntryListParams,
  TimeEntryListResponse,
  TimeEntryPayload,
} from '../../../api/services/time-entry.service'
import { useNotificationStore } from '../../../stores/notification.store'
import { handleApiError } from '../../../utils/error-handling'
import type { TimeEntry } from '../../../types/domain/time-entry'
import type { ApiResponse, DeletePayload } from '../../../types/api'

export const useTimeEntryStore = defineStore('time-entry', () => {
  const entries = ref<TimeEntry[]>([])
  const totalEntries = ref<number>(0)
  const totalMinutes = ref<number>(0)
  const billableMinutes = ref<number>(0)

  function notify(message: string): void {
    useNotificationStore().showNotification({ type: 'success', message })
  }

  async function fetchEntries(params?: TimeEntryListParams): Promise<TimeEntryListResponse> {
    try {
      const response = await timeEntryService.list(params)
      entries.value = response.data
      totalEntries.value = response.meta.total
      totalMinutes.value = response.meta.total_minutes
      billableMinutes.value = response.meta.billable_minutes
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function addEntry(payload: TimeEntryPayload): Promise<ApiResponse<TimeEntry>> {
    try {
      const response = await timeEntryService.create(payload)
      notify('time_entries.created_message')
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function updateEntry(id: number, payload: TimeEntryPayload): Promise<ApiResponse<TimeEntry>> {
    try {
      const response = await timeEntryService.update(id, payload)
      notify('time_entries.updated_message')
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function deleteEntries(payload: DeletePayload): Promise<{ success: boolean }> {
    try {
      const response = await timeEntryService.delete(payload)
      notify('time_entries.deleted_message')
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  return {
    entries,
    totalEntries,
    totalMinutes,
    billableMinutes,
    fetchEntries,
    addEntry,
    updateEntry,
    deleteEntries,
  }
})
