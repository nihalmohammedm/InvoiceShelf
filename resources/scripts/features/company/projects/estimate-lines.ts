import type { Project } from '../../../types/domain/project'
import { estimateBudget } from './budget'

/** One line of an estimate; money in minor units of the project's currency. */
export type ProjectEstimateLine = {
  name: string
  description: string | null
  quantity: number
  price: number
  unit_name: string | null
  is_consumable: boolean
}

/** Quantities are stored with two decimals. */
function round(quantity: number): number {
  return Math.round(quantity * 100) / 100
}

/**
 * The lines an estimate for the project starts with.
 *
 * Hourly work is a line for each stage, with the buffer in its hours so the
 * customer sees the agreed rate and no line named after it. A fixed fee is one
 * line at the fee, which already covers the costs. A retainer is a line for
 * its payments; its amount is agreed, so the buffer stays out.
 */
export function projectEstimateLines(project: Project, costsLabel: string): ProjectEstimateLine[] {
  const stages = project.milestones ?? []
  const estimate = estimateBudget({ ...project, milestones: stages }, false)
  const stageNames = stages.map((stage) => stage.name).join('\n') || null

  const line = (values: Partial<ProjectEstimateLine>): ProjectEstimateLine => ({
    name: project.name,
    description: null,
    quantity: 1,
    price: project.rate ?? 0,
    unit_name: null,
    is_consumable: false,
    ...values,
  })

  const costs = estimate.costs
    ? [line({ name: costsLabel, price: estimate.costs, is_consumable: true })]
    : []

  if (project.billing_type === 'fixed') {
    return project.rate
      ? [line({ description: stageNames })]
      : [line({ description: stageNames, price: estimate.work + estimate.buffer }), ...costs]
  }

  if (project.billing_type === 'retainer') {
    return [line({ description: stageNames, quantity: project.budget_periods ?? 1 }), ...costs]
  }

  const withBuffer = (hours: number): number =>
    round(hours * (1 + (project.budget_buffer_percent ?? 0) / 100))
  const unit_name = project.unit?.name ?? null
  const timedStages = stages.filter((stage) => stage.estimated_hours)

  // The minimum belongs to the project as a whole, not to any one stage.
  if (estimate.usesMinimum || !timedStages.length) {
    return [
      line({ description: stageNames, quantity: withBuffer(estimate.hours) || 1, unit_name }),
      ...costs,
    ]
  }

  return [
    ...timedStages.map((stage) =>
      line({
        name: stage.name,
        description: stage.description,
        quantity: withBuffer(stage.estimated_hours ?? 0),
        unit_name,
      })
    ),
    ...costs,
  ]
}
