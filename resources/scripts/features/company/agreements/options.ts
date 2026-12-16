import type { AgreementStatus } from '../../../types/domain/agreement'

export const AGREEMENT_STATUSES: AgreementStatus[] = [
  'DRAFT',
  'SENT',
  'VIEWED',
  'SIGNED',
  'DECLINED',
  'EXPIRED',
  'TERMINATED',
]

/** Only a draft can still be edited or deleted. */
export function isEditable(status: AgreementStatus): boolean {
  return status === 'DRAFT'
}

/** A sent, viewed or signed agreement can be ended early. */
export function isTerminable(status: AgreementStatus): boolean {
  return status === 'SENT' || status === 'VIEWED' || status === 'SIGNED'
}
