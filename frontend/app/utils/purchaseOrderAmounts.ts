export type LineAmountInput = {
  quantity: number | null
  unit_cost: number | null
  tax_rate: number
  price_include_tax: boolean
}

/** Rounds .5 up like PHP/SQL ROUND; 15 digits drops float noise such as 55.665 * 100 = 5566.499999999999. */
function round(value: number, decimals: number): number {
  const factor = 10 ** decimals
  return Math.round(Number((value * factor).toPrecision(15))) / factor
}

/** Preview only: PurchaseOrderService::lineAmounts computes what is actually saved. */
export function purchaseOrderLineAmounts(line: LineAmountInput, decimals: number): { amount: number, amount3: number } {
  const gross = (line.quantity ?? 0) * (line.unit_cost ?? 0)
  const net = line.price_include_tax ? gross / (1 + line.tax_rate) : gross
  return { amount: round(net, decimals), amount3: round(net * line.tax_rate, decimals) }
}
