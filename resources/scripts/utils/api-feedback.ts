import { translate } from '@/scripts/plugins/i18n'
import { useNotificationStore } from '@/scripts/stores/notification.store'
import { getErrorTranslationKey, handleApiError } from '@/scripts/utils/error-handling'

/**
 * What a person reads for an error code the server sent: the `errors.<code>`
 * line when there is one, else a known mapped key, else the text itself.
 */
function readable(message: string): string {
  const direct = `errors.${message}`

  if (translate(direct) !== direct) {
    return translate(direct)
  }

  const mapped = getErrorTranslationKey(message)

  return mapped ? translate(mapped) : message
}

/**
 * Show a failed request as a notification. `handleApiError` only works out
 * what went wrong and says nothing, so a refusal that is not reported here
 * leaves the person staring at a button that appears to do nothing.
 */
export function reportApiError(err: unknown): void {
  const error = handleApiError(err)
  const messages = Object.values(error.validationErrors).flat()
  const text = messages.length ? [...new Set(messages.map(readable))].join(' ') : readable(error.message)

  useNotificationStore().showNotification({ type: 'error', message: text })
}
