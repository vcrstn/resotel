<template>
  <div>
    <PageHeader title="Inquiries" :info="MODULE_INFO.inquiries" />

    <!-- KPI Summary Cards -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in summaryStats"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold kpi-value" style="letter-spacing: -0.02em; line-height: 1.15">
              {{ card.value }}
            </div>
          </div>

          <div
            class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
            :style="{
              backgroundColor: isDark && card.darkIconBg ? card.darkIconBg : card.iconBg,
            }"
          >
            <v-icon
              :icon="card.icon"
              :color="isDark && card.darkIconColor ? card.darkIconColor : card.iconColor"
              size="22"
            />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Main Inquiries Workspace -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Toolbar: Status Filter Pills & Search -->
      <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="filter in statusFilterOptions"
            :key="filter.value"
            size="small"
            :variant="selectedStatus === filter.value ? 'flat' : 'tonal'"
            :class="['filter-pill', selectedStatus === filter.value ? 'btn-gold' : '']"
            class="text-none font-weight-semibold px-3"
            @click="selectStatus(filter.value)"
          >
            {{ filter.title }}
            <span
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedStatus === filter.value ? 0.92 : 0.72 }"
            >
              ({{ getStatusCount(filter.value) }})
            </span>
          </v-btn>
        </div>

        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search ref, guest, email, room..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="inquiry-search-field"
          />

          <v-btn
            v-if="hasActiveFilters"
            variant="text"
            color="secondary"
            size="small"
            class="text-none font-weight-semibold"
            @click="resetFilters"
          >
            Reset
          </v-btn>
        </div>
      </div>

      <!-- Load Error Alert -->
      <v-alert
        v-if="loadError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ loadError }}</span>
          <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadInquiries">
            Retry
          </v-btn>
        </div>
      </v-alert>

      <v-progress-linear
        v-if="isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Server-Paginated Table -->
      <v-table class="resotel-table inquiries-table">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Guest</th>
            <th>Preferred Room</th>
            <th>Stay Dates</th>
            <th>Guests</th>
            <th>Submitted</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!isLoading && inquiries.length === 0">
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              {{ hasActiveFilters ? 'No reservation inquiries match the current filters.' : 'No reservation inquiries yet.' }}
            </td>
          </tr>
          <tr v-for="item in inquiries" :key="item.id">
            <td class="font-weight-semibold text-no-wrap tabular-nums">
              {{ item.reference }}
            </td>
            <td>
              <div class="font-weight-medium text-no-wrap">{{ item.full_name }}</div>
              <div class="text-caption text-medium-emphasis">{{ item.email }}</div>
            </td>
            <td class="text-no-wrap">{{ item.preferred_room_type }}</td>
            <td class="text-no-wrap tabular-nums">
              <div>{{ formatDate(item.check_in_date) }} – {{ formatDate(item.check_out_date) }}</div>
              <div v-if="item.nights" class="text-caption text-medium-emphasis">
                {{ item.nights }} {{ item.nights === 1 ? 'night' : 'nights' }}
              </div>
            </td>
            <td class="text-no-wrap">{{ item.guests_label }}</td>
            <td class="text-no-wrap text-body-2 text-medium-emphasis tabular-nums py-2">
              <div>{{ formatDateTimeParts(item.created_at).date }}</div>
              <div v-if="formatDateTimeParts(item.created_at).time" class="text-caption text-medium-emphasis">
                {{ formatDateTimeParts(item.created_at).time }}
              </div>
            </td>
            <td>
              <v-chip
                size="small"
                variant="tonal"
                :color="statusColor(item.status)"
                class="font-weight-semibold text-no-wrap"
              >
                {{ item.status_label }}
              </v-chip>
            </td>
            <td class="text-right text-no-wrap">
              <v-btn
                size="small"
                variant="tonal"
                color="secondary"
                class="text-none font-weight-semibold"
                @click="openDetailsDialog(item)"
              >
                {{ canUpdateInquiries ? 'Manage' : 'View' }}
              </v-btn>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Server-Side Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis tabular-nums">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ meta.total }}</span>
          {{ meta.total === 1 ? 'inquiry' : 'inquiries' }}
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              :model-value="meta.per_page"
              :items="[10, 15, 25, 50]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 96px; min-width: 96px"
              @update:model-value="handlePerPageChange"
            />
          </div>

          <v-pagination
            v-model="currentPage"
            :length="meta.last_page"
            :total-visible="5"
            density="comfortable"
            active-color="secondary"
            size="small"
          />
        </div>
      </div>
    </v-card>

    <!-- Inquiry Details & Staff Follow-Up Dialog -->
    <v-dialog v-model="detailsDialogOpen" max-width="640" scrollable>
      <v-card v-if="selectedInquiry" class="resotel-card inquiry-dialog-card">
        <!-- Compact Header -->
        <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
          <div class="min-w-0 pr-3">
            <div class="d-flex align-center flex-wrap ga-2">
              <h3 class="text-subtitle-1 font-weight-bold mb-0">Inquiry Details</h3>
              <span class="text-caption font-weight-semibold text-medium-emphasis tabular-nums">
                {{ selectedInquiry.reference }}
              </span>
              <v-chip
                size="x-small"
                variant="tonal"
                :color="statusColor(selectedInquiry.status)"
                class="font-weight-semibold"
              >
                {{ selectedInquiry.status_label }}
              </v-chip>
            </div>
          </div>
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            density="comfortable"
            aria-label="Close dialog"
            @click="detailsDialogOpen = false"
          />
        </div>

        <v-divider class="flex-shrink-0" />

        <v-card-text class="px-5 py-4 inquiry-dialog-body">
          <!-- Guest Information & Stay Details (Clean 2-Column Sections) -->
          <div class="inquiry-info-panel pa-4 rounded-lg mb-3">
            <v-row dense>
              <v-col cols="12" sm="6">
                <div class="inquiry-section-title mb-2">Guest Information</div>
                <div class="text-body-2 font-weight-semibold">{{ selectedInquiry.full_name }}</div>
                <div class="text-body-2 mt-1">
                  <a :href="`mailto:${selectedInquiry.email}`" class="inquiry-email-link">
                    {{ selectedInquiry.email }}
                  </a>
                </div>
                <div v-if="selectedInquiry.contact_number" class="text-body-2 text-medium-emphasis tabular-nums mt-1">
                  {{ selectedInquiry.contact_number }}
                </div>
              </v-col>

              <v-col cols="12" sm="6" class="mt-3 mt-sm-0">
                <div class="inquiry-section-title mb-2">Stay Details</div>
                <div class="text-body-2 font-weight-semibold">{{ selectedInquiry.preferred_room_type }}</div>
                <div class="text-body-2 tabular-nums mt-1">
                  {{ formatDate(selectedInquiry.check_in_date) }} – {{ formatDate(selectedInquiry.check_out_date) }}
                  <span v-if="selectedInquiry.nights" class="text-medium-emphasis">
                    ({{ selectedInquiry.nights }} {{ selectedInquiry.nights === 1 ? 'night' : 'nights' }})
                  </span>
                </div>
                <div class="text-body-2 text-medium-emphasis mt-1">
                  {{ selectedInquiry.guests_label }}
                </div>
              </v-col>
            </v-row>
          </div>

          <!-- Special Requests (shown only when present) -->
          <div v-if="selectedInquiry.special_requests" class="inquiry-requests-box px-4 py-3 rounded-lg mb-3">
            <div class="inquiry-section-title mb-1">Special Requests</div>
            <div class="text-body-2 inquiry-requests-text">{{ selectedInquiry.special_requests }}</div>
          </div>

          <!-- Staff Follow-Up -->
          <div class="inquiry-followup-panel pa-4 rounded-lg">
            <div class="d-flex align-center justify-space-between mb-3">
              <div class="inquiry-section-title mb-0">Staff Follow-Up</div>
              <span class="inquiry-staff-badge">
                <v-icon icon="mdi-lock-outline" size="12" class="mr-1" />
                Staff only
              </span>
            </div>

            <v-alert
              v-if="saveError"
              type="error"
              variant="tonal"
              density="compact"
              class="mb-3 text-body-2"
            >
              {{ saveError }}
            </v-alert>

            <v-row dense>
              <v-col cols="12" sm="5">
                <label class="inquiry-field-label" for="inquiry-status-select">Status</label>
                <v-select
                  id="inquiry-status-select"
                  v-model="editForm.status"
                  :items="editableStatusOptions"
                  item-title="title"
                  item-value="value"
                  variant="outlined"
                  density="compact"
                  hide-details="auto"
                  :disabled="!canUpdateInquiries || isSaving"
                />
              </v-col>

              <v-col cols="12" class="mt-2">
                <label class="inquiry-field-label" for="inquiry-internal-notes">
                  Internal Notes
                </label>
                <v-textarea
                  id="inquiry-internal-notes"
                  v-model="editForm.internal_notes"
                  placeholder="Follow-up details, quoted rate, or availability notes..."
                  variant="outlined"
                  density="compact"
                  rows="3"
                  counter="2000"
                  maxlength="2000"
                  class="inquiry-notes-field"
                  :disabled="!canUpdateInquiries || isSaving"
                />
              </v-col>
            </v-row>
          </div>

          <!-- Subtle Secondary Audit Metadata -->
          <div class="text-caption text-medium-emphasis mt-3 px-1 tabular-nums">
            <span>Submitted {{ formatDateTime(selectedInquiry.created_at) }}</span>
            <template v-if="selectedInquiry.handled_by_user">
              <span class="mx-1">·</span>
              <span>
                Last updated by {{ selectedInquiry.handled_by_user.name }}
                <template v-if="selectedInquiry.handled_at">
                  ({{ formatDateTime(selectedInquiry.handled_at) }})
                </template>
              </span>
            </template>
          </div>
        </v-card-text>

        <v-divider class="flex-shrink-0" />

        <v-card-actions class="px-5 py-3 justify-end ga-2 flex-shrink-0">
          <v-btn variant="text" height="36" class="text-none font-weight-semibold px-4" @click="detailsDialogOpen = false">
            Close
          </v-btn>
          <v-btn
            v-if="canUpdateInquiries"
            class="btn-gold text-none font-weight-semibold px-5"
            height="36"
            :loading="isSaving"
            :disabled="isSaving"
            @click="handleSaveInquiry"
          >
            Save Changes
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="snackbar.open" :color="snackbar.color" timeout="3200">
      {{ snackbar.text }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { listInquiries, getInquiry, updateInquiry } from '@/services/inquiriesService'

const { isDark } = useAppTheme()
const { can } = useAuth()

const canUpdateInquiries = computed(() => can('inquiries.update'))

const inquiries = ref([])
const isLoading = ref(false)
const loadError = ref('')
const currentPage = ref(1)
const selectedStatus = ref('all')
const searchQuery = ref('')
let searchDebounceId = null
let skipNextSearchWatch = false
let listRequestSeq = 0
let detailRequestSeq = 0

const meta = reactive({
  total: 0,
  last_page: 1,
  per_page: 15,
  from: 0,
  to: 0,
})

const summary = reactive({
  total: 0,
  new: 0,
  contacted: 0,
  in_progress: 0,
  resolved: 0,
  rejected: 0,
})

const detailsDialogOpen = ref(false)
const selectedInquiry = ref(null)
const isSaving = ref(false)
const saveError = ref('')
const editForm = reactive({
  status: 'new',
  internal_notes: '',
})

const snackbar = reactive({
  open: false,
  text: '',
  color: 'success',
})

const statusFilterOptions = [
  { title: 'All', value: 'all' },
  { title: 'New', value: 'new' },
  { title: 'Contacted', value: 'contacted' },
  { title: 'In Progress', value: 'in_progress' },
  { title: 'Resolved', value: 'resolved' },
  { title: 'Rejected', value: 'rejected' },
]

const editableStatusOptions = statusFilterOptions.filter((opt) => opt.value !== 'all')

const summaryStats = computed(() => [
  {
    id: 'total',
    title: 'Total Inquiries',
    value: summary.total,
    icon: 'mdi-inbox-arrow-down-outline',
    iconColor: '#142247',
    iconBg: 'rgba(20, 34, 71, 0.08)',
    darkIconColor: '#E5B45C',
    darkIconBg: 'rgba(229, 180, 92, 0.12)',
  },
  {
    id: 'new',
    title: 'New',
    value: summary.new,
    icon: 'mdi-bell-badge-outline',
    iconColor: '#B45309',
    iconBg: 'rgba(245, 158, 11, 0.12)',
    darkIconColor: '#E5A854',
    darkIconBg: 'rgba(229, 168, 84, 0.12)',
  },
  {
    id: 'in_progress',
    title: 'Contacted / Active',
    value: summary.contacted + summary.in_progress,
    icon: 'mdi-account-clock-outline',
    iconColor: '#1D4ED8',
    iconBg: 'rgba(59, 130, 246, 0.12)',
    darkIconColor: '#6CA6DF',
    darkIconBg: 'rgba(108, 166, 223, 0.12)',
  },
  {
    id: 'resolved',
    title: 'Resolved',
    value: summary.resolved,
    icon: 'mdi-check-circle-outline',
    iconColor: '#15803D',
    iconBg: 'rgba(34, 197, 94, 0.12)',
    darkIconColor: '#5CC18A',
    darkIconBg: 'rgba(92, 193, 138, 0.12)',
  },
])

const hasActiveFilters = computed(
  () => selectedStatus.value !== 'all' || Boolean((searchQuery.value || '').trim())
)

const paginationRangeText = computed(() => {
  if (meta.total === 0) return '0'
  const from = meta.from || (currentPage.value - 1) * meta.per_page + 1
  const to = meta.to || Math.min(currentPage.value * meta.per_page, meta.total)
  return `${from}–${to}`
})

function getStatusCount(value) {
  if (value === 'all') return summary.total
  return summary[value] ?? 0
}

function statusColor(status) {
  switch (status) {
    case 'new':
      return 'warning'
    case 'contacted':
      return 'secondary'
    case 'in_progress':
      return 'info'
    case 'resolved':
      return 'success'
    case 'rejected':
      return 'error'
    default:
      return 'default'
  }
}

function formatDate(isoDate) {
  if (!isoDate) return '—'
  const [year, month, day] = String(isoDate).split('-').map(Number)
  if (!year || !month || !day) return isoDate
  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  }).format(new Date(year, month - 1, day))
}

function formatDateTime(isoString) {
  if (!isoString) return '—'
  const parsed = new Date(isoString)
  if (Number.isNaN(parsed.getTime())) return isoString
  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  }).format(parsed)
}

function formatDateTimeParts(isoString) {
  if (!isoString) return { date: '—', time: '' }
  const parsed = new Date(isoString)
  if (Number.isNaN(parsed.getTime())) return { date: isoString, time: '' }
  return {
    date: new Intl.DateTimeFormat('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    }).format(parsed),
    time: new Intl.DateTimeFormat('en-US', {
      hour: 'numeric',
      minute: '2-digit',
    }).format(parsed),
  }
}

async function loadInquiries() {
  const requestId = ++listRequestSeq
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await listInquiries({
      page: currentPage.value,
      per_page: meta.per_page,
      status: selectedStatus.value === 'all' ? undefined : selectedStatus.value,
      search: (searchQuery.value || '').trim() || undefined,
    })

    if (requestId !== listRequestSeq) return

    inquiries.value = Array.isArray(response?.data) ? response.data : []
    meta.total = Number(response?.meta?.total ?? inquiries.value.length)
    meta.last_page = Math.max(1, Number(response?.meta?.last_page ?? 1))
    meta.from = Number(response?.meta?.from ?? 0)
    meta.to = Number(response?.meta?.to ?? 0)

    if (response?.summary) {
      summary.total = Number(response.summary.total ?? 0)
      summary.new = Number(response.summary.new ?? 0)
      summary.contacted = Number(response.summary.contacted ?? 0)
      summary.in_progress = Number(response.summary.in_progress ?? 0)
      summary.resolved = Number(response.summary.resolved ?? 0)
      summary.rejected = Number(response.summary.rejected ?? 0)
    }
  } catch (err) {
    if (requestId !== listRequestSeq) return
    loadError.value =
      err?.response?.data?.message || 'Unable to load reservation inquiries. Please try again.'
  } finally {
    if (requestId === listRequestSeq) {
      isLoading.value = false
    }
  }
}

function selectStatus(status) {
  if (selectedStatus.value === status) return
  selectedStatus.value = status
  if (currentPage.value !== 1) {
    currentPage.value = 1
  } else {
    loadInquiries()
  }
}

function handlePerPageChange(nextPerPage) {
  const parsed = Number(nextPerPage)
  if (!Number.isFinite(parsed) || parsed <= 0 || parsed === meta.per_page) return
  meta.per_page = parsed
  if (currentPage.value !== 1) {
    currentPage.value = 1
  } else {
    loadInquiries()
  }
}

function resetFilters() {
  if (searchDebounceId) {
    window.clearTimeout(searchDebounceId)
    searchDebounceId = null
  }

  selectedStatus.value = 'all'
  if (searchQuery.value !== '') {
    skipNextSearchWatch = true
    searchQuery.value = ''
  }

  if (currentPage.value !== 1) {
    currentPage.value = 1
  } else {
    loadInquiries()
  }
}

async function openDetailsDialog(item) {
  const requestId = ++detailRequestSeq
  const initialStatus = item.status
  const initialNotes = item.internal_notes || ''

  selectedInquiry.value = item
  editForm.status = initialStatus
  editForm.internal_notes = initialNotes
  saveError.value = ''
  detailsDialogOpen.value = true

  try {
    const fresh = await getInquiry(item.id)
    if (
      requestId !== detailRequestSeq ||
      !detailsDialogOpen.value ||
      selectedInquiry.value?.id !== item.id
    ) {
      return
    }

    if (fresh?.data) {
      selectedInquiry.value = fresh.data
      const userHasEditedForm =
        editForm.status !== initialStatus || editForm.internal_notes !== initialNotes
      if (!userHasEditedForm) {
        editForm.status = fresh.data.status
        editForm.internal_notes = fresh.data.internal_notes || ''
      }
    }
  } catch {
    // Keep table row snapshot if detail refresh fails transiently
  }
}

async function handleSaveInquiry() {
  if (!selectedInquiry.value || isSaving.value) return
  isSaving.value = true
  saveError.value = ''
  try {
    const response = await updateInquiry(selectedInquiry.value.id, {
      status: editForm.status,
      internal_notes: editForm.internal_notes,
    })

    if (response?.data) {
      selectedInquiry.value = response.data
      editForm.status = response.data.status
      editForm.internal_notes = response.data.internal_notes || ''
    }

    snackbar.text = `Inquiry ${selectedInquiry.value.reference} updated.`
    snackbar.color = 'success'
    snackbar.open = true
    detailsDialogOpen.value = false
    await loadInquiries()
  } catch (err) {
    saveError.value =
      err?.response?.data?.message || 'Unable to update inquiry. Please try again.'
  } finally {
    isSaving.value = false
  }
}

watch(detailsDialogOpen, (isOpen) => {
  if (!isOpen) {
    detailRequestSeq++
  }
})

watch(currentPage, () => {
  loadInquiries()
})

watch(searchQuery, () => {
  if (skipNextSearchWatch) {
    skipNextSearchWatch = false
    return
  }
  if (searchDebounceId) window.clearTimeout(searchDebounceId)
  searchDebounceId = window.setTimeout(() => {
    searchDebounceId = null
    if (currentPage.value !== 1) {
      currentPage.value = 1
    } else {
      loadInquiries()
    }
  }, 280)
})

onMounted(() => {
  loadInquiries()
})

onBeforeUnmount(() => {
  if (searchDebounceId) {
    window.clearTimeout(searchDebounceId)
    searchDebounceId = null
  }
})
</script>

<style scoped>
.summary-icon-box {
  width: 44px;
  height: 44px;
}

.inquiry-search-field {
  min-width: 240px;
}

.inquiry-field-label {
  display: block;
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: rgba(20, 34, 71, 0.78);
  margin-bottom: 4px;
  line-height: 1.2;
}

.v-theme--resotelDark .inquiry-field-label {
  color: rgba(244, 245, 248, 0.82);
}

.inquiries-table :deep(th) {
  padding-left: 10px !important;
  padding-right: 10px !important;
  white-space: normal !important;
  line-height: 1.25;
}

.inquiries-table :deep(td) {
  padding-left: 10px !important;
  padding-right: 10px !important;
}

.inquiry-dialog-card {
  max-height: 90vh;
}

.inquiry-dialog-body {
  overflow-y: auto;
}

.inquiry-section-title {
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: rgba(20, 34, 71, 0.65);
}

.v-theme--resotelDark .inquiry-section-title {
  color: #e5b45c;
}

.inquiry-info-panel {
  background-color: #f8fafc;
  border: 1px solid rgba(203, 213, 225, 0.7);
}

.v-theme--resotelDark .inquiry-info-panel {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.inquiry-email-link {
  color: #142247;
  text-decoration: none;
}

.inquiry-email-link:hover {
  text-decoration: underline;
}

.v-theme--resotelDark .inquiry-email-link {
  color: #cbd5e1;
}

.inquiry-requests-box {
  background-color: #f8fafc;
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(203, 213, 225, 0.7);
  white-space: pre-wrap;
}

.v-theme--resotelDark .inquiry-requests-box {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.inquiry-requests-text {
  max-height: 112px;
  overflow-y: auto;
  line-height: 1.5;
}

.inquiry-followup-panel {
  background-color: rgba(200, 147, 64, 0.05);
  border: 1px solid rgba(200, 147, 64, 0.28);
}

.v-theme--resotelDark .inquiry-followup-panel {
  background-color: rgba(229, 180, 92, 0.05);
  border-color: rgba(229, 180, 92, 0.26);
}

.inquiry-staff-badge {
  display: inline-flex;
  align-items: center;
  font-size: 0.68rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: #9a6b24;
  background-color: rgba(200, 147, 64, 0.12);
  border: 1px solid rgba(200, 147, 64, 0.28);
  padding: 2px 8px;
  border-radius: 9999px;
}

.v-theme--resotelDark .inquiry-staff-badge {
  color: #e5b45c;
  background-color: rgba(229, 180, 92, 0.12);
  border-color: rgba(229, 180, 92, 0.3);
}

.inquiry-notes-field :deep(textarea) {
  line-height: 1.45;
}

@media (min-width: 600px) {
  .inquiry-search-field {
    min-width: 280px;
  }
}
</style>
