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
            placeholder="Search reference, guest, email, or room..."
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
      <v-table class="resotel-table">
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
              No reservation inquiries match the current filters.
            </td>
          </tr>
          <tr v-for="item in inquiries" :key="item.id">
            <td class="font-weight-semibold text-no-wrap">
              {{ item.reference }}
            </td>
            <td>
              <div class="font-weight-medium">{{ item.full_name }}</div>
              <div class="text-caption text-medium-emphasis">{{ item.email }}</div>
            </td>
            <td class="text-no-wrap">{{ item.preferred_room_type }}</td>
            <td class="text-no-wrap">
              <div>{{ formatDate(item.check_in_date) }} – {{ formatDate(item.check_out_date) }}</div>
              <div v-if="item.nights" class="text-caption text-medium-emphasis">
                {{ item.nights }} {{ item.nights === 1 ? 'night' : 'nights' }}
              </div>
            </td>
            <td class="text-no-wrap">{{ item.guests_label }}</td>
            <td class="text-no-wrap text-body-2 text-medium-emphasis">
              {{ formatDateTime(item.created_at) }}
            </td>
            <td>
              <v-chip
                size="small"
                variant="tonal"
                :color="statusColor(item.status)"
                class="font-weight-semibold"
              >
                {{ item.status_label }}
              </v-chip>
            </td>
            <td class="text-right text-no-wrap">
              <v-btn
                size="small"
                variant="tonal"
                color="primary"
                class="text-none font-weight-semibold"
                @click="openDetailsDialog(item)"
              >
                {{ canUpdateInquiries ? 'Manage' : 'View' }}
              </v-btn>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Pagination -->
      <div
        v-if="meta.last_page > 1"
        class="d-flex flex-column flex-sm-row align-center justify-space-between ga-2 mt-4 pt-2"
      >
        <div class="text-caption text-medium-emphasis">
          Showing {{ inquiries.length }} of {{ meta.total }} inquiries
        </div>
        <v-pagination
          v-model="currentPage"
          :length="meta.last_page"
          :total-visible="5"
          density="compact"
          active-color="secondary"
        />
      </div>
    </v-card>

    <!-- Inquiry Details & Staff Follow-Up Dialog -->
    <v-dialog v-model="detailsDialogOpen" max-width="640" scrollable>
      <v-card v-if="selectedInquiry" class="resotel-card">
        <v-card-title class="d-flex align-center justify-space-between px-6 pt-5 pb-3">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-semibold text-uppercase">
              Reservation Inquiry
            </div>
            <div class="text-h6 font-weight-bold d-flex align-center ga-2 mt-1">
              <span>{{ selectedInquiry.reference }}</span>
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
          <v-btn icon="mdi-close" variant="text" size="small" aria-label="Close dialog" @click="detailsDialogOpen = false" />
        </v-card-title>

        <v-divider />

        <v-card-text class="px-6 py-5">
          <v-alert
            type="info"
            variant="tonal"
            density="compact"
            class="mb-5 text-body-2"
          >
            Inquiries are requests only. Verify room availability and create confirmed bookings manually in the Reservations module.
          </v-alert>

          <v-row dense class="mb-4">
            <v-col cols="12" sm="6">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Guest Name</div>
              <div class="text-body-2 font-weight-semibold mt-1">{{ selectedInquiry.full_name }}</div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Email</div>
              <div class="text-body-2 mt-1">
                <a :href="`mailto:${selectedInquiry.email}`" class="text-decoration-none">
                  {{ selectedInquiry.email }}
                </a>
              </div>
            </v-col>
            <v-col v-if="selectedInquiry.contact_number" cols="12" sm="6" class="mt-3">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Contact Number</div>
              <div class="text-body-2 mt-1">{{ selectedInquiry.contact_number }}</div>
            </v-col>
            <v-col cols="12" sm="6" class="mt-3">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Preferred Room Type</div>
              <div class="text-body-2 font-weight-medium mt-1">{{ selectedInquiry.preferred_room_type }}</div>
            </v-col>
            <v-col cols="12" sm="6" class="mt-3">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Preferred Stay Dates</div>
              <div class="text-body-2 mt-1">
                {{ formatDate(selectedInquiry.check_in_date) }} – {{ formatDate(selectedInquiry.check_out_date) }}
                <span v-if="selectedInquiry.nights" class="text-medium-emphasis">
                  ({{ selectedInquiry.nights }} {{ selectedInquiry.nights === 1 ? 'night' : 'nights' }})
                </span>
              </div>
            </v-col>
            <v-col cols="12" sm="6" class="mt-3">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Guests</div>
              <div class="text-body-2 mt-1">{{ selectedInquiry.guests_label }}</div>
            </v-col>
            <v-col cols="12" sm="6" class="mt-3">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Submitted</div>
              <div class="text-body-2 mt-1">{{ formatDateTime(selectedInquiry.created_at) }}</div>
            </v-col>
            <v-col v-if="selectedInquiry.handled_by_user" cols="12" sm="6" class="mt-3">
              <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold">Last Updated By</div>
              <div class="text-body-2 mt-1">
                {{ selectedInquiry.handled_by_user.name }}
                <span v-if="selectedInquiry.handled_at" class="text-caption text-medium-emphasis">
                  · {{ formatDateTime(selectedInquiry.handled_at) }}
                </span>
              </div>
            </v-col>
          </v-row>

          <div class="mb-5">
            <div class="text-caption text-medium-emphasis text-uppercase font-weight-semibold mb-1">
              Guest Special Requests
            </div>
            <div
              class="inquiry-requests-box pa-3 rounded-lg text-body-2"
              :class="{ 'text-medium-emphasis': !selectedInquiry.special_requests }"
            >
              {{ selectedInquiry.special_requests || 'No special requests provided.' }}
            </div>
          </div>

          <v-divider class="mb-5" />

          <!-- Staff Follow-Up Form -->
          <div class="text-subtitle-2 font-weight-semibold mb-3">Staff Follow-Up</div>

          <v-alert
            v-if="saveError"
            type="error"
            variant="tonal"
            density="compact"
            class="mb-4 text-body-2"
          >
            {{ saveError }}
          </v-alert>

          <v-select
            v-model="editForm.status"
            :items="editableStatusOptions"
            item-title="title"
            item-value="value"
            label="Inquiry Status"
            variant="outlined"
            density="comfortable"
            :disabled="!canUpdateInquiries || isSaving"
            class="mb-3"
          />

          <v-textarea
            v-model="editForm.internal_notes"
            label="Internal Staff Notes (Staff Only)"
            placeholder="Record call/email follow-up notes, quoted rates, or availability check details..."
            variant="outlined"
            density="comfortable"
            rows="3"
            counter="2000"
            maxlength="2000"
            :disabled="!canUpdateInquiries || isSaving"
            hint="Visible to authorized staff only. Never shared on the public website."
            persistent-hint
          />
        </v-card-text>

        <v-divider />

        <v-card-actions class="px-6 py-4 justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="detailsDialogOpen = false">
            Close
          </v-btn>
          <v-btn
            v-if="canUpdateInquiries"
            class="btn-gold text-none font-weight-semibold px-5"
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

function getStatusCount(value) {
  if (value === 'all') return summary.total
  return summary[value] ?? 0
}

function statusColor(status) {
  switch (status) {
    case 'new':
      return 'warning'
    case 'contacted':
      return 'info'
    case 'in_progress':
      return 'primary'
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
    meta.last_page = Number(response?.meta?.last_page ?? 1)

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

.inquiry-requests-box {
  background-color: rgb(var(--v-theme-surface-variant));
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  white-space: pre-wrap;
}

@media (min-width: 600px) {
  .inquiry-search-field {
    min-width: 290px;
  }
}
</style>
