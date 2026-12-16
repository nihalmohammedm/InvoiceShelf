import { useNotificationStore } from '../stores/notification.store'
import { handleApiError } from './error-handling'

interface SendDirectOptions {
  /** Performs the send request. */
  send: () => Promise<unknown>
  /** Translation key shown when the send succeeds. */
  successMessage: string
  /** Translation key shown when the server gives no reason. */
  failureMessage: string
  /** Called after a successful send, to reload the list or document. */
  onSent?: () => unknown
}

/**
 * Sends a document straight to the customer, without a dialog. The server
 * picks WhatsApp and the company's default message, so there is nothing to
 * ask. Resolves to whether the send succeeded; failures are shown as a toast.
 */
export async function sendDirect(options: SendDirectOptions): Promise<boolean> {
  const notificationStore = useNotificationStore()

  try {
    await options.send()
  } catch (err: unknown) {
    notificationStore.showNotification({
      type: 'error',
      message: handleApiError(err).message || options.failureMessage,
    })

    return false
  }

  notificationStore.showNotification({ type: 'success', message: options.successMessage })
  await options.onSent?.()

  return true
}
