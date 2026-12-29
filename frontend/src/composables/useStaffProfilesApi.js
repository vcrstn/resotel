import { ref, computed } from 'vue'
import {
  listStaffProfiles,
  getStaffProfile as apiGetStaffProfile,
  createStaffProfile as apiCreateStaffProfile,
  updateStaffProfile as apiUpdateStaffProfile,
  deleteStaffProfile as apiDeleteStaffProfile,
} from '@/services/staffProfilesService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const STAFF_DEPARTMENT_OPTIONS = [
  { title: 'Administration', value: 'administration' },
  { title: 'Management', value: 'management' },
  { title: 'Front Office', value: 'front_office' },
  { title: 'Housekeeping', value: 'housekeeping' },
  { title: 'Maintenance', value: 'maintenance' },
]

export const EMPLOYMENT_STATUS_OPTIONS = [
  { title: 'Active', value: 'active' },
  { title: 'On Leave', value: 'on_leave' },
  { title: 'Inactive', value: 'inactive' },
  { title: 'Terminated', value: 'terminated' },
]

export const ACCOUNT_FILTER_OPTIONS = [
  { title: 'All Accounts', value: 'all' },
  { title: 'With System Login', value: 'true' },
  { title: 'Non-Login Staff', value: 'false' },
]

export const NON_LOGIN_DEPARTMENTS = ['housekeeping', 'maintenance']

export function getDepartmentLabel(department) {
  const match = STAFF_DEPARTMENT_OPTIONS.find((opt) => opt.value === department)
  return match ? match.title : String(department || '—')
}

export function getEmploymentStatusLabel(status) {
  const match = EMPLOYMENT_STATUS_OPTIONS.find((opt) => opt.value === status)
  return match ? match.title : String(status || '—')
}

function createDefaultSummary() {
  return {
    total: 0,
    active: 0,
    on_leave: 0,
    inactive: 0,
    terminated: 0,
    with_account: 0,
    without_account: 0,
    by_department: {
      administration: 0,
      management: 0,
      front_office: 0,
      housekeeping: 0,
      maintenance: 0,
    },
  }
}

function createDefaultMeta() {
  return {
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 0,
    from: 0,
    to: 0,
  }
}

const staffProfiles = ref([])
const summary = ref(createDefaultSummary())
const meta = ref(createDefaultMeta())
const isLoading = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')

let latestListRequestId = 0

function resetStaffProfilesSessionState() {
  latestListRequestId++
  staffProfiles.value = []
  summary.value = createDefaultSummary()
  meta.value = createDefaultMeta()
  isLoading.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('staff-profiles', resetStaffProfilesSessionState)

function applySummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  const byDept = incoming.by_department || {}
  summary.value = {
    total: Number(incoming.total) || 0,
    active: Number(incoming.active) || 0,
    on_leave: Number(incoming.on_leave) || 0,
    inactive: Number(incoming.inactive) || 0,
    terminated: Number(incoming.terminated) || 0,
    with_account: Number(incoming.with_account) || 0,
    without_account: Number(incoming.without_account) || 0,
    by_department: {
      administration: Number(byDept.administration) || 0,
      management: Number(byDept.management) || 0,
      front_office: Number(byDept.front_office) || 0,
      housekeeping: Number(byDept.housekeeping) || 0,
      maintenance: Number(byDept.maintenance) || 0,
    },
  }
}

function applyMeta(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  meta.value = {
    current_page: Number(incoming.current_page) || 1,
    last_page: Math.max(1, Number(incoming.last_page) || 1),
    per_page: Number(incoming.per_page) || 10,
    total: Number(incoming.total) || 0,
    from: Number(incoming.from) || 0,
    to: Number(incoming.to) || 0,
  }
}

export function useStaffProfilesApi() {
  const staffSummaryStats = computed(() => [
    {
      id: 'summary-total-staff',
      title: 'Total Staff',
      value: String(summary.value.total),
      icon: 'mdi-badge-account-horizontal-outline',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'summary-active-staff',
      title: 'Active Employees',
      value: String(summary.value.active),
      icon: 'mdi-account-check-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(92, 193, 138, 0.12)',
      darkIconColor: '#5CC18A',
    },
    {
      id: 'summary-housekeeping-staff',
      title: 'Housekeeping',
      value: String(summary.value.by_department.housekeeping),
      icon: 'mdi-broom',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(108, 166, 223, 0.12)',
      darkIconColor: '#6CA6DF',
    },
    {
      id: 'summary-maintenance-staff',
      title: 'Maintenance',
      value: String(summary.value.by_department.maintenance),
      icon: 'mdi-tools',
      iconBg: 'rgba(217, 119, 6, 0.13)',
      iconColor: '#D97706',
      darkIconBg: 'rgba(229, 168, 84, 0.12)',
      darkIconColor: '#E5A854',
    },
  ])

  async function fetchStaffProfiles(params = {}) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await listStaffProfiles(params)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      staffProfiles.value = Array.isArray(response?.data) ? response.data : []
      applyMeta(response?.meta)
      applySummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load staff directory.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function fetchStaffProfileDetails(id) {
    const response = await apiGetStaffProfile(id)
    return response?.data || null
  }

  async function createStaffProfile(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateStaffProfile(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateStaffProfile(id, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateStaffProfile(id, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function deleteStaffProfile(id) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiDeleteStaffProfile(id)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    staffProfiles,
    summary,
    meta,
    staffSummaryStats,
    isLoading,
    isSubmitting,
    loadError,
    fetchStaffProfiles,
    fetchStaffProfileDetails,
    createStaffProfile,
    updateStaffProfile,
    deleteStaffProfile,
  }
}
