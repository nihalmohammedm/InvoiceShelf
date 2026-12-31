/** Whole weeks are said in weeks, anything else in days, as on the agreement itself. */
export function workDuration(days: number): { key: string; count: number } {
  return days % 7 === 0
    ? { key: 'general.weeks_count', count: days / 7 }
    : { key: 'general.days_count', count: days }
}

/** The date `days` after an ISO date, as an ISO date. Null when either is missing. */
export function addDays(date: string | null | undefined, days: number | null | undefined): string | null {
  if (!date || !days) {
    return null
  }

  const result = new Date(`${date.slice(0, 10)}T00:00:00Z`)

  if (Number.isNaN(result.getTime())) {
    return null
  }

  result.setUTCDate(result.getUTCDate() + days)
  return result.toISOString().slice(0, 10)
}
