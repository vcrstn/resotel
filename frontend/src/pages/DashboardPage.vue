<template>
  <div class="dashboard-page">
    <!-- Top Welcome Row -->
    <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-4 ga-2">
      <div>
        <div class="d-flex align-center ga-2 flex-wrap">
          <h1 class="text-h5 font-weight-bold">Welcome back, Admin!</h1>
          <span class="dummy-badge">
            <v-icon icon="mdi-information-outline" size="13" />
            Sample / Dummy Data
          </span>
        </div>
        <p class="text-body-2 text-medium-emphasis mt-1 mb-0">
          Here's what's happening at Resotel today.
        </p>
      </div>

      <div class="text-sm-right">
        <div class="text-caption text-medium-emphasis font-weight-medium">
          {{ formattedDate }}
        </div>
        <div class="text-subtitle-1 font-weight-bold" style="line-height: 1.2">
          {{ formattedTime }}
        </div>
      </div>
    </div>

    <!-- 4 Clickable KPI Cards Row -->
    <v-row dense class="mb-3">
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

    <!-- Middle Analytics & Visual Row: Reservations Overview | Room Availability | Branding Card -->
    <v-row dense class="mb-3">
      <!-- 1. Reservations Overview Chart Card -->
      <v-col cols="12" lg="6">
        <v-card class="resotel-card pa-4 pa-sm-5 h-100 d-flex flex-column justify-space-between">
          <div>
            <!-- Header & Period Filter Controls -->
            <div class="d-flex flex-wrap align-start justify-space-between ga-2 mb-2">
              <div>
                <div class="d-flex align-center ga-2">
                  <h2 class="text-subtitle-1 font-weight-bold">Reservations Overview</h2>
                  <span class="dummy-badge">Dummy Data</span>
                </div>
                <span class="text-caption text-medium-emphasis">
                  {{ activeChartSeries.subtitle }}
                </span>
              </div>

              <!-- Selectable Time Filters: This Week / This Month / This Year -->
              <div class="period-filter-group d-inline-flex pa-1 rounded-lg">
                <button
                  v-for="period in periodOptions"
                  :key="period.key"
                  type="button"
                  class="period-filter-btn text-caption font-weight-semibold px-3 py-1 rounded-md"
                  :class="{ 'period-filter-btn--active': selectedPeriod === period.key }"
                  @click="selectedPeriod = period.key"
                >
                  {{ period.label }}
                </button>
              </div>
            </div>

            <!-- Legends -->
            <div class="d-flex align-center justify-end ga-4 text-caption font-weight-medium mb-2">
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
          </div>

          <!-- Dynamic Responsive SVG Line Chart -->
          <div class="chart-container my-auto pt-1">
            <svg viewBox="0 0 560 212" class="w-100" style="max-height: 215px">
              <defs>
                <linearGradient id="navyAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop
                    offset="0%"
                    :stop-color="isDark ? '#7FA9E0' : '#142B49'"
                    stop-opacity="0.18"
                  />
                  <stop
                    offset="100%"
                    :stop-color="isDark ? '#7FA9E0' : '#142B49'"
                    stop-opacity="0.0"
                  />
                </linearGradient>
                <linearGradient id="goldAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#D5AD52" stop-opacity="0.22" />
                  <stop offset="100%" stop-color="#D5AD52" stop-opacity="0.0" />
                </linearGradient>
              </defs>

              <!-- Horizontal Grid Lines -->
              <g class="chart-grid" stroke="currentColor" stroke-opacity="0.12" stroke-width="1">
                <line x1="46" y1="24" x2="536" y2="24" />
                <line x1="46" y1="74" x2="536" y2="74" />
                <line x1="46" y1="124" x2="536" y2="124" />
                <line x1="46" y1="174" x2="536" y2="174" />
              </g>

              <!-- Y-Axis Labels -->
              <g
                fill="currentColor"
                fill-opacity="0.6"
                font-size="11"
                font-weight="500"
                text-anchor="end"
              >
                <text x="38" y="28">{{ activeChartSeries.yTicks[0] }}</text>
                <text x="38" y="78">{{ activeChartSeries.yTicks[1] }}</text>
                <text x="38" y="128">{{ activeChartSeries.yTicks[2] }}</text>
                <text x="38" y="178">{{ activeChartSeries.yTicks[3] }}</text>
              </g>

              <!-- Previous Period Gold Area & Line -->
              <path :d="chartGeometry.previousAreaPath" fill="url(#goldAreaGrad)" />
              <polyline
                fill="none"
                stroke="#D5AD52"
                stroke-width="2.4"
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
                  r="4"
                >
                  <title>{{ activeChartSeries.previousLegend }} ({{ pt.label }}): {{ pt.value }} reservations</title>
                </circle>
              </g>

              <!-- Current Period Navy/Primary Area & Line -->
              <path :d="chartGeometry.currentAreaPath" fill="url(#navyAreaGrad)" />
              <polyline
                fill="none"
                :stroke="isDark ? '#7FA9E0' : '#142B49'"
                stroke-width="2.8"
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
                  r="4.4"
                >
                  <title>{{ activeChartSeries.currentLegend }} ({{ pt.label }}): {{ pt.value }} reservations</title>
                </circle>
              </g>

              <!-- X-Axis Labels -->
              <g
                fill="currentColor"
                fill-opacity="0.68"
                font-size="11"
                font-weight="500"
                text-anchor="middle"
              >
                <text
                  v-for="(pt, idx) in chartGeometry.currentPoints"
                  :key="'lbl-' + idx"
                  :x="pt.x"
                  y="198"
                >
                  {{ pt.label }}
                </text>
              </g>
            </svg>
          </div>
        </v-card>
      </v-col>

      <!-- 2. Room Availability Donut Card -->
      <v-col cols="12" sm="6" lg="3">
        <v-card class="resotel-card pa-4 pa-sm-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex align-start justify-space-between ga-2">
            <div>
              <h2 class="text-subtitle-1 font-weight-bold">Room Availability</h2>
              <span class="text-caption text-medium-emphasis">
                Sample distribution ({{ roomAvailabilityStats.totalRooms }} total rooms)
              </span>
            </div>
            <span class="dummy-badge">Sample</span>
          </div>

          <!-- 3-Segment SVG Donut Chart (78% Available, 20% Occupied, 2% Maintenance) -->
          <div class="d-flex justify-center my-3">
            <div class="donut-wrapper position-relative d-inline-flex align-center justify-center">
              <svg width="144" height="144" viewBox="0 0 144 144">
                <!-- Background Track -->
                <circle
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  stroke="rgba(148, 163, 184, 0.16)"
                  stroke-width="16"
                />
                <!-- Available: 78% of 339.29 = 264.65 -->
                <circle
                  cx="72"
                  cy="72"
                  r="54"
                  fill="none"
                  :stroke="isDark ? '#5B8FD6' : '#142B49'"
                  stroke-width="16"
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
                  stroke-width="16"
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
                  stroke-width="16"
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

          <!-- Clear Breakdown Legend with Room Count + Percentage + Total Footer -->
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
              <div class="text-right">
                <span class="font-weight-bold">{{ row.count }} rooms</span>
                <span class="text-caption text-medium-emphasis ml-1">({{ row.percentage }}%)</span>
              </div>
            </div>

            <v-divider class="my-1" />

            <div class="d-flex align-center justify-space-between text-caption font-weight-semibold">
              <span class="text-medium-emphasis">Total Inventory (Sample)</span>
              <span>{{ roomAvailabilityStats.totalRooms }} rooms (100%)</span>
            </div>
          </div>
        </v-card>
      </v-col>

      <!-- 3. Refined Resotel Branding Showcase Card with Luxury Suite Backdrop -->
      <v-col cols="12" sm="6" lg="3">
        <v-card class="resotel-card brand-showcase-card h-100 d-flex flex-column justify-space-between pa-5">
          <!-- Architectural Luxury Suite Interior Backdrop SVG -->
          <svg
            class="brand-showcase-card__backdrop"
            viewBox="0 0 320 340"
            preserveAspectRatio="xMidYMid slice"
            aria-hidden="true"
          >
            <defs>
              <linearGradient id="wallGlow" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#27476E" stop-opacity="0.55" />
                <stop offset="50%" stop-color="#142B49" stop-opacity="0.8" />
                <stop offset="100%" stop-color="#0B1522" stop-opacity="0.95" />
              </linearGradient>
              <radialGradient id="lampHalo" cx="50%" cy="32%" r="48%">
                <stop offset="0%" stop-color="#F5DC90" stop-opacity="0.42" />
                <stop offset="55%" stop-color="#D5AD52" stop-opacity="0.12" />
                <stop offset="100%" stop-color="#142B49" stop-opacity="0" />
              </radialGradient>
            </defs>

            <!-- Suite Wall & Warm Ambient Lamp Glow -->
            <rect width="320" height="340" fill="url(#wallGlow)" />
            <circle cx="160" cy="105" r="145" fill="url(#lampHalo)" />

            <!-- Architectural Suite Wainscoting & Golden Accent Molding -->
            <rect
              x="26"
              y="22"
              width="268"
              height="160"
              rx="6"
              fill="none"
              stroke="#D5AD52"
              stroke-opacity="0.24"
              stroke-width="1.2"
            />
            <rect
              x="52"
              y="36"
              width="216"
              height="130"
              rx="4"
              fill="none"
              stroke="#D5AD52"
              stroke-opacity="0.16"
              stroke-width="1"
            />

            <!-- Warm Sconce Lights -->
            <circle cx="40" cy="88" r="14" fill="#F5DC90" fill-opacity="0.22" />
            <rect x="38" y="80" width="4" height="16" rx="2" fill="#D5AD52" fill-opacity="0.65" />
            <circle cx="280" cy="88" r="14" fill="#F5DC90" fill-opacity="0.22" />
            <rect x="278" y="80" width="4" height="16" rx="2" fill="#D5AD52" fill-opacity="0.65" />

            <!-- Stylized Luxury King Bed Silhouette -->
            <rect
              x="76"
              y="108"
              width="168"
              height="52"
              rx="6"
              fill="#10223A"
              stroke="#D5AD52"
              stroke-opacity="0.4"
              stroke-width="1.3"
            />
            <!-- Pillows -->
            <rect x="92" y="128" width="58" height="22" rx="5" fill="#E2E8F0" fill-opacity="0.22" />
            <rect x="170" y="128" width="58" height="22" rx="5" fill="#E2E8F0" fill-opacity="0.22" />
            <!-- Bed Frame & Gold Runner -->
            <rect x="64" y="148" width="192" height="36" rx="6" fill="#183254" />
            <rect x="64" y="160" width="192" height="14" fill="#D5AD52" fill-opacity="0.38" />
          </svg>

          <!-- Top Pill -->
          <div class="brand-showcase-card__top d-flex justify-space-between align-center">
            <span class="brand-pill">Luxury Hospitality Suite</span>
            <v-icon icon="mdi-star-four-points" size="16" color="#D5AD52" />
          </div>

          <!-- Center/Bottom Logo, Tagline & CTA -->
          <div class="brand-showcase-card__content text-center mt-auto pt-6">
            <ResotelLogo
              :stacked="true"
              :icon-size="56"
              title-size="1.3rem"
              tagline-size="0.72rem"
            />

            <p class="text-caption text-grey-lighten-2 mt-2 mb-4">
              120 curated rooms &amp; suites across 5 floors.
            </p>

            <v-btn
              to="/rooms"
              class="btn-gold px-5"
              height="38"
              append-icon="mdi-arrow-right"
              block
            >
              View Rooms
            </v-btn>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Recent Reservations Table Card with Search, Status Filter, Pagination & View Dialog -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Card Header -->
      <div class="d-flex flex-column flex-md-row align-start align-md-center justify-space-between mb-4 ga-3">
        <div>
          <div class="d-flex align-center ga-2 flex-wrap">
            <h2 class="text-subtitle-1 font-weight-bold">Recent Reservations</h2>
            <span class="dummy-badge">Dummy Data</span>
          </div>
          <p class="text-caption text-medium-emphasis mb-0">
            Search, filter, and inspect sample guest bookings across Resotel.
          </p>
        </div>

        <v-btn
          to="/reservations"
          variant="outlined"
          color="secondary"
          size="small"
          append-icon="mdi-arrow-right"
          class="text-none font-weight-semibold"
        >
          View All Reservations
        </v-btn>
      </div>

      <!-- Toolbar: Status Filter Chips + Search Field -->
      <div class="d-flex flex-column flex-md-row align-stretch align-md-center justify-space-between ga-3 mb-4">
        <!-- Status Filter Pills -->
        <div class="d-flex flex-wrap ga-1">
          <v-btn
            v-for="status in statusFilters"
            :key="status"
            size="small"
            :variant="selectedStatus === status ? 'flat' : 'tonal'"
            :class="selectedStatus === status ? 'btn-gold' : ''"
            class="text-none font-weight-semibold px-3"
            @click="selectStatusFilter(status)"
          >
            {{ status }}
            <span
              class="ml-1 text-caption"
              :style="{
                opacity: selectedStatus === status ? 0.9 : 0.7,
              }"
            >
              ({{ getStatusCount(status) }})
            </span>
          </v-btn>
        </div>

        <!-- Table Search Field -->
        <div style="min-width: 250px; max-width: 340px" class="w-100">
          <v-text-field
            v-model="tableSearch"
            placeholder="Search guest, ID, or room..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            @update:model-value="currentPage = 1"
          />
        </div>
      </div>

      <!-- Responsive Reservations Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Reservation #</th>
            <th>Guest Name</th>
            <th>Room</th>
            <th>Check-In</th>
            <th>Check-Out</th>
            <th>Total</th>
            <th>Status</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="paginatedReservations.length > 0">
            <tr
              v-for="res in paginatedReservations"
              :key="res.id"
              class="reservation-row"
            >
              <td class="font-weight-semibold">{{ res.id }}</td>
              <td>
                <div class="font-weight-medium">{{ res.guestName }}</div>
                <div class="text-caption text-medium-emphasis">{{ res.guestEmail }}</div>
              </td>
              <td>
                <div class="font-weight-medium">{{ res.roomType }}</div>
                <div class="text-caption text-medium-emphasis">Room {{ res.roomNumber }}</div>
              </td>
              <td class="text-no-wrap">{{ res.checkIn }}</td>
              <td class="text-no-wrap">{{ res.checkOut }}</td>
              <td class="font-weight-semibold text-no-wrap">{{ res.amount }}</td>
              <td>
                <StatusChip :status="res.status" />
              </td>
              <td class="text-right">
                <v-btn
                  size="small"
                  variant="tonal"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  prepend-icon="mdi-eye-outline"
                  @click="openReservationDetail(res)"
                >
                  View
                </v-btn>
              </td>
            </tr>
          </template>
          <tr v-else>
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-calendar-search-outline" size="28" class="mb-2 d-block mx-auto" />
              No sample reservations match your current search or filter criteria.
              <div class="mt-2">
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none"
                  @click="resetTableFilters"
                >
                  Reset Filters
                </v-btn>
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis">
          Showing
          <span class="font-weight-semibold">{{ paginationRangeText }}</span>
          of
          <span class="font-weight-semibold">{{ filteredReservations.length }}</span>
          sample reservations
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              v-model="itemsPerPage"
              :items="[4, 5, 8]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 74px"
              @update:model-value="currentPage = 1"
            />
          </div>

          <v-pagination
            v-model="currentPage"
            :length="totalPages"
            :total-visible="5"
            density="comfortable"
            active-color="secondary"
            size="small"
          />
        </div>
      </div>
    </v-card>

    <!-- Sample Reservation Details Preview Dialog -->
    <v-dialog v-model="detailDialog" max-width="480">
      <v-card v-if="selectedReservation" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <span class="dummy-badge mb-1">Sample Reservation Record</span>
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
            <span class="text-medium-emphasis">Assigned Room</span>
            <span class="font-weight-semibold">
              {{ selectedReservation.roomType }} (Room {{ selectedReservation.roomNumber }})
            </span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Check-In Date</span>
            <span>{{ selectedReservation.checkIn }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Check-Out Date</span>
            <span>{{ selectedReservation.checkOut }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Total Sample Amount</span>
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
import { ref, computed, onMounted, onUnmounted } from 'vue'
import StatCard from '@/components/common/StatCard.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  dashboardKpis,
  reservationOverviewPeriods,
  roomAvailabilityStats,
  recentReservations,
} from '@/services/dummyData'

const { isDark } = useAppTheme()

// Live Clock
const formattedDate = ref('')
const formattedTime = ref('')
let clockTimer = null

function updateClock() {
  const now = new Date()
  formattedDate.value = now.toLocaleDateString('en-US', {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
  formattedTime.value = now.toLocaleTimeString('en-US', {
    hour: '2-digit',
    minute: '2-digit',
  })
}

onMounted(() => {
  updateClock()
  clockTimer = setInterval(updateClock, 30000)
})

onUnmounted(() => {
  if (clockTimer) clearInterval(clockTimer)
})

// 1. Reservations Overview Chart Period Filtering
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
  const xStart = 68
  const xEnd = 516
  const yTop = 24
  const yBottom = 174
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

// 2. Recent Reservations Table Search, Filter & Pagination
const statusFilters = ['All', 'Confirmed', 'Checked In', 'Checked Out', 'Cancelled']
const selectedStatus = ref('All')
const tableSearch = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(5)

function getStatusCount(status) {
  if (status === 'All') return recentReservations.length
  return recentReservations.filter((r) => r.status === status).length
}

function selectStatusFilter(status) {
  selectedStatus.value = status
  currentPage.value = 1
}

function resetTableFilters() {
  selectedStatus.value = 'All'
  tableSearch.value = ''
  currentPage.value = 1
}

const filteredReservations = computed(() => {
  const query = (tableSearch.value || '').trim().toLowerCase()

  return recentReservations.filter((item) => {
    const matchesStatus =
      selectedStatus.value === 'All' || item.status === selectedStatus.value

    if (!matchesStatus) return false
    if (!query) return true

    return (
      item.id.toLowerCase().includes(query) ||
      item.guestName.toLowerCase().includes(query) ||
      item.guestEmail.toLowerCase().includes(query) ||
      item.roomType.toLowerCase().includes(query) ||
      item.roomNumber.toLowerCase().includes(query) ||
      item.status.toLowerCase().includes(query)
    )
  })
})

const totalPages = computed(() =>
  Math.max(1, Math.ceil(filteredReservations.value.length / itemsPerPage.value))
)

const paginatedReservations = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  return filteredReservations.value.slice(start, start + itemsPerPage.value)
})

const paginationRangeText = computed(() => {
  const total = filteredReservations.value.length
  if (total === 0) return '0–0'
  const start = (currentPage.value - 1) * itemsPerPage.value + 1
  const end = Math.min(start + itemsPerPage.value - 1, total)
  return `${start}–${end}`
})

// 3. View Reservation Modal
const detailDialog = ref(false)
const selectedReservation = ref(null)

function openReservationDetail(reservation) {
  selectedReservation.value = reservation
  detailDialog.value = true
}
</script>

<style scoped>
.legend-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  display: inline-block;
  flex-shrink: 0;
}

/* Period Filter Segmented Control */
.period-filter-group {
  background-color: rgba(148, 163, 184, 0.14);
  border: 1px solid rgba(148, 163, 184, 0.18);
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
  transition: all 0.16s ease;
}

.period-filter-btn:hover {
  opacity: 1;
}

.period-filter-btn--active {
  background-color: #D5AD52;
  color: #142B49 !important;
  opacity: 1;
  box-shadow: 0 2px 6px rgba(213, 173, 82, 0.3);
}

/* Resotel Branding Showcase Card */
.brand-showcase-card {
  position: relative;
  overflow: hidden;
  background: linear-gradient(165deg, #1A365D 0%, #111C2B 58%, #0A121E 100%) !important;
  color: #FFFFFF !important;
  min-height: 265px;
}

.brand-showcase-card__backdrop {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  pointer-events: none;
}

.brand-showcase-card::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(
    180deg,
    rgba(13, 24, 38, 0.25) 0%,
    rgba(13, 24, 38, 0.65) 50%,
    rgba(10, 18, 30, 0.94) 100%
  );
  pointer-events: none;
}

.brand-showcase-card__top,
.brand-showcase-card__content {
  position: relative;
  z-index: 1;
}

.brand-pill {
  display: inline-block;
  font-size: 0.68rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  padding: 3px 10px;
  border-radius: 999px;
  background: rgba(213, 173, 82, 0.2);
  color: #F5DC90;
  border: 1px solid rgba(213, 173, 82, 0.4);
}

.reservation-row {
  transition: background-color 0.14s ease;
}

.reservation-row:hover {
  background-color: rgba(213, 173, 82, 0.06);
}
</style>
