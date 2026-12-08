import type { ColDef, ColGroupDef } from 'ag-grid-community'

export const BOOK_FIELD_KEYS = [
  'book_quantity',
  'book_quantity_updated_by_user_id',
  'book_quantity_updated_at'
] as const

export interface LineField {
  key: string
  labelKey: string
  type: 'text' | 'decimal' | 'date' | 'year' | 'lookup' | 'textarea'
  lookup?: string
  excludeCodes?: string[]
  required?: boolean
  /** Bắt buộc khi kiểm đếm (backend cần đủ các trường này để gửi xác nhận dòng). */
  countRequired?: boolean
  /** Độ dài tối đa, cùng giới hạn với backend (InventoryLineService::spec). */
  max?: number
}

type Label = (key: string) => string

function column(field: string, headerName: string, extra: Partial<ColDef> = {}): ColDef {
  return {
    field,
    headerName,
    minWidth: 150,
    sortable: true,
    filter: false,
    editable: false,
    ...extra
  }
}

function pinned(field: string, headerName: string): ColDef {
  return column(field, headerName, {
    pinned: 'left',
    lockPinned: true,
    suppressMovable: true,
    minWidth: field === 'item_name' ? 220 : 120
  })
}

function group(headerName: string, children: ColDef[]): ColGroupDef {
  return { headerName, children }
}

export function stripBookFields<T extends object>(row: T): T {
  const target = row as Record<string, unknown>
  for (const key of BOOK_FIELD_KEYS) {
    Reflect.deleteProperty(target, key)
  }
  return row
}

export function chemicalColumns(t: Label, canViewBook: boolean, warehouseName: string): ColGroupDef[] {
  const countColumns = [
    column('counting_date', t('inventory.colCountingDate')),
    column('full_package_quantity', t('inventory.colFullPackage')),
    column('partial_package_quantity', t('inventory.colPartialPackage')),
    column('partial_net_weight', t('inventory.colPartialWeight')),
    column('total_quantity', t('inventory.colTotalQuantity'), { sortable: false }),
    column('total_net_weight', t('inventory.colTotalWeight'), { sortable: false })
  ]
  if (canViewBook) {
    countColumns.push(column('book_quantity', t('inventory.colBookQuantity')))
  }

  return [
    group(t('inventory.groupIdentity'), [
      pinned('row_number', t('inventory.colRowNumber')),
      pinned('bravo_item_code', t('inventory.colBravo')),
      pinned('item_name', t('inventory.colItemName')),
      column('manufacturer', t('inventory.colManufacturer')),
      column('batch_no', t('inventory.colBatch')),
      column('manufacturing_date', t('inventory.colManufacturingDate')),
      column('expiry_date', t('inventory.colExpiryDate')),
      column('net_weight_per_unit', t('inventory.colNetWeight')),
      column('unit_id_name', t('inventory.colUnit'), { sortable: false })
    ]),
    group(t('inventory.groupCount'), [
      column('warehouse_name', t('inventory.colWarehouse'), {
        sortable: false,
        valueGetter: () => warehouseName
      }),
      ...countColumns
    ]),
    group(t('inventory.groupCondition'), [
      column('remaining_days', t('inventory.colRemainingDays'), { sortable: false }),
      column('expiry_status', t('inventory.colExpiryStatus'), { sortable: false }),
      column('packaging_status_id_name', t('inventory.colPackaging'), { sortable: false }),
      column('label_status_id_name', t('inventory.colLabel'), { sortable: false }),
      column('appearance_status_id_name', t('inventory.colAppearance'), { sortable: false }),
      column('image_count', t('inventory.colImages'), { sortable: false, valueGetter: () => 0 })
    ]),
    group(t('inventory.groupManagement'), [
      column('branch', t('inventory.colBranch')),
      column('sales_person', t('inventory.colSales')),
      column('customer_project', t('inventory.colCustomer')),
      column('proposed_action_id_name', t('inventory.colProposed'), { sortable: false }),
      column('remark', t('inventory.colRemark')),
      column('counted_by_user_id', t('inventory.colCountedBy'), { sortable: false }),
      column('supervised_by_user_id', t('inventory.colSupervisedBy'), { sortable: false })
    ])
  ]
}

export function equipmentColumns(t: Label, canViewBook: boolean, warehouseName: string): ColGroupDef[] {
  const countColumns = [
    column('counting_date', t('inventory.colCountingDate')),
    column('actual_quantity', t('inventory.colActualQuantity'))
  ]
  if (canViewBook) {
    countColumns.unshift(column('book_quantity', t('inventory.colBookQuantity')))
  }

  return [
    group(t('inventory.groupIdentity'), [
      pinned('row_number', t('inventory.colRowNumber')),
      column('category_id_name', t('inventory.colCategory'), { sortable: false }),
      pinned('bravo_item_code', t('inventory.colBravo')),
      pinned('item_name', t('inventory.colItemName')),
      column('model_no', t('inventory.colModel')),
      column('serial_no', t('inventory.colSerial')),
      column('manufacturer', t('inventory.colManufacturer')),
      column('country_of_origin', t('inventory.colOrigin')),
      column('manufacturing_year', t('inventory.colYear')),
      column('unit_id_name', t('inventory.colUnit'), { sortable: false })
    ]),
    group(t('inventory.groupCount'), [
      column('warehouse_name', t('inventory.colWarehouse'), {
        sortable: false,
        valueGetter: () => warehouseName
      }),
      ...countColumns
    ]),
    group(t('inventory.groupCondition'), [
      column('usage_status_id_name', t('inventory.colUsage'), { sortable: false }),
      column('packaging_status_id_name', t('inventory.colPackaging'), { sortable: false }),
      column('appearance_status_id_name', t('inventory.colAppearance'), { sortable: false }),
      column('completeness_status_id_name', t('inventory.colCompleteness'), { sortable: false }),
      column('image_count', t('inventory.colImages'), { sortable: false, valueGetter: () => 0 })
    ]),
    group(t('inventory.groupManagement'), [
      column('department_branch', t('inventory.colDepartment')),
      column('sales_person', t('inventory.colSales')),
      column('customer_project', t('inventory.colCustomer')),
      column('proposed_action_id_name', t('inventory.colProposed'), { sortable: false }),
      column('remark', t('inventory.colRemark')),
      column('counted_by_user_id', t('inventory.colCountedBy'), { sortable: false }),
      column('supervised_by_user_id', t('inventory.colSupervisedBy'), { sortable: false })
    ])
  ]
}

export function chemicalFormFields(): LineField[] {
  return [
    { key: 'bravo_item_code', max: 100, labelKey: 'inventory.colBravo', type: 'text' },
    { key: 'item_name', max: 500, labelKey: 'inventory.colItemName', type: 'text', required: true },
    { key: 'manufacturer', max: 255, labelKey: 'inventory.colManufacturer', type: 'text' },
    { key: 'batch_no', max: 100, labelKey: 'inventory.colBatch', type: 'text' },
    { key: 'manufacturing_date', labelKey: 'inventory.colManufacturingDate', type: 'date' },
    { key: 'expiry_date', labelKey: 'inventory.colExpiryDate', type: 'date' },
    { key: 'net_weight_per_unit', labelKey: 'inventory.colNetWeight', type: 'decimal' },
    { key: 'unit_id', labelKey: 'inventory.colUnit', type: 'lookup', lookup: 'UNIT' },
    { key: 'counting_date', labelKey: 'inventory.colCountingDate', type: 'date', countRequired: true },
    { key: 'full_package_quantity', labelKey: 'inventory.colFullPackage', type: 'decimal', countRequired: true },
    { key: 'partial_package_quantity', labelKey: 'inventory.colPartialPackage', type: 'decimal', countRequired: true },
    { key: 'partial_net_weight', labelKey: 'inventory.colPartialWeight', type: 'decimal', countRequired: true },
    { key: 'packaging_status_id', labelKey: 'inventory.colPackaging', type: 'lookup', lookup: 'PACKAGING_STATUS' },
    { key: 'label_status_id', labelKey: 'inventory.colLabel', type: 'lookup', lookup: 'LABEL_STATUS' },
    { key: 'appearance_status_id', labelKey: 'inventory.colAppearance', type: 'lookup', lookup: 'CHEMICAL_APPEARANCE' },
    { key: 'branch', max: 255, labelKey: 'inventory.colBranch', type: 'text' },
    { key: 'sales_person', max: 255, labelKey: 'inventory.colSales', type: 'text' },
    { key: 'customer_project', max: 500, labelKey: 'inventory.colCustomer', type: 'text' },
    { key: 'proposed_action_id', labelKey: 'inventory.colProposed', type: 'lookup', lookup: 'PROPOSED_ACTION', excludeCodes: ['cach_ly_cho_danh_gia_khong_phay'] },
    { key: 'remark', max: 4000, labelKey: 'inventory.colRemark', type: 'textarea' }
  ]
}

export function equipmentFormFields(): LineField[] {
  return [
    { key: 'category_id', labelKey: 'inventory.colCategory', type: 'lookup', lookup: 'EQUIPMENT_CATEGORY' },
    { key: 'bravo_item_code', max: 100, labelKey: 'inventory.colBravo', type: 'text' },
    { key: 'item_name', max: 500, labelKey: 'inventory.colItemName', type: 'text', required: true },
    { key: 'model_no', max: 100, labelKey: 'inventory.colModel', type: 'text' },
    { key: 'serial_no', max: 100, labelKey: 'inventory.colSerial', type: 'text' },
    { key: 'manufacturer', max: 255, labelKey: 'inventory.colManufacturer', type: 'text' },
    { key: 'country_of_origin', max: 100, labelKey: 'inventory.colOrigin', type: 'text' },
    { key: 'manufacturing_year', labelKey: 'inventory.colYear', type: 'year' },
    { key: 'unit_id', labelKey: 'inventory.colUnit', type: 'lookup', lookup: 'UNIT' },
    { key: 'counting_date', labelKey: 'inventory.colCountingDate', type: 'date', countRequired: true },
    { key: 'actual_quantity', labelKey: 'inventory.colActualQuantity', type: 'decimal', countRequired: true },
    { key: 'usage_status_id', labelKey: 'inventory.colUsage', type: 'lookup', lookup: 'USAGE_STATUS' },
    { key: 'packaging_status_id', labelKey: 'inventory.colPackaging', type: 'lookup', lookup: 'PACKAGING_STATUS' },
    { key: 'appearance_status_id', labelKey: 'inventory.colAppearance', type: 'lookup', lookup: 'EQUIPMENT_APPEARANCE' },
    { key: 'completeness_status_id', labelKey: 'inventory.colCompleteness', type: 'lookup', lookup: 'COMPLETENESS_STATUS' },
    { key: 'department_branch', max: 255, labelKey: 'inventory.colDepartment', type: 'text' },
    { key: 'sales_person', max: 255, labelKey: 'inventory.colSales', type: 'text' },
    { key: 'customer_project', max: 500, labelKey: 'inventory.colCustomer', type: 'text' },
    { key: 'proposed_action_id', labelKey: 'inventory.colProposed', type: 'lookup', lookup: 'PROPOSED_ACTION', excludeCodes: ['cach_ly_cho_danh_gia'] },
    { key: 'remark', max: 4000, labelKey: 'inventory.colRemark', type: 'textarea' }
  ]
}

export function chemicalCountFields(): LineField[] {
  return chemicalFormFields().filter(field => [
    'counting_date',
    'full_package_quantity',
    'partial_package_quantity',
    'partial_net_weight',
    'packaging_status_id',
    'label_status_id',
    'appearance_status_id',
    'remark'
  ].includes(field.key))
}

export function equipmentCountFields(): LineField[] {
  return equipmentFormFields().filter(field => [
    'counting_date',
    'actual_quantity',
    'usage_status_id',
    'packaging_status_id',
    'appearance_status_id',
    'completeness_status_id',
    'remark'
  ].includes(field.key))
}

export function linePayload(fields: LineField[], form: Record<string, string>): Record<string, string | number | null> {
  const body: Record<string, string | number | null> = {}
  for (const field of fields) {
    const raw = (form[field.key] ?? '').trim()
    if (raw === '') {
      body[field.key] = null
      continue
    }
    if (field.type === 'lookup' || field.type === 'year') {
      body[field.key] = Number(raw)
      continue
    }
    body[field.key] = raw
  }
  return body
}
