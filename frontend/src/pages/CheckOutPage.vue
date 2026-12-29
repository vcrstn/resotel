<template>
  <div>
    <PageHeader title="Check Out" :info="MODULE_INFO.checkOut">
      <template #actions>
        <v-btn
          v-if="canCheckIn"
          :to="{ name: 'CheckIn' }"
          variant="tonal"
          height="38"
          prepend-icon="mdi-door-open"
          class="text-none font-weight-semibold px-4"
        >
          Go to Check In
        </v-btn>
      </template>
    </PageHeader>

    <!-- Backend Summary KPI Cards (Strictly from active queue summary; '—' when unavailable) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in activeSummaryCards"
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
              class="text-h5 font-weight-bold tabular-nums text-truncate"
              style="letter-spacing: -0.02em; line-height: 1.2"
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

    <!-- Main Front Desk Check-Out Workspace Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- View Mode Switcher: In-House vs Departures -->
      <div class="d-flex flex-column flex-lg-row align-stretch align-lg-center justify-space-between ga-3 mb-4">
        <div class="d-flex flex-wrap align-center ga-2">
          <v-btn
            :class="['filter-pill', activeView === 'in_house' ? 'btn-gold' : '']"
            :variant="activeView === 'in_house' ? 'flat' : 'tonal'"
            size="small"
            prepend-icon="mdi-bed-outline"
            class="text-none font-weight-semibold px-4"
            @click="switchView('in_house')"
          >
            In-House
            <span
              v-if="inHouseSummary"
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: activeView === 'in_house' ? 0.92 : 0.72 }"
            >
              ({{ inHouseSummary.total }})
            </span>
          </v-btn>

          <v-btn
            :class="['filter-pill', activeView === 'departures' ? 'btn-gold' : '']"
            :variant="activeView === 'departures' ? 'flat' : 'tonal'"
            size="small"
            prepend-icon="mdi-calendar-export-outline"
            class="text-none font-weight-semibold px-4"
            @click="switchView('departures')"
          >
            Departures
            <span
              v-if="departuresSummary"
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: activeView === 'departures' ? 0.92 : 0.72 }"
            >
              ({{ departuresSummary.total }})
            </span>
          </v-btn>
        </div>

        <!-- Search + Reset -->
        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-text-field
            v-if="activeView === 'in_house'"
            v-model="inHouseSearch"
            placeholder="Search code, guest name, phone, or room..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="checkout-search-field"
          />

          <v-text-field
            v-else
            v-model="departuresSearch"
            placeholder="Search code, guest name, phone, or room..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="checkout-search-field"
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

      <!-- Departures Sub-Toolbar: Status Pills + Asia/Manila Date Picker -->
      <div
        v-if="activeView === 'departures'"
        class="d-flex flex-column flex-md-row align-stretch align-md-center justify-space-between ga-3 mb-4 pt-3 departures-subbar"
      >
        <div class="d-flex flex-wrap align-center ga-2">
          <v-btn
            v-for="tab in DEPARTURE_STATUS_OPTIONS"
            :key="tab.value"
            :class="['filter-pill', departuresStatus === tab.value ? 'btn-gold' : '']"
            :variant="departuresStatus === tab.value ? 'flat' : 'tonal'"
            size="small"
            class="text-none font-weight-semibold px-3"
            @click="selectDeparturesStatus(tab.value)"
          >
            {{ tab.title }}
            <span
              v-if="getDepartureStatusCount(tab.value) !== null"
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: departuresStatus === tab.value ? 0.92 : 0.72 }"
            >
              ({{ getDepartureStatusCount(tab.value) }})
            </span>
          </v-btn>
        </div>

        <div class="d-flex align-center ga-2">
          <v-text-field
            v-model="departuresDate"
            type="date"
            label="Departure Date"
            density="compact"
            variant="outlined"
            hide-details
            class="tabular-nums departure-date-field"
            @update:model-value="handleDepartureDateChange"
          />
          <v-btn
            v-if="departuresDate !== todayManila"
            size="small"
            variant="tonal"
            color="secondary"
            class="text-none font-weight-semibold"
            @click="jumpDeparturesToToday"
          >
            Today
          </v-btn>
        </div>
      </div>

      <!-- Permission / Load Error Alert -->
      <v-alert
        v-if="activeError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ activeError }}</span>
          <v-btn
            size="x-small"
            variant="text"
            color="error"
            class="text-none"
            @click="loadActiveQueue"
          >
            Retry
          </v-btn>
        </div>
      </v-alert>

      <!-- Loading Progress Bar -->
      <v-progress-linear
        v-if="isActiveLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Queue Table -->
      <v-table class="resotel-table checkout-table">
        <thead>
          <tr>
            <th>Reservation</th>
            <th>Guest</th>
            <th>Assigned Room(s)</th>
            <th>Actual Check-In</th>
            <th>Check-Out Date</th>
            <th>Status</th>
            <th class="text-right">Balance</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>

        <tbody>
          <tr v-if="isActiveLoading && activeRows.length === 0">
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              {{ activeView === 'in_house' ? 'Loading in-house guests...' : 'Loading scheduled departures...' }}
            </td>
          </tr>

          <template v-else-if="activeRows.length > 0">
            <tr v-for="item in activeRows" :key="item.id">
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
                  <div class="d-flex flex-wrap ga-1">
                    <v-chip
                      v-for="line in getStayRoomLines(item)"
                      :key="line.id"
                      size="x-small"
                      :color="item.status === 'checked_out' ? 'secondary' : 'info'"
                      variant="tonal"
                      class="font-weight-semibold tabular-nums"
                    >
                      {{ line.room ? `Rm ${line.room.room_number}` : 'Unassigned' }}
                    </v-chip>
                  </div>
                  <div class="text-caption text-medium-emphasis">
                    {{ formatRoomTypesSummary(item) }}
                  </div>
                </div>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums py-2">
                <div>{{ formatActualCheckIn(item).date }}</div>
                <div v-if="formatActualCheckIn(item).time" class="text-caption text-medium-emphasis">
                  {{ formatActualCheckIn(item).time }}
                </div>
              </td>

              <td class="text-no-wrap tabular-nums">
                <div class="text-medium-emphasis">
                  {{ formatStayDate(item.check_out_date) }}
                </div>
                <div class="mt-0.5">
                  <v-chip
                    v-if="isRowOverdue(item)"
                    size="x-small"
                    color="error"
                    variant="tonal"
                    class="font-weight-semibold"
                  >
                    Overdue
                  </v-chip>
                  <v-chip
                    v-else-if="isRowDueToday(item)"
                    size="x-small"
                    color="warning"
                    variant="tonal"
                    class="font-weight-semibold"
                  >
                    Due Today
                  </v-chip>
                </div>
              </td>

              <td>
                <div class="d-flex flex-column align-start ga-1 py-1">
                  <StatusChip
                    :status="item.status || 'checked_in'"
                    :label="item.status_label"
                  />
                  <StatusChip
                    :status="item.payment_status || 'unpaid'"
                    :label="item.payment_status_label"
                  />
                </div>
              </td>

              <td class="text-right text-no-wrap tabular-nums">
                <div
                  class="font-weight-semibold"
                  :class="getBalanceAmountClass(item)"
                >
                  {{
                    typeof item.outstanding_balance === 'number'
                      ? formatPaymentCurrency(item.outstanding_balance)
                      : '—'
                  }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  Paid:
                  {{
                    typeof item.net_paid === 'number'
                      ? formatPaymentCurrencyCompact(item.net_paid)
                      : '—'
                  }}
                </div>
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  v-if="canCheckOut && item.status === 'checked_in'"
                  size="small"
                  class="btn-gold px-3"
                  prepend-icon="mdi-exit-run"
                  @click="openCheckOutDialog(item)"
                >
                  Check Out
                </v-btn>

                <v-btn
                  v-else
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click="openReservationDetails(item)"
                >
                  Details
                </v-btn>
              </td>
            </tr>
          </template>

          <tr v-else-if="activeError">
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon
                icon="mdi-alert-circle-outline"
                color="error"
                size="28"
                class="mb-2 d-block mx-auto"
              />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                Unable to load {{ activeView === 'in_house' ? 'in-house guests' : 'departures queue' }}
              </div>
              <div class="text-caption mb-3">{{ activeError }}</div>
              <v-btn
                size="small"
                variant="tonal"
                color="error"
                class="text-none font-weight-semibold px-4"
                @click="loadActiveQueue"
              >
                Retry
              </v-btn>
            </td>
          </tr>

          <tr v-else>
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-exit-run" size="28" class="mb-2 d-block mx-auto" />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                {{ emptyStateMessage }}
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
          <span class="font-weight-semibold">{{ activeMeta.total }}</span>
          {{ activeMeta.total === 1 ? 'stay' : 'stays' }}
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              :model-value="activePerPage"
              :items="[10, 15, 25, 50]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 78px"
              @update:model-value="handlePerPageChange"
            />
          </div>

          <v-pagination
            :model-value="activePage"
            :length="activeMeta.last_page"
            :total-visible="5"
            density="comfortable"
            active-color="secondary"
            size="small"
            @update:model-value="handlePageChange"
          />
        </div>
      </div>
    </v-card>

    <!-- API-Backed Check-Out Confirmation Dialog -->
    <CheckOutApiDialog
      v-if="canCheckOut"
      v-model="checkOutDialogOpen"
      :reservation="activeReservation"
      @checked-out="handleCheckOutConfirmed"
      @payment-recorded="handleInlinePaymentRecorded"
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
      :timeout="4500"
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
import CheckOutApiDialog from '@/components/check-in-out/CheckOutApiDialog.vue'
import ReservationApiDetailsDialog from '@/components/reservations/ReservationApiDetailsDialog.vue'
import ReservationApiFormDialog from '@/components/reservations/ReservationApiFormDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  useFrontDeskApi,
  DEPARTURE_STATUS_OPTIONS,
  getTodayManilaIsoDate,
} from '@/composables/useFrontDeskApi'
import {
  formatPaymentCurrency,
  formatPaymentCurrencyCompact,
  formatPaymentDate,
} from '@/composables/usePaymentsApi'
import { formatStayDate } from '@/composables/useReservationsApi'

const router = useRouter()
const { can } = useAuth()
const { isDark } = useAppTheme()

const {
  inHouse,
  inHouseMeta,
  inHouseSummary,
  isLoadingInHouse,
  inHouseError,
  fetchInHouse,
  refreshInHouse,
  departures,
  departuresMeta,
  departuresSummary,
  isLoadingDepartures,
  departuresError,
  fetchDepartures,
  refreshDepartures,
} = useFrontDeskApi()

// Database-driven RBAC permissions
const canCheckOut = computed(() => can('front_desk.check_out'))
const canCheckIn = computed(() => can('front_desk.check_in'))
const canViewReservations = computed(() => can('reservations.view'))
const canUpdateReservation = computed(() => can('reservations.update'))

// View & filter state
const activeView = ref('in_house')
const todayManila = ref(getTodayManilaIsoDate())

const inHouseSearch = ref('')
const inHousePage = ref(1)
const inHousePerPage = ref(15)

const departuresDate = ref(todayManila.value)
const departuresStatus = ref('all')
const departuresSearch = ref('')
const departuresPage = ref(1)
const departuresPerPage = ref(15)

// Dialog state
const checkOutDialogOpen = ref(false)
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

// Active queue projections
const activeRows = computed(() =>
  activeView.value === 'in_house' ? inHouse.value : departures.value
)
const activeMeta = computed(() =>
  activeView.value === 'in_house' ? inHouseMeta.value : departuresMeta.value
)
const isActiveLoading = computed(() =>
  activeView.value === 'in_house' ? isLoadingInHouse.value : isLoadingDepartures.value
)
const activeError = computed(() =>
  activeView.value === 'in_house' ? inHouseError.value : departuresError.value
)
const activePage = computed(() =>
  activeView.value === 'in_house' ? inHousePage.value : departuresPage.value
)
const activePerPage = computed(() =>
  activeView.value === 'in_house' ? inHousePerPage.value : departuresPerPage.value
)

// Backend summary KPI cards strictly from API summary metadata; '—' when unavailable
const activeSummaryCards = computed(() => {
  if (activeView.value === 'in_house') {
    const s = inHouseSummary.value
    return [
      {
        id: 'inhouse-total',
        title: 'In-House Stays',
        value: s ? String(s.total) : '—',
        subtitle: s ? `${s.settled} settled · ${s.with_balance} with balance` : '—',
        icon: 'mdi-bed-outline',
        iconBg: 'rgba(20, 34, 71, 0.1)',
        iconColor: '#142247',
        darkIconBg: 'rgba(239, 191, 4, 0.14)',
        darkIconColor: '#EFBF04',
      },
      {
        id: 'inhouse-due-today',
        title: 'Due Out Today',
        value: s ? String(s.due_out_today) : '—',
        subtitle: formatStayDate(todayManila.value),
        icon: 'mdi-calendar-clock',
        iconBg: 'rgba(43, 108, 176, 0.12)',
        iconColor: '#2B6CB0',
        darkIconBg: 'rgba(99, 179, 237, 0.15)',
        darkIconColor: '#63B3ED',
      },
      {
        id: 'inhouse-overdue',
        title: 'Overdue Check-Outs',
        value: s ? String(s.overdue) : '—',
        subtitle: s ? 'Past expected check-out date' : '—',
        icon: 'mdi-alert-circle-outline',
        iconBg: 'rgba(211, 47, 47, 0.12)',
        iconColor: '#C62828',
        darkIconBg: 'rgba(239, 83, 80, 0.16)',
        darkIconColor: '#EF5350',
      },
      {
        id: 'inhouse-outstanding',
        title: 'Outstanding Balance',
        value: s ? formatPaymentCurrencyCompact(s.total_outstanding_balance) : '—',
        subtitle: s
          ? `Across ${s.with_balance} ${s.with_balance === 1 ? 'stay' : 'stays'} with balance`
          : '—',
        icon: 'mdi-scale-balance',
        iconBg: 'rgba(239, 191, 4, 0.15)',
        iconColor: '#D9AD04',
        darkIconBg: 'rgba(239, 191, 4, 0.16)',
        darkIconColor: '#EFBF04',
      },
    ]
  }

  const s = departuresSummary.value
  return [
    {
      id: 'dep-total',
      title: 'Scheduled Departures',
      value: s ? String(s.total) : '—',
      subtitle: s?.date ? formatStayDate(s.date) : '—',
      icon: 'mdi-calendar-export-outline',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'dep-checked-in',
      title: 'Pending Check-Out',
      value: s ? String(s.checked_in) : '—',
      subtitle: s ? 'Currently in-house' : '—',
      icon: 'mdi-exit-run',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
    {
      id: 'dep-checked-out',
      title: 'Checked Out',
      value: s ? String(s.checked_out) : '—',
      subtitle: s ? 'Completed departures' : '—',
      icon: 'mdi-check-circle-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(72, 187, 120, 0.15)',
      darkIconColor: '#48BB78',
    },
    {
      id: 'dep-outstanding',
      title: 'Outstanding Balance',
      value: s ? formatPaymentCurrencyCompact(s.total_outstanding_balance) : '—',
      subtitle: s ? `${s.with_balance} with balance · ${s.settled} settled` : '—',
      icon: 'mdi-scale-balance',
      iconBg: 'rgba(239, 191, 4, 0.15)',
      iconColor: '#D9AD04',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
  ]
})

function getDepartureStatusCount(statusValue) {
  const s = departuresSummary.value
  if (!s) return null
  if (departuresStatus.value !== 'all') {
    return statusValue === departuresStatus.value ? (s[statusValue] ?? null) : null
  }
  if (statusValue === 'all') return s.total
  return s[statusValue] ?? null
}

const hasNonDefaultFilters = computed(() => {
  if (activeView.value === 'in_house') {
    return Boolean(String(inHouseSearch.value || '').trim())
  }
  return (
    departuresStatus.value !== 'all' ||
    departuresDate.value !== todayManila.value ||
    Boolean(String(departuresSearch.value || '').trim())
  )
})

const emptyStateMessage = computed(() => {
  if (activeView.value === 'in_house') {
    return hasNonDefaultFilters.value
      ? 'No checked-in guests match your search.'
      : 'No guests are currently checked in.'
  }
  return hasNonDefaultFilters.value
    ? 'No departure records match your filters.'
    : `No departures scheduled for ${formatStayDate(departuresDate.value)}.`
})

const paginationRangeText = computed(() => {
  const meta = activeMeta.value
  if (meta.total === 0) return '0'
  const from = meta.from || (activePage.value - 1) * activePerPage.value + 1
  const to = meta.to || Math.min(activePage.value * activePerPage.value, meta.total)
  return `${from}–${to}`
})

function getStayRoomLines(reservation) {
  return Array.isArray(reservation?.reservation_rooms)
    ? reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
}

function formatRoomTypesSummary(reservation) {
  const lines = getStayRoomLines(reservation)
  if (lines.length === 0) return '—'
  const counts = new Map()
  for (const line of lines) {
    const name = line.room_type?.name || `Type #${line.room_type_id}`
    counts.set(name, (counts.get(name) || 0) + 1)
  }
  return Array.from(counts.entries())
    .map(([name, qty]) => (qty > 1 ? `${name} ×${qty}` : name))
    .join(', ')
}

function formatActualCheckIn(reservation) {
  const timestamps = getStayRoomLines(reservation)
    .map((line) => line.checked_in_at)
    .filter(Boolean)
    .sort()

  if (timestamps.length === 0) {
    return { date: formatStayDate(reservation?.check_in_date), time: '' }
  }

  const dt = new Date(String(timestamps[0]).trim())
  if (Number.isNaN(dt.getTime())) {
    return { date: formatStayDate(reservation?.check_in_date), time: '' }
  }

  return {
    date: formatPaymentDate(timestamps[0]),
    time: dt.toLocaleTimeString('en-US', {
      timeZone: 'Asia/Manila',
      hour: 'numeric',
      minute: '2-digit',
    }),
  }
}

function isRowOverdue(reservation) {
  if (reservation?.status !== 'checked_in') return false
  const outDate = String(reservation?.check_out_date || '').slice(0, 10)
  return Boolean(outDate && outDate < todayManila.value)
}

function isRowDueToday(reservation) {
  if (reservation?.status !== 'checked_in') return false
  const outDate = String(reservation?.check_out_date || '').slice(0, 10)
  return Boolean(outDate && outDate === todayManila.value)
}

function getBalanceAmountClass(reservation) {
  if (typeof reservation?.outstanding_balance !== 'number') return 'text-medium-emphasis'
  return reservation.outstanding_balance > 0 ? 'text-warning' : 'text-success'
}

// API query builders & loaders
function buildInHouseParams() {
  const params = {
    page: inHousePage.value,
    per_page: inHousePerPage.value,
  }
  const trimmed = String(inHouseSearch.value || '').trim()
  if (trimmed) params.search = trimmed
  return params
}

function buildDeparturesParams() {
  const params = {
    page: departuresPage.value,
    per_page: departuresPerPage.value,
  }
  if (departuresDate.value) params.date = departuresDate.value
  if (departuresStatus.value !== 'all') params.status = departuresStatus.value
  const trimmed = String(departuresSearch.value || '').trim()
  if (trimmed) params.search = trimmed
  return params
}

async function loadInHouse() {
  if (!canViewReservations.value) return
  todayManila.value = getTodayManilaIsoDate()
  await fetchInHouse(buildInHouseParams())
}

async function loadDepartures() {
  if (!canViewReservations.value) return
  todayManila.value = getTodayManilaIsoDate()
  await fetchDepartures(buildDeparturesParams())
}

async function loadActiveQueue() {
  clearSearchTimer()
  if (activeView.value === 'in_house') {
    await loadInHouse()
  } else {
    await loadDepartures()
  }
}

function switchView(viewName) {
  if (activeView.value === viewName) return
  clearSearchTimer()
  activeView.value = viewName
  loadActiveQueue()
}

function selectDeparturesStatus(statusValue) {
  if (departuresStatus.value === statusValue) return
  clearSearchTimer()
  departuresStatus.value = statusValue
  departuresPage.value = 1
  loadDepartures()
}

function handleDepartureDateChange() {
  clearSearchTimer()
  todayManila.value = getTodayManilaIsoDate()
  if (!departuresDate.value) {
    departuresDate.value = todayManila.value
  }
  departuresPage.value = 1
  loadDepartures()
}

function jumpDeparturesToToday() {
  clearSearchTimer()
  todayManila.value = getTodayManilaIsoDate()
  departuresDate.value = todayManila.value
  departuresPage.value = 1
  loadDepartures()
}

function handlePerPageChange(nextPerPage) {
  clearSearchTimer()
  if (activeView.value === 'in_house') {
    inHousePerPage.value = nextPerPage
    inHousePage.value = 1
    loadInHouse()
  } else {
    departuresPerPage.value = nextPerPage
    departuresPage.value = 1
    loadDepartures()
  }
}

function handlePageChange(nextPage) {
  clearSearchTimer()
  if (activeView.value === 'in_house') {
    inHousePage.value = nextPage
    loadInHouse()
  } else {
    departuresPage.value = nextPage
    loadDepartures()
  }
}

function handleResetFilters() {
  clearSearchTimer()
  todayManila.value = getTodayManilaIsoDate()
  isResettingFilters = true
  if (activeView.value === 'in_house') {
    inHouseSearch.value = ''
    inHousePage.value = 1
  } else {
    departuresDate.value = todayManila.value
    departuresStatus.value = 'all'
    departuresSearch.value = ''
    departuresPage.value = 1
  }
  isResettingFilters = false
  loadActiveQueue()
}

watch(
  inHouseSearch,
  () => {
    if (isResettingFilters || activeView.value !== 'in_house') return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      inHousePage.value = 1
      loadInHouse()
    }, 300)
  },
  { flush: 'sync' }
)

watch(
  departuresSearch,
  () => {
    if (isResettingFilters || activeView.value !== 'departures') return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      departuresPage.value = 1
      loadDepartures()
    }, 300)
  },
  { flush: 'sync' }
)

onMounted(async () => {
  await Promise.all([loadInHouse(), loadDepartures()])
})

onBeforeUnmount(() => {
  clearSearchTimer()
})

// Dialog handlers
function openCheckOutDialog(reservation) {
  if (!canCheckOut.value) return
  activeReservation.value = reservation
  checkOutDialogOpen.value = true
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

async function refreshBothQueuesWithPageRecovery() {
  await Promise.all([refreshInHouse(), refreshDepartures()])

  const recoveryPromises = []
  if (
    inHouse.value.length === 0 &&
    inHousePage.value > 1 &&
    inHouseMeta.value.last_page < inHousePage.value
  ) {
    inHousePage.value = Math.max(1, inHouseMeta.value.last_page)
    recoveryPromises.push(loadInHouse())
  }
  if (
    departures.value.length === 0 &&
    departuresPage.value > 1 &&
    departuresMeta.value.last_page < departuresPage.value
  ) {
    departuresPage.value = Math.max(1, departuresMeta.value.last_page)
    recoveryPromises.push(loadDepartures())
  }
  if (recoveryPromises.length > 0) {
    await Promise.all(recoveryPromises)
  }
}

async function handleCheckOutConfirmed(response) {
  await refreshBothQueuesWithPageRecovery()

  const checkedOut = response?.data
  const guestName =
    checkedOut?.primary_guest?.full_name ||
    activeReservation.value?.primary_guest?.full_name ||
    'Guest'
  const code = checkedOut?.reservation_code || activeReservation.value?.reservation_code || ''
  const tasks = Array.isArray(response?.housekeeping_tasks) ? response.housekeeping_tasks : []
  const taskCodes = tasks.map((t) => t?.task_code).filter(Boolean)

  const overridePart = response?.unpaid_override ? ' (unpaid override authorized)' : ''
  const hkPart =
    taskCodes.length > 0
      ? ` Room(s) set to Cleaning · Housekeeping: ${taskCodes.join(', ')}.`
      : ' Room(s) transitioned to Cleaning.'

  showSnackbar(`${guestName}${code ? ` (${code})` : ''} checked out${overridePart}.${hkPart}`)
}

async function handleInlinePaymentRecorded(response) {
  await refreshBothQueuesWithPageRecovery()
  const payment = response?.data
  const code = payment?.payment_code || 'Payment'
  const amountText = payment ? formatPaymentCurrency(payment.amount) : ''
  showSnackbar(`${code}${amountText ? ` (${amountText})` : ''} recorded.`)
}

async function handleReservationEdited(response) {
  await refreshBothQueuesWithPageRecovery()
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

.checkout-search-field {
  min-width: 280px;
}

.departure-date-field {
  min-width: 165px;
}

.departures-subbar {
  border-top: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .departures-subbar {
  border-top-color: rgba(255, 255, 255, 0.08);
}

.checkout-table :deep(th) {
  padding-left: 10px !important;
  padding-right: 10px !important;
  white-space: normal !important;
  line-height: 1.25;
}

.checkout-table :deep(td) {
  padding-left: 10px !important;
  padding-right: 10px !important;
}

@media (max-width: 600px) {
  .checkout-search-field,
  .departure-date-field {
    min-width: 100%;
    width: 100%;
  }
}
</style>
