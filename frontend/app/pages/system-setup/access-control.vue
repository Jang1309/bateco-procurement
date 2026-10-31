<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, ref, watch } from 'vue'
import {
  useAccessControl,
  type AccessControlCatalog,
  type AccessControlFunction,
  type AccessControlModule,
  type JobPositionModuleRow,
  type UserFunctionRow
} from '~/composables/useAccessControl'
import {
  useLookup,
  type DepartmentLookupItem,
  type PositionLookupItem,
  type UserLookupItem
} from '~/composables/useLookup'
import { getApiErrorDisplay } from '~/utils/response'
import { moduleUiAreaFromCode, moduleUiAreaOrder, type ModuleUiArea } from '~/utils/routeAccess'

definePageMeta({ layout: 'default', middleware: 'auth' })

const { t } = useTranslation()
const auth = useAuth()
const toast = useToast()
const accessApi = useAccessControl()
const lookupApi = useLookup()

useHead(() => ({ title: t('accessControl.pageTitle') }))

const canView = computed(() => auth.hasModule('ACCESS_CONTROL'))
const canUpdate = computed(() =>
  auth.hasModule('ACCESS_CONTROL') && auth.hasFunction('ACCESS_CONTROL', 'UPDATE')
)

const loading = ref(true)
const loadError = ref<string | null>(null)

const catalog = ref<AccessControlCatalog>({ modules: [] })
const jobPositionRows = ref<JobPositionModuleRow[]>([])
const userFunctionRows = ref<UserFunctionRow[]>([])

const departments = ref<DepartmentLookupItem[]>([])
const positions = ref<PositionLookupItem[]>([])
const staffUsers = ref<UserLookupItem[]>([])

const moduleDepartmentId = ref<number | undefined>(undefined)
const moduleJobPositionId = ref<string | undefined>(undefined)
const selectedModuleIds = ref<number[]>([])
const selectedModuleIdsBaseline = ref<number[]>([])
const savingModules = ref(false)

const selectedUserId = ref<number | undefined>(undefined)
const selectedFunctionIds = ref<number[]>([])
const selectedFunctionIdsBaseline = ref<number[]>([])
const savingFunctions = ref(false)

function idsEqual(a: number[], b: number[]): boolean {
  if (a.length !== b.length) return false
  const setA = new Set(a)
  return b.every(id => setA.has(id))
}

const isModulesDirty = computed(() => !idsEqual(selectedModuleIds.value, selectedModuleIdsBaseline.value))
const isFunctionsDirty = computed(() => !idsEqual(selectedFunctionIds.value, selectedFunctionIdsBaseline.value))

const departmentSelectItems = computed(() =>
  departments.value.map(item => ({ label: item.name, value: item.id }))
)

const positionSelectItems = computed(() =>
  positions.value.map(item => ({ label: item.name, value: item.row_id }))
)

const userSelectItems = computed(() =>
  staffUsers.value.map(item => ({
    label: item.label,
    value: item.id
  }))
)

function areaLabel(code: ModuleUiArea): string {
  if (code === 'PMSX') return t('team.pmsx')
  if (code === 'DATABASE') return t('team.database')
  if (code === 'SYSTEM_SETUP') return t('team.systemSetup')
  return code
}

const modulesByGroup = computed(() => {
  const byCode = new Map<ModuleUiArea, AccessControlModule[]>()
  for (const mod of catalog.value.modules) {
    const code = moduleUiAreaFromCode(mod.code)
    const list = byCode.get(code) ?? []
    list.push(mod)
    byCode.set(code, list)
  }

  return moduleUiAreaOrder()
    .filter(code => byCode.has(code))
    .map(code => ({
      code,
      label: areaLabel(code),
      modules: byCode.get(code) ?? []
    }))
})

const functionsByModule = computed(() => {
  return catalog.value.modules
    .map(mod => ({
      module: mod,
      functions: mod.functions ?? []
    }))
    .filter(group => group.functions.length > 0)
})

function toggleId(list: number[], id: number, checked: boolean): number[] {
  if (checked) {
    return list.includes(id) ? list : [...list, id]
  }
  return list.filter(item => item !== id)
}

function onModuleToggle(id: number, checked: boolean) {
  selectedModuleIds.value = toggleId(selectedModuleIds.value, id, checked)
}

function onFunctionToggle(id: number, checked: boolean) {
  selectedFunctionIds.value = toggleId(selectedFunctionIds.value, id, checked)
}

function applyJobPositionSelection(departmentId: number | undefined, jobPositionId: string | undefined) {
  if (departmentId == null || !jobPositionId) {
    selectedModuleIds.value = []
    selectedModuleIdsBaseline.value = []
    return
  }
  const row = jobPositionRows.value.find(item =>
    item.department_id === departmentId && item.job_position_id === jobPositionId
  )
  const ids = [...(row?.module_ids ?? [])]
  selectedModuleIds.value = ids
  selectedModuleIdsBaseline.value = [...ids]
}

function applyUserSelection(userId: number | undefined) {
  if (userId == null) {
    selectedFunctionIds.value = []
    selectedFunctionIdsBaseline.value = []
    return
  }
  const row = userFunctionRows.value.find(item => item.user_id === userId)
  const ids = [...(row?.function_ids ?? [])]
  selectedFunctionIds.value = ids
  selectedFunctionIdsBaseline.value = [...ids]
}

watch(
  () => [moduleDepartmentId.value, moduleJobPositionId.value] as const,
  ([departmentId, jobPositionId]) => applyJobPositionSelection(departmentId, jobPositionId)
)
watch(selectedUserId, applyUserSelection)

async function loadAll() {
  loading.value = true
  loadError.value = null
  try {
    const [
      catalogRes,
      jobRes,
      userRes,
      departmentsRes,
      positionsRes,
      usersRes
    ] = await Promise.all([
      accessApi.getCatalog(),
      accessApi.getJobPositionModules(),
      accessApi.getUserFunctions(),
      lookupApi.getDepartments(),
      lookupApi.getPositions(),
      lookupApi.getInternalUsers()
    ])

    catalog.value = catalogRes.data ?? { modules: [] }
    jobPositionRows.value = jobRes.data ?? []
    userFunctionRows.value = userRes.data ?? []
    departments.value = departmentsRes.data ?? []
    positions.value = positionsRes.data ?? []
    staffUsers.value = usersRes.data ?? []

    if (moduleDepartmentId.value == null && departments.value[0]) {
      moduleDepartmentId.value = departments.value[0].id
    }
    if (moduleJobPositionId.value == null && positions.value[0]) {
      moduleJobPositionId.value = positions.value[0].row_id
    } else {
      applyJobPositionSelection(moduleDepartmentId.value, moduleJobPositionId.value)
    }

    applyUserSelection(selectedUserId.value)
  } catch (error: unknown) {
    loadError.value = getApiErrorDisplay(error)
  } finally {
    loading.value = false
  }
}

async function saveJobPositionModules() {
  if (!canUpdate.value || moduleDepartmentId.value == null || !moduleJobPositionId.value) return
  savingModules.value = true
  try {
    const res = await accessApi.syncJobPositionModules({
      department_id: moduleDepartmentId.value,
      job_position_id: moduleJobPositionId.value,
      module_ids: selectedModuleIds.value
    })
    toast.add({ title: res.message ?? t('accessControl.saved'), color: 'success', icon: 'i-lucide-check' })
    const refreshed = await accessApi.getJobPositionModules()
    jobPositionRows.value = refreshed.data ?? []
    applyJobPositionSelection(moduleDepartmentId.value, moduleJobPositionId.value)
  } catch (error: unknown) {
    toast.add({ title: getApiErrorDisplay(error), color: 'error', icon: 'i-lucide-circle-alert' })
  } finally {
    savingModules.value = false
  }
}

async function saveUserFunctions() {
  if (!canUpdate.value || selectedUserId.value == null) return
  savingFunctions.value = true
  try {
    const res = await accessApi.syncUserFunctions({
      user_id: selectedUserId.value,
      function_ids: selectedFunctionIds.value
    })
    toast.add({ title: res.message ?? t('accessControl.saved'), color: 'success', icon: 'i-lucide-check' })
    const refreshed = await accessApi.getUserFunctions()
    userFunctionRows.value = refreshed.data ?? []
    applyUserSelection(selectedUserId.value)
  } catch (error: unknown) {
    toast.add({ title: getApiErrorDisplay(error), color: 'error', icon: 'i-lucide-circle-alert' })
  } finally {
    savingFunctions.value = false
  }
}

function functionLabel(fn: AccessControlFunction): string {
  return fn.name || fn.code
}

onMounted(() => {
  if (canView.value) {
    void loadAll()
  } else {
    loading.value = false
  }
})
</script>

<template>
  <div class="space-y-6">
    <UAlert
      v-if="!canView"
      color="neutral"
      icon="i-lucide-lock"
      :title="t('accessControl.noPermissionTitle')"
      :description="t('accessControl.noPermissionDescription')"
    />

    <UAlert
      v-else-if="loadError"
      color="error"
      icon="i-lucide-circle-alert"
      :title="t('common.loadErrorTitle')"
      :description="loadError"
    >
      <template #actions>
        <UButton color="neutral" variant="outline" @click="loadAll">
          {{ t('common.retry') }}
        </UButton>
      </template>
    </UAlert>

    <template v-else-if="loading">
      <UCard v-for="i in 2" :key="`access-skeleton-${i}`" class="rounded-3xl">
        <div class="space-y-4">
          <USkeleton class="h-6 w-48" />
          <USkeleton class="h-10 w-full" />
          <USkeleton class="h-24 w-full" />
        </div>
      </UCard>
    </template>

    <template v-else>
      <UCard class="rounded-3xl">
        <template #header>
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="text-lg font-semibold text-highlighted">
                {{ t('accessControl.jobPositionModuleTitle') }}
              </h2>
              <p class="mt-1 text-sm text-muted">
                {{ t('accessControl.jobPositionModuleHint') }}
              </p>
            </div>
            <UButton
              v-if="canUpdate && isModulesDirty"
              icon="i-lucide-save"
              :loading="savingModules"
              :disabled="moduleDepartmentId == null || !moduleJobPositionId"
              @click="saveJobPositionModules"
            >
              {{ t('common.save') }}
            </UButton>
          </div>
        </template>

        <div class="space-y-5">
          <div class="grid gap-4 sm:grid-cols-2">
            <UFormField :label="t('common.department')">
              <USelectMenu
                v-model="moduleDepartmentId"
                :items="departmentSelectItems"
                value-key="value"
                label-key="label"
                class="w-full"
                icon="i-lucide-building-2"
              />
            </UFormField>
            <UFormField :label="t('accessControl.jobPosition')">
              <USelectMenu
                v-model="moduleJobPositionId"
                :items="positionSelectItems"
                value-key="value"
                label-key="label"
                class="w-full"
                icon="i-lucide-briefcase"
              />
            </UFormField>
          </div>

          <div class="space-y-5">
            <section
              v-for="group in modulesByGroup"
              :key="group.code"
              class="space-y-3"
            >
              <h3 class="text-sm font-semibold text-highlighted">
                {{ group.label }}
              </h3>
              <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <label
                  v-for="mod in group.modules"
                  :key="mod.id"
                  class="flex items-start gap-3 rounded-2xl border border-default bg-default/40 p-4"
                >
                  <UCheckbox
                    :model-value="selectedModuleIds.includes(mod.id)"
                    :disabled="!canUpdate"
                    @update:model-value="onModuleToggle(mod.id, Boolean($event))"
                  />
                  <span>
                    <span class="block text-sm font-medium text-highlighted">
                      {{ mod.name || mod.code }}
                    </span>
                    <span class="mt-0.5 block text-xs text-muted">
                      {{ mod.code }}
                    </span>
                  </span>
                </label>
              </div>
            </section>
          </div>
        </div>
      </UCard>

      <UCard class="rounded-3xl">
        <template #header>
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="text-lg font-semibold text-highlighted">
                {{ t('accessControl.userFunctionTitle') }}
              </h2>
              <p class="mt-1 text-sm text-muted">
                {{ t('accessControl.userFunctionHint') }}
              </p>
            </div>
            <UButton
              v-if="canUpdate && isFunctionsDirty"
              icon="i-lucide-save"
              :loading="savingFunctions"
              :disabled="selectedUserId == null"
              @click="saveUserFunctions"
            >
              {{ t('common.save') }}
            </UButton>
          </div>
        </template>

        <div class="space-y-5">
          <UFormField :label="t('accessControl.user')">
            <USelectMenu
              v-model="selectedUserId"
              :items="userSelectItems"
              value-key="value"
              label-key="label"
              class="w-full max-w-md"
              icon="i-lucide-user"
              :placeholder="t('accessControl.userPlaceholder')"
            />
          </UFormField>

          <section
            v-for="group in functionsByModule"
            :key="group.module.id"
            class="space-y-3"
          >
            <h3 class="text-sm font-semibold text-highlighted">
              {{ group.module.name || group.module.code }}
            </h3>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
              <label
                v-for="fn in group.functions"
                :key="fn.id"
                class="flex items-start gap-3 rounded-2xl border border-default bg-default/40 p-4"
              >
                <UCheckbox
                  :model-value="selectedFunctionIds.includes(fn.id)"
                  :disabled="!canUpdate || selectedUserId == null"
                  @update:model-value="onFunctionToggle(fn.id, Boolean($event))"
                />
                <span>
                  <span class="block text-sm font-medium text-highlighted">
                    {{ functionLabel(fn) }}
                  </span>
                  <span class="mt-0.5 block text-xs text-muted">
                    {{ fn.code }}
                  </span>
                </span>
              </label>
            </div>
          </section>
        </div>
      </UCard>
    </template>
  </div>
</template>
