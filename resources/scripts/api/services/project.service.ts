import { client } from '../client'
import { API } from '../endpoints'
import type {
  Project,
  ProjectBillingType,
  ProjectMilestone,
  ProjectStatus,
  ProjectSummary,
} from '@/scripts/types/domain/project'
import type {
  ApiResponse,
  DeletePayload,
  ListParams,
  PaginatedResponse,
} from '@/scripts/types/api'

export interface ProjectListParams extends ListParams {
  customer_id?: number | string
  status?: ProjectStatus | ''
  billing_type?: ProjectBillingType | ''
  estimate_id?: number
}

export interface ProjectPayload {
  name: string
  description?: string | null
  customer_id: number | null
  billing_type: ProjectBillingType
  rate?: number | null
  currency_id?: number | null
  unit_id?: number | null
  budget_amount?: number | null
  budget_hours?: number | null
  budget_hourly_rate?: number | null
  budget_costs?: number | null
  budget_buffer_percent?: number | null
  budget_periods?: number | null
  budget_exchange_rate?: number | null
  daily_hour_limit?: number | null
  rush_fee_percent?: number | null
  out_of_scope_rate?: number | null
  minimum_hours?: number | null
  weekend_rate?: number | null
  late_fee_percent?: number | null
  status?: ProjectStatus
  start_date?: string | null
  end_date?: string | null
  estimate_id?: number | null
  /** Left out on an update to keep the stages there are. */
  milestones?: ProjectMilestone[]
}

export interface ProjectDetailResponse extends ApiResponse<Project> {
  meta: { summary: ProjectSummary }
}

export const projectService = {
  async list(params?: ProjectListParams): Promise<PaginatedResponse<Project>> {
    const { data } = await client.get(API.PROJECTS, { params })
    return data
  },

  async get(id: number): Promise<ProjectDetailResponse> {
    const { data } = await client.get(`${API.PROJECTS}/${id}`)
    return data
  },

  async create(payload: ProjectPayload): Promise<ApiResponse<Project>> {
    const { data } = await client.post(API.PROJECTS, payload)
    return data
  },

  async update(id: number, payload: ProjectPayload): Promise<ApiResponse<Project>> {
    const { data } = await client.put(`${API.PROJECTS}/${id}`, payload)
    return data
  },

  async delete(payload: DeletePayload): Promise<{ success: boolean }> {
    const { data } = await client.post(API.PROJECTS_DELETE, payload)
    return data
  },
}
