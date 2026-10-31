<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import type { ColDef, IDatasource, IGetRowsParams } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import {
  createServerSideDatasource,
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridInfiniteList,
  useAgGridForm
} from '~/composables/useAgGrid'
import { useFormat } from '~/composables/useFormat'
import {
  useLookup,
  type BankLookupItem,
  type LookupItem
} from '~/composables/useLookup'
import type { SupplierRow, SupplierShowResponse, SupplierUpdatePayload } from '~/composables/useSupplier'
import {
  buildSupplierCompanyProfileSections,
  SUPPLIER_COMPANY_FIELD_ACCENT,
  SUPPLIER_COMPANY_FIELD_ICONS,
  type SupplierCompanyFieldKey,
  useSupplier
} from '~/composables/useSupplier'
import type { SupplierListUser, SystemUser } from '~/composables/useSystemUsers'
import { usePmsxSupplierUsers } from '~/composables/useSystemUsers'
import { calendarDateToIso, parseDateToCalendar } from '~/utils/dateInput'
import { resolveImageDisplaySrc } from '~/utils/image'
import { getApiFieldErrors, getApiErrorDisplay, getApiMessage } from '~/utils/response'
import '../../supplier/profile/supplier-profile.page.css'

const USERNAME_STRICT_REGEX = /^[a-zA-Z0-9][a-zA-Z0-9._-]{2,99}$/
const SUPPLIER_TEL_REGEX = /^(0[0-9]{9,10}|\+[1-9][0-9]{6,14})$/

const HIDDEN_DATA_COLUMN_KEYS = new Set<string>(['id'])
const DISPLAY_COLUMN_ORDER: readonly string[] = ['code', 'name']

const { t } = useTranslation()
const { formatDate } = useFormat()
const auth = useAuth()
const canViewSupplierUsers = computed(() => auth.canManageSupplierUsers.value)
const colLabel = useAgGridColumnLabel()
useHead(() => ({ title: t('pmsxSupplier.pageTitle') }))
definePageMeta({
  middleware: 'auth'
})

const supplierApi = useSupplier()
const personnelUsersApi = usePmsxSupplierUsers()
const personnelLookupApi = useLookup()
const toast = useToast()
const listLoading = ref(true)
const listInitialized = ref(false)
const columnKeys = ref<string[]>([...DISPLAY_COLUMN_ORDER])

const editLoading = ref(false)
const editError = ref<string | null>(null)
const editData = ref<SupplierShowResponse['data'] | null>(null)
const editingSupplierId = ref<number | null>(null)
const supplierEditing = ref(false)
const supplierUpdating = ref(false)
const supplierBaselineCode = ref('')
const supplierFieldErrors = ref<Record<string, string>>({})
const supplierForm = ref({
  code: '',
  name: '',
  name2: '',
  short_name: '',
  tax_reg_no: '',
  address: '',
  billing_address: '',
  representative_name: '',
  representative_tel: '',
  tel: '',
  representative_email: '',
  fax: '',
  birthday: '',
  bank_account_no: '',
  bank_id: undefined as number | undefined,
  territory_code: ''
})
const bankOptions = ref<BankLookupItem[]>([])
const banksLoading = ref(false)
const bankSearchTerm = ref('')
const bankSelectOpen = ref(false)
const bankSelectMountRef = ref<HTMLElement | null>(null)
const bankPage = ref(1)
const bankLastPage = ref(1)
const bankPageSize = 50
let bankFetchSeq = 0
let bankSearchTimer: ReturnType<typeof setTimeout> | null = null
let bankSelectScrollEl: HTMLElement | null = null
let bankScrollPollTimer: ReturnType<typeof setInterval> | null = null
let bankScrollSetupTimer: ReturnType<typeof setTimeout> | null = null

const spCardUi = {
  body: 'p-0 sm:p-0',
  header: 'qr-rfq-card__header'
}

function supplierFieldIcon(key: SupplierCompanyFieldKey): string {
  return SUPPLIER_COMPANY_FIELD_ICONS[key]
}

function supplierFieldAccent(key: SupplierCompanyFieldKey) {
  return SUPPLIER_COMPANY_FIELD_ACCENT[key]
}

const supplierProfileSections = computed(() => buildSupplierCompanyProfileSections(t))

const bankPinnedItem = computed(() => {
  const id = supplierEditing.value
    ? supplierForm.value.bank_id
    : editData.value?.supplier?.bank_id
  if (id == null || Number(id) <= 0) return null
  const numericId = Number(id)
  const fromOptions = bankOptions.value.find(item => item.id === numericId)?.name
  const fromSupplier = String(editData.value?.supplier?.bank_name ?? '').trim()
  const label = fromOptions || fromSupplier || String(numericId)
  return { value: numericId, label }
})

const bankSelectItems = computed(() => {
  const map = new Map<number, { label: string, value: number }>()
  const pinned = bankPinnedItem.value
  if (pinned) map.set(pinned.value, pinned)
  for (const item of bankOptions.value) {
    map.set(item.id, { label: item.name, value: item.id })
  }
  return [...map.values()]
})

const supplierBirthDateForInput = computed({
  get: () => parseDateToCalendar(supplierForm.value.birthday) as never,
  set: (value: never) => {
    supplierForm.value.birthday = calendarDateToIso(value)
  }
})

const supplierCompanyActionLabel = computed(() =>
  supplierEditing.value ? t('common.update') : t('common.edit')
)

const supplierCompanyActionIcon = computed(() =>
  supplierEditing.value ? 'i-lucide-save' : 'i-lucide-pencil'
)

function supplierFieldFormError(key: SupplierCompanyFieldKey): string | undefined {
  if (key !== 'code' && key !== 'name') return undefined
  return supplierFieldErrors.value[key]
}

function supplierFieldDisplayValue(key: SupplierCompanyFieldKey): string {
  if (key === 'bank_id') {
    if (supplierEditing.value) {
      return bankPinnedItem.value?.label
        ?? bankSelectItems.value.find(item => item.value === supplierForm.value.bank_id)?.label
        ?? ''
    }
    return String(editData.value?.supplier?.bank_name ?? '').trim()
  }
  if (key === 'birthday') {
    const raw = supplierEditing.value
      ? supplierForm.value.birthday
      : editData.value?.supplier?.birthday
    return formatDate(raw)
  }
  if (supplierEditing.value) {
    return String(supplierForm.value[key] ?? '').trim()
  }
  const supplier = editData.value?.supplier
  if (!supplier) return ''
  return String(supplier[key] ?? '').trim()
}

function computeOrderedColumnKeys(keys: string[]): string[] {
  const visible = keys.filter(k => !HIDDEN_DATA_COLUMN_KEYS.has(k))
  const ordered: string[] = []
  for (const k of DISPLAY_COLUMN_ORDER) {
    if (visible.includes(k)) ordered.push(k)
  }
  for (const k of visible) {
    if (!ordered.includes(k)) ordered.push(k)
  }
  return ordered.length ? ordered : [...DISPLAY_COLUMN_ORDER]
}

function keysEqual(a: string[], b: string[]): boolean {
  return a.length === b.length && a.every((k, i) => k === b[i])
}

function createDatasource(): IDatasource {
  return createServerSideDatasource<SupplierRow>(
    50,
    (payload: GridRequestPayload, request: IGetRowsParams) => {
      const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
      return {
        ...payload,
        filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
      }
    },
    (payload) => {
      if (!listInitialized.value) {
        listLoading.value = true
      }
      return supplierApi.list(payload)
    },
    (items) => {
      if (columnKeys.value.length <= DISPLAY_COLUMN_ORDER.length && items.length > 0) {
        const first = items[0]
        if (first && typeof first === 'object') {
          const next = computeOrderedColumnKeys(Object.keys(first))
          if (!keysEqual(columnKeys.value, next)) {
            columnKeys.value = next
          }
        }
      }
      listGrid.loadError.value = null
      listInitialized.value = true
      listLoading.value = false
    },
    (err) => {
      listGrid.loadError.value = getApiErrorDisplay(err)
      listInitialized.value = true
      listLoading.value = false
    }
  )
}

const listGrid = useAgGridInfiniteList({
  createDatasource
})

function getRowId(params: { data?: SupplierRow }): string {
  const row = params.data
  if (!row) return ''
  const raw = row.id
  return raw == null ? '' : String(raw)
}

async function beginSupplierLoad(id: number) {
  editingSupplierId.value = id
  editLoading.value = true
  editError.value = null
  editData.value = null
  supplierEditing.value = false
  clearSupplierFieldErrors()
  syncSupplierFormFromData(null)
}

function syncSupplierFormFromData(data: SupplierShowResponse['data'] | null) {
  const supplier = data?.supplier
  supplierForm.value = {
    code: supplier?.code ?? '',
    name: supplier?.name ?? '',
    name2: supplier?.name2 ?? '',
    short_name: supplier?.short_name ?? '',
    tax_reg_no: supplier?.tax_reg_no ?? '',
    address: supplier?.address ?? '',
    billing_address: supplier?.billing_address ?? '',
    representative_name: supplier?.representative_name ?? '',
    representative_tel: supplier?.representative_tel ?? '',
    tel: supplier?.tel ?? '',
    representative_email: supplier?.representative_email ?? '',
    fax: supplier?.fax ?? '',
    birthday: supplier?.birthday ?? '',
    bank_account_no: supplier?.bank_account_no ?? '',
    bank_id: supplier?.bank_id != null ? Number(supplier.bank_id) : undefined,
    territory_code: supplier?.territory_code ?? ''
  }
}

function applySupplierDetail(data: unknown) {
  const payload = data as SupplierShowResponse['data']
  editData.value = payload
  if (!supplierEditing.value) {
    syncSupplierFormFromData(payload)
  }
  editLoading.value = false
}

function clearSupplierFieldErrors() {
  supplierFieldErrors.value = {}
}

function applySupplierFieldErrors(errors: { name: string, message: string }[]) {
  const next: Record<string, string> = {}
  for (const item of errors) {
    if (item.name === 'code' || item.name === 'name') {
      next[item.name] = item.message
    }
  }
  supplierFieldErrors.value = next
}

function validateSupplierCompanyForm(): { name: string, message: string }[] {
  const errors: { name: string, message: string }[] = []
  if (!supplierForm.value.code.trim()) {
    errors.push({ name: 'code', message: t('pmsxSupplier.codeRequired') })
  }
  if (!supplierForm.value.name.trim()) {
    errors.push({ name: 'name', message: t('pmsxSupplier.nameRequired') })
  }
  return errors
}

function beginSupplierCompanyEdit() {
  syncSupplierFormFromData(editData.value)
  supplierBaselineCode.value = String(supplierForm.value.code ?? '').trim()
  clearSupplierFieldErrors()
  supplierEditing.value = true
}

function handleSupplierActionError(error: unknown) {
  editError.value = getApiErrorDisplay(error)
  editLoading.value = false
}

const gridActions = computed<AgGridActionsConfig>(() => ({
  onBeforeEditLoad: id => void beginSupplierLoad(Number(id)),
  onEditLoad: applySupplierDetail,
  onActionError: error => handleSupplierActionError(error),
  edit: {
    size: 'fullscreen',
    fetch: id => supplierApi.show(Number(id))
  },
  delete: { hide: true }
}))

async function submitSupplierUpdate() {
  const supplierId = editingSupplierId.value
  if (supplierId == null || supplierUpdating.value) return

  clearSupplierFieldErrors()
  const clientErrors = validateSupplierCompanyForm()
  if (clientErrors.length) {
    applySupplierFieldErrors(clientErrors)
    return
  }

  supplierUpdating.value = true
  try {
    const payload: Record<string, string | number> = {
      code: supplierForm.value.code.trim(),
      name: supplierForm.value.name.trim()
    }
    const addIfHasValue = (key: string, value: string) => {
      const normalized = value.trim()
      if (normalized !== '') payload[key] = normalized
    }

    addIfHasValue('name2', supplierForm.value.name2)
    addIfHasValue('short_name', supplierForm.value.short_name)
    addIfHasValue('tax_reg_no', supplierForm.value.tax_reg_no)
    addIfHasValue('address', supplierForm.value.address)
    addIfHasValue('billing_address', supplierForm.value.billing_address)
    addIfHasValue('representative_name', supplierForm.value.representative_name)
    addIfHasValue('representative_tel', supplierForm.value.representative_tel)
    addIfHasValue('tel', supplierForm.value.tel)
    addIfHasValue('fax', supplierForm.value.fax)
    addIfHasValue('territory_code', supplierForm.value.territory_code)
    addIfHasValue('bank_account_no', supplierForm.value.bank_account_no)
    addIfHasValue('birthday', supplierForm.value.birthday)
    addIfHasValue('representative_email', supplierForm.value.representative_email.trim().toLowerCase())

    if (supplierForm.value.bank_id != null && supplierForm.value.bank_id > 0) {
      payload.bank_id = supplierForm.value.bank_id
    }

    const res = await supplierApi.update(supplierId, payload as SupplierUpdatePayload)
    const codeChanged = supplierBaselineCode.value !== supplierForm.value.code.trim()
    editData.value = res.data
    syncSupplierFormFromData(res.data)
    supplierBaselineCode.value = String(supplierForm.value.code ?? '').trim()
    supplierEditing.value = false
    if (codeChanged) {
      personnelGridRef.value?.reload()
      void fetchPersonnelLookups()
    }
    toast.add({
      title: res.message?.trim() || getApiMessage(res),
      color: 'success',
      icon: 'i-lucide-check'
    })
    listGrid.reload()
  } catch (err) {
    const fieldErrors = getApiFieldErrors(err).filter(item => item.name === 'code' || item.name === 'name')
    if (fieldErrors.length) {
      applySupplierFieldErrors(fieldErrors)
      return
    }
    toast.add({
      title: getApiErrorDisplay(err),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  } finally {
    supplierUpdating.value = false
  }
}

async function onSupplierCompanyActionClick() {
  if (supplierUpdating.value) return
  if (!supplierEditing.value) {
    beginSupplierCompanyEdit()
    return
  }
  await submitSupplierUpdate()
}

function isBankSelectScrollable(el: HTMLElement) {
  const style = getComputedStyle(el)
  const overflowY = style.overflowY
  if (!['auto', 'scroll', 'overlay'].includes(overflowY)) return false
  return el.scrollHeight > el.clientHeight + 2
}

function isBankSelectViewport(el: HTMLElement) {
  if (!isBankSelectScrollable(el)) return false
  if (el.closest('[data-state="open"]')) return true
  return Boolean(
    el.closest('[role="listbox"]')
    || el.querySelector('[role="option"]')
  )
}

function findBankSelectScrollEl(): HTMLElement | null {
  const openPanels = document.querySelectorAll<HTMLElement>('[data-state="open"]')
  for (const panel of openPanels) {
    const viewports = panel.querySelectorAll<HTMLElement>('.overflow-y-auto, [data-reka-combobox-viewport]')
    for (const viewport of viewports) {
      if (isBankSelectViewport(viewport)) return viewport
    }
  }

  const mount = bankSelectMountRef.value
  if (mount) {
    const trigger = mount.querySelector<HTMLElement>('button, [role="combobox"]')
    const controlsId = trigger?.getAttribute('aria-controls')
    if (controlsId) {
      const controlled = document.getElementById(controlsId)
      const viewport = controlled?.querySelector<HTMLElement>('.overflow-y-auto')
      if (viewport && isBankSelectScrollable(viewport)) return viewport
    }
  }

  const listboxes = Array.from(document.querySelectorAll<HTMLElement>('[role="listbox"]'))
  for (let i = listboxes.length - 1; i >= 0; i--) {
    const listbox = listboxes[i]
    if (!listbox) continue
    const style = getComputedStyle(listbox)
    if (style.display === 'none' || style.visibility === 'hidden') continue
    let el: HTMLElement | null = listbox
    while (el) {
      if (isBankSelectViewport(el)) return el
      el = el.parentElement
    }
  }

  const scrollables = Array.from(document.querySelectorAll<HTMLElement>('.overflow-y-auto'))
  for (let i = scrollables.length - 1; i >= 0; i--) {
    const el = scrollables[i]
    if (!el) continue
    if (isBankSelectViewport(el)) return el
  }

  return null
}

function stopBankScrollPoll() {
  if (bankScrollPollTimer) {
    clearInterval(bankScrollPollTimer)
    bankScrollPollTimer = null
  }
}

function stopBankScrollSetupRetries() {
  if (bankScrollSetupTimer) {
    clearTimeout(bankScrollSetupTimer)
    bankScrollSetupTimer = null
  }
}

function canLoadMoreBanks() {
  return bankSelectOpen.value
    && !banksLoading.value
    && bankPage.value < bankLastPage.value
}

function tryLoadMoreBanksFromViewport() {
  if (!canLoadMoreBanks()) return
  const el = bankSelectScrollEl ?? findBankSelectScrollEl()
  if (!el) return
  if (!bankSelectScrollEl) {
    bankSelectScrollEl = el
    bankSelectScrollEl.addEventListener('scroll', onBankSelectViewportScroll, { passive: true })
  }
  const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 48
  if (nearBottom) {
    void fetchBanksForPicker(bankSearchTerm.value.trim(), 'append')
  }
}

function startBankScrollPoll() {
  stopBankScrollPoll()
  bankScrollPollTimer = setInterval(() => {
    if (!bankSelectOpen.value) return
    tryLoadMoreBanksFromViewport()
  }, 250)
}

function teardownBankSelectScroll() {
  stopBankScrollPoll()
  stopBankScrollSetupRetries()
  if (bankSelectScrollEl) {
    bankSelectScrollEl.removeEventListener('scroll', onBankSelectViewportScroll)
    bankSelectScrollEl = null
  }
}

function onBankSelectViewportScroll() {
  tryLoadMoreBanksFromViewport()
}

async function setupBankSelectScroll() {
  teardownBankSelectScroll()
  await nextTick()
  await new Promise<void>((resolve) => {
    requestAnimationFrame(() => requestAnimationFrame(() => resolve()))
  })
  if (!bankSelectOpen.value) return

  const scrollEl = findBankSelectScrollEl()
  if (scrollEl) {
    bankSelectScrollEl = scrollEl
    bankSelectScrollEl.addEventListener('scroll', onBankSelectViewportScroll, { passive: true })
  }
  startBankScrollPoll()
}

function scheduleBankSelectScrollSetup(retries = 12) {
  stopBankScrollSetupRetries()
  let attempt = 0
  const tick = () => {
    if (!bankSelectOpen.value) return
    attempt++
    void setupBankSelectScroll()
    if (attempt < retries && bankSelectOpen.value && !bankSelectScrollEl) {
      bankScrollSetupTimer = setTimeout(tick, 80)
    }
  }
  tick()
}

async function autoloadBankSelectUntilScrollableOrLastPage() {
  let guard = 0
  while (
    guard < 10
    && bankSelectOpen.value
    && !banksLoading.value
    && bankPage.value < bankLastPage.value
  ) {
    await setupBankSelectScroll()
    const el = bankSelectScrollEl
    if (!el) return
    if (el.scrollHeight > el.clientHeight + 12) break
    guard++
    await fetchBanksForPicker(bankSearchTerm.value.trim(), 'append')
  }
  await setupBankSelectScroll()
}

function bindBankSelectMount(el: Element | { $el?: Element } | null) {
  if (el instanceof HTMLElement) {
    bankSelectMountRef.value = el
    return
  }
  if (el && '$el' in el && el.$el instanceof HTMLElement) {
    bankSelectMountRef.value = el.$el
    return
  }
  bankSelectMountRef.value = null
}

async function fetchBanksForPicker(q: string, mode: 'reset' | 'append' = 'reset') {
  const seq = ++bankFetchSeq
  banksLoading.value = true
  try {
    const page = mode === 'append' ? bankPage.value + 1 : 1
    const res = await personnelLookupApi.getBanks({
      q: q || undefined,
      page,
      per_page: bankPageSize
    })
    if (seq !== bankFetchSeq) return

    const items = res.data?.items ?? []
    bankLastPage.value = Math.max(1, Number(res.data?.pagination?.last_page ?? 1))

    if (mode === 'append') {
      const seen = new Set(bankOptions.value.map(item => item.id))
      const merged = [...bankOptions.value]
      for (const item of items) {
        if (seen.has(item.id)) continue
        seen.add(item.id)
        merged.push(item)
      }
      bankOptions.value = merged
      bankPage.value = page
    } else {
      bankOptions.value = items
      bankPage.value = 1
    }
  } catch {
    if (seq === bankFetchSeq) {
      bankOptions.value = []
      bankPage.value = 1
      bankLastPage.value = 1
    }
  } finally {
    if (seq === bankFetchSeq) {
      banksLoading.value = false
      if (bankSelectOpen.value) {
        void nextTick().then(async () => {
          if (mode === 'reset') {
            await autoloadBankSelectUntilScrollableOrLastPage()
          }
          scheduleBankSelectScrollSetup()
        })
      }
    }
  }
}

function onBankSelectOpen(open: boolean) {
  bankSelectOpen.value = open
  if (!open) {
    teardownBankSelectScroll()
    return
  }
  if (bankOptions.value.length === 0 && !banksLoading.value) {
    void fetchBanksForPicker(bankSearchTerm.value.trim(), 'reset')
  } else {
    scheduleBankSelectScrollSetup()
  }
}

watch(bankSearchTerm, (term) => {
  if (!bankSelectOpen.value) return
  if (bankSearchTimer) clearTimeout(bankSearchTimer)
  bankSearchTimer = setTimeout(() => {
    void fetchBanksForPicker(term.trim(), 'reset')
  }, 300)
})

const columnDefs = computed<ColDef<SupplierRow>[]>(() => {
  if (!columnKeys.value.length) return []

  return columnKeys.value.map(key => ({
    field: key,
    headerName: colLabel(key),
    headerTooltip: colLabel(key),
    tooltipValueGetter: ({ value }) => (value != null && value !== '' ? String(value) : ''),
    valueFormatter: ({ value }) => (value != null && value !== '' ? String(value) : '')
  }))
})

const personnelCustomerId = computed(() => Number(editData.value?.supplier?.id ?? 0) || null)

const personnelLoading = ref(true)
const personnelInitialized = ref(false)
const personnelLoadError = ref<string | null>(null)
const personnelGridRef = ref<{ reload: () => void } | null>(null)

const personnelSaving = ref(false)
const personnelDetailLoading = ref(false)
const personnelEditingId = ref<number | null>(null)
const personnelProfileImageDisplay = ref<string | null>(null)
const personnelProfileImagePending = ref<string | null>(null)
type PersonnelFormFieldError = { name: string, message: string }

const personnelUserFormRef = ref<{ setErrors: (errors: PersonnelFormFieldError[]) => void } | null>(null)
const personnelFieldErrors = ref<Record<string, string>>({})

const personnelForm = reactive({
  username: '',
  email: '',
  password: '',
  status: true,
  language: 'vi' as 'vi' | 'en',
  tel: '',
  name: '',
  gender: '',
  employee_id_qltt: undefined as number | undefined,
  employee_id_qlgt: undefined as number | undefined
})

const personnelGenderOptions = ref<LookupItem[]>([])
const personnelGenderSelectItems = computed(() =>
  personnelGenderOptions.value.map(item => ({ label: item.name, value: item.code }))
)

const personnelStatusItems = [
  { label: t('systemSetup.statusActive'), value: true },
  { label: t('systemSetup.statusInactive'), value: false }
]

const personnelLanguageItems = [
  { label: t('language.vietnamese'), value: 'vi' },
  { label: t('language.english'), value: 'en' }
]

function clearPersonnelFormErrors() {
  personnelFieldErrors.value = {}
  personnelUserFormRef.value?.setErrors([])
}

function applyPersonnelFieldErrors(errors: PersonnelFormFieldError[]) {
  const next: Record<string, string> = {}
  for (const item of errors) next[item.name] = item.message
  personnelFieldErrors.value = next
}

function normalizeSupplierTel(input: string): string {
  const trimmed = input.trim()
  if (!trimmed) return ''

  const digits = trimmed.replace(/\D/g, '')
  if (!digits) return ''

  if (digits.startsWith('84') && digits.length >= 11) return `0${digits.slice(2)}`
  if (digits.startsWith('0') && digits.length >= 10 && digits.length <= 11) return digits

  return `+${digits}`
}

function normalizePersonnelAccountFields() {
  personnelForm.username = personnelForm.username.trim()
  personnelForm.email = personnelForm.email.trim().toLowerCase()
  personnelForm.tel = normalizeSupplierTel(personnelForm.tel)
}

function resolvePersonnelCustomerId(): number | null {
  const id = Number(personnelCustomerId.value ?? 0)
  return Number.isFinite(id) && id > 0 ? id : null
}

function validatePersonnelAccountForm(): PersonnelFormFieldError[] {
  const errors: PersonnelFormFieldError[] = []
  const username = personnelForm.username.trim()

  if (!username) {
    errors.push({ name: 'username', message: t('systemSetup.validation.usernameRequired') })
  } else if (username.length < 3 || username.length > 100 || !USERNAME_STRICT_REGEX.test(username)) {
    errors.push({ name: 'username', message: t('systemSetup.validation.usernameStrictFormat') })
  }

  const email = personnelForm.email.trim().toLowerCase()
  if (!email) {
    errors.push({ name: 'email', message: t('systemSetup.validation.emailRequired') })
  } else if (email.length > 255 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    errors.push({ name: 'email', message: t('systemSetup.validation.emailInvalid') })
  }

  const tel = normalizeSupplierTel(personnelForm.tel)
  if (tel && !SUPPLIER_TEL_REGEX.test(tel)) {
    errors.push({ name: 'tel', message: t('systemSetup.validation.telInvalid') })
  }

  if (!personnelForm.password.trim() && personnelEditingId.value == null) {
    errors.push({ name: 'password', message: t('systemSetup.passwordRequired') })
  }

  if (!personnelForm.name.trim()) {
    errors.push({ name: 'name', message: t('systemSetup.validation.nameRequired') })
  }

  if (!personnelForm.gender.trim()) {
    errors.push({ name: 'gender', message: t('systemSetup.validation.genderRequired') })
  }

  return errors
}

const personnelGridActions = computed<AgGridActionsConfig>(() => ({
  edit: {
    size: '2xl',
    idField: 'id',
    onClick: (row) => {
      const listRow = row as SupplierListUser
      if (listRow.id == null) return
      beginEditPersonnelFromListRow(listRow)
      void loadPersonnelUserDetail(listRow.id)
    }
  },
  delete: {
    idField: 'id',
    tooltip: t('common.delete'),
    message: t('systemSetup.confirmDeleteUser'),
    remove: id => personnelUsersApi.deleteUser(Number(id))
  },
  extraActions: [
    {
      key: 'unlock',
      icon: 'i-lucide-lock-open',
      tooltip: t('systemSetup.unlockUser'),
      color: 'warning',
      variant: 'soft',
      show: row => (row as SupplierListUser).is_locked === true,
      message: t('systemSetup.confirmUnlockUser'),
      confirmLabel: t('systemSetup.unlockUser'),
      onConfirm: (row) => {
        void unlockPersonnelUserFromList(row as SupplierListUser)
      }
    }
  ]
}))

async function unlockPersonnelUserFromList(row: SupplierListUser) {
  try {
    const res = await personnelUsersApi.unlockUser(row.id)
    toast.add({
      title: res.message?.trim() || t('systemSetup.unlockUserSuccess'),
      color: 'success',
      icon: 'i-lucide-lock-open'
    })
    personnelGridRef.value?.reload()
  } catch (e: unknown) {
    toast.add({
      title: getApiErrorDisplay(e),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  }
}

const personnelGridCreate = computed<AgGridCreateConfig>(() => ({
  size: '2xl',
  disabled: !personnelCustomerId.value
}))

const personnelColumnDefs = computed<ColDef<SupplierListUser>[]>(() => [
  {
    field: 'name',
    headerName: colLabel('full_name'),
    headerTooltip: colLabel('full_name'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'username',
    headerName: colLabel('username'),
    headerTooltip: colLabel('username'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'tel',
    headerName: colLabel('tel'),
    headerTooltip: colLabel('tel'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'email',
    headerName: colLabel('email'),
    headerTooltip: colLabel('email'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  }
])

function createPersonnelDatasource(): IDatasource {
  const id = personnelCustomerId.value
  return createServerSideDatasource<SupplierListUser>(
    50,
    (payload: GridRequestPayload, request: IGetRowsParams) => {
      const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
      return {
        ...payload,
        filters: {
          'profile.customer_id': { filterType: 'number', type: 'equals', filter: id },
          ...filterModel
        }
      }
    },
    (payload) => {
      personnelLoadError.value = null
      if (!personnelInitialized.value) personnelLoading.value = true
      return personnelUsersApi.listUsers(payload)
    },
    () => {
      personnelInitialized.value = true
      personnelLoading.value = false
    },
    (e) => {
      personnelLoadError.value = getApiErrorDisplay(e)
      personnelInitialized.value = true
      personnelLoading.value = false
    }
  )
}

watch(personnelCustomerId, (id) => {
  if (!id) return
  void fetchPersonnelLookups()
})

function resetPersonnelForm() {
  clearPersonnelFormErrors()
  personnelDetailLoading.value = false
  personnelEditingId.value = null
  personnelForm.username = ''
  personnelForm.email = ''
  personnelForm.password = ''
  personnelForm.status = true
  personnelForm.language = 'vi'
  personnelForm.tel = ''
  personnelForm.name = ''
  personnelForm.gender = ''
  personnelForm.employee_id_qltt = undefined
  personnelForm.employee_id_qlgt = undefined
  personnelProfileImageDisplay.value = null
  personnelProfileImagePending.value = null
  void fetchPersonnelLookups()
}

function beginEditPersonnelFromListRow(row: SupplierListUser) {
  clearPersonnelFormErrors()
  personnelEditingId.value = row.id ?? null
  personnelForm.username = row.username
  personnelForm.email = ''
  personnelForm.password = ''
  personnelForm.status = true
  personnelForm.language = 'vi'
  personnelForm.tel = ''
  personnelForm.name = ''
  personnelForm.gender = ''
  personnelForm.employee_id_qltt = undefined
  personnelForm.employee_id_qlgt = undefined
  personnelProfileImageDisplay.value = null
  personnelProfileImagePending.value = null
  personnelDetailLoading.value = true
  void fetchPersonnelLookups()
}

async function loadPersonnelUserDetail(id: number) {
  try {
    const res = await personnelUsersApi.showUser(id)
    await applyPersonnelUserFromApi(res.data)
  } catch (e: unknown) {
    toast.add({
      title: getApiErrorDisplay(e),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  } finally {
    personnelDetailLoading.value = false
  }
}

function applyPersonnelUserFromApi(data: unknown) {
  const user = data as SystemUser
  personnelEditingId.value = user.id
  if (!personnelForm.username.trim()) {
    personnelForm.username = user.username
  }
  personnelForm.email = user.profile?.email ?? ''
  personnelForm.password = ''
  personnelForm.status = user.status === 'active'
  personnelForm.language = user.language as 'vi' | 'en'
  const pr = user.profile
  personnelForm.tel = pr?.tel ?? ''
  personnelForm.name = pr?.name ?? ''
  personnelForm.gender = pr?.gender != null && String(pr.gender).trim() !== '' ? String(pr.gender) : ''
  personnelForm.employee_id_qltt = pr?.employee_id_qltt != null ? Number(pr.employee_id_qltt) : undefined
  personnelForm.employee_id_qlgt = pr?.employee_id_qlgt != null ? Number(pr.employee_id_qlgt) : undefined
  personnelProfileImageDisplay.value = resolveImageDisplaySrc(pr as { image?: string | null, image_url?: string | null })
  personnelProfileImagePending.value = null
}

const { formKey: personnelFormKey, refreshForm: refreshPersonnelForm } = useAgGridForm({
  reset: resetPersonnelForm
})

function buildPersonnelPayload(imageOverride?: string | null): Record<string, unknown> {
  normalizePersonnelAccountFields()
  const isCreate = personnelEditingId.value == null
  const body: Record<string, unknown> = {
    username: personnelForm.username,
    language: personnelForm.language,
    email: personnelForm.email.trim(),
    name: personnelForm.name.trim(),
    gender: personnelForm.gender.trim(),
    status: personnelForm.status
  }

  const tel = personnelForm.tel.trim()
  if (tel) body.tel = tel

  if (isCreate) {
    body.password = personnelForm.password
    const customerId = resolvePersonnelCustomerId()
    if (customerId != null) body.customer_id = customerId
  } else if (personnelForm.password.trim()) {
    body.password = personnelForm.password
  }

  const image = imageOverride ?? personnelProfileImagePending.value
  if (image) body.image = image

  return body
}

async function submitPersonnelForm() {
  clearPersonnelFormErrors()

  const clientErrors = validatePersonnelAccountForm()
  if (clientErrors.length) {
    applyPersonnelFieldErrors(clientErrors)
    await nextTick()
    personnelUserFormRef.value?.setErrors(clientErrors)
    return
  }

  personnelSaving.value = true
  try {
    const pendingImage = personnelProfileImagePending.value
    const payload = buildPersonnelPayload(pendingImage)
    const isCreate = personnelEditingId.value == null
    if (isCreate) {
      const res = await personnelUsersApi.createUser(payload) as { message?: string }
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-check' })
      personnelGridRef.value?.reload()
      refreshPersonnelForm()
    } else if (personnelEditingId.value != null) {
      const putBody = { ...payload }
      if (!personnelForm.password.trim()) delete putBody.password
      const res = await personnelUsersApi.updateUser(personnelEditingId.value, putBody) as { message?: string, data?: SystemUser }
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-check' })
      if (res.data) {
        await applyPersonnelUserFromApi(res.data)
      }
      if (pendingImage) {
        personnelProfileImageDisplay.value = pendingImage
      }
      personnelProfileImagePending.value = null
      personnelGridRef.value?.reload()
    }
  } catch (e: unknown) {
    const list = getApiFieldErrors(e)
    if (list.length) {
      applyPersonnelFieldErrors(list)
      await nextTick()
      await nextTick()
      personnelUserFormRef.value?.setErrors(list)
    } else {
      toast.add({
        title: getApiErrorDisplay(e),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    }
  } finally {
    personnelSaving.value = false
  }
}

async function fetchPersonnelLookups() {
  try {
    const gendersRes = await personnelLookupApi.getGenders()
    personnelGenderOptions.value = gendersRes.data ?? []
  } catch {
    personnelGenderOptions.value = []
  }
}

onMounted(async () => {
  try {
    await fetchPersonnelLookups()
  } catch {
    personnelLoadError.value = t('systemSetup.loadLookupsError')
  }
})
</script>

<template>
  <div class="flex flex-col gap-3">
    <CommonAgGrid
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="gridActions"
      :checkbox="false"
      :refresh="true"
      :loading="listLoading"
      :column-defs="columnDefs"
      :get-row-id="getRowId"
    >
      <template #form-modal-edit>
        <div v-if="editLoading" class="flex min-h-0 flex-1 flex-col gap-5 pb-4 sm:pb-5">
          <UCard class="qr-rfq-card shrink-0" :ui="spCardUi">
            <template #header>
              <div class="qr-rfq-card__title-group">
                <USkeleton class="size-11 rounded-xl" />
                <div class="space-y-2">
                  <USkeleton class="h-5 w-64" />
                  <USkeleton class="h-4 w-40" />
                </div>
              </div>
            </template>
            <div class="qr-rfq-skeleton__body">
              <div class="qr-info-grid">
                <div v-for="i in 6" :key="`supplier-edit-loading-field-${i}`" class="space-y-2">
                  <USkeleton class="h-16 w-full rounded-lg" />
                </div>
              </div>
            </div>
          </UCard>

          <UCard class="qr-rfq-card shrink-0" :ui="spCardUi">
            <template #header>
              <div class="qr-rfq-card__title-group">
                <USkeleton class="size-11 rounded-xl" />
                <div class="space-y-2">
                  <USkeleton class="h-5 w-40" />
                  <USkeleton class="h-4 w-56" />
                </div>
              </div>
            </template>
            <div class="p-4 space-y-3">
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-full w-full" />
            </div>
          </UCard>
        </div>

        <UAlert
          v-else-if="editError"
          color="error"
          icon="i-lucide-circle-alert"
          :title="t('common.loadErrorTitle')"
          :description="editError"
        />

        <div v-else class="min-h-0 flex flex-1 flex-col gap-5 pb-4 sm:pb-5">
          <UCard v-if="editData" class="qr-rfq-card shrink-0" :ui="spCardUi">
            <template #header>
              <div class="qr-rfq-card__header-row">
                <div class="qr-rfq-card__title-group">
                  <div class="qr-rfq-card__icon">
                    <UIcon name="i-lucide-building-2" class="size-5" />
                  </div>
                  <div class="min-w-0">
                    <p class="qr-rfq-card__title">
                      {{ t('nav.supplierInfo') }}
                    </p>
                    <p class="qr-rfq-card__subtitle">
                      {{ t('pmsxSupplier.companyCardSubtitle') }}
                    </p>
                  </div>
                </div>
                <UButton
                  :label="supplierCompanyActionLabel"
                  :icon="supplierCompanyActionIcon"
                  :loading="supplierUpdating"
                  color="primary"
                  variant="soft"
                  class="qr-rfq-card__status shrink-0"
                  @click="onSupplierCompanyActionClick"
                />
              </div>
            </template>

            <div class="qr-rfq-card__body sp-profile-sections">
              <section
                v-for="section in supplierProfileSections"
                :key="section.key"
                class="qr-section"
              >
                <div class="qr-section__heading">
                  <span class="qr-section__accent qr-section__accent--general" />
                  <p class="qr-section__title">
                    {{ section.title }}
                  </p>
                </div>
                <div
                  v-for="(row, rowIndex) in section.rows"
                  :key="`${section.key}-row-${rowIndex}`"
                  class="qr-info-grid"
                  :class="`qr-info-grid--${row.columns}`"
                >
                  <div
                    v-for="field in row.fields"
                    :key="field.key"
                    class="qr-info-field"
                    :class="[
                      supplierFieldAccent(field.key).card,
                      field.span === 2 ? 'qr-info-field--span-2' : '',
                      supplierEditing ? 'qr-info-field--editable' : ''
                    ]"
                  >
                    <div
                      class="qr-info-field__icon-box"
                      :class="supplierFieldAccent(field.key).iconBox"
                    >
                      <UIcon
                        :name="supplierFieldIcon(field.key)"
                        class="qr-info-field__icon"
                        :class="supplierFieldAccent(field.key).icon"
                      />
                    </div>
                    <div class="qr-info-field__content">
                      <template v-if="supplierEditing">
                        <UFormField
                          :label="field.label"
                          :error="supplierFieldFormError(field.key)"
                          :required="field.key === 'code' || field.key === 'name'"
                          class="w-full space-y-1"
                        >
                          <UInputDate
                            v-if="field.inputType === 'date'"
                            v-model="supplierBirthDateForInput"
                            icon="i-lucide-calendar"
                            class="w-full"
                          />
                          <div
                            v-else-if="field.inputType === 'bank'"
                            :ref="bindBankSelectMount"
                            class="w-full"
                          >
                            <USelectMenu
                              v-model="supplierForm.bank_id"
                              v-model:search-term="bankSearchTerm"
                              :items="bankSelectItems"
                              value-key="value"
                              label-key="label"
                              :loading="banksLoading"
                              ignore-filter
                              class="w-full"
                              icon="i-lucide-landmark"
                              :placeholder="t('pmsxSupplier.bankSearchPlaceholder')"
                              @update:open="onBankSelectOpen"
                            />
                          </div>
                          <UTextarea
                            v-else-if="field.multiline"
                            v-model="supplierForm[field.key]"
                            class="w-full"
                          />
                          <UInput
                            v-else
                            v-model="supplierForm[field.key]"
                            class="w-full"
                            :type="field.email ? 'email' : 'text'"
                            :maxlength="field.email ? 255 : undefined"
                            :required="field.key === 'code' || field.key === 'name'"
                          />
                        </UFormField>
                      </template>
                      <template v-else>
                        <p class="qr-info-field__label">
                          {{ field.label }}
                        </p>
                        <p
                          class="qr-info-field__value"
                          :class="field.multiline ? 'whitespace-pre-wrap' : 'break-all'"
                        >
                          {{ supplierFieldDisplayValue(field.key) }}
                        </p>
                      </template>
                    </div>
                  </div>
                </div>
              </section>
            </div>
          </UCard>

          <UAlert
            v-if="editData && !editData.supplier.code?.trim()"
            color="warning"
            icon="i-lucide-triangle-alert"
            :title="t('pmsxSupplier.employeeTitle')"
            :description="t('pmsxSupplier.personnelRequiresCode')"
          />

          <UCard
            v-else-if="editData?.supplier?.code?.trim() && canViewSupplierUsers"
            class="qr-rfq-card sp-employees-card min-h-0 flex flex-1 flex-col"
            :ui="{
              ...spCardUi,
              root: 'min-h-0 flex flex-col flex-1',
              body: 'p-0 min-h-0 flex-1 flex flex-col'
            }"
          >
            <template #header>
              <div class="qr-rfq-card__header-row">
                <div class="qr-rfq-card__title-group">
                  <div class="qr-rfq-card__icon">
                    <UIcon name="i-lucide-users" class="size-5" />
                  </div>
                  <div class="min-w-0">
                    <p class="qr-rfq-card__title">
                      {{ t('pmsxSupplier.employeeTitle') }}
                    </p>
                    <p class="qr-rfq-card__subtitle">
                      {{ t('pmsxSupplier.employeeCardSubtitle') }}
                    </p>
                  </div>
                </div>
              </div>
            </template>

            <UAlert
              v-if="personnelLoadError"
              color="error"
              icon="i-lucide-circle-alert"
              :title="t('common.loadErrorTitle')"
              :description="personnelLoadError"
              class="mx-4 mt-4 shrink-0"
            />

            <CommonAgGrid
              ref="personnelGridRef"
              :key="`${editingSupplierId}-${editData.supplier.code}`"
              :loading="personnelLoading"
              :pagination="true"
              :filters="true"
              :sortable="true"
              :actions="personnelGridActions"
              :refresh="createPersonnelDatasource"
              :create="personnelGridCreate"
              :column-defs="personnelColumnDefs"
            >
              <template #form-modal-group>
                <UForm
                  :key="personnelFormKey"
                  ref="personnelUserFormRef"
                  :state="personnelForm"
                  class="w-full"
                >
                  <div v-if="personnelEditingId != null && personnelDetailLoading" class="space-y-4 py-2">
                    <USkeleton class="h-10 w-full" />
                    <USkeleton class="h-10 w-full" />
                    <USkeleton class="h-10 w-3/4" />
                  </div>
                  <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <UFormField
                      name="username"
                      :label="t('common.username')"
                      :error="personnelFieldErrors.username"
                      required
                    >
                      <UInput
                        v-model="personnelForm.username"
                        autocomplete="off"
                        class="w-full"
                        :maxlength="100"
                      />
                    </UFormField>
                    <UFormField
                      name="password"
                      :label="t('common.password')"
                      :error="personnelFieldErrors.password"
                      :required="personnelEditingId == null"
                    >
                      <UInput
                        v-model="personnelForm.password"
                        type="password"
                        :placeholder="personnelEditingId != null ? t('systemSetup.passwordHint') : ''"
                        :autocomplete="personnelEditingId == null ? 'new-password' : 'off'"
                        class="w-full"
                      />
                    </UFormField>
                    <UFormField name="language" :label="t('common.language')" :error="personnelFieldErrors.language">
                      <USelect
                        v-model="personnelForm.language"
                        :items="personnelLanguageItems"
                        value-key="value"
                        label-key="label"
                        class="w-full"
                      />
                    </UFormField>
                    <UFormField name="name" :label="t('common.fullName')" :error="personnelFieldErrors.name" required>
                      <UInput v-model="personnelForm.name" class="w-full" />
                    </UFormField>
                    <UFormField
                      name="gender"
                      :label="t('common.gender')"
                      :error="personnelFieldErrors.gender"
                      required
                    >
                      <USelect
                        v-model="personnelForm.gender"
                        :items="personnelGenderSelectItems"
                        value-key="value"
                        label-key="label"
                        class="w-full"
                        :placeholder="t('accountSettings.profile.genderPlaceholder')"
                      />
                    </UFormField>
                    <UFormField
                      name="email"
                      :label="t('common.email')"
                      :error="personnelFieldErrors.email"
                      required
                    >
                      <UInput
                        v-model="personnelForm.email"
                        type="email"
                        autocomplete="off"
                        class="w-full"
                        :maxlength="255"
                      />
                    </UFormField>
                    <UFormField
                      name="tel"
                      :label="t('common.phone')"
                      :error="personnelFieldErrors.tel"
                    >
                      <UInput v-model="personnelForm.tel" class="w-full" maxlength="50" />
                    </UFormField>
                    <UFormField name="status" :label="t('common.status')" :error="personnelFieldErrors.status">
                      <USelect
                        v-model="personnelForm.status"
                        :items="personnelStatusItems"
                        value-key="value"
                        label-key="label"
                        class="w-full"
                      />
                    </UFormField>
                    <FileImageField
                      name="image"
                      v-model="personnelProfileImagePending"
                      :preview-src="personnelProfileImageDisplay"
                      :error="personnelFieldErrors.image"
                      @clear-error="personnelFieldErrors.image = ''"
                    />
                  </div>
                </UForm>
              </template>

              <template #form-modal-group-footer>
                <UButton
                  v-if="!personnelDetailLoading"
                  :loading="personnelSaving"
                  icon="i-lucide-save"
                  @click="submitPersonnelForm"
                >
                  {{ t('common.save') }}
                </UButton>
              </template>
            </CommonAgGrid>
          </UCard>

          <UAlert
            v-else-if="editData?.supplier?.code?.trim() && !canViewSupplierUsers"
            color="neutral"
            icon="i-lucide-lock"
            :title="t('pmsxSupplier.employeeTitle')"
            :description="t('pmsxSupplier.personnelNoPermission')"
          />
        </div>
      </template>
    </CommonAgGrid>
  </div>
</template>
