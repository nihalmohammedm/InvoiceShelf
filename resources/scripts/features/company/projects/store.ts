import { defineStore } from 'pinia'
import { ref } from 'vue'
import { projectService } from '../../../api/services/project.service'
import type {
  ProjectDetailResponse,
  ProjectListParams,
  ProjectPayload,
} from '../../../api/services/project.service'
import { useNotificationStore } from '../../../stores/notification.store'
import { handleApiError } from '../../../utils/error-handling'
import type { Project } from '../../../types/domain/project'
import type { ApiResponse, DeletePayload, PaginatedResponse } from '../../../types/api'

export const useProjectStore = defineStore('project', () => {
  const projects = ref<Project[]>([])
  const totalProjects = ref<number>(0)
  const selectedProjects = ref<number[]>([])
  const selectAllField = ref<boolean>(false)

  function notify(message: string): void {
    useNotificationStore().showNotification({ type: 'success', message })
  }

  async function fetchProjects(params?: ProjectListParams): Promise<PaginatedResponse<Project>> {
    try {
      const response = await projectService.list(params)
      projects.value = response.data
      totalProjects.value = response.meta.total
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function fetchProject(id: number): Promise<ProjectDetailResponse> {
    try {
      return await projectService.get(id)
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function addProject(payload: ProjectPayload): Promise<ApiResponse<Project>> {
    try {
      const response = await projectService.create(payload)
      notify('projects.created_message')
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function updateProject(id: number, payload: ProjectPayload): Promise<ApiResponse<Project>> {
    try {
      const response = await projectService.update(id, payload)
      notify('projects.updated_message')
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  async function deleteProjects(payload: DeletePayload): Promise<{ success: boolean }> {
    try {
      const response = await projectService.delete(payload)
      projects.value = projects.value.filter((p) => !payload.ids.includes(p.id))
      selectedProjects.value = []
      selectAllField.value = false
      notify('projects.deleted_message')
      return response
    } catch (err: unknown) {
      handleApiError(err)
      throw err
    }
  }

  function selectProjects(data: number[]): void {
    selectedProjects.value = data
    selectAllField.value = data.length === projects.value.length
  }

  function selectAllProjects(): void {
    if (selectedProjects.value.length === projects.value.length) {
      selectedProjects.value = []
      selectAllField.value = false
    } else {
      selectedProjects.value = projects.value.map((p) => p.id)
      selectAllField.value = true
    }
  }

  return {
    projects,
    totalProjects,
    selectedProjects,
    selectAllField,
    fetchProjects,
    fetchProject,
    addProject,
    updateProject,
    deleteProjects,
    selectProjects,
    selectAllProjects,
  }
})
