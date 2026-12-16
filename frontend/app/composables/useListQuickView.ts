import type { GridApi, GridReadyEvent } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { nextTick, onBeforeUnmount, shallowReactive } from 'vue'
import { getApiErrorDisplay } from '~/utils/response'

/** What the quick view panel needs, whatever the list it sits under. */
export type ListQuickViewPanel = {
  items: unknown[]
  total: number
  loading: boolean
  error: string | null
  reload: () => void
  close: () => void
}

/**
 * Quick view under a list: clicking a row loads its lines into `<QuotationQuickView>`, without opening the detail modal.
 * Put `v-bind="quickView.grid"` on the list grid.
 */
export function useListQuickView<TRow, TItem>(options: {
  rowId: (row: TRow) => string | number | null
  load: (row: TRow) => Promise<{ items: TItem[], total: number }>
}) {
  const { t } = useTranslation()
  let gridApi: GridApi | null = null
  let timer: ReturnType<typeof setTimeout> | undefined

  const view = shallowReactive({
    row: null as TRow | null,
    items: [] as TItem[],
    total: 0,
    loading: false,
    error: null as string | null,
    reload: () => { void load() },
    close: () => { gridApi?.deselectAll() },
    grid: {
      'class': 'qr-list-grid',
      'row-selection': { mode: 'singleRow', checkboxes: false, enableClickSelection: true } as const,
      'onGridReady': onGridReady,
      'onSelectionChanged': onSelectionChanged
    }
  })

  function onGridReady({ api }: GridReadyEvent) {
    gridApi = api
    // Arrow keys move the selection too, so the list can be skimmed from the keyboard.
    api.addEventListener('cellFocused', ({ rowIndex }) => {
      const node = rowIndex == null ? undefined : api.getDisplayedRowAtIndex(rowIndex)
      if (node?.data && node.selectable && !node.isSelected()) node.setSelected(true, true)
    })
  }

  function onSelectionChanged({ api }: { api: GridApi }) {
    const row = (api.getSelectedRows()[0] ?? null) as TRow | null
    const changed = row == null || view.row == null || options.rowId(row) !== options.rowId(view.row)
    view.row = row
    if (!changed) return
    // The panel may cover the row just picked; the page CSS reserves its height as scroll padding.
    void nextTick(() => document.querySelector('.qr-list-grid .ag-row-selected')?.scrollIntoView({ block: 'nearest' }))
    clearTimeout(timer)
    view.items = []
    view.total = 0
    view.error = null
    view.loading = row != null
    // Holding an arrow key passes many rows; load only the one it stops on.
    if (row) timer = setTimeout(load, 200)
  }

  async function load() {
    const row = view.row
    if (!row) return
    const isCurrent = () => view.row != null && options.rowId(view.row) === options.rowId(row)
    view.loading = true
    view.error = null
    try {
      const { items, total } = await options.load(row)
      if (!isCurrent()) return
      view.items = items
      view.total = total
    } catch (err) {
      if (isCurrent()) view.error = getApiErrorDisplay(err) || t('common.loadErrorTitle')
    } finally {
      if (isCurrent()) view.loading = false
    }
  }

  onBeforeUnmount(() => clearTimeout(timer))

  return view
}
