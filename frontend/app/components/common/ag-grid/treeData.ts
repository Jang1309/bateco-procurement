import type { IDatasource, IGetRowsParams } from 'ag-grid-community'

export const AG_TREE_GROUP = '__agTreeGroup'
export const AG_TREE_LEAF = '__agTreeLeaf'
export const AG_TREE_KEY = '__agTreeKey'
export const AG_TREE_COUNT = '__agTreeCount'
export const AG_TREE_FIELD = '__agTreeField'

export type AgTreeGroupRow = {
  __agTreeGroup: true
  __agTreeKey: string
  __agTreeCount: number
  __agTreeField: string
  [field: string]: unknown
}

export function isAgTreeGroupRow(row: unknown): row is AgTreeGroupRow {
  return Boolean(row && typeof row === 'object' && (row as AgTreeGroupRow).__agTreeGroup === true)
}

export function resolveTreeDataField(value: unknown): string | null {
  if (typeof value !== 'string') return null
  const field = value.trim()
  return field.length > 0 ? field : null
}

export function readTreeGroupKey(
  row: Record<string, unknown>,
  field: string,
  blankLabel: string
): string {
  const raw = row[field]
  if (raw == null || String(raw).trim() === '') return blankLabel
  return String(raw)
}

export function buildTreeGroups(
  rows: unknown[],
  field: string,
  blankLabel: string
): { key: string, rows: Record<string, unknown>[] }[] {
  const order: string[] = []
  const map = new Map<string, Record<string, unknown>[]>()

  for (const item of rows) {
    if (item == null || typeof item !== 'object') continue
    const row = item as Record<string, unknown>
    const key = readTreeGroupKey(row, field, blankLabel)
    let bucket = map.get(key)
    if (!bucket) {
      bucket = []
      map.set(key, bucket)
      order.push(key)
    }
    bucket.push(row)
  }

  return order.map(key => ({ key, rows: map.get(key) ?? [] }))
}

export function flattenTreeRows(
  groups: { key: string, rows: Record<string, unknown>[] }[],
  field: string,
  collapsedKeys: Set<string>
): Record<string, unknown>[] {
  const out: Record<string, unknown>[] = []

  for (const group of groups) {
    out.push({
      __agTreeGroup: true,
      __agTreeKey: group.key,
      __agTreeCount: group.rows.length,
      __agTreeField: field,
      [field]: group.key
    })

    if (collapsedKeys.has(group.key)) continue

    for (const row of group.rows) {
      out.push({
        ...row,
        __agTreeLeaf: true,
        __agTreeKey: group.key
      })
    }
  }

  return out
}

export async function fetchAllDatasourceRows(
  datasource: IDatasource,
  request: Pick<IGetRowsParams, 'sortModel' | 'filterModel'>,
  blockSize = 200
): Promise<unknown[]> {
  const all: unknown[] = []
  let startRow = 0
  let lastRow = Number.POSITIVE_INFINITY

  while (startRow < lastRow) {
    const endRow = startRow + Math.max(1, blockSize)
    const chunk = await new Promise<{ rows: unknown[], lastRow?: number }>((resolve, reject) => {
      datasource.getRows({
        startRow,
        endRow,
        sortModel: request.sortModel ?? [],
        filterModel: request.filterModel ?? {},
        successCallback: (rows, last) => {
          resolve({
            rows: Array.isArray(rows) ? rows : [],
            lastRow: typeof last === 'number' ? last : undefined
          })
        },
        failCallback: () => reject(new Error('tree_datasource_fail'))
      } as IGetRowsParams)
    })

    all.push(...chunk.rows)

    if (typeof chunk.lastRow === 'number' && Number.isFinite(chunk.lastRow)) {
      lastRow = chunk.lastRow
    } else if (chunk.rows.length < blockSize) {
      lastRow = startRow + chunk.rows.length
    }

    startRow += chunk.rows.length
    if (chunk.rows.length === 0 || all.length >= lastRow) break
  }

  return all
}

export function createTreeDatasource(
  innerFactory: () => IDatasource,
  options: {
    field: string
    blankLabel: string
    collapsedKeys: () => Set<string>
    fetchBlockSize?: number
    onFetchStart?: () => void
    onFetchEnd?: () => void
  }
): IDatasource {
  let cached: {
    cacheKey: string
    groups: { key: string, rows: Record<string, unknown>[] }[]
  } | null = null
  let fetchGen = 0

  const cacheKeyOf = (params: IGetRowsParams) => JSON.stringify({
    sort: params.sortModel ?? [],
    filter: params.filterModel ?? {}
  })

  return {
    getRows: async (params) => {
      const cacheKey = cacheKeyOf(params)
      const gen = ++fetchGen

      try {
        if (!cached || cached.cacheKey !== cacheKey) {
          options.onFetchStart?.()
          try {
            const inner = innerFactory()
            const leaves = await fetchAllDatasourceRows(
              inner,
              params,
              options.fetchBlockSize ?? 200
            )
            if (gen !== fetchGen) return
            cached = {
              cacheKey,
              groups: buildTreeGroups(leaves, options.field, options.blankLabel)
            }
          } finally {
            if (gen === fetchGen) options.onFetchEnd?.()
          }
        }

        if (gen !== fetchGen || !cached) return

        const flat = flattenTreeRows(cached.groups, options.field, options.collapsedKeys())
        const start = Math.max(0, params.startRow ?? 0)
        const end = Math.max(start, params.endRow ?? start + flat.length)
        params.successCallback(flat.slice(start, end), flat.length)
      } catch {
        if (gen === fetchGen) params.failCallback()
      }
    }
  }
}
