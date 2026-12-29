<template>
  <div class="dashboard-page">
    <!-- ====================================================================
         SECTION A – OVERVIEW (Welcome Header + Four KPI Cards)
         ==================================================================== -->
    <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-4 ga-2">
      <div class="d-flex align-center ga-1 min-w-0">
        <h1 class="page-title-display">{{ dynamicGreeting }}, {{ greetingName }}</h1>
        <ModuleInfoPopover
          :title="MODULE_INFO.dashboard.title"
          :purpose="MODULE_INFO.dashboard.purpose"
          :capabilities="MODULE_INFO.dashboard.capabilities"
          :steps="MODULE_INFO.dashboard.steps"
          :note="MODULE_INFO.dashboard.note"
        />
      </div>

      <div class="d-flex align-center ga-2">
        <div class="text-caption text-medium-emphasis font-weight-medium tabular-nums">
          {{ formattedDate }}
        </div>
        <v-btn
          v-if="canViewDashboard"
          icon="mdi-refresh"
          variant="text"
          size="small"
          density="comfortable"
          color="medium-emphasis"
          aria-label="Refresh dashboard"
          :loading="isLoading"
          @click="refreshDashboard"
        />
      </div>
    </div>

    <!-- Permission / Load Error Banners -->
    <v-alert
      v-if="!canViewDashboard"
      type="warning"
      variant="tonal"
      density="compact"
      class="mb-4 text-body-2"
    >
      You do not have permission to view dashboard analytics.
    </v-alert>

    <v-alert
      v-else-if="loadError"
      type="error"
      variant="tonal"
      density="compact"
      class="mb-4"
    >
      <div class="d-flex align-center justify-space-between ga-2">
        <span class="text-body-2">{{ loadError }}</span>
        <v-btn
          size="x-small"
          variant="text"
          color="error"
          class="text-none font-weight-semibold"
          @click="refreshDashboard"
        >
          Retry
        </v-btn>
      </div>
    </v-alert>

    <v-progress-linear
      v-if="isLoading"
      indeterminate
      color="secondary"
      height="2"
      class="mb-3 rounded"
    />

    <!-- 4 Authoritative KPI Summary Cards -->
    <v-row dense class="mb-4">
      <v-col
        v-for="kpi in dashboardKpis"
        :key="kpi.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <StatCard :item="kpi" />
      </v-col>
    </v-row>

    <!-- ====================================================================
         SECTION B – PERFORMANCE (Reservations Overview + Room Availability)
         ==================================================================== -->
    <v-row dense class="mb-4">
      <!-- 1. Reservations Overview Chart -->
      <v-col cols="12" lg="8">
        <v-card class="resotel-card pa-4 pa-sm-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex flex-wrap align-center justify-space-between ga-3 mb-3">
            <div>
              <h2 class="text-subtitle-1 font-weight-bold mb-0">Reservations Overview</h2>
              <div
                v-if="reservationOverview?.current_range"
                class="text-caption text-medium-emphasis tabular-nums"
              >
                {{ formatStayDate(reservationOverview.current_range.start) }} –
                {{ formatStayDate(reservationOverview.current_range.end) }}
              </div>
            </div>

            <div class="d-flex flex-wrap align-center ga-4">
              <!-- Compact Legend -->
              <div
                v-if="reservationOverview"
                class="d-flex align-center ga-3 text-caption text-medium-emphasis font-weight-medium"
              >
                <span class="d-inline-flex align-center ga-1">
                  <span
                    class="legend-dot"
                    :style="{ background: isDark ? '#7FA9E0' : '#142247' }"
                  />
                  {{ reservationOverview.current_legend }}
                </span>
                <span class="d-inline-flex align-center ga-1">
                  <span class="legend-dot" :style="{ background: isDark ? '#E5B45C' : '#C89340' }" />
                  {{ reservationOverview.previous_legend }}
                </span>
              </div>

              <!-- Compact Period Selector: This Week / This Month / This Year -->
              <div class="period-filter-group d-inline-flex pa-1 rounded-lg">
                <button
                  v-for="option in DASHBOARD_PERIOD_OPTIONS"
                  :key="option.key"
                  type="button"
                  class="period-filter-btn text-caption font-weight-semibold px-2 py-1 rounded"
                  :class="{ 'period-filter-btn--active': period === option.key }"
                  :disabled="!canViewDashboard"
                  @click="handlePeriodSelect(option.key)"
                >
                  {{ option.label }}
                </button>
              </div>
            </div>
          </div>

          <!-- Responsive SVG Line Chart -->
          <div
            v-if="chartGeometry && chartGeometry.currentPoints.length > 0"
            class="chart-container my-auto"
          >
            <svg viewBox="0 0 600 200" class="w-100" style="max-height: 205px">
              <defs>
                <linearGradient id="navyAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop
                    offset="0%"
                    :stop-color="isDark ? '#7FA9E0' : '#142247'"
                    stop-opacity="0.15"
                  />
                  <stop
                    offset="100%"
                    :stop-color="isDark ? '#7FA9E0' : '#142247'"
                    stop-opacity="0.0"
                  />
                </linearGradient>
                <linearGradient id="goldAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" :stop-color="isDark ? '#E5B45C' : '#C89340'" stop-opacity="0.16" />
                  <stop offset="100%" :stop-color="isDark ? '#E5B45C' : '#C89340'" stop-opacity="0.0" />
                </linearGradient>
              </defs>

              <!-- Subtle Horizontal Gridlines -->
              <g stroke="currentColor" stroke-opacity="0.08" stroke-width="1">
                <line x1="42" y1="20" x2="576" y2="20" />
                <line x1="42" y1="68" x2="576" y2="68" />
                <line x1="42" y1="116" x2="576" y2="116" />
                <line x1="42" y1="164" x2="576" y2="164" />
              </g>

              <!-- Subtle Y-Axis Labels -->
              <g
                fill="currentColor"
                fill-opacity="0.48"
                font-size="10.5"
                font-weight="500"
                text-anchor="end"
              >
                <text x="34" y="24">{{ chartGeometry.yTicks[0] }}</text>
                <text x="34" y="72">{{ chartGeometry.yTicks[1] }}</text>
                <text x="34" y="120">{{ chartGeometry.yTicks[2] }}</text>
                <text x="34" y="168">{{ chartGeometry.yTicks[3] }}</text>
              </g>

              <!-- Previous Period Gold Area & Line -->
              <path :d="chartGeometry.previousAreaPath" fill="url(#goldAreaGrad)" />
              <polyline
                fill="none"
                :stroke="isDark ? '#E5B45C' : '#C89340'"
                stroke-width="2.2"
                stroke-linecap="round"
                stroke-linejoin="round"
                :points="chartGeometry.previousPolyline"
              />
              <g :fill="isDark ? '#E5B45C' : '#C89340'">
                <circle
                  v-for="(pt, idx) in chartGeometry.previousPoints"
                  :key="'prev-' + idx"
                  :cx="pt.x"
                  :cy="pt.y"
                  r="3.8"
                >
                  <title>{{ reservationOverview.previous_legend }} ({{ pt.label }}): {{ pt.value }} reservations</title>
                </circle>
              </g>

              <!-- Current Period Navy/Primary Area & Line -->
              <path :d="chartGeometry.currentAreaPath" fill="url(#navyAreaGrad)" />
              <polyline
                fill="none"
                :stroke="isDark ? '#7FA9E0' : '#142247'"
                stroke-width="2.6"
                stroke-linecap="round"
                stroke-linejoin="round"
                :points="chartGeometry.currentPolyline"
              />
              <g :fill="isDark ? '#7FA9E0' : '#142247'">
                <circle
                  v-for="(pt, idx) in chartGeometry.currentPoints"
                  :key="'curr-' + idx"
                  :cx="pt.x"
                  :cy="pt.y"
                  r="4"
                >
                  <title>{{ reservationOverview.current_legend }} ({{ pt.label }}): {{ pt.value }} reservations</title>
                </circle>
              </g>

              <!-- Subtle X-Axis Labels -->
              <g
                fill="currentColor"
                fill-opacity="0.56"
                font-size="10.5"
                font-weight="500"
                text-anchor="middle"
              >
                <text
                  v-for="(pt, idx) in chartGeometry.currentPoints"
                  :key="'lbl-' + idx"
                  :x="pt.x"
                  y="188"
                >
                  {{ pt.label }}
                </text>
              </g>
            </svg>
          </div>

          <div
            v-else-if="isLoading"
            class="d-flex flex-column align-center justify-center py-8 text-medium-emphasis text-body-2"
          >
            Loading reservation trends...
          </div>

          <div
            v-else
            class="d-flex flex-column align-center justify-center py-8 text-medium-emphasis text-body-2"
          >
            <v-icon icon="mdi-chart-line" size="28" class="mb-2" />
            <span>No reservation trend data available yet.</span>
          </div>
        </v-card>
      </v-col>

      <!-- 2. Room Availability Donut Card (Operational Rooms incl. Cleaning) -->
      <v-col cols="12" lg="4">
        <v-card class="resotel-card pa-4 pa-sm-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex align-center justify-space-between ga-2">
            <h2 class="text-subtitle-1 font-weight-bold mb-0">Room Availability</h2>
            <span class="text-caption text-medium-emphasis tabular-nums">
              <template v-if="roomAvailability">
                {{ roomAvailability.operational_total ?? 0 }} operational
                <template v-if="(roomAvailability.inactive ?? 0) > 0">
                  · {{ roomAvailability.inactive }} inactive
                </template>
              </template>
              <template v-else>—</template>
            </span>
          </div>

          <!-- Dynamic Proportional 4-Segment Donut Chart (Available, Occupied, Cleaning, Maintenance) -->
          <div class="d-flex justify-center my-3">
            <div class="position-relative d-inline-flex align-center justify-center">
              <svg width="140" height="140" viewBox="0 0 144 144">
                <circle
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  stroke="rgba(148, 163, 184, 0.14)"
                  stroke-width="15"
                />
                <circle
                  v-for="seg in donutSegments"
                  :key="seg.key"
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  :stroke="isDark ? seg.darkColor : seg.color"
                  stroke-width="15"
                  :stroke-dasharray="seg.dashArray"
                  :stroke-dashoffset="seg.dashOffset"
                >
                  <title>{{ seg.label }}: {{ seg.count }} rooms ({{ seg.percentage }}%)</title>
                </circle>
              </svg>

              <div class="position-absolute text-center">
                <div class="text-h5 font-weight-bold tabular-nums" style="line-height: 1.1">
                  {{ availablePercentageLabel }}
                </div>
                <div class="text-caption text-medium-emphasis" style="font-size: 0.7rem">
                  Available
                </div>
              </div>
            </div>
          </div>

          <!-- Compact Breakdown Legend with Counts & Operational Percentages -->
          <div class="d-flex flex-column ga-2 tabular-nums">
            <div
              v-for="row in roomBreakdownRows"
              :key="row.key"
              class="d-flex align-center justify-space-between text-body-2"
            >
              <div class="d-flex align-center ga-2">
                <span
                  class="legend-dot"
                  :style="{ backgroundColor: isDark ? row.darkColor : row.color }"
                />
                <span class="text-medium-emphasis">{{ row.label }}</span>
              </div>
              <div>
                <span class="font-weight-semibold">{{ row.countLabel }}</span>
                <span v-if="row.percentageLabel !== null" class="text-caption text-medium-emphasis ml-1">
                  ({{ row.percentageLabel }})
                </span>
              </div>
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- ====================================================================
         SECTION C – RECENT ACTIVITY (5 Most Recent Reservations from API)
         ==================================================================== -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <div class="d-flex align-center justify-space-between mb-3 ga-2">
        <h2 class="text-subtitle-1 font-weight-bold mb-0">Recent Reservations</h2>

        <v-btn
          v-if="canViewReservations"
          to="/reservations"
          variant="text"
          color="secondary"
          size="small"
          append-icon="mdi-arrow-right"
          class="text-none font-weight-semibold"
        >
          View All Reservations
        </v-btn>
      </div>

      <!-- 5 Most Recent Reservations Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Reservation Code</th>
            <th>Guest Name</th>
            <th>Room</th>
            <th>Check-in</th>
            <th>Check-out</th>
            <th>Total</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="isLoading && recentReservations.length === 0">
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              Loading recent reservations...
            </td>
          </tr>

          <template v-else-if="recentReservations.length > 0">
            <tr
              v-for="res in recentReservations"
              :key="res.id"
              :class="{ 'clickable-row': canViewReservations }"
              :tabindex="canViewReservations ? 0 : undefined"
              :role="canViewReservations ? 'button' : undefined"
              :aria-label="canViewReservations ? `View details for reservation ${res.reservation_code}` : undefined"
              @click="canViewReservations && openReservationDetail(res)"
              @keydown="canViewReservations && onClickableRowKeydown($event, () => openReservationDetail(res))"
            >
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <span :class="{ 'clickable-row__title': canViewReservations }">
                  {{ res.reservation_code }}
                </span>
              </td>
              <td class="font-weight-medium">
                {{ res.primary_guest?.full_name || `Guest #${res.primary_guest_id ?? '—'}` }}
              </td>
              <td>
                <span>{{ formatRoomSummary(res).typeText }}</span>
                <span class="text-caption text-medium-emphasis ml-1">
                  ({{ formatRoomSummary(res).roomText }})
                </span>
              </td>
              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ formatStayDate(res.check_in_date) }}
              </td>
              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ formatStayDate(res.check_out_date) }}
              </td>
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                {{ formatPaymentCurrency(res.total_amount) }}
              </td>
              <td>
                <StatusChip :status="res.status || 'pending'" :label="res.status_label" />
              </td>
            </tr>
          </template>

          <tr v-else-if="loadError">
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              <v-icon
                icon="mdi-alert-circle-outline"
                color="error"
                size="28"
                class="mb-2 d-block mx-auto"
              />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                Unable to load recent reservations
              </div>
              <div class="text-caption mb-3">{{ loadError }}</div>
              <v-btn
                size="small"
                variant="tonal"
                color="error"
                class="text-none font-weight-semibold px-4"
                @click="refreshDashboard"
              >
                Retry
              </v-btn>
            </td>
          </tr>

          <tr v-else>
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-calendar-blank-outline" size="28" class="mb-2 d-block mx-auto" />
              <div class="font-weight-semibold text-high-emphasis">
                No reservations recorded yet.
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <!-- Shared API-Backed Reservation Details Dialog -->
    <ReservationApiDetailsDialog
      v-if="canViewReservations"
      v-model="detailDialog"
      :reservation="selectedReservation"
      @edit="redirectToReservationInModule"
      @cancel="redirectToReservationInModule"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import StatCard from '@/components/common/StatCard.vue'
import ModuleInfoPopover from '@/components/common/ModuleInfoPopover.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import ReservationApiDetailsDialog from '@/components/reservations/ReservationApiDetailsDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
import {
  useDashboardApi,
  DASHBOARD_PERIOD_OPTIONS,
} from '@/composables/useDashboardApi'
import {
  formatPaymentCurrency,
  formatPaymentCurrencyCompact,
} from '@/composables/usePaymentsApi'
import { formatStayDate } from '@/composables/useReservationsApi'

const MANILA_TIMEZONE = 'Asia/Manila'
const DONUT_RADIUS = 54
const DONUT_CIRCUMFERENCE = 2 * Math.PI * DONUT_RADIUS // ~339.292

const router = useRouter()
const { isDark } = useAppTheme()
const { user, can } = useAuth()

const {
  period,
  kpis,
  reservationOverview,
  roomAvailability,
  recentReservations,
  isLoading,
  loadError,
  fetchDashboard,
  setPeriod,
  refreshDashboard,
  cancelPendingRequest,
} = useDashboardApi()

// Database-driven permissions
const canViewDashboard = computed(() => can('dashboard.view'))
const canViewRooms = computed(() => can('rooms.view'))
const canViewReservations = computed(() => can('reservations.view'))
const canViewGuests = computed(() => can('guests.view'))
const canViewPayments = computed(() => can('payments.view'))

// Greeting using authenticated user's actual name (Asia/Manila time)
const dynamicGreeting = ref('Good afternoon')
const formattedDate = ref('')

const greetingName = computed(() => {
  const fullName = String(user.value?.name || '').trim()
  if (!fullName) return 'there'
  return fullName
})

function updateHeaderDateAndGreeting() {
  const now = new Date()
  const hourStr = new Intl.DateTimeFormat('en-US', {
    timeZone: MANILA_TIMEZONE,
    hour: 'numeric',
    hour12: false,
  }).format(now)
  const hour = Number(hourStr)

  if (hour < 12) {
    dynamicGreeting.value = 'Good morning'
  } else if (hour < 18) {
    dynamicGreeting.value = 'Good afternoon'
  } else {
    dynamicGreeting.value = 'Good evening'
  }

  formattedDate.value = now.toLocaleDateString('en-US', {
    timeZone: MANILA_TIMEZONE,
    weekday: 'long',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

function formatNullableDelta(deltaValue) {
  if (deltaValue === null || deltaValue === undefined || !Number.isFinite(Number(deltaValue))) {
    return { trend: null, trendUp: null }
  }
  const num = Number(deltaValue)
  if (num > 0) {
    return { trend: `+${num}%`, trendUp: true }
  }
  if (num < 0) {
    return { trend: `${num}%`, trendUp: false }
  }
  return { trend: '0%', trendUp: null }
}

const dashboardKpis = computed(() => {
  const k = kpis.value
  const roomsDelta = formatNullableDelta(k?.deltas?.rooms)
  const resDelta = formatNullableDelta(k?.deltas?.reservations)
  const guestsDelta = formatNullableDelta(k?.deltas?.guests)
  const revenueDelta = formatNullableDelta(k?.deltas?.revenue)

  return [
    {
      id: 'total-rooms',
      title: 'Total Rooms',
      value: k && k.total_rooms !== null ? String(k.total_rooms) : '—',
      subtitle:
        k && k.operational_rooms !== null ? `${k.operational_rooms} operational` : null,
      trend: roomsDelta.trend,
      trendUp: roomsDelta.trendUp,
      icon: 'mdi-bed-outline',
      iconBg: 'rgba(20, 34, 71, 0.12)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
      to: canViewRooms.value ? '/rooms' : null,
    },
    {
      id: 'total-reservations',
      title: 'Total Reservations',
      value: k && k.total_reservations !== null ? String(k.total_reservations) : '—',
      trend: resDelta.trend,
      trendUp: resDelta.trendUp,
      icon: 'mdi-calendar-check-outline',
      iconBg: '#FBF4E8',
      iconColor: '#B57F2A',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
      to: canViewReservations.value ? '/reservations' : null,
    },
    {
      id: 'total-guests',
      title: 'Total Guests',
      value: k && k.total_guests !== null ? String(k.total_guests) : '—',
      trend: guestsDelta.trend,
      trendUp: guestsDelta.trendUp,
      icon: 'mdi-account-group-outline',
      iconBg: 'rgba(37, 99, 235, 0.1)',
      iconColor: '#2563EB',
      darkIconBg: 'rgba(108, 166, 223, 0.12)',
      darkIconColor: '#6CA6DF',
      to: canViewGuests.value ? '/guests' : null,
    },
    {
      id: 'total-revenue',
      title: 'Net Revenue',
      value: k && k.total_revenue !== null ? formatPaymentCurrencyCompact(k.total_revenue) : '—',
      trend: revenueDelta.trend,
      trendUp: revenueDelta.trendUp,
      icon: 'mdi-cash-multiple',
      iconBg: 'rgba(21, 128, 61, 0.1)',
      iconColor: '#15803D',
      darkIconBg: 'rgba(92, 193, 138, 0.12)',
      darkIconColor: '#5CC18A',
      to: canViewPayments.value ? '/payments' : null,
    },
  ]
})

function computeNiceYAxis(maxValue) {
  const safeMax = Math.max(3, Number(maxValue) || 0)
  const step = Math.ceil(safeMax / 3)
  const yMax = step * 3
  return {
    yMax,
    yTicks: [yMax, step * 2, step, 0],
  }
}

const chartGeometry = computed(() => {
  const series = reservationOverview.value
  if (!series || !Array.isArray(series.labels) || series.labels.length === 0) {
    return null
  }

  const labels = series.labels
  const currentVals = Array.isArray(series.current) ? series.current : []
  const previousVals = Array.isArray(series.previous) ? series.previous : []
  const maxVal = Math.max(0, ...currentVals, ...previousVals)
  const { yMax, yTicks } = computeNiceYAxis(maxVal)

  const count = labels.length
  const xStart = 64
  const xEnd = 556
  const yTop = 20
  const yBottom = 164
  const plotHeight = yBottom - yTop
  const stepX = count > 1 ? (xEnd - xStart) / (count - 1) : 0

  const mapPoints = (values) =>
    labels.map((label, idx) => {
      const val = Number(values[idx]) || 0
      const x = count === 1 ? (xStart + xEnd) / 2 : Math.round((xStart + idx * stepX) * 10) / 10
      const ratio = yMax > 0 ? Math.min(Math.max(val / yMax, 0), 1) : 0
      const y = Math.round((yBottom - ratio * plotHeight) * 10) / 10
      return { x, y, value: val, label }
    })

  const currentPoints = mapPoints(currentVals)
  const previousPoints = mapPoints(previousVals)

  const toPolyline = (pts) => pts.map((p) => `${p.x},${p.y}`).join(' ')
  const toAreaPath = (pts) => {
    if (!pts.length) return ''
    const first = pts[0]
    const last = pts[pts.length - 1]
    const lineSegments = pts.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`).join(' ')
    return `${lineSegments} L${last.x},${yBottom} L${first.x},${yBottom} Z`
  }

  return {
    yTicks,
    currentPoints,
    previousPoints,
    currentPolyline: toPolyline(currentPoints),
    previousPolyline: toPolyline(previousPoints),
    currentAreaPath: toAreaPath(currentPoints),
    previousAreaPath: toAreaPath(previousPoints),
  }
})

// Dynamic Room Availability Donut (Available, Occupied, Cleaning, Maintenance)
const ROOM_STATUS_DEFS = [
  { key: 'available', label: 'Available', color: '#142247', darkColor: '#5CC18A' },
  { key: 'occupied', label: 'Occupied', color: '#C89340', darkColor: '#E5B45C' },
  { key: 'cleaning', label: 'Cleaning', color: '#2563EB', darkColor: '#6CA6DF' },
  { key: 'maintenance', label: 'Maintenance', color: '#B45309', darkColor: '#E5A854' },
]

const availablePercentageLabel = computed(() => {
  const pct = roomAvailability.value?.available_percentage
  if (pct === null || pct === undefined) return '—'
  return `${Math.round(Number(pct))}%`
})

const roomBreakdownRows = computed(() => {
  const ra = roomAvailability.value
  const denom = Number(ra?.operational_total) || 0

  return ROOM_STATUS_DEFS.map((def) => {
    const rawCount = ra?.[def.key]
    if (rawCount === null || rawCount === undefined) {
      return {
        ...def,
        count: 0,
        countLabel: '—',
        percentage: 0,
        percentageLabel: null,
      }
    }
    const count = Number(rawCount) || 0
    const percentage = denom > 0 ? Math.round((count / denom) * 100) : 0
    return {
      ...def,
      count,
      countLabel: String(count),
      percentage,
      percentageLabel: `${percentage}%`,
    }
  })
})

const donutSegments = computed(() => {
  const ra = roomAvailability.value
  const denom = Number(ra?.operational_total) || 0
  if (denom <= 0) return []

  // Start at 12 o'clock (offset = +C/4) and step clockwise
  let cumulativeArc = 0
  const segments = []

  for (const row of roomBreakdownRows.value) {
    if (row.count <= 0) continue
    const arcLength = (row.count / denom) * DONUT_CIRCUMFERENCE
    const dashOffset = DONUT_CIRCUMFERENCE / 4 - cumulativeArc
    cumulativeArc += arcLength

    segments.push({
      key: row.key,
      label: row.label,
      color: row.color,
      darkColor: row.darkColor,
      count: row.count,
      percentage: row.percentage,
      dashArray: `${arcLength.toFixed(2)} ${DONUT_CIRCUMFERENCE.toFixed(2)}`,
      dashOffset: dashOffset.toFixed(2),
    })
  }

  return segments
})

function formatRoomSummary(reservation) {
  const lines = Array.isArray(reservation?.reservation_rooms)
    ? reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []

  if (lines.length === 0) {
    return { typeText: '—', roomText: 'Unassigned' }
  }

  const uniqueTypes = [...new Set(lines.map((l) => l.room_type?.name).filter(Boolean))]
  const typeText =
    uniqueTypes.length === 0
      ? `${lines.length} ${lines.length === 1 ? 'Room' : 'Rooms'}`
      : uniqueTypes.length === 1
        ? lines.length > 1
          ? `${uniqueTypes[0]} ×${lines.length}`
          : uniqueTypes[0]
        : `${uniqueTypes[0]} +${uniqueTypes.length - 1}`

  const assignedNumbers = lines.map((l) => l.room?.room_number).filter(Boolean)
  const roomText =
    assignedNumbers.length > 0 ? `Room ${assignedNumbers.join(', ')}` : 'Unassigned'

  return { typeText, roomText }
}

async function handlePeriodSelect(nextPeriod) {
  if (!canViewDashboard.value || period.value === nextPeriod) return
  await setPeriod(nextPeriod)
}

// Shared Reservation Details Modal
const detailDialog = ref(false)
const selectedReservation = ref(null)

function openReservationDetail(reservation) {
  if (!canViewReservations.value || !reservation) return
  selectedReservation.value = reservation
  detailDialog.value = true
}

function redirectToReservationInModule(reservation) {
  detailDialog.value = false
  if (!canViewReservations.value) return
  const code = reservation?.reservation_code
  router.push({
    path: '/reservations',
    query: code ? { search: code } : undefined,
  })
}

onMounted(async () => {
  updateHeaderDateAndGreeting()
  if (canViewDashboard.value) {
    await fetchDashboard(period.value)
  }
})

onBeforeUnmount(() => {
  cancelPendingRequest()
})
</script>

<style scoped>
.legend-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  display: inline-block;
  flex-shrink: 0;
}

/* Compact Period Filter Segmented Control */
.period-filter-group {
  background-color: #F8FAFC;
  border: 1px solid #CBD5E1;
}

.v-theme--resotelDark .period-filter-group {
  background-color: #202E49;
  border-color: #2C3B56;
}

.period-filter-btn {
  border: none;
  background: transparent;
  color: inherit;
  opacity: 0.72;
  cursor: pointer;
  transition: all 0.15s ease;
}

.period-filter-btn:hover:not(:disabled) {
  opacity: 1;
}

.period-filter-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.period-filter-btn--active {
  background-color: #FBF4E8;
  color: #9A6B22 !important;
  box-shadow: inset 0 0 0 1px #E8D3AD;
  opacity: 1;
}

.v-theme--resotelDark .period-filter-btn--active {
  background-color: rgba(229, 180, 92, 0.16);
  color: #E5B45C !important;
  box-shadow: inset 0 0 0 1px rgba(229, 180, 92, 0.38);
}
</style>
