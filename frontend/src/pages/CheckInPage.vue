<template>
  <div>
    <PageHeader title="Check In" :info="MODULE_INFO.checkIn">
      <template #actions>
        <v-btn
          v-if="canCheckOut"
          :to="{ name: 'CheckOut' }"
          variant="tonal"
          height="38"
          prepend-icon="mdi-exit-run"
          class="text-none font-weight-semibold px-4"
        >
          Go to Check Out
        </v-btn>
      </template>
    </PageHeader>

    <!-- Backend Arrivals Summary KPI Cards (Strictly from API summary; '—' when unavailable) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in arrivalSummaryCards"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div class="min-w-0 pr-2">
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div
              class="text-h4 font-weight-bold tabular-nums"
              style="letter-spacing: -0.02em; line-height: 1.15"
            >
              {{ card.value }}
            </div>
            <div class="text-caption text-medium-emphasis tabular-nums mt-1 text-truncate">
              {{ card.subtitle }}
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

    <!-- Arrivals Queue Workspace Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Toolbar: Status Pills + Date Picker + Search -->
      <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
        <!-- Status Filter Pills -->
        <div class="d-flex flex-wrap align-center ga-2">
          <v-btn
            v-for="tab in ARRIVAL_STATUS_OPTIONS"
            :key="tab.value"
            :class="['filter-pill', selectedStatus === tab.value ? 'btn-gold' : '']"
            :variant="selectedStatus === tab.value ? 'flat' : 'tonal'"
            size="small"
            class="text-none font-weight-semibold px-3"
            @click="selectStatus(tab.value)"
          >
            {{ tab.title }}
            <span
              v-if="getStatusCount(tab.value) !== null"
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedStatus === tab.value ? 0.92 : 0.72 }"
            >
              ({{ getStatusCount(tab.value) }})
            </span>
          </v-btn>
        </div>

        <!-- Date Picker + Search + Reset -->
        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <div class="d-flex align-center ga-1">
            <v-text-field
              v-model="selectedDate"
              type="date"
              label="Arrival Date"
              density="compact"
              variant="outlined"
              hide-details
              class="tabular-nums arrival-date-field"
              @update:model-value="handleDateChange"
            />
            <v-btn
              v-if="selectedDate !== todayManila"
              size="small"
              variant="tonal"
              color="secondary"
              class="text-none font-weight-semibold"
              @click="jumpToToday"
            >
              Today
            </v-btn>
          </div>

          <v-text-field
            v-model="searchQuery"
            placeholder="Search code, guest name, phone, or room..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="checkin-search-field"
          />

          <v-btn
            v-if="hasNonDefaultFilters"
            variant="text"
            color="secondary"
            size="small"
            class="text-none font-weight-semibold"
            @click="handleResetFilters"
          >
            Reset
          </v-btn>
        </div>
      </div>

      <!-- Load Error Alert -->
      <v-alert
        v-if="arrivalsError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ arrivalsError }}</span>
          <v-btn
            size="x-small"
            variant="text"
            color="error"
            class="text-none"
            @click="loadArrivals"
          >
            Retry
          </v-btn>
        </div>
      </v-alert>

      <!-- Loading Progress Bar -->
      <v-progress-linear
        v-if="isLoadingArrivals"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Arrivals Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Reservation</th>
            <th>Guest</th>
            <th>Rooms &amp; Assignment</th>
            <th>Stay Dates</th>
            <th>Status</th>
            <th>Payment</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <tr v-if="isLoadingArrivals && arrivals.length === 0">
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              Loading arriving reservations...
            </td>
          </tr>

          <template v-else-if="arrivals.length > 0">
            <tr v-for="item in arrivals" :key="item.id">
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <button
                  type="button"
                  class="id-link font-weight-semibold tabular-nums text-no-wrap"
                  @click="openReservationDetails(item)"
                >
                  {{ item.reservation_code }}
                </button>
                <div class="text-caption text-medium-emphasis">
                  {{ item.guests_count || 1 }} {{ Number(item.guests_count || 1) === 1 ? 'guest' : 'guests' }}
                </div>
              </td>

              <td>
                <div class="font-weight-medium">
                  {{ item.primary_guest?.full_name || `Guest #${item.primary_guest_id}` }}
                </div>
                <div v-if="item.primary_guest?.phone" class="text-caption text-medium-emphasis tabular-nums">
                  {{ item.primary_guest.phone }}
                </div>
              </td>

              <td>
                <div class="d-flex flex-column ga-1 py-1">
                  <div class="text-body-2 font-weight-medium">
                    {{ formatRoomTypesSummary(item) }}
                  </div>
                  <div class="d-flex flex-wrap ga-1">
                    <v-chip
                      v-for="line in getActiveRoomLines(item)"
                      :key="line.id"
                      size="x-small"
                      :color="getRoomChipColor(line)"
                      variant="tonal"
                      class="font-weight-semibold tabular-nums"
                    >
                      <template v-if="line.room">
                        Rm {{ line.room.room_number }}
                        <span v-if="line.room.status && line.room.status !== 'available'" class="ml-1">
                          ({{ line.room.status }})
                        </span>
                      </template>
                      <template v-else>
                        Unassigned
                      </template>
                    </v-chip>
                  </div>
                </div>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                <div>{{ formatStayDate(item.check_in_date) }}</div>
                <div class="text-caption">
                  → {{ formatStayDate(item.check_out_date) }} ({{ item.nights || 1 }}n)
                </div>
              </td>

              <td>
                <StatusChip
                  :status="item.status || 'pending'"
                  :label="item.status_label"
                />
                <div
                  v-if="getRowEligibilityHint(item)"
                  class="text-caption text-medium-emphasis mt-1"
                  style="max-width: 170px; white-space: normal; line-height: 1.25"
                >
                  {{ getRowEligibilityHint(item) }}
                </div>
              </td>

              <td>
                <StatusChip
                  :status="item.payment_status || 'unpaid'"
                  :label="item.payment_status_label"
                />
              </td>

              <td class="text-right text-no-wrap">
                <div class="d-inline-flex align-center justify-end ga-2">
                  <v-btn
                    v-if="canCheckIn && canAssignRoomsBeforeCheckIn(item)"
                    size="small"
                    variant="tonal"
                    color="secondary"
                    prepend-icon="mdi-key-variant"
                    class="text-none font-weight-semibold px-3"
                    @click="openAssignRoomsDialog(item)"
                  >
                    {{ hasAnyAssignedRoom(item) ? 'Rooms' : 'Assign' }}
                  </v-btn>

                  <v-tooltip
                    v-if="canCheckIn"
                    :disabled="getRowEligibility(item).canStartCheckInFlow"
                    location="top"
                  >
                    <template #activator="{ props: tooltipProps }">
                      <span v-bind="tooltipProps" class="d-inline-block">
                        <v-btn
                          size="small"
                          class="btn-gold px-3"
                          prepend-icon="mdi-door-open"
                          :disabled="!getRowEligibility(item).canStartCheckInFlow"
                          @click="openCheckInDialog(item)"
                        >
                          Check In
                        </v-btn>
                      </span>
                    </template>
                    <span>{{ getRowEligibility(item).reason }}</span>
                  </v-tooltip>
                </div>
              </td>
            </tr>
          </template>

          <tr v-else-if="arrivalsError">
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              <v-icon
                icon="mdi-alert-circle-outline"
                color="error"
                size="28"
                class="mb-2 d-block mx-auto"
              />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                Unable to load arrivals queue
              </div>
              <div class="text-caption mb-3">{{ arrivalsError }}</div>
              <v-btn
                size="small"
                variant="tonal"
                color="error"
                class="text-none font-weight-semibold px-4"
                @click="loadArrivals"
              >
                Retry
              </v-btn>
            </td>
          </tr>

          <tr v-else>
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-calendar-check-outline" size="28" class="mb-2 d-block mx-auto" />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                {{
                  hasNonDefaultFilters
                    ? 'No arriving reservations match your filters'
                    : `No arrivals scheduled for ${formatStayDate(selectedDate)}`
                }}
              </div>
              <div v-if="hasNonDefaultFilters" class="mt-2">
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none"
                  @click="handleResetFilters"
                >
                  Reset Filters
                </v-btn>
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Server-Side Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis tabular-nums">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ arrivalsMeta.total }}</span>
          {{ arrivalsMeta.total === 1 ? 'arrival' : 'arrivals' }}
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              v-model="itemsPerPage"
              :items="[10, 15, 25, 50]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 78px"
              @update:model-value="handlePerPageChange"
            />
          </div>

          <v-pagination
            v-model="currentPage"
            :length="arrivalsMeta.last_page"
            :total-visible="5"
            density="comfortable"
            active-color="secondary"
            size="small"
            @update:model-value="loadArrivals"
          />
        </div>
      </div>
    </v-card>

    <!-- Assign Physical Rooms Dialog -->
    <AssignRoomsApiDialog
      v-if="canCheckIn"
      v-model="assignDialogOpen"
      :reservation="activeReservation"
      @assigned="handleRoomsAssigned"
    />

    <!-- Multi-Room Check-In Dialog -->
    <CheckInApiDialog
      v-if="canCheckIn"
      v-model="checkInDialogOpen"
      :reservation="activeReservation"
      @checked-in="handleCheckInConfirmed"
    />

    <!-- API-Backed Reservation Details Dialog -->
    <ReservationApiDetailsDialog
      v-model="detailsDialogOpen"
      :reservation="viewingReservation"
      @edit="switchFromViewToEdit"
      @cancel="handleCancelRedirect"
    />

    <!-- API-Backed Reservation Edit Dialog -->
    <ReservationApiFormDialog
      v-if="canUpdateReservation"
      v-model="editDialogOpen"
      :editing-reservation="editingReservation"
      @saved="handleReservationEdited"
    />

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="3800"
      color="primary"
      location="bottom right"
    >
      <div class="d-flex align-center ga-2 text-body-2">
        <v-icon icon="mdi-check-circle-outline" color="secondary" size="18" />
        <span>{{ snackbar.text }}</span>
      </div>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import AssignRoomsApiDialog from '@/components/check-in-out/AssignRoomsApiDialog.vue'
import CheckInApiDialog from '@/components/check-in-out/CheckInApiDialog.vue'
import ReservationApiDetailsDialog from '@/components/reservations/ReservationApiDetailsDialog.vue'
import ReservationApiFormDialog from '@/components/reservations/ReservationApiFormDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  useFrontDeskApi,
  ARRIVAL_STATUS_OPTIONS,
  getTodayManilaIsoDate,
  getCheckInEligibility,
  canAssignRoomsBeforeCheckIn,
} from '@/composables/useFrontDeskApi'
import { formatStayDate } from '@/composables/useReservationsApi'

const router = useRouter()
const { can } = useAuth()
const { isDark } = useAppTheme()

const {
  arrivals,
  arrivalsMeta,
  arrivalsSummary,
  isLoadingArrivals,
  arrivalsError,
  fetchArrivals,
  refreshArrivals,
} = useFrontDeskApi()

// Database-driven RBAC permissions
const canCheckIn = computed(() => can('front_desk.check_in'))
const canCheckOut = computed(() => can('front_desk.check_out'))
const canUpdateReservation = computed(() => can('reservations.update'))

// Filter & pagination state (Asia/Manila calendar date default)
const todayManila = ref(getTodayManilaIsoDate())
const selectedDate = ref(todayManila.value)
const selectedStatus = ref('all')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(15)

// Dialog state
const assignDialogOpen = ref(false)
const checkInDialogOpen = ref(false)
const activeReservation = ref(null)

const detailsDialogOpen = ref(false)
const viewingReservation = ref(null)
const editDialogOpen = ref(false)
const editingReservation = ref(null)

const snackbar = ref({
  visible: false,
  text: '',
})

let searchDebounceTimer = null
let isResettingFilters = false

function clearSearchTimer() {
  if (searchDebounceTimer !== null) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

// Backend summary KPI cards; displays '—' whenever summary is unavailable
const arrivalSummaryCards = computed(() => {
  const s = arrivalsSummary.value
  return [
    {
      id: 'arrivals-total',
      title: 'Total Arrivals',
      value: s ? String(s.total) : '—',
      subtitle: s?.date ? formatStayDate(s.date) : '—',
      icon: 'mdi-calendar-account-outline',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'arrivals-confirmed',
      title: 'Confirmed',
      value: s ? String(s.confirmed) : '—',
      subtitle: s ? 'Eligible on arrival date' : '—',
      icon: 'mdi-check-decagram-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(72, 187, 120, 0.15)',
      darkIconColor: '#48BB78',
    },
    {
      id: 'arrivals-pending',
      title: 'Pending',
      value: s ? String(s.pending) : '—',
      subtitle: s ? 'Confirm before check-in' : '—',
      icon: 'mdi-clock-outline',
      iconBg: 'rgba(239, 191, 4, 0.15)',
      iconColor: '#D9AD04',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'arrivals-ready-rooms',
      title: 'Ready with Rooms',
      value: s ? String(s.ready_with_rooms) : '—',
      subtitle: s ? 'Confirmed & all rooms assigned' : '—',
      icon: 'mdi-key-check',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
  ]
})

function getStatusCount(statusValue) {
  const s = arrivalsSummary.value
  if (!s) return null
  if (selectedStatus.value !== 'all') {
    return statusValue === selectedStatus.value ? (s[statusValue] ?? null) : null
  }
  if (statusValue === 'all') return s.total
  return s[statusValue] ?? null
}

const hasNonDefaultFilters = computed(
  () =>
    selectedStatus.value !== 'all' ||
    selectedDate.value !== todayManila.value ||
    Boolean(String(searchQuery.value || '').trim())
)

const paginationRangeText = computed(() => {
  if (arrivalsMeta.value.total === 0) return '0'
  const from = arrivalsMeta.value.from || (currentPage.value - 1) * itemsPerPage.value + 1
  const to =
    arrivalsMeta.value.to ||
    Math.min(currentPage.value * itemsPerPage.value, arrivalsMeta.value.total)
  return `${from}–${to}`
})

function getActiveRoomLines(reservation) {
  return Array.isArray(reservation?.reservation_rooms)
    ? reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
}

function formatRoomTypesSummary(reservation) {
  const lines = getActiveRoomLines(reservation)
  if (lines.length === 0) return 'No active rooms'

  const counts = new Map()
  for (const line of lines) {
    const name = line.room_type?.name || `Type #${line.room_type_id}`
    counts.set(name, (counts.get(name) || 0) + 1)
  }

  return Array.from(counts.entries())
    .map(([name, qty]) => (qty > 1 ? `${name} ×${qty}` : name))
    .join(', ')
}

function hasAnyAssignedRoom(reservation) {
  return getActiveRoomLines(reservation).some((line) => Boolean(line.room_id))
}

function getRoomChipColor(line) {
  if (!line.room) return 'warning'
  return line.room.status === 'available' ? 'success' : 'warning'
}

function getRowEligibility(reservation) {
  return getCheckInEligibility(reservation, todayManila.value)
}

function getRowEligibilityHint(reservation) {
  const check = getRowEligibility(reservation)
  if (check.code === 'READY') return ''
  if (check.code === 'NOT_CONFIRMED') return 'Confirm before check-in'
  if (check.code === 'EARLY_CHECK_IN') return 'Future arrival date'
  if (check.code === 'PAST_CHECK_OUT') return 'Past check-out date'
  if (check.code === 'ROOMS_UNASSIGNED') return 'Assign room(s) to check in'
  if (check.code === 'ASSIGNED_ROOM_NOT_AVAILABLE') return 'Assigned room unavailable'
  return ''
}

function buildQueryParams() {
  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  if (selectedDate.value) params.date = selectedDate.value
  if (selectedStatus.value !== 'all') params.status = selectedStatus.value
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  return params
}

async function loadArrivals() {
  clearSearchTimer()
  todayManila.value = getTodayManilaIsoDate()
  await fetchArrivals(buildQueryParams())
}

function selectStatus(statusValue) {
  if (selectedStatus.value === statusValue) return
  selectedStatus.value = statusValue
  currentPage.value = 1
  loadArrivals()
}

function handleDateChange() {
  todayManila.value = getTodayManilaIsoDate()
  if (!selectedDate.value) {
    selectedDate.value = todayManila.value
  }
  currentPage.value = 1
  loadArrivals()
}

function jumpToToday() {
  todayManila.value = getTodayManilaIsoDate()
  selectedDate.value = todayManila.value
  currentPage.value = 1
  loadArrivals()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadArrivals()
}

function handleResetFilters() {
  clearSearchTimer()
  todayManila.value = getTodayManilaIsoDate()
  isResettingFilters = true
  selectedDate.value = todayManila.value
  selectedStatus.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
  isResettingFilters = false
  loadArrivals()
}

watch(
  searchQuery,
  () => {
    if (isResettingFilters) return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      currentPage.value = 1
      loadArrivals()
    }, 300)
  },
  { flush: 'sync' }
)

onMounted(() => {
  loadArrivals()
})

onBeforeUnmount(() => {
  clearSearchTimer()
})

// Dialog handlers
function openAssignRoomsDialog(reservation) {
  if (!canCheckIn.value) return
  activeReservation.value = reservation
  assignDialogOpen.value = true
}

function openCheckInDialog(reservation) {
  if (!canCheckIn.value) return
  activeReservation.value = reservation
  checkInDialogOpen.value = true
}

function openReservationDetails(reservation) {
  viewingReservation.value = reservation
  detailsDialogOpen.value = true
}

function switchFromViewToEdit(reservation) {
  detailsDialogOpen.value = false
  if (!canUpdateReservation.value) return
  editingReservation.value = reservation
  editDialogOpen.value = true
}

function handleCancelRedirect(reservation) {
  detailsDialogOpen.value = false
  if (!reservation?.reservation_code) return
  router.push({
    name: 'Reservations',
    query: { search: reservation.reservation_code },
  })
}

function showSnackbar(text) {
  snackbar.value = {
    visible: true,
    text,
  }
}

async function handleRoomsAssigned(response) {
  await refreshArrivals()
  const updated = response?.data
  const code = updated?.reservation_code || activeReservation.value?.reservation_code || 'Reservation'
  const roomNumbers = getActiveRoomLines(updated)
    .map((line) => line.room?.room_number)
    .filter(Boolean)
  const roomSummary = roomNumbers.length > 0 ? ` (${roomNumbers.map((n) => `Room ${n}`).join(', ')})` : ''
  showSnackbar(`Room assignments saved for ${code}${roomSummary}.`)
}

async function handleCheckInConfirmed(response) {
  await refreshArrivals()
  if (
    arrivals.value.length === 0 &&
    currentPage.value > 1 &&
    arrivalsMeta.value.last_page < currentPage.value
  ) {
    currentPage.value = Math.max(1, arrivalsMeta.value.last_page)
    await loadArrivals()
  }

  const checkedIn = response?.data
  const guestName =
    checkedIn?.primary_guest?.full_name ||
    activeReservation.value?.primary_guest?.full_name ||
    'Guest'
  const code = checkedIn?.reservation_code || activeReservation.value?.reservation_code || ''
  const roomNumbers = getActiveRoomLines(checkedIn)
    .map((line) => line.room?.room_number)
    .filter(Boolean)
  const roomPart =
    roomNumbers.length > 0
      ? ` into ${roomNumbers.map((n) => `Room ${n}`).join(', ')}`
      : ''

  showSnackbar(`${guestName}${code ? ` (${code})` : ''} checked in${roomPart}.`)
}

async function handleReservationEdited(response) {
  await refreshArrivals()
  const updated = response?.data || response?.reservation
  const code = updated?.reservation_code || 'Reservation'
  showSnackbar(`${code} updated.`)
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.arrival-date-field {
  min-width: 165px;
}

.checkin-search-field {
  min-width: 260px;
}

@media (max-width: 600px) {
  .arrival-date-field,
  .checkin-search-field {
    min-width: 100%;
    width: 100%;
  }
}
</style>
