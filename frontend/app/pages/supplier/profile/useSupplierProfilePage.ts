import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import type { ColDef, IDatasource, IGetRowsParams } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import {
  createServerSideDatasource,
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import {
  useLookup,
  type BankLookupItem,
  type UserLookupItem
} from '~/composables/useLookup'
import type { SupplierShowResponse } from '~/composables/useSupplier'
import { useSupplier } from '~/composables/useSupplier'
import type { SupplierListUser, SystemUser } from '~/composables/useSystemUsers'
import { useSupplierUsers } from '~/composables/useSystemUsers'
import { calendarDateToIso, parseDateToCalendar } from '~/utils/dateInput'
import { resolveImageDisplaySrc } from '~/utils/image'
import { getApiFieldErrors, getApiErrorDisplay, getApiMessage } from '~/utils/response'
import { useFormat } from '~/composables/useFormat'
import {
  buildSupplierCompanyProfileSections,
  SUPPLIER_COMPANY_FIELD_ACCENT,
  SUPPLIER_COMPANY_FIELD_ICONS,
  type SupplierCompanyFieldKey
} from '~/composables/useSupplier'

export function useSupplierProfilePage() {
  const USERNAME_STRICT_REGEX = /^[a-zA-Z0-9][a-zA-Z0-9._-]{2,99}$/
  const SUPPLIER_TEL_REGEX = /^(0[0-9]{9,10}|\+[1-9][0-9]{6,14})$/

  const { t } = useTranslation()
  const colLabel = useAgGridColumnLabel()
  const auth = useAuth()
  const supplierApi = useSupplier()
  const personnelUsersApi = useSupplierUsers()
  const personnelLookupApi = useLookup()
  const toast = useToast()
  const { formatDate } = useFormat()

  useHead(() => ({ title: t('nav.supplierInfo') }))

  const supplierLoading = ref(false)
  const supplierError = ref<string | null>(null)
  const supplierData = ref<SupplierShowResponse['data'] | null>(null)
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
  const customerId = computed(() => auth.user.value?.customer_id ?? null)
  const canEditSupplierCompany = computed(() => auth.user.value?.type === 'supplier')
  const employeeFormReadOnly = computed(() => true)

  const employeeFormModalTitle = computed(() => {
    if (employeeEditingId.value == null) return t('common.createNew')
    const username = employeeForm.username.trim()
    if (!username) return undefined
    return t('systemSetup.accountDetailTitle', { username })
  })

  const employeeListLoading = ref(true)
  const employeeListInitialized = ref(false)
  const employeeLoadError = ref<string | null>(null)
  const employeeModalOpen = ref(false)
  const employeeFormKey = ref(0)
  const employeeManagerOptions = ref<UserLookupItem[]>([])

  const employeeSaving = ref(false)
  const employeeDetailLoading = ref(false)
  const employeeEditingId = ref<number | null>(null)
  const employeeProfileImageDisplay = ref<string | null>(null)
  const employeeProfileImagePending = ref<string | null>(null)
  type EmployeeFormFieldError = { name: string, message: string }

  const employeeUserFormRef = ref<{ setErrors: (errors: EmployeeFormFieldError[]) => void } | null>(null)
  const employeeFieldErrors = ref<Record<string, string>>({})

  const employeeForm = reactive({
    username: '',
    email: '',
    password: '',
    status: true,
    language: 'vi' as 'vi' | 'en',
    tel: '',
    name: '',
    employee_id_qltt: undefined as number | undefined,
    employee_id_qlgt: undefined as number | undefined
  })

  const employeeStatusItems = [
    { label: t('systemSetup.statusActive'), value: true },
    { label: t('systemSetup.statusInactive'), value: false }
  ]

  const employeeLanguageItems = [
    { label: t('language.vietnamese'), value: 'vi' },
    { label: t('language.english'), value: 'en' }
  ]

  const employeeManagerSelectItems = computed(() =>
    employeeManagerOptions.value.map(m => ({ label: m.label, value: m.id }))
  )

  function displayFieldText(value: unknown): string {
    if (value == null) return ''
    return String(value).trim()
  }

  const employeeViewLanguageLabel = computed(() =>
    employeeLanguageItems.find(item => item.value === employeeForm.language)?.label
    ?? displayFieldText(employeeForm.language)
  )

  const employeeViewStatusLabel = computed(() =>
    employeeStatusItems.find(item => item.value === employeeForm.status)?.label ?? ''
  )

  const employeeViewDirectManagerLabel = computed(() =>
    employeeManagerSelectItems.value.find(item => item.value === employeeForm.employee_id_qltt)?.label ?? ''
  )

  const employeeViewIndirectManagerLabel = computed(() =>
    employeeManagerSelectItems.value.find(item => item.value === employeeForm.employee_id_qlgt)?.label ?? ''
  )

  const employeeColumnDefs = computed<ColDef<SupplierListUser>[]>(() => [
    {
      field: 'name',
      headerName: colLabel('full_name'),
      headerTooltip: colLabel('full_name'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'name',
      headerName: colLabel('name'),
      headerTooltip: colLabel('name'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'email',
      headerName: colLabel('email'),
      headerTooltip: colLabel('email'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'tel',
      headerName: colLabel('tel'),
      headerTooltip: colLabel('tel'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    }
  ])

  const employeeGridActions = computed<AgGridActionsConfig>(() => ({
    edit: {
      idField: 'id',
      icon: 'i-lucide-eye',
      tooltip: t('common.viewDetail'),
      onClick: (row) => {
        if (row.id == null) return
        beginEditEmployeeFromListRow(row)
        void loadEmployeeUserDetail(row.id)
        employeeModalOpen.value = true
      }
    },
    delete: { hide: true }
  }))

  const employeeGridCreate = computed<AgGridCreateConfig>(() => ({
    hide: true,
    disabled: true,
    onPrepare: () => {}
  }))

  function createEmployeeDatasource(): IDatasource {
    const id = customerId.value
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
        employeeListGrid.loadError.value = null
        if (!employeeListInitialized.value) employeeListLoading.value = true
        return personnelUsersApi.listUsers(payload)
      },
      () => {
        employeeListInitialized.value = true
        employeeListLoading.value = false
      },
      (e) => {
        employeeListGrid.loadError.value = getApiErrorDisplay(e)
        employeeListInitialized.value = true
        employeeListLoading.value = false
      }
    )
  }

  const employeeListGrid = useAgGridInfiniteList({
    createDatasource: createEmployeeDatasource,
    reloadDeps: [customerId]
  })

  watch(employeeModalOpen, (open) => {
    if (!open) resetEmployeeForm()
  })

  function clearEmployeeFormErrors() {
    employeeFieldErrors.value = {}
    employeeUserFormRef.value?.setErrors([])
  }

  function applyEmployeeFieldErrors(errors: EmployeeFormFieldError[]) {
    const next: Record<string, string> = {}
    for (const item of errors) next[item.name] = item.message
    employeeFieldErrors.value = next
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

  function normalizeEmployeeAccountFields() {
    employeeForm.username = employeeForm.username.trim()
    employeeForm.email = employeeForm.email.trim().toLowerCase()
    employeeForm.tel = normalizeSupplierTel(employeeForm.tel)
  }

  function resolveEmployeeCustomerId(): number | null {
    const id = Number(customerId.value ?? 0)
    return Number.isFinite(id) && id > 0 ? id : null
  }

  function validateEmployeeAccountForm(): EmployeeFormFieldError[] {
    const errors: EmployeeFormFieldError[] = []
    const username = employeeForm.username.trim()

    if (!username) {
      errors.push({ name: 'username', message: t('systemSetup.validation.usernameRequired') })
    } else if (username.length < 3 || username.length > 100 || !USERNAME_STRICT_REGEX.test(username)) {
      errors.push({ name: 'username', message: t('systemSetup.validation.usernameStrictFormat') })
    }

    const email = employeeForm.email.trim().toLowerCase()
    if (!email) {
      errors.push({ name: 'email', message: t('systemSetup.validation.emailRequired') })
    } else if (email.length > 255 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      errors.push({ name: 'email', message: t('systemSetup.validation.emailInvalid') })
    }

    const tel = normalizeSupplierTel(employeeForm.tel)
    if (tel && !SUPPLIER_TEL_REGEX.test(tel)) {
      errors.push({ name: 'tel', message: t('systemSetup.validation.telInvalid') })
    }

    if (!employeeForm.password.trim() && employeeEditingId.value == null) {
      errors.push({ name: 'password', message: t('systemSetup.passwordRequired') })
    }

    if (!employeeForm.name.trim()) {
      errors.push({ name: 'name', message: t('systemSetup.validation.nameRequired') })
    }

    return errors
  }

  function resetEmployeeForm() {
    clearEmployeeFormErrors()
    employeeDetailLoading.value = false
    employeeEditingId.value = null
    employeeForm.username = ''
    employeeForm.email = ''
    employeeForm.password = ''
    employeeForm.status = true
    employeeForm.language = 'vi'
    employeeForm.tel = ''
    employeeForm.name = ''
    employeeForm.employee_id_qltt = undefined
    employeeForm.employee_id_qlgt = undefined
    employeeProfileImageDisplay.value = null
    employeeProfileImagePending.value = null
    employeeFormKey.value += 1
    void fetchEmployeeLookups()
  }

  function beginEditEmployeeFromListRow(row: SupplierListUser) {
    clearEmployeeFormErrors()
    employeeEditingId.value = row.id ?? null
    employeeForm.username = row.username
    employeeForm.email = ''
    employeeForm.password = ''
    employeeForm.status = true
    employeeForm.language = 'vi'
    employeeForm.tel = ''
    employeeForm.name = ''
    employeeForm.employee_id_qltt = undefined
    employeeForm.employee_id_qlgt = undefined
    employeeProfileImageDisplay.value = null
    employeeProfileImagePending.value = null
    employeeDetailLoading.value = true
    void fetchEmployeeLookups()
  }

  async function loadEmployeeUserDetail(id: number) {
    try {
      const res = await personnelUsersApi.showUser(id)
      await applyEmployeeUserFromApi(res.data)
    } catch (e: unknown) {
      toast.add({
        title: getApiErrorDisplay(e),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      employeeDetailLoading.value = false
    }
  }

  function applyEmployeeUserFromApi(data: unknown) {
    const user = data as SystemUser & { can_update?: boolean }
    employeeEditingId.value = user.id
    if (!employeeForm.username.trim()) {
      employeeForm.username = user.username
    }
    employeeForm.email = user.profile?.email ?? ''
    employeeForm.password = ''
    employeeForm.status = user.status === 'active'
    employeeForm.language = user.language as 'vi' | 'en'
    const pr = user.profile
    employeeForm.tel = pr?.tel ?? ''
    employeeForm.name = pr?.name ?? ''
    employeeForm.employee_id_qltt = pr?.employee_id_qltt != null ? Number(pr.employee_id_qltt) : undefined
    employeeForm.employee_id_qlgt = pr?.employee_id_qlgt != null ? Number(pr.employee_id_qlgt) : undefined
    employeeProfileImageDisplay.value = resolveImageDisplaySrc(pr as { image?: string | null, image_url?: string | null })
    employeeProfileImagePending.value = null
  }

  function buildEmployeePayload(imageOverride?: string | null): Record<string, unknown> {
    normalizeEmployeeAccountFields()
    const isCreate = employeeEditingId.value == null
    const body: Record<string, unknown> = {
      username: employeeForm.username,
      language: employeeForm.language,
      email: employeeForm.email.trim(),
      name: employeeForm.name.trim(),
      status: employeeForm.status
    }

    const tel = employeeForm.tel.trim()
    if (tel) body.tel = tel

    if (isCreate) {
      body.password = employeeForm.password
      const id = Number(customerId.value ?? 0)
      if (Number.isFinite(id) && id > 0) body.customer_id = id
    } else if (employeeForm.password.trim()) {
      body.password = employeeForm.password
    }

    const image = imageOverride ?? employeeProfileImagePending.value
    if (image) body.image = image
    return body
  }

  async function submitEmployeeForm() {
    if (employeeFormReadOnly.value) return

    clearEmployeeFormErrors()

    const clientErrors = validateEmployeeAccountForm()
    if (clientErrors.length) {
      applyEmployeeFieldErrors(clientErrors)
      await nextTick()
      employeeUserFormRef.value?.setErrors(clientErrors)
      return
    }

    employeeSaving.value = true
    try {
      const pendingImage = employeeProfileImagePending.value
      const payload = buildEmployeePayload(pendingImage)
      const isCreate = employeeEditingId.value == null
      if (isCreate) {
        const res = await personnelUsersApi.createUser(payload) as { message?: string }
        toast.add({ title: res.message, color: 'success', icon: 'i-lucide-check' })
        employeeListGrid.reload()
        employeeModalOpen.value = false
      } else if (employeeEditingId.value != null) {
        const putBody = { ...payload }
        if (!employeeForm.password.trim()) delete putBody.password
        const res = await personnelUsersApi.updateUser(employeeEditingId.value, putBody) as { message?: string, data?: SystemUser }
        toast.add({ title: res.message, color: 'success', icon: 'i-lucide-check' })
        if (res.data) {
          await applyEmployeeUserFromApi(res.data)
        }
        if (pendingImage) {
          employeeProfileImageDisplay.value = pendingImage
        }
        employeeProfileImagePending.value = null
        employeeListGrid.reload()
      }
    } catch (e: unknown) {
      const list = getApiFieldErrors(e)
      if (list.length) {
        applyEmployeeFieldErrors(list)
        await nextTick()
        await nextTick()
        employeeUserFormRef.value?.setErrors(list)
      } else {
        toast.add({
          title: getApiErrorDisplay(e),
          color: 'error',
          icon: 'i-lucide-circle-alert'
        })
      }
    } finally {
      employeeSaving.value = false
    }
  }

  async function fetchEmployeeLookups() {
    const id = customerId.value

    if (!id) {
      employeeManagerOptions.value = []
      return
    }

    try {
      const managerParams: { customer_id: number, exclude_user_id?: number } = { customer_id: id }
      const editingId = employeeEditingId.value
      if (editingId != null && editingId > 0) {
        managerParams.exclude_user_id = editingId
      }
      const managersRes = await personnelLookupApi.getSupplierUsers(managerParams)
      employeeManagerOptions.value = managersRes.data ?? []
    } catch (e: unknown) {
      employeeManagerOptions.value = []
      employeeLoadError.value = getApiErrorDisplay(e)
    }
  }

  async function loadSupplierByCustomerId() {
    const id = customerId.value
    if (!id) {
      supplierError.value = t('supplierPortal.profileNoCompanyCode')
      supplierData.value = null
      supplierEditing.value = false
      return
    }
    supplierLoading.value = true
    supplierError.value = null
    try {
      const res = await supplierApi.show(id)
      supplierData.value = res.data
      if (!supplierEditing.value) {
        syncSupplierFormFromData(res.data)
      }
    } catch (err) {
      supplierData.value = null
      supplierEditing.value = false
      supplierError.value = getApiErrorDisplay(err)
    } finally {
      supplierLoading.value = false
    }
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
    syncSupplierFormFromData(supplierData.value)
    supplierBaselineCode.value = String(supplierForm.value.code ?? '').trim()
    clearSupplierFieldErrors()
    supplierEditing.value = true
  }

  async function submitSupplierCompanyUpdate() {
    const supplierId = supplierData.value?.supplier?.id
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

      const res = await supplierApi.update(supplierId, payload)
      const codeChanged = supplierBaselineCode.value !== supplierForm.value.code.trim()
      supplierData.value = res.data
      syncSupplierFormFromData(res.data)
      supplierBaselineCode.value = String(supplierForm.value.code ?? '').trim()
      supplierEditing.value = false
      if (codeChanged) {
        try {
          await auth.fetchMe()
        } catch {

        }
        employeeListGrid.reload()
        void fetchEmployeeLookups()
      }
      toast.add({
        title: res.message?.trim() || getApiMessage(res),
        color: 'success',
        icon: 'i-lucide-check'
      })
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

  function canLoadMoreBanks() {
    return bankSelectOpen.value
      && !banksLoading.value
      && bankPage.value < bankLastPage.value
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

  async function onSupplierCompanyActionClick() {
    if (supplierUpdating.value) return
    if (!supplierEditing.value) {
      beginSupplierCompanyEdit()
      return
    }
    await submitSupplierCompanyUpdate()
  }

  onMounted(async () => {
    if (auth.isLoggedIn.value) {
      try {
        await auth.fetchMe()
      } catch {

      }
    }
    await Promise.all([
      loadSupplierByCustomerId(),
      fetchEmployeeLookups()
    ])
  })

  watch(customerId, async (next, prev) => {
    if (!next || next === prev || supplierLoading.value) return
    await loadSupplierByCustomerId()
    void fetchEmployeeLookups()
  })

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
      : supplierData.value?.supplier?.bank_id
    if (id == null || Number(id) <= 0) return null
    const numericId = Number(id)
    const fromOptions = bankOptions.value.find(item => item.id === numericId)?.name
    const fromSupplier = String(supplierData.value?.supplier?.bank_name ?? '').trim()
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
      return String(supplierData.value?.supplier?.bank_name ?? '').trim()
    }
    if (key === 'birthday') {
      const raw = supplierEditing.value
        ? supplierForm.value.birthday
        : supplierData.value?.supplier?.birthday
      return formatDate(raw)
    }
    if (supplierEditing.value) {
      return String(supplierForm.value[key] ?? '').trim()
    }
    const supplier = supplierData.value?.supplier
    if (!supplier) return ''
    return String(supplier[key] ?? '').trim()
  }

  return {
    t,
    formatDate,
    spCardUi,
    supplierProfileSections,
    supplierFieldIcon,
    supplierFieldAccent,
    supplierCompanyActionLabel,
    supplierCompanyActionIcon,
    supplierFieldErrors,
    supplierFieldFormError,
    supplierFieldDisplayValue,
    bankSelectItems,
    bankSearchTerm,
    bindBankSelectMount,
    banksLoading,
    onBankSelectOpen,
    supplierBirthDateForInput,
    colLabel,
    auth,
    supplierApi,
    personnelUsersApi,
    personnelLookupApi,
    toast,
    supplierLoading,
    supplierError,
    supplierData,
    supplierEditing,
    supplierUpdating,
    supplierForm,
    customerId,
    canEditSupplierCompany,
    employeeFormReadOnly,
    employeeFormModalTitle,
    employeeListLoading,
    employeeListInitialized,
    employeeLoadError,
    employeeModalOpen,
    employeeFormKey,
    employeeManagerOptions,
    employeeSaving,
    employeeDetailLoading,
    employeeEditingId,
    employeeProfileImageDisplay,
    employeeProfileImagePending,
    employeeUserFormRef,
    employeeFieldErrors,
    employeeForm,
    employeeStatusItems,
    employeeLanguageItems,
    employeeManagerSelectItems,
    displayFieldText,
    employeeViewLanguageLabel,
    employeeViewStatusLabel,
    employeeViewDirectManagerLabel,
    employeeViewIndirectManagerLabel,
    employeeColumnDefs,
    employeeGridActions,
    employeeGridCreate,
    createEmployeeDatasource,
    employeeListGrid,
    clearEmployeeFormErrors,
    applyEmployeeFieldErrors,
    normalizeSupplierTel,
    normalizeEmployeeAccountFields,
    validateEmployeeAccountForm,
    resetEmployeeForm,
    beginEditEmployeeFromListRow,
    loadEmployeeUserDetail,
    applyEmployeeUserFromApi,
    buildEmployeePayload,
    submitEmployeeForm,
    fetchEmployeeLookups,
    loadSupplierByCustomerId,
    syncSupplierFormFromData,
    beginSupplierCompanyEdit,
    submitSupplierCompanyUpdate,
    onSupplierCompanyActionClick,
  }
}
