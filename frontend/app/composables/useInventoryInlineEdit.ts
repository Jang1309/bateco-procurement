import type {
  CellClassParams,
  ColDef,
  ColGroupDef,
  GridApi,
  GridReadyEvent,
  IRowNode,
  ValueGetterParams,
  ValueSetterParams
} from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed, markRaw, nextTick, reactive, ref, shallowRef, watch, type Ref } from 'vue'
import PhotoCell from '~/components/inventory/PhotoCell.vue'
import { type AgGridRowExtraAction, ToggleSelectCellEditor } from '~/composables/useAgGrid'
import {
  chemicalCountFields,
  chemicalFormFields,
  equipmentCountFields,
  equipmentFormFields,
  type LineField,
  linePayload,
  stripBookFields
} from '~/utils/inventoryLines'
import { type FieldErrors, hasErrors, serverFieldErrors, validateLineForm } from '~/utils/inventoryValidation'
import { uploadInventoryPhotos } from '~/utils/inventoryPhotoUpload'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage, getApiStatus } from '~/utils/response'

export interface InlineLineRow {
  id: number
  status: string
  version: number
  item_name?: string | null
  attachments?: Array<{ id: number, original_name: string }>
  [key: string]: unknown
}

interface LookupOption {
  id: number
  name: string
  code?: string
}

interface Options {
  kind: Ref<'chemical' | 'equipment'>
  sessionStatus: Ref<string | undefined>
  lookups: Ref<Record<string, LookupOption[]>>
  canCount: Ref<boolean>
  /** Quyền sửa thông tin mặt hàng (UPDATE hoặc ADD_LINE), như form Sửa cũ. */
  canEditInfo: Ref<boolean>
  canSubmit: Ref<boolean>
  canViewBook: Ref<boolean>
  /** Gọi sau khi dòng đổi trạng thái/số liệu: trang cha cập nhật tiến độ đợt. */
  onChanged: () => unknown
}

const COUNTABLE = ['pending', 'counted', 'recount_required']
const EMPTY_OPTION = '—'

/**
 * Sửa trực tiếp trên lưới kiểm kê (thay modal Kiểm đếm và form Sửa).
 * Một dòng sửa tại một thời điểm. Trường được sửa đúng như hai modal cũ:
 * - thông tin mặt hàng (PUT): dòng "chờ đếm", đợt nháp/đang kiểm kê, quyền UPDATE/ADD_LINE;
 * - số liệu kiểm đếm (POST /count): dòng chờ đếm/đã đếm/phải đếm lại, đợt đang kiểm kê, quyền COUNT.
 * Bấm Lưu gọi đúng API tương ứng; backend vẫn kiểm tra quyền, trạng thái và version.
 */
export function useInventoryInlineEdit(options: Options) {
  const { t } = useTranslation()
  const { $api } = useNuxtApp()
  const toast = useToast()
  const auth = useAuth()
  const config = useRuntimeConfig()

  const gridApi = shallowRef<GridApi | null>(null)
  const editingId = ref<number | null>(null)
  const draft = reactive<Record<string, string>>({})
  const original = ref<Record<string, string>>({})
  const errors = ref<FieldErrors>({})
  const savingId = ref<number | null>(null)
  const photoBusyId = ref<number | null>(null)
  const photoOpen = ref(false)
  const photoLine = ref<InlineLineRow | null>(null)

  const path = computed(() => options.kind.value === 'equipment' ? 'equipment' : 'chemicals')
  const formFields = computed(() => options.kind.value === 'equipment' ? equipmentFormFields() : chemicalFormFields())
  const countFields = computed(() => options.kind.value === 'equipment' ? equipmentCountFields() : chemicalCountFields())
  const fieldByKey = computed(() => new Map(formFields.value.map(field => [field.key, field])))
  const countKeys = computed(() => new Set(countFields.value.map(field => field.key)))
  const colIdByKey = new Map<string, string>()

  function canCountRow(row: InlineLineRow) {
    return options.canCount.value && options.sessionStatus.value === 'in_progress' && COUNTABLE.includes(row.status)
  }

  function canEditInfoRow(row: InlineLineRow) {
    return options.canEditInfo.value
      && ['draft', 'in_progress'].includes(options.sessionStatus.value ?? '')
      && row.status === 'pending'
  }

  function editableKeys(row: InlineLineRow): Set<string> {
    const keys = new Set<string>()
    if (canEditInfoRow(row)) for (const field of formFields.value) keys.add(field.key)
    if (canCountRow(row)) for (const field of countFields.value) keys.add(field.key)
    return keys
  }

  function isEditing(row: InlineLineRow | undefined) {
    return !!row && row.id === editingId.value
  }

  function isDirty() {
    return Object.keys(draft).some(key => (draft[key] ?? '') !== (original.value[key] ?? ''))
  }

  function findNode(id: number): IRowNode<InlineLineRow> | null {
    const api = gridApi.value
    if (!api || api.isDestroyed()) return null
    let found: IRowNode<InlineLineRow> | null = null
    api.forEachNode((node) => {
      if (!found && (node.data as InlineLineRow | undefined)?.id === id) found = node as IRowNode<InlineLineRow>
    })
    return found
  }

  function refreshRow(id: number | null) {
    const api = gridApi.value
    if (id == null || !api || api.isDestroyed()) return
    const node = findNode(id)
    if (node) api.refreshCells({ rowNodes: [node], force: true })
  }

  function latest(row: InlineLineRow): InlineLineRow {
    return findNode(row.id)?.data ?? row
  }

  /** Ghi dữ liệu mới từ server vào đúng dòng, không tải lại cả lưới (giữ vị trí cuộn). */
  function mergeRow(id: number, data: Record<string, unknown> | undefined): InlineLineRow | null {
    const node = findNode(id)
    if (!node?.data || !data) return node?.data ?? null
    const next = { ...data }
    Reflect.deleteProperty(next, 'warnings')
    if (!options.canViewBook.value) stripBookFields(next)
    const merged = { ...node.data, ...next } as InlineLineRow
    node.setData(merged)
    return merged
  }

  async function reloadRow(id: number) {
    try {
      const response = await $api<{ data: Record<string, unknown> }>(`/inventory/${path.value}/${id}`)
      mergeRow(id, response.data)
    } catch (error) {
      notifyError(error)
    }
  }

  function notifyError(error: unknown) {
    toast.add({
      title: getApiStatus(error) === 409 ? t('inventory.versionConflict') : getApiErrorDisplay(error),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  }

  function label(key: string) {
    const field = fieldByKey.value.get(key)
    return field ? t(field.labelKey) : key
  }

  /** Báo lỗi kèm tên trường; ô sai được tô đỏ và rê chuột vào ô sẽ thấy lỗi. */
  function showErrors(fieldErrors: FieldErrors, fromServer: boolean) {
    const lines = Object.entries(fieldErrors).map(([key, message]) => fromServer ? `${label(key)}: ${message}` : message)
    toast.add({
      title: t('inventory.validationCheckFields'),
      description: lines.join('\n'),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  }

  function lookupOptions(field: LineField) {
    const excluded = new Set(field.excludeCodes ?? [])
    return (options.lookups.value[field.lookup ?? ''] ?? []).filter(item => item.code == null || !excluded.has(item.code))
  }

  function display(field: LineField, raw: string) {
    if (field.type !== 'lookup' || raw === '') return raw
    return lookupOptions(field).find(item => String(item.id) === raw)?.name ?? raw
  }

  function parse(field: LineField, value: unknown): string {
    const text = value == null ? '' : String(value).trim()
    if (field.type !== 'lookup') return text
    if (text === '' || text === EMPTY_OPTION) return ''
    const match = lookupOptions(field).find(item => item.name === text)
    return match ? String(match.id) : ''
  }

  function editorFor(field: LineField): Partial<ColDef> {
    if (field.type === 'lookup') {
      return {
        cellEditor: ToggleSelectCellEditor,
        cellEditorParams: () => {
          const names = lookupOptions(field).map(item => item.name)
          return { values: [EMPTY_OPTION, ...names], searchable: names.length > 8, searchPlaceholder: t('inventory.searchOption') }
        }
      }
    }
    if (field.type === 'date') return { cellEditor: 'agDateStringCellEditor' }
    if (field.type === 'textarea') {
      return { cellEditor: 'agLargeTextCellEditor', cellEditorPopup: true, cellEditorParams: { maxLength: field.max ?? 4000, rows: 5, cols: 40 } }
    }
    return { cellEditor: 'agTextCellEditor', cellEditorParams: field.max ? { maxLength: field.max } : {} }
  }

  function editableColumn(def: ColDef, key: string, field: LineField): ColDef {
    const sourceField = def.field as string
    colIdByKey.set(key, def.colId ?? sourceField)
    return {
      ...def,
      ...editorFor(field),
      editable: params => isEditing(params.data) && editableKeys(params.data as InlineLineRow).has(key),
      singleClickEdit: true,
      valueGetter: (params: ValueGetterParams) => {
        const row = params.data as InlineLineRow | undefined
        if (!row) return undefined
        if (isEditing(row) && key in draft) return display(field, draft[key] ?? '')
        return row[sourceField]
      },
      valueSetter: (params: ValueSetterParams) => {
        if (!isEditing(params.data)) return false
        draft[key] = parse(field, params.newValue)
        if (errors.value[key]) {
          const next = { ...errors.value }
          Reflect.deleteProperty(next, key)
          errors.value = next
        }
        return true
      },
      cellClass: (params: CellClassParams) => {
        const row = params.data as InlineLineRow | undefined
        if (!isEditing(row) || !editableKeys(row as InlineLineRow).has(key)) return ''
        return errors.value[key] ? 'inv-cell-editable inv-cell-error' : 'inv-cell-editable'
      },
      tooltipValueGetter: params => isEditing(params.data) ? errors.value[key] : undefined
    }
  }

  function photoColumn(def: ColDef): ColDef {
    return {
      ...def,
      minWidth: 200,
      valueGetter: params => (params.data as InlineLineRow | undefined)?.attachments?.length ?? 0,
      cellRenderer: markRaw(PhotoCell),
      cellRendererParams: {
        canUpload: (row: InlineLineRow) => canCountRow(row),
        isBusy: (row: InlineLineRow) => photoBusyId.value === row.id,
        onView: (row: InlineLineRow) => openPhotos(row),
        onFiles: (row: InlineLineRow, files: File[]) => { void uploadFromCell(row, files) }
      }
    }
  }

  /** Gắn chế độ sửa và ô ảnh vào cột của lưới (chemicalColumns/equipmentColumns). */
  function decorateColumns(defs: Array<ColDef | ColGroupDef>): Array<ColDef | ColGroupDef> {
    colIdByKey.clear()
    const visit = (def: ColDef | ColGroupDef): ColDef | ColGroupDef => {
      if ('children' in def && def.children) return { ...def, children: def.children.map(visit) }
      const column = def as ColDef
      const sourceField = column.field ?? ''
      if (sourceField === 'image_count') return photoColumn(column)
      const key = sourceField.endsWith('_name') ? sourceField.slice(0, -5) : sourceField
      const field = fieldByKey.value.get(key)
      return field ? editableColumn(column, key, field) : column
    }
    return defs.map(visit)
  }

  function clearEdit() {
    editingId.value = null
    for (const key of Object.keys(draft)) Reflect.deleteProperty(draft, key)
    original.value = {}
    errors.value = {}
  }

  function cancelEdit() {
    const id = editingId.value
    gridApi.value?.stopEditing(true)
    clearEdit()
    refreshRow(id)
  }

  function startEdit(row: InlineLineRow) {
    if (editingId.value != null && editingId.value !== row.id) {
      if (isDirty()) {
        toast.add({ title: t('inventory.inlineEditOtherRow'), color: 'warning', icon: 'i-lucide-triangle-alert' })
        return
      }
      cancelEdit()
    }
    const current = latest(row)
    clearEdit()
    const keys = editableKeys(current)
    for (const key of keys) {
      const value = current[key]
      draft[key] = value == null ? '' : String(value)
    }
    original.value = { ...draft }
    editingId.value = current.id
    refreshRow(current.id)
    // Mở sẵn ô đầu tiên cần nhập: ngày kiểm kê khi được kiểm đếm, không thì trường đầu tiên được sửa.
    const firstKey = canCountRow(current) ? 'counting_date' : formFields.value.find(field => keys.has(field.key))?.key
    void nextTick(() => {
      const api = gridApi.value
      const node = findNode(current.id)
      const colKey = firstKey ? colIdByKey.get(firstKey) : undefined
      if (!api || api.isDestroyed() || !node || node.rowIndex == null || !colKey) return
      api.ensureIndexVisible(node.rowIndex)
      api.ensureColumnVisible(colKey)
      api.startEditingCell({ rowIndex: node.rowIndex, colKey })
    })
  }

  async function saveRow(row: InlineLineRow) {
    // Chốt ô đang nhập dở trước khi đọc dữ liệu.
    gridApi.value?.stopEditing()
    const current = latest(row)
    if (!isEditing(current)) return
    const keys = editableKeys(current)
    const countAllowed = canCountRow(current)
    const infoAllowed = canEditInfoRow(current)
    const changed = [...keys].filter(key => (draft[key] ?? '') !== (original.value[key] ?? ''))
    // Số liệu kiểm đếm đi qua API kiểm đếm (chuyển dòng sang "đã đếm"); phần còn lại là thông tin mặt hàng.
    const changedCount = countAllowed ? changed.filter(key => countKeys.value.has(key)) : []
    const changedInfo = changed.filter(key => !changedCount.includes(key))
    const doInfo = infoAllowed && changedInfo.length > 0
    // Dòng chờ đếm/phải đếm lại: bấm Lưu không đổi gì nghĩa là xác nhận lại đúng số đang có.
    const doCount = countAllowed && (changedCount.length > 0 || (changed.length === 0 && current.status !== 'counted'))
    if (!doInfo && !doCount) {
      cancelEdit()
      return
    }

    const infoFields = formFields.value.filter(field => keys.has(field.key) && !(countAllowed && countKeys.value.has(field.key)))
    const nextErrors: FieldErrors = {
      ...(doInfo ? validateLineForm(infoFields, draft, t) : {}),
      ...(doCount ? validateLineForm(countFields.value, draft, t, { count: true }) : {})
    }
    errors.value = nextErrors
    if (hasErrors(nextErrors)) {
      refreshRow(current.id)
      showErrors(nextErrors, false)
      return
    }

    savingId.value = current.id
    refreshRow(current.id)
    let version = current.version
    let message = ''
    try {
      if (doInfo) {
        const body = linePayload(formFields.value.filter(field => changedInfo.includes(field.key)), draft)
        const response = await $api<{ message: string, data: InlineLineRow }>(`/inventory/${path.value}/${current.id}`, {
          method: 'PUT',
          body: { ...body, version }
        })
        message = getApiMessage(response)
        if (response.data?.warnings && (response.data.warnings as unknown[]).length) {
          const first = (response.data.warnings as Array<{ message: string }>)[0]
          toast.add({ title: t('inventory.duplicateWarning'), description: first?.message, color: 'warning' })
        }
        version = mergeRow(current.id, response.data)?.version ?? response.data.version
        // Thông tin mặt hàng đã lưu: nếu bước kiểm đếm lỗi, lần Lưu sau không gửi lại phần này.
        for (const key of changedInfo) original.value[key] = draft[key] ?? ''
      }
      if (doCount) {
        const response = await $api<{ message: string, data: InlineLineRow }>(`/inventory/${path.value}/${current.id}/count`, {
          method: 'POST',
          body: { ...linePayload(countFields.value, draft), version }
        })
        message = getApiMessage(response)
        mergeRow(current.id, response.data)
      }
      toast.add({ title: message, color: 'success', icon: 'i-lucide-check' })
      clearEdit()
      await options.onChanged()
    } catch (error) {
      if (getApiStatus(error) === 422 && getApiFieldErrors(error).length) {
        errors.value = { ...errors.value, ...serverFieldErrors(error) }
        showErrors(serverFieldErrors(error), true)
      } else {
        notifyError(error)
        // 409: người khác vừa sửa dòng. Bỏ bản nháp và đọc lại dữ liệu mới nhất.
        if (getApiStatus(error) === 409) {
          cancelEdit()
          await reloadRow(current.id)
        }
      }
    } finally {
      savingId.value = null
      refreshRow(current.id)
    }
  }

  async function submitRow(row: InlineLineRow) {
    const current = latest(row)
    savingId.value = current.id
    refreshRow(current.id)
    try {
      const response = await $api<{ message: string }>(`/inventory/${path.value}/${current.id}/submit`, {
        method: 'POST',
        body: { version: current.version }
      })
      toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
      await reloadRow(current.id)
      await options.onChanged()
    } catch (error) {
      // 422: thiếu trường bắt buộc để gửi (vd. khối lượng tịnh/đơn vị) – nêu tên trường để bổ sung.
      if (getApiStatus(error) === 422 && getApiFieldErrors(error).length) {
        showErrors(serverFieldErrors(error), true)
      } else {
        notifyError(error)
        if (getApiStatus(error) === 409) await reloadRow(current.id)
      }
    } finally {
      savingId.value = null
      refreshRow(current.id)
    }
  }

  function openPhotos(row: InlineLineRow) {
    photoLine.value = latest(row)
    photoOpen.value = true
  }

  async function uploadFromCell(row: InlineLineRow, files: File[]) {
    if (photoBusyId.value != null) return
    photoBusyId.value = row.id
    refreshRow(row.id)
    try {
      const result = await uploadInventoryPhotos(files, {
        url: `${config.public.apiBase}/inventory/${path.value}/${row.id}/attachments`,
        token: auth.accessToken.value,
        t
      })
      if (result.uploaded) {
        toast.add({ title: t('inventory.photoUploaded', { count: result.uploaded }), color: 'success', icon: 'i-lucide-check' })
      }
      if (result.errors.length) {
        toast.add({ title: t('inventory.photoUploadFailed'), description: result.errors.join('\n'), color: 'error', icon: 'i-lucide-circle-alert' })
      }
      // Đọc lại dòng: cập nhật số ảnh và version (tải ảnh có thể tăng version).
      if (result.uploaded) await reloadRow(row.id)
    } finally {
      photoBusyId.value = null
      refreshRow(row.id)
    }
  }

  async function onPhotosChanged(lineId: number) {
    await reloadRow(lineId)
    const node = findNode(lineId)
    if (node?.data && photoLine.value?.id === lineId) photoLine.value = node.data
  }

  const rowActions = computed<AgGridRowExtraAction[]>(() => [
    {
      key: 'inline-edit',
      icon: 'i-lucide-pencil',
      color: 'primary',
      tooltip: t('inventory.inlineEdit'),
      show: row => !isEditing(row as InlineLineRow) && editableKeys(row as InlineLineRow).size > 0,
      disabled: () => savingId.value != null,
      onClick: row => startEdit(row as InlineLineRow)
    },
    {
      key: 'inline-save',
      icon: 'i-lucide-check',
      color: 'primary',
      tooltip: t('common.save'),
      show: row => isEditing(row as InlineLineRow),
      disabled: row => savingId.value === (row as InlineLineRow).id,
      onClick: (row) => { void saveRow(row as InlineLineRow) }
    },
    {
      key: 'inline-cancel',
      icon: 'i-lucide-x',
      tooltip: t('common.cancel'),
      show: row => isEditing(row as InlineLineRow),
      disabled: row => savingId.value === (row as InlineLineRow).id,
      onClick: () => cancelEdit()
    },
    {
      key: 'submit-line',
      icon: 'i-lucide-send',
      tooltip: t('inventory.submitLine'),
      show: (row) => {
        const line = row as InlineLineRow
        return options.canSubmit.value && options.sessionStatus.value === 'in_progress' && line.status === 'counted' && !isEditing(line)
      },
      disabled: () => savingId.value != null,
      onClick: (row) => { void submitRow(row as InlineLineRow) }
    }
  ])

  function onGridReady(event: GridReadyEvent) {
    gridApi.value = event.api
  }

  // Đổi tab Hóa chất/Thiết bị: lưới được tạo lại nên bỏ bản nháp đang sửa.
  watch(options.kind, () => {
    clearEdit()
    photoOpen.value = false
  })

  return {
    decorateColumns,
    rowActions,
    onGridReady,
    isEditing,
    cancelEdit,
    photoOpen,
    photoLine,
    canCountRow,
    onPhotosChanged
  }
}
