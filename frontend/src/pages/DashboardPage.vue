<template>
  <div class="dashboard-page">
    <!-- ====================================================================
         SECTION A – OVERVIEW (Welcome Header + Four KPI Cards)
         ==================================================================== -->
    <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-4 ga-2">
      <div>
        <div class="d-flex align-center ga-2 flex-wrap">
          <h1 class="text-h5 font-weight-bold">{{ dynamicGreeting }}, Admin</h1>
          <span class="dummy-badge">Sample Data</span>
        </div>
        <p class="text-body-2 text-medium-emphasis mt-1 mb-0">
          Here's your hotel's overview for today.
        </p>
      </div>

      <div class="text-caption text-medium-emphasis font-weight-medium">
        {{ formattedDate }}
      </div>
    </div>

    <!-- 4 Clickable KPI Summary Cards -->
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
            <h2 class="text-subtitle-1 font-weight-bold">Reservations Overview</h2>

            <div class="d-flex flex-wrap align-center ga-4">
              <!-- Compact Legend -->
              <div class="d-flex align-center ga-3 text-caption text-medium-emphasis font-weight-medium">
                <span class="d-inline-flex align-center ga-1">
                  <span
                    class="legend-dot"
                    :style="{ background: isDark ? '#7FA9E0' : '#142B49' }"
                  />
                  {{ activeChartSeries.currentLegend }}
                </span>
                <span class="d-inline-flex align-center ga-1">
                  <span class="legend-dot" style="background: #D5AD52" />
                  {{ activeChartSeries.previousLegend }}
                </span>
              </div>

              <!-- Compact Period Selector: This Week / This Month / This Year -->
              <div class="period-filter-group d-inline-flex pa-1 rounded-lg">
                <button
                  v-for="period in periodOptions"
                  :key="period.key"
                  type="button"
                  class="period-filter-btn text-caption font-weight-semibold px-2 py-1 rounded"
                  :class="{ 'period-filter-btn--active': selectedPeriod === period.key }"
                  @click="selectedPeriod = period.key"
                >
                  {{ period.label }}
                </button>
              </div>
            </div>
          </div>

          <!-- Responsive SVG Line Chart -->
          <div class="chart-container my-auto">
            <svg viewBox="0 0 600 200" class="w-100" style="max-height: 205px">
              <defs>
                <linearGradient id="navyAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop
                    offset="0%"
                    :stop-color="isDark ? '#7FA9E0' : '#142B49'"
                    stop-opacity="0.15"
                  />
                  <stop
                    offset="100%"
                    :stop-color="isDark ? '#7FA9E0' : '#142B49'"
                    stop-opacity="0.0"
                  />
                </linearGradient>
                <linearGradient id="goldAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#D5AD52" stop-opacity="0.18" />
                  <stop offset="100%" stop-color="#D5AD52" stop-opacity="0.0" />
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
                <text x="34" y="24">{{ activeChartSeries.yTicks[0] }}</text>
                <text x="34" y="72">{{ activeChartSeries.yTicks[1] }}</text>
                <text x="34" y="120">{{ activeChartSeries.yTicks[2] }}</text>
                <text x="34" y="168">{{ activeChartSeries.yTicks[3] }}</text>
              </g>

              <!-- Previous Period Gold Area & Line -->
              <path :d="chartGeometry.previousAreaPath" fill="url(#goldAreaGrad)" />
              <polyline
                fill="none"
                stroke="#D5AD52"
                stroke-width="2.2"
                stroke-linecap="round"
                stroke-linejoin="round"
                :points="chartGeometry.previousPolyline"
              />
              <g fill="#D5AD52">
                <circle
                  v-for="(pt, idx) in chartGeometry.previousPoints"
                  :key="'prev-' + idx"
                  :cx="pt.x"
                  :cy="pt.y"
                  r="3.8"
                >
                  <title>{{ activeChartSeries.previousLegend }} ({{ pt.label }}): {{ pt.value }} reservations</title>
                </circle>
              </g>

              <!-- Current Period Navy/Primary Area & Line -->
              <path :d="chartGeometry.currentAreaPath" fill="url(#navyAreaGrad)" />
              <polyline
                fill="none"
                :stroke="isDark ? '#7FA9E0' : '#142B49'"
                stroke-width="2.6"
                stroke-linecap="round"
                stroke-linejoin="round"
                :points="chartGeometry.currentPolyline"
              />
              <g :fill="isDark ? '#7FA9E0' : '#142B49'">
                <circle
                  v-for="(pt, idx) in chartGeometry.currentPoints"
                  :key="'curr-' + idx"
                  :cx="pt.x"
                  :cy="pt.y"
                  r="4"
                >
                  <title>{{ activeChartSeries.currentLegend }} ({{ pt.label }}): {{ pt.value }} reservations</title>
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
        </v-card>
      </v-col>

      <!-- 2. Room Availability Donut Card -->
      <v-col cols="12" lg="4">
        <v-card class="resotel-card pa-4 pa-sm-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex align-center justify-space-between">
            <h2 class="text-subtitle-1 font-weight-bold">Room Availability</h2>
            <span class="text-caption text-medium-emphasis">
              {{ roomAvailabilityStats.totalRooms }} rooms
            </span>
          </div>

          <!-- Proportional 3-Segment Donut Chart (78% Available, 20% Occupied, 2% Maintenance) -->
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
                <!-- Available: 78% of 339.29 = 264.65 -->
                <circle
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  :stroke="isDark ? '#5B8FD6' : '#142B49'"
                  stroke-width="15"
                  stroke-dasharray="264.65 339.29"
                  stroke-dashoffset="84.82"
                >
                  <title>Available: 94 rooms (78%)</title>
                </circle>
                <!-- Occupied: 20% of 339.29 = 67.86 -->
                <circle
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  stroke="#D5AD52"
                  stroke-width="15"
                  stroke-dasharray="67.86 339.29"
                  stroke-dashoffset="-179.83"
                >
                  <title>Occupied: 24 rooms (20%)</title>
                </circle>
                <!-- Maintenance: 2% of 339.29 = 6.78 -->
                <circle
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  stroke="#94A3B8"
                  stroke-width="15"
                  stroke-dasharray="6.78 339.29"
                  stroke-dashoffset="-247.69"
                >
                  <title>Maintenance: 2 rooms (2%)</title>
                </circle>
              </svg>

              <div class="position-absolute text-center">
                <div class="text-h5 font-weight-bold" style="line-height: 1.1">
                  {{ roomAvailabilityStats.availablePercentage }}%
                </div>
                <div class="text-caption text-medium-emphasis" style="font-size: 0.7rem">
                  Available
                </div>
              </div>
            </div>
          </div>

          <!-- Compact Breakdown Legend with Counts & Percentages -->
          <div class="d-flex flex-column ga-2">
            <div
              v-for="row in roomAvailabilityStats.breakdown"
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
                <span class="font-weight-semibold">{{ row.count }}</span>
                <span class="text-caption text-medium-emphasis ml-1">({{ row.percentage }}%)</span>
              </div>
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- ====================================================================
         SECTION C – RECENT ACTIVITY (5 Most Recent Reservations)
         ==================================================================== -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <div class="d-flex align-center justify-space-between mb-3 ga-2">
        <h2 class="text-subtitle-1 font-weight-bold">Recent Reservations</h2>

        <v-btn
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
            <th>Reservation Number</th>
            <th>Guest Name</th>
            <th>Room</th>
            <th>Check-in</th>
            <th>Check-out</th>
            <th>Total</th>
            <th>Status</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="res in fiveRecentReservations"
            :key="res.id"
            class="reservation-row"
          >
            <td class="font-weight-semibold text-no-wrap">{{ res.id }}</td>
            <td class="font-weight-medium">{{ res.guestName }}</td>
            <td>
              <span>{{ res.roomType }}</span>
              <span class="text-caption text-medium-emphasis ml-1">({{ res.roomNumber }})</span>
            </td>
            <td class="text-no-wrap text-medium-emphasis">{{ res.checkIn }}</td>
            <td class="text-no-wrap text-medium-emphasis">{{ res.checkOut }}</td>
            <td class="font-weight-semibold text-no-wrap">{{ res.amount }}</td>
            <td>
              <StatusChip :status="res.status" />
            </td>
            <td class="text-right">
              <v-btn
                size="small"
                variant="text"
                color="secondary"
                class="text-none font-weight-semibold"
                @click="openReservationDetail(res)"
              >
                View
              </v-btn>
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <!-- Reservation Details Preview Dialog -->
    <v-dialog v-model="detailDialog" max-width="460">
      <v-card v-if="selectedReservation" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <div class="text-caption text-medium-emphasis">Reservation Details</div>
            <h3 class="text-h6 font-weight-bold">{{ selectedReservation.id }}</h3>
          </div>
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            @click="detailDialog = false"
          />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Status</span>
            <StatusChip :status="selectedReservation.status" />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Guest Name</span>
            <span class="font-weight-semibold">{{ selectedReservation.guestName }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Guest Email</span>
            <span>{{ selectedReservation.guestEmail }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Room</span>
            <span class="font-weight-semibold">
              {{ selectedReservation.roomType }} (Room {{ selectedReservation.roomNumber }})
            </span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Check-in</span>
            <span>{{ selectedReservation.checkIn }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Check-out</span>
            <span>{{ selectedReservation.checkOut }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Total</span>
            <span class="text-subtitle-2 font-weight-bold">{{ selectedReservation.amount }}</span>
          </div>
        </div>

        <v-divider class="my-4" />

        <div class="d-flex justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none"
            @click="detailDialog = false"
          >
            Close
          </v-btn>
          <v-btn
            to="/reservations"
            class="btn-gold"
            append-icon="mdi-arrow-right"
            @click="detailDialog = false"
          >
            Open in Reservations
          </v-btn>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import StatCard from '@/components/common/StatCard.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  dashboardKpis,
  reservationOverviewPeriods,
  roomAvailabilityStats,
  recentReservations,
} from '@/services/dummyData'

const { isDark } = useAppTheme()

// Dynamic Greeting & Subtle Current Date
const dynamicGreeting = ref('Good afternoon')
const formattedDate = ref('')

function updateHeaderDateAndGreeting() {
  const now = new Date()
  const hour = now.getHours()

  if (hour < 12) {
    dynamicGreeting.value = 'Good morning'
  } else if (hour < 18) {
    dynamicGreeting.value = 'Good afternoon'
  } else {
    dynamicGreeting.value = 'Good evening'
  }

  formattedDate.value = now.toLocaleDateString('en-US', {
    weekday: 'long',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

onMounted(() => {
  updateHeaderDateAndGreeting()
})

// Reservations Overview Chart Period Filtering
const periodOptions = [
  { key: 'week', label: 'This Week' },
  { key: 'month', label: 'This Month' },
  { key: 'year', label: 'This Year' },
]
const selectedPeriod = ref('week')

const activeChartSeries = computed(
  () => reservationOverviewPeriods[selectedPeriod.value] || reservationOverviewPeriods.week
)

const chartGeometry = computed(() => {
  const series = activeChartSeries.value
  const labels = series.labels
  const count = labels.length
  const xStart = 64
  const xEnd = 556
  const yTop = 20
  const yBottom = 164
  const plotHeight = yBottom - yTop
  const stepX = count > 1 ? (xEnd - xStart) / (count - 1) : 0

  const mapPoints = (values) =>
    values.map((val, idx) => {
      const x = Math.round((xStart + idx * stepX) * 10) / 10
      const ratio = Math.min(Math.max(val / series.yMax, 0), 1)
      const y = Math.round((yBottom - ratio * plotHeight) * 10) / 10
      return {
        x,
        y,
        value: val,
        label: labels[idx],
      }
    })

  const currentPoints = mapPoints(series.current)
  const previousPoints = mapPoints(series.previous)

  const toPolyline = (pts) => pts.map((p) => `${p.x},${p.y}`).join(' ')
  const toAreaPath = (pts) => {
    if (!pts.length) return ''
    const first = pts[0]
    const last = pts[pts.length - 1]
    const lineSegments = pts.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`).join(' ')
    return `${lineSegments} L${last.x},${yBottom} L${first.x},${yBottom} Z`
  }

  return {
    currentPoints,
    previousPoints,
    currentPolyline: toPolyline(currentPoints),
    previousPolyline: toPolyline(previousPoints),
    currentAreaPath: toAreaPath(currentPoints),
    previousAreaPath: toAreaPath(previousPoints),
  }
})

// 5 Most Recent Reservations
const fiveRecentReservations = computed(() => recentReservations.slice(0, 5))

// Reservation Preview Modal
const detailDialog = ref(false)
const selectedReservation = ref(null)

function openReservationDetail(reservation) {
  selectedReservation.value = reservation
  detailDialog.value = true
}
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
  background-color: rgba(148, 163, 184, 0.12);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .period-filter-group {
  background-color: rgba(255, 255, 255, 0.05);
  border-color: rgba(255, 255, 255, 0.08);
}

.period-filter-btn {
  border: none;
  background: transparent;
  color: inherit;
  opacity: 0.72;
  cursor: pointer;
  transition: all 0.15s ease;
}

.period-filter-btn:hover {
  opacity: 1;
}

.period-filter-btn--active {
  background-color: #D5AD52;
  color: #142B49 !important;
  opacity: 1;
}

.reservation-row {
  transition: background-color 0.14s ease;
}

.reservation-row:hover {
  background-color: rgba(213, 173, 82, 0.05);
}
</style>
