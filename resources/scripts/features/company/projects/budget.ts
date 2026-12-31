import type { ProjectBillingType } from '../../../types/domain/project'

type Figure = number | string | null | undefined

/** The parts of the project form a budget is worked out from. */
export interface BudgetInputs {
  billing_type: ProjectBillingType
  rate?: number | null
  minimum_hours?: Figure
  budget_hours?: Figure
  budget_hourly_rate?: number | null
  budget_costs?: number | null
  budget_buffer_percent?: Figure
  budget_periods?: Figure
  budget_exchange_rate?: Figure
  milestones: { name: string; estimated_hours?: Figure }[]
}

/** Money is in minor units of the project's currency, except `budget`. */
export interface BudgetEstimate {
  hours: number
  /** The project's minimum hours are more than the estimate, and are charged instead. */
  usesMinimum: boolean
  work: number
  buffer: number
  costs: number
  total: number
  /** The total in the company's currency. Null while the exchange rate is missing. */
  budget: number | null
}

/** Number inputs hand over text, and an emptied one an empty string. */
function toNumber(value: Figure): number {
  const number = Number(value ?? 0)
  return Number.isFinite(number) && number > 0 ? number : 0
}

/**
 * What the project is expected to bill: the work at its hourly rate (or the
 * retainer for each period), a buffer on that work, and the costs passed on.
 */
export function estimateBudget(inputs: BudgetInputs, needsExchangeRate: boolean): BudgetEstimate {
  const estimated = inputs.milestones.length
    ? inputs.milestones.reduce((sum, stage) => sum + toNumber(stage.estimated_hours), 0)
    : toNumber(inputs.budget_hours)
  const minimum = inputs.billing_type === 'hourly' ? toNumber(inputs.minimum_hours) : 0
  const usesMinimum = estimated > 0 && minimum > estimated
  const hours = usesMinimum ? minimum : estimated

  const work =
    inputs.billing_type === 'retainer'
      ? toNumber(inputs.rate) * toNumber(inputs.budget_periods)
      : hours * toNumber(inputs.billing_type === 'hourly' ? inputs.rate : inputs.budget_hourly_rate)

  const roundedWork = Math.round(work)
  const buffer = Math.round((roundedWork * toNumber(inputs.budget_buffer_percent)) / 100)
  const costs = toNumber(inputs.budget_costs)
  const total = roundedWork + buffer + costs
  const exchangeRate = needsExchangeRate ? toNumber(inputs.budget_exchange_rate) : 1

  return {
    hours,
    usesMinimum,
    work: roundedWork,
    buffer,
    costs,
    total,
    budget: exchangeRate ? Math.round(total * exchangeRate) : null,
  }
}
