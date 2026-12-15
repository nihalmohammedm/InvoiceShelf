/** 90 minutes as "1:30". */
export function formatDuration(minutes: number): string {
  const hours = Math.floor(minutes / 60)
  const rest = minutes % 60

  return `${hours}:${String(rest).padStart(2, '0')}`
}

/**
 * What a person types for a duration: "1:30", "1.5", "90m", "1h 30m" or a bare
 * number of hours. Returns whole minutes, or null when it cannot be read.
 */
export function parseDuration(input: string): number | null {
  const text = input.trim().toLowerCase()

  if (!text) {
    return null
  }

  const clock = text.match(/^(\d+):([0-5]?\d)$/)
  if (clock) {
    return Number(clock[1]) * 60 + Number(clock[2])
  }

  const units = text.match(/^(?:(\d+(?:\.\d+)?)\s*h)?\s*(?:(\d+(?:\.\d+)?)\s*m)?$/)
  if (units && (units[1] || units[2])) {
    return Math.round(Number(units[1] ?? 0) * 60 + Number(units[2] ?? 0))
  }

  if (/^\d+(?:\.\d+)?$/.test(text)) {
    return Math.round(Number(text) * 60)
  }

  return null
}
