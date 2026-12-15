import type { ProjectBillingType, ProjectStatus } from '../../../types/domain/project'

export const PROJECT_BILLING_TYPES: ProjectBillingType[] = ['hourly', 'fixed', 'retainer']

export const PROJECT_STATUSES: ProjectStatus[] = ['active', 'on_hold', 'completed']
