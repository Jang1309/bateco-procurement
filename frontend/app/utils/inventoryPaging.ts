export interface PagedResult<T> {
  items: T[]
  total: number
}

/**
 * Tải đủ mọi trang của một danh sách, không có giới hạn số trang cứng.
 * Trang 1 cho biết tổng số dòng; các trang còn lại tải song song theo lô nhỏ để không dồn request.
 * Dòng trùng id (khi dữ liệu dịch trang giữa các lần gọi) chỉ giữ lần đầu.
 */
export async function fetchAllPages<T extends { id: number }>(
  fetchPage: (page: number, perPage: number) => Promise<PagedResult<T>>,
  perPage = 200,
  concurrency = 4
): Promise<T[]> {
  const first = await fetchPage(1, perPage)
  const lastPage = Math.max(1, Math.ceil(first.total / perPage))
  const pages: T[][] = [first.items]
  for (let start = 2; start <= lastPage; start += concurrency) {
    const batch: Array<Promise<PagedResult<T>>> = []
    for (let page = start; page < start + concurrency && page <= lastPage; page += 1) {
      batch.push(fetchPage(page, perPage))
    }
    for (const result of await Promise.all(batch)) pages.push(result.items)
  }
  const seen = new Set<number>()
  const rows: T[] = []
  for (const row of pages.flat()) {
    if (seen.has(row.id)) continue
    seen.add(row.id)
    rows.push(row)
  }
  return rows
}

/** Số thẻ hiển thị mỗi lần trên màn xác nhận: đủ dùng mà không dựng hàng nghìn phần tử cùng lúc. */
export const INVENTORY_RENDER_STEP = 200
