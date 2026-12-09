import { exchangeRateService } from '../../../api/services/exchange-rate.service'

/** How long a fetched rate is reused, so a run of items costs one request. */
const RATE_TTL_MS = 5 * 60 * 1000

const rateCache = new Map<number, { rate: number | null; at: number }>()

/**
 * What one unit of the currency is worth in the company's currency, the same
 * quote the document's own exchange-rate field is filled from.
 */
async function rateToCompanyCurrency(currencyId: number): Promise<number | null> {
  const cached = rateCache.get(currencyId)

  if (cached && Date.now() - cached.at < RATE_TTL_MS) {
    return cached.rate
  }

  let rate: number | null = null

  try {
    const { exchangeRate } = await exchangeRateService.getRate(currencyId)
    rate = exchangeRate && Number.isFinite(exchangeRate) && exchangeRate > 0 ? exchangeRate : null
  } catch {
    rate = null
  }

  // A miss is not kept: the next try may reach a provider that was down.
  if (rate !== null) {
    rateCache.set(currencyId, { rate, at: Date.now() })
  }

  return rate
}

export interface ItemPriceConversion {
  /** The item's price in minor units, in the item's own currency. */
  price: number
  /** The item's currency; null or undefined means the company's. */
  itemCurrencyId: number | null | undefined
  /** The currency the document is in. */
  documentCurrencyId: number | null | undefined
  /** The document's rate: one unit of its currency in the company's currency. */
  documentRate: number | null | undefined
  companyCurrencyId: number | null | undefined
}

/**
 * An item's price in the document's currency, in minor units, or null when a
 * rate it needs is not known yet (the caller keeps the price as is and asks
 * again once the document's rate arrives).
 *
 * Both amounts are first expressed in the company's currency, the pivot every
 * rate in the app points at: price x item rate / document rate.
 */
export async function convertItemPrice(input: ItemPriceConversion): Promise<number | null> {
  const { price, documentCurrencyId, companyCurrencyId } = input
  const itemCurrencyId = input.itemCurrencyId ?? companyCurrencyId

  if (!documentCurrencyId || !itemCurrencyId || itemCurrencyId === documentCurrencyId) {
    return price
  }

  const documentRate = documentCurrencyId === companyCurrencyId ? 1 : Number(input.documentRate)

  if (!documentRate || !Number.isFinite(documentRate)) {
    return null
  }

  const itemRate = itemCurrencyId === companyCurrencyId ? 1 : await rateToCompanyCurrency(itemCurrencyId)

  if (itemRate === null) {
    return null
  }

  return Math.round((price * itemRate) / documentRate)
}
