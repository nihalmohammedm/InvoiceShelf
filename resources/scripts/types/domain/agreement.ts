import type { Currency } from './currency'
import type { Customer } from './customer'

export type AgreementStatus =
  | 'DRAFT'
  | 'SENT'
  | 'VIEWED'
  | 'SIGNED'
  | 'DECLINED'
  | 'EXPIRED'
  | 'TERMINATED'

export interface AgreementTimeline {
  duration_days: number | null
  completion_date: string | null
  estimate: { id: number; estimate_number: string } | null
}

export interface Agreement {
  id: number
  agreement_number: string
  title: string
  status: AgreementStatus
  customer_id: number
  project_id: number | null
  estimate_id: number | null
  /** As written on the agreement; `timeline` is what applies. */
  duration_days: number | null
  /** Only on a single agreement. */
  timeline?: AgreementTimeline
  template_id: number | null
  start_date: string
  end_date: string | null
  /** Optional contract value, in minor units. */
  value: number | null
  currency_id: number | null
  unique_hash: string
  /** The customer's page; absent while the agreement is a draft. */
  public_url?: string
  public_pdf_url?: string
  sent_at: string | null
  viewed_at: string | null
  signed_at: string | null
  /** Date, time and offset in the company's time zone. Only on a single agreement. */
  signed_at_label?: string | null
  signed_name: string | null
  company_signatory?: string | null
  /** The lines beside the logo on the company's letterhead. Only on a single agreement. */
  letterhead?: string[]
  signature_image?: string | null
  declined_at: string | null
  terminated_at: string | null
  created_at: string
  /** The text as written, placeholders included. Only on a single agreement. */
  body?: string
  /** What the customer reads; the signed text once signed. Only on a single agreement. */
  rendered_body?: string
  customer?: Customer
  currency?: Currency
  project?: { id: number; name: string } | null
}

export interface AgreementTemplate {
  id: number
  name: string
  body: string
  created_at: string
}

/** An agreement as its own customer sees it in the portal. */
export interface PortalAgreement {
  id: number
  agreement_number: string
  title: string
  status: AgreementStatus
  start_date: string
  end_date: string | null
  value: number | null
  signed_at: string | null
  /** Date, time and offset in the company's time zone. Only on a single agreement. */
  signed_at_label?: string | null
  signed_name: string | null
  /** Where the customer reads, signs or declines. */
  public_url: string
  public_pdf_url: string
  /** Still waiting for the customer's answer. */
  can_answer: boolean
  currency?: Currency
  /** Only on a single agreement. */
  rendered_body?: string
}
