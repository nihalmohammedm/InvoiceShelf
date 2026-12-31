import { client } from '../client'
import { API } from '../endpoints'
import type { Agreement, AgreementStatus, AgreementTemplate } from '@/scripts/types/domain/agreement'
import type {
  ApiResponse,
  DeletePayload,
  ListParams,
  PaginatedResponse,
} from '@/scripts/types/api'

export interface AgreementListParams extends ListParams {
  customer_id?: number | string
  project_id?: number
  status?: AgreementStatus | ''
}

export interface AgreementPayload {
  title: string
  customer_id: number | null
  project_id?: number | null
  estimate_id?: number | null
  /** Used when the project has no timeline of its own. */
  duration_days?: number | null
  template_id?: number | null
  /** Left out on an update to keep the text there is. */
  body?: string
  start_date: string | null
  end_date?: string | null
  value?: number | null
  currency_id?: number | null
}

export interface AgreementSendPayload {
  /** Defaults to the customer's email address. */
  to?: string | null
  subject?: string | null
  body?: string | null
}

export interface AgreementTemplatePayload {
  name: string
  body: string
}

export interface AgreementListResponse extends PaginatedResponse<Agreement> {
  meta: PaginatedResponse<Agreement>['meta'] & { placeholders: string[] }
}

export const agreementService = {
  async list(params?: AgreementListParams): Promise<AgreementListResponse> {
    const { data } = await client.get(API.AGREEMENTS, { params })
    return data
  },

  async get(id: number): Promise<ApiResponse<Agreement>> {
    const { data } = await client.get(`${API.AGREEMENTS}/${id}`)
    return data
  },

  async create(payload: AgreementPayload): Promise<ApiResponse<Agreement>> {
    const { data } = await client.post(API.AGREEMENTS, payload)
    return data
  },

  async update(id: number, payload: AgreementPayload): Promise<ApiResponse<Agreement>> {
    const { data } = await client.put(`${API.AGREEMENTS}/${id}`, payload)
    return data
  },

  async send(id: number, payload?: AgreementSendPayload): Promise<ApiResponse<Agreement>> {
    const { data } = await client.post(`${API.AGREEMENTS}/${id}/send`, payload ?? {})
    return data
  },

  async terminate(id: number): Promise<ApiResponse<Agreement>> {
    const { data } = await client.post(`${API.AGREEMENTS}/${id}/terminate`)
    return data
  },

  async delete(payload: DeletePayload): Promise<{ success: boolean }> {
    const { data } = await client.post(API.AGREEMENTS_DELETE, payload)
    return data
  },

  async listTemplates(): Promise<PaginatedResponse<AgreementTemplate>> {
    const { data } = await client.get(API.AGREEMENT_TEMPLATES, { params: { limit: 'all' } })
    return data
  },

  async createTemplate(payload: AgreementTemplatePayload): Promise<ApiResponse<AgreementTemplate>> {
    const { data } = await client.post(API.AGREEMENT_TEMPLATES, payload)
    return data
  },

  async updateTemplate(
    id: number,
    payload: AgreementTemplatePayload
  ): Promise<ApiResponse<AgreementTemplate>> {
    const { data } = await client.put(`${API.AGREEMENT_TEMPLATES}/${id}`, payload)
    return data
  },

  async installStarterTemplates(): Promise<{ success: boolean; added: number }> {
    const { data } = await client.post(`${API.AGREEMENT_TEMPLATES}/install-starters`)
    return data
  },

  async deleteTemplate(id: number): Promise<{ success: boolean }> {
    const { data } = await client.delete(`${API.AGREEMENT_TEMPLATES}/${id}`)
    return data
  },
}
