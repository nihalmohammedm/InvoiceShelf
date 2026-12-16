import { defineStore } from 'pinia'
import { ref } from 'vue'
import { agreementService } from '../../../api/services/agreement.service'
import type {
  AgreementListParams,
  AgreementPayload,
  AgreementSendPayload,
} from '../../../api/services/agreement.service'
import { useNotificationStore } from '../../../stores/notification.store'
import { reportApiError } from '../../../utils/api-feedback'
import type { Agreement } from '../../../types/domain/agreement'
import type { ApiResponse, DeletePayload, PaginatedResponse } from '../../../types/api'

export const useAgreementStore = defineStore('agreement', () => {
  const agreements = ref<Agreement[]>([])
  const totalAgreements = ref<number>(0)
  const placeholders = ref<string[]>([])
  const selectedAgreements = ref<number[]>([])
  const selectAllField = ref<boolean>(false)

  function notify(message: string): void {
    useNotificationStore().showNotification({ type: 'success', message })
  }

  async function fetchAgreements(params?: AgreementListParams): Promise<PaginatedResponse<Agreement>> {
    try {
      const response = await agreementService.list(params)
      agreements.value = response.data
      totalAgreements.value = response.meta.total
      placeholders.value = response.meta.placeholders ?? []
      return response
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  async function fetchAgreement(id: number): Promise<ApiResponse<Agreement>> {
    try {
      return await agreementService.get(id)
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  async function addAgreement(payload: AgreementPayload): Promise<ApiResponse<Agreement>> {
    try {
      const response = await agreementService.create(payload)
      notify('agreements.created_message')
      return response
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  async function updateAgreement(id: number, payload: AgreementPayload): Promise<ApiResponse<Agreement>> {
    try {
      const response = await agreementService.update(id, payload)
      notify('agreements.updated_message')
      return response
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  async function sendAgreement(id: number, payload?: AgreementSendPayload): Promise<ApiResponse<Agreement>> {
    try {
      const response = await agreementService.send(id, payload)
      notify('agreements.sent_message')
      return response
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  async function terminateAgreement(id: number): Promise<ApiResponse<Agreement>> {
    try {
      const response = await agreementService.terminate(id)
      const { customer_notified: notified, customer_should_be_notified: shouldTell } = response as unknown as {
        customer_notified?: string | null
        customer_should_be_notified?: boolean
      }

      if (notified === 'whatsapp' || notified === 'email') {
        notify(`agreements.terminated_notified_${notified}`)
      } else {
        notify(shouldTell ? 'agreements.terminated_not_notified' : 'agreements.terminated_message')
      }
      return response
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  async function deleteAgreements(payload: DeletePayload): Promise<{ success: boolean }> {
    try {
      const response = await agreementService.delete(payload)
      agreements.value = agreements.value.filter((a) => !payload.ids.includes(a.id))
      selectedAgreements.value = []
      selectAllField.value = false
      notify('agreements.deleted_message')
      return response
    } catch (err: unknown) {
      reportApiError(err)
      throw err
    }
  }

  function selectAgreements(data: number[]): void {
    selectedAgreements.value = data
    selectAllField.value = data.length === agreements.value.length
  }

  function selectAllAgreements(): void {
    if (selectedAgreements.value.length === agreements.value.length) {
      selectedAgreements.value = []
      selectAllField.value = false
    } else {
      selectedAgreements.value = agreements.value.map((a) => a.id)
      selectAllField.value = true
    }
  }

  return {
    agreements,
    totalAgreements,
    placeholders,
    selectedAgreements,
    selectAllField,
    fetchAgreements,
    fetchAgreement,
    addAgreement,
    updateAgreement,
    sendAgreement,
    terminateAgreement,
    deleteAgreements,
    selectAgreements,
    selectAllAgreements,
  }
})
