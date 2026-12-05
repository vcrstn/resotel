<template>
  <div>
    <!-- Page Header with Date Range Dropdown + Export Menu -->
    <PageHeader
      title="Reports"
      subtitle="View reports and analytics."
    >
      <template #actions>
        <div class="d-flex flex-wrap align-center ga-2">
          <!-- Date Range Dropdown -->
          <v-menu location="bottom end">
            <template #activator="{ props }">
              <v-btn
                v-bind="props"
                variant="outlined"
                height="40"
                prepend-icon="mdi-calendar-range"
                append-icon="mdi-chevron-down"
                class="text-none font-weight-semibold"
              >
                {{ activeDateRangeLabel }}
              </v-btn>
            </template>

            <v-card min-width="205" class="resotel-card pa-1">
              <v-list density="compact">
                <v-list-item
                  v-for="preset in DATE_RANGE_PRESETS"
                  :key="preset.key"
                  :title="preset.label"
                  :active="selectedRangePreset === preset.key"
                  color="secondary"
                  @click="selectDatePreset(preset.key)"
                >
                  <template #append>
                    <v-icon
                      v-if="selectedRangePreset === preset.key"
                      icon="mdi-check"
                      size="16"
                      color="secondary"
                    />
                  </template>
                </v-list-item>
              </v-list>
            </v-card>
          </v-menu>

          <!-- Export Dropdown (PDF / CSV) -->
          <v-menu location="bottom end">
            <template #activator="{ props }">
              <v-btn
                v-bind="props"
                class="btn-gold px-4"
                height="40"
                prepend-icon="mdi-download-outline"
                append-icon="mdi-chevron-down"
              >
                Export
              </v-btn>
            </template>

            <v-card min-width="175" class="resotel-card pa-1">
              <v-list density="compact">
                <v-list-item
                  prepend-icon="mdi-file-pdf-box"
                  title="Export PDF"
                  @click="handleExportPdf"
                />
                <v-list-item
                  prepend-icon="mdi-file-delimited-outline"
                  title="Export CSV"
                  @click="handleExportCsv"
                />
              </v-list>
            </v-card>
          </v-menu>
        </div>
      </template>
    </PageHeader>

    <!-- Custom Date Range Picker Bar (shown only when Custom Date Range is active) -->
    <v-card
      v-if="selectedRangePreset === 'custom'"
      class="resotel-card pa-3 mb-4 d-flex flex-wrap align-center ga-3"
    >
      <span class="text-caption font-weight-semibold text-uppercase text-medium-emphasis">
        Custom Period
      </span>
      <div class="d-flex flex-wrap align-center ga-2">
        <v-text-field
          v-model="customStartDate"
          type="date"
          label="From"
          density="compact"
          variant="outlined"
          hide-details
          style="width: 170px"
          class="tabular-nums"
        />
        <span class="text-caption text-medium-emphasis">to</span>
        <v-text-field
          v-model="customEndDate"
          type="date"
          label="To"
          density="compact"
          variant="outlined"
          hide-details
          style="width: 170px"
          class="tabular-nums"
        />
      </div>
    </v-card>

    <!-- Category Tabs -->
    <div class="d-flex flex-wrap ga-2 mb-4">
      <v-btn
        v-for="tab in REPORT_CATEGORIES"
        :key="tab"
        :class="activeTab === tab ? 'btn-gold' : ''"
        :variant="activeTab === tab ? 'flat' : 'tonal'"
        size="small"
        class="text-none font-weight-semibold px-4"
        @click="activeTab = tab"
      >
        {{ tab }}
      </v-btn>
    </div>

    <!-- Category KPI Summary Strip -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in activeReport.summaryCards"
        :key="card.id"
        cols="12"
        sm="6"
        :lg="activeReport.summaryCards.length === 3 ? 4 : 3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold tabular-nums" style="letter-spacing: -0.02em; line-height: 1.15">
              {{ card.value }}
            </div>
          </div>

          <div
            class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
            :style="{
              backgroundColor: isDark ? 'rgba(239, 191, 4, 0.14)' : 'rgba(20, 34, 71, 0.08)',
            }"
          >
            <v-icon
              :icon="card.icon"
              :color="isDark ? '#EFBF04' : '#142247'"
              size="22"
            />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Two-Column Analytics Row -->
    <v-row dense class="mb-4">
      <!-- Left Card: Responsive Trends Chart -->
      <v-col cols="12" md="7">
        <v-card class="resotel-card pa-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex align-center justify-space-between mb-3">
            <h2 class="text-subtitle-1 font-weight-bold mb-0">
              {{ activeReport.chartTitle }}
            </h2>
            <span class="text-caption text-medium-emphasis">
              {{ dateBounds.label }}
            </span>
          </div>

          <!-- Responsive Bar Chart (Reservations / Revenue / Guests) -->
          <div v-if="hasChartActivity && activeReport.chartType === 'bar'" class="my-auto">
            <svg viewBox="0 0 600 205" class="w-100" style="max-height: 215px">
              <g stroke="currentColor" stroke-opacity="0.08" stroke-width="1">
                <line x1="54" y1="20" x2="580" y2="20" />
                <line x1="54" y1="64" x2="580" y2="64" />
                <line x1="54" y1="108" x2="580" y2="108" />
                <line x1="54" y1="152" x2="580" y2="152" />
              </g>

              <g
                fill="currentColor"
                fill-opacity="0.52"
                font-size="10.5"
                font-weight="500"
                text-anchor="end"
              >
                <text v-for="(tick, idx) in barChartGeometry.yTicks" :key="idx" x="46" :y="tick.y">
                  {{ tick.label }}
                </text>
              </g>

              <g v-for="(bar, idx) in barChartGeometry.bars" :key="'bar-' + idx">
                <rect
                  :x="bar.x"
                  :y="bar.y"
                  :width="bar.width"
                  :height="bar.height"
                  rx="4"
                  class="chart-bar"
                  :fill="bar.value > 0 ? '#EFBF04' : (isDark ? 'rgba(255,255,255,0.08)' : 'rgba(20,34,71,0.08)')"
                >
                  <title>{{ bar.label }}: {{ formatChartTooltipValue(bar.value) }}</title>
                </rect>
                <text
                  :x="bar.x + bar.width / 2"
                  y="174"
                  fill="currentColor"
                  fill-opacity="0.6"
                  font-size="10.5"
                  font-weight="500"
                  text-anchor="middle"
                >
                  {{ bar.label }}
                </text>
              </g>
            </svg>
          </div>

          <!-- Responsive Line Chart (Occupancy Trends) -->
          <div v-else-if="activeReport.chartType === 'line' && lineChartGeometry.points.length > 0" class="my-auto">
            <svg viewBox="0 0 600 205" class="w-100" style="max-height: 215px">
              <defs>
                <linearGradient id="reportsOccGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#EFBF04" stop-opacity="0.22" />
                  <stop offset="100%" stop-color="#EFBF04" stop-opacity="0" />
                </linearGradient>
              </defs>

              <g stroke="currentColor" stroke-opacity="0.08" stroke-width="1">
                <line x1="48" y1="20" x2="576" y2="20" />
                <line x1="48" y1="64" x2="576" y2="64" />
                <line x1="48" y1="108" x2="576" y2="108" />
                <line x1="48" y1="152" x2="576" y2="152" />
              </g>

              <g
                fill="currentColor"
                fill-opacity="0.52"
                font-size="10.5"
                font-weight="500"
                text-anchor="end"
              >
                <text x="40" y="24">100%</text>
                <text x="40" y="68">67%</text>
                <text x="40" y="112">33%</text>
                <text x="40" y="156">0%</text>
              </g>

              <path :d="lineChartGeometry.areaPath" fill="url(#reportsOccGrad)" />
              <polyline
                fill="none"
                :stroke="isDark ? '#EFBF04' : '#142247'"
                stroke-width="2.5"
                stroke-linecap="round"
                stroke-linejoin="round"
                :points="lineChartGeometry.polyline"
              />
              <g :fill="isDark ? '#EFBF04' : '#142247'">
                <circle
                  v-for="(pt, idx) in lineChartGeometry.points"
                  :key="'pt-' + idx"
                  :cx="pt.x"
                  :cy="pt.y"
                  r="4.2"
                >
                  <title>{{ pt.label }}: {{ pt.value }}% occupancy</title>
                </circle>
              </g>

              <g
                fill="currentColor"
                fill-opacity="0.6"
                font-size="10.5"
                font-weight="500"
                text-anchor="middle"
              >
                <text
                  v-for="(pt, idx) in lineChartGeometry.points"
                  :key="'lbl-' + idx"
                  :x="pt.x"
                  y="174"
                >
                  {{ pt.label }}
                </text>
              </g>
            </svg>
          </div>

          <div
            v-else
            class="d-flex flex-column align-center justify-center py-8 text-medium-emphasis text-body-2"
          >
            <v-icon icon="mdi-chart-bar" size="28" class="mb-2" />
            No trend data recorded for the selected date range.
          </div>
        </v-card>
      </v-col>

      <!-- Right Card: Live Breakdown / Occupancy Rate -->
      <v-col cols="12" md="5">
        <v-card class="resotel-card pa-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex align-center justify-space-between mb-3">
            <h2 class="text-subtitle-1 font-weight-bold mb-0">
              {{ activeReport.breakdownTitle }}
            </h2>
            <span v-if="activeTab === 'Occupancy'" class="text-caption text-medium-emphasis tabular-nums">
              {{ activeReport.operationalTotal }} active rooms
            </span>
          </div>

          <!-- Occupancy Circular Gauge -->
          <div v-if="activeTab === 'Occupancy'" class="d-flex justify-center my-2">
            <v-progress-circular
              :model-value="activeReport.occupancyRate"
              :size="126"
              :width="13"
              color="secondary"
            >
              <span class="text-h5 font-weight-bold tabular-nums">
                {{ activeReport.occupancyRate }}%
              </span>
            </v-progress-circular>
          </div>

          <!-- Breakdown Bars -->
          <div class="d-flex flex-column ga-3 my-auto">
            <div
              v-for="item in activeReport.breakdownItems"
              :key="item.label"
              class="tabular-nums"
            >
              <div class="d-flex align-center justify-space-between text-body-2 mb-1">
                <span class="font-weight-medium">{{ item.label }}</span>
                <span class="font-weight-semibold">
                  {{ item.formatted || item.count }}
                </span>
              </div>
              <v-progress-linear
                :model-value="getBreakdownPercent(item.count, activeReport.breakdownTotal)"
                :color="isDark && item.darkColor ? item.darkColor : item.color"
                bg-color="rgba(148, 163, 184, 0.16)"
                height="7"
                rounded
              />
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Report Details Table Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between ga-3 mb-4">
        <div class="text-subtitle-1 font-weight-bold">
          {{ activeTableTitle }}
          <span class="text-caption text-medium-emphasis font-weight-regular ml-1 tabular-nums">
            ({{ filteredTableRows.length }})
          </span>
        </div>

        <div class="reports-search-field">
          <v-text-field
            v-model="searchQuery"
            :placeholder="activeSearchPlaceholder"
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            @update:model-value="currentPage = 1"
          />
        </div>
      </div>

      <!-- Dynamic Report Table (non-clickable rows; clickable identifiers where details view exists) -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th v-for="col in activeColumns" :key="col.key" :class="col.align === 'right' ? 'text-right' : ''">
              {{ col.label }}
            </th>
          </tr>
        </thead>

        <tbody>
          <template v-if="paginatedRows.length > 0">
            <!-- Reservations Rows -->
            <template v-if="activeTab === 'Reservations'">
              <tr v-for="row in paginatedRows" :key="row.id">
                <td class="font-weight-semibold text-no-wrap tabular-nums">
                  <button
                    type="button"
                    class="id-link font-weight-semibold tabular-nums text-no-wrap"
                    @click="openReservationDetails(row)"
                  >
                    {{ row.id }}
                  </button>
                </td>
                <td class="font-weight-medium">{{ row.guestName }}</td>
                <td>{{ row.roomType }}</td>
                <td class="text-no-wrap text-medium-emphasis tabular-nums">{{ row.checkIn }}</td>
                <td class="text-no-wrap text-medium-emphasis tabular-nums">{{ row.checkOut }}</td>
                <td>
                  <StatusChip :status="row.status" />
                </td>
              </tr>
            </template>

            <!-- Revenue Rows -->
            <template v-else-if="activeTab === 'Revenue'">
              <tr v-for="row in paginatedRows" :key="row.id">
                <td class="font-weight-semibold text-no-wrap tabular-nums">{{ row.id }}</td>
                <td class="font-weight-semibold text-no-wrap tabular-nums">
                  <button
                    v-if="row.linkedReservation"
                    type="button"
                    class="id-link font-weight-semibold tabular-nums text-no-wrap"
                    @click="openReservationDetails(row.linkedReservation)"
                  >
                    {{ row.reservationId }}
                  </button>
                  <span v-else>{{ row.reservationId }}</span>
                </td>
                <td class="font-weight-medium">{{ row.guestName }}</td>
                <td class="font-weight-semibold tabular-nums text-no-wrap">{{ row.amount }}</td>
                <td>{{ row.method }}</td>
                <td>
                  <StatusChip :status="row.status" />
                </td>
                <td class="text-no-wrap text-medium-emphasis tabular-nums">{{ row.date }}</td>
              </tr>
            </template>

            <!-- Occupancy Rows -->
            <template v-else-if="activeTab === 'Occupancy'">
              <tr v-for="row in paginatedRows" :key="row.id">
                <td class="font-weight-semibold text-no-wrap tabular-nums">Room {{ row.roomNumber }}</td>
                <td>{{ row.roomType }}</td>
                <td>
                  <StatusChip :status="row.roomStatus" />
                </td>
                <td>
                  <template v-if="row.linkedReservation">
                    <button
                      type="button"
                      class="id-link font-weight-semibold tabular-nums text-no-wrap"
                      @click="openReservationDetails(row.linkedReservation)"
                    >
                      {{ row.currentReservationId }}
                    </button>
                    <span class="text-caption text-medium-emphasis ml-1">
                      ({{ row.currentReservationGuest }})
                    </span>
                  </template>
                  <span v-else class="text-medium-emphasis">—</span>
                </td>
              </tr>
            </template>

            <!-- Guests Rows -->
            <template v-else>
              <tr v-for="row in paginatedRows" :key="row.id">
                <td>
                  <button
                    type="button"
                    class="id-link font-weight-semibold"
                    @click="openGuestDetails(row)"
                  >
                    {{ row.displayName }}
                  </button>
                  <div class="text-caption text-medium-emphasis tabular-nums">{{ row.id }}</div>
                </td>
                <td>
                  <div>{{ row.email }}</div>
                  <div class="text-caption text-medium-emphasis tabular-nums">{{ row.phone }}</div>
                </td>
                <td class="font-weight-semibold tabular-nums">{{ row.totalReservations }}</td>
                <td class="text-no-wrap text-medium-emphasis tabular-nums">{{ row.lastStayLabel }}</td>
                <td>
                  <v-chip
                    :color="row.classification === 'Returning' ? 'secondary' : row.classification === 'New' ? 'success' : 'primary'"
                    variant="tonal"
                    size="small"
                    class="font-weight-semibold px-3"
                  >
                    {{ row.classification }}
                  </v-chip>
                </td>
              </tr>
            </template>
          </template>

          <tr v-else>
            <td :colspan="activeColumns.length" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-file-search-outline" size="26" class="mb-2 d-block mx-auto" />
              No {{ activeTab.toLowerCase() }} records match the selected date range or search query.
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Pagination Footer -->
      <template v-if="filteredTableRows.length > 0">
        <v-divider class="mt-2 mb-3" />
        <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
          <div class="text-caption text-medium-emphasis tabular-nums">
            Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
            <span class="font-weight-semibold">{{ filteredTableRows.length }}</span>
          </div>

          <div class="d-flex align-center ga-3">
            <div class="d-flex align-center ga-2">
              <span class="text-caption text-medium-emphasis">Rows:</span>
              <v-select
                v-model="itemsPerPage"
                :items="[5, 8, 12]"
                density="compact"
                variant="outlined"
                hide-details
                style="width: 72px"
                @update:model-value="currentPage = 1"
              />
            </div>

            <v-pagination
              v-model="currentPage"
              :length="totalPages"
              :total-visible="5"
              density="compact"
              active-color="secondary"
            />
          </div>
        </div>
      </template>
    </v-card>

    <!-- Reused Reservation & Guest Detail Dialogs -->
    <ReservationDetailsDialog
      v-model="reservationDetailsOpen"
      :reservation="viewingReservation"
      @edit="switchReservationToEdit"
    />

    <ReservationFormDialog
      v-model="reservationEditOpen"
      :editing-reservation="editingReservation"
      @saved="handleReservationSaved"
    />

    <GuestDetailsDialog
      v-model="guestDetailsOpen"
      :guest="viewingGuest"
      @edit="switchGuestToEdit"
      @inspect-reservation="openReservationFromGuest"
    />

    <GuestFormDialog
      v-model="guestEditOpen"
      :editing-guest="editingGuest"
      @saved="handleGuestSaved"
    />

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="3500"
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
import { ref, computed, watch } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import ReservationDetailsDialog from '@/components/reservations/ReservationDetailsDialog.vue'
import ReservationFormDialog from '@/components/reservations/ReservationFormDialog.vue'
import GuestDetailsDialog from '@/components/guests/GuestDetailsDialog.vue'
import GuestFormDialog from '@/components/guests/GuestFormDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { formatPesoCompact } from '@/composables/usePaymentsManagement'
import {
  useReportsAnalytics,
  REPORT_CATEGORIES,
  DATE_RANGE_PRESETS,
  toIsoDate,
  buildCsvContent,
  buildPrintableReportHtml,
} from '@/composables/useReportsAnalytics'

const { isDark } = useAppTheme()

const activeTab = ref('Reservations')
const selectedRangePreset = ref('last_30_days')

const today = new Date()
const thirtyDaysAgo = new Date(today)
thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 29)
const customStartDate = ref(toIsoDate(thirtyDaysAgo))
const customEndDate = ref(toIsoDate(today))

const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(5)

const snackbar = ref({ visible: false, text: '' })

const {
  dateBounds,
  getCategoryReport,
} = useReportsAnalytics(selectedRangePreset, customStartDate, customEndDate)

const activeDateRangeLabel = computed(() => {
  if (selectedRangePreset.value === 'custom') {
    return dateBounds.value.label
  }
  return (
    DATE_RANGE_PRESETS.find((p) => p.key === selectedRangePreset.value)?.label ||
    'Last 30 Days'
  )
})

const activeReport = computed(() => getCategoryReport(activeTab.value))

watch(activeTab, () => {
  searchQuery.value = ''
  currentPage.value = 1
})

watch([selectedRangePreset, customStartDate, customEndDate], () => {
  currentPage.value = 1
})

function selectDatePreset(key) {
  selectedRangePreset.value = key
}

const activeTableTitle = computed(() => {
  switch (activeTab.value) {
    case 'Revenue':
      return 'Payment Transactions'
    case 'Occupancy':
      return 'Physical Room Occupancy'
    case 'Guests':
      return 'Guest Activity'
    default:
      return 'Reservation Records'
  }
})

const activeSearchPlaceholder = computed(() => {
  switch (activeTab.value) {
    case 'Revenue':
      return 'Search payment ID, reservation, or guest...'
    case 'Occupancy':
      return 'Search room number, type, or status...'
    case 'Guests':
      return 'Search guest name, email, or phone...'
    default:
      return 'Search reservation ID, guest, or room...'
  }
})

const activeColumns = computed(() => {
  switch (activeTab.value) {
    case 'Revenue':
      return [
        { key: 'id', label: 'Payment ID' },
        { key: 'reservationId', label: 'Reservation ID' },
        { key: 'guestName', label: 'Guest Name' },
        { key: 'amount', label: 'Amount' },
        { key: 'method', label: 'Payment Method' },
        { key: 'status', label: 'Payment Status' },
        { key: 'date', label: 'Payment Date' },
      ]
    case 'Occupancy':
      return [
        { key: 'roomNumber', label: 'Room Number', exportKey: 'roomNumber' },
        { key: 'roomType', label: 'Room Type' },
        { key: 'roomStatus', label: 'Room Status' },
        { key: 'currentReservationDisplay', label: 'Current Reservation' },
      ]
    case 'Guests':
      return [
        { key: 'displayName', label: 'Guest Name' },
        { key: 'contactSummary', label: 'Contact Information' },
        { key: 'totalReservations', label: 'Total Reservations' },
        { key: 'lastStayLabel', label: 'Last Stay' },
        { key: 'classification', label: 'Guest Classification' },
      ]
    default:
      return [
        { key: 'id', label: 'Reservation ID' },
        { key: 'guestName', label: 'Guest Name' },
        { key: 'roomType', label: 'Room Type' },
        { key: 'checkIn', label: 'Check-in Date' },
        { key: 'checkOut', label: 'Check-out Date' },
        { key: 'status', label: 'Reservation Status' },
      ]
  }
})

const filteredTableRows = computed(() => {
  const rows = activeReport.value.rows || []
  const q = (searchQuery.value || '').trim().toLowerCase()
  if (!q) return rows

  return rows.filter((row) =>
    Object.values(row).some((val) => {
      if (val === null || val === undefined || typeof val === 'object') return false
      return String(val).toLowerCase().includes(q)
    })
  )
})

const totalPages = computed(() =>
  Math.max(1, Math.ceil(filteredTableRows.value.length / itemsPerPage.value))
)

const paginatedRows = computed(() => {
  const safePage = Math.min(currentPage.value, totalPages.value)
  const start = (safePage - 1) * itemsPerPage.value
  return filteredTableRows.value.slice(start, start + itemsPerPage.value)
})

const paginationRangeText = computed(() => {
  const total = filteredTableRows.value.length
  if (total === 0) return '0'
  const safePage = Math.min(currentPage.value, totalPages.value)
  const start = (safePage - 1) * itemsPerPage.value + 1
  const end = Math.min(start + itemsPerPage.value - 1, total)
  return `${start}–${end}`
})

// Chart Geometry Helpers
const hasChartActivity = computed(() => {
  const s = activeReport.value.series || []
  return s.length > 0 && s.some((pt) => pt.value > 0)
})

function formatChartTooltipValue(val) {
  if (activeReport.value.chartIsCurrency) return formatPesoCompact(val)
  if (activeReport.value.chartIsPercent) return `${val}%`
  return `${val} ${activeReport.value.chartUnit || ''}`.trim()
}

function getBreakdownPercent(value, total) {
  if (!total || total <= 0) return 0
  return Math.min(100, Math.round((Number(value) / Number(total)) * 100))
}

const barChartGeometry = computed(() => {
  const series = activeReport.value.series || []
  const maxRaw = Math.max(1, ...series.map((s) => s.value))
  const chartLeft = 64
  const chartRight = 572
  const chartBottom = 152
  const chartHeight = 128

  const count = Math.max(1, series.length)
  const slotWidth = (chartRight - chartLeft) / count
  const barWidth = Math.min(34, Math.max(14, slotWidth * 0.48))

  const bars = series.map((pt, idx) => {
    const ratio = pt.value / maxRaw
    const h = pt.value > 0 ? Math.max(6, Math.round(ratio * chartHeight)) : 3
    const x = chartLeft + idx * slotWidth + (slotWidth - barWidth) / 2
    const y = chartBottom - h
    return {
      ...pt,
      x,
      y,
      width: barWidth,
      height: h,
    }
  })

  const fmtTick = (v) =>
    activeReport.value.chartIsCurrency ? formatPesoCompact(Math.round(v)) : String(Math.round(v))

  const yTicks = [
    { y: 24, label: fmtTick(maxRaw) },
    { y: 68, label: fmtTick(maxRaw * 0.66) },
    { y: 112, label: fmtTick(maxRaw * 0.33) },
    { y: 156, label: fmtTick(0) },
  ]

  return { bars, yTicks }
})

const lineChartGeometry = computed(() => {
  const series = activeReport.value.series || []
  if (series.length === 0) return { points: [], polyline: '', areaPath: '' }

  const left = 64
  const right = 560
  const bottom = 152
  const height = 128
  const step = series.length > 1 ? (right - left) / (series.length - 1) : 0

  const points = series.map((pt, idx) => {
    const x = series.length === 1 ? (left + right) / 2 : left + idx * step
    const y = bottom - (Math.min(100, Math.max(0, pt.value)) / 100) * height
    return { ...pt, x, y }
  })

  const polyline = points.map((p) => `${p.x},${p.y}`).join(' ')
  const areaPath =
    points.length > 1
      ? `M ${points[0].x},${bottom} ` +
        points.map((p) => `L ${p.x},${p.y}`).join(' ') +
        ` L ${points[points.length - 1].x},${bottom} Z`
      : ''

  return { points, polyline, areaPath }
})

// Exports (Scoped cleanly to currently selected category & date range)
function getExportPayload() {
  return {
    title: `${activeTab.value} Report`,
    periodLabel: `${dateBounds.value.label} (${dateBounds.value.startDate} to ${dateBounds.value.endDate})`,
    summaryCards: activeReport.value.summaryCards,
    columns: activeColumns.value,
    rows: filteredTableRows.value,
  }
}

function handleExportCsv() {
  const payload = getExportPayload()
  const csv = buildCsvContent(payload)
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `resotel-${activeTab.value.toLowerCase()}-report.csv`
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  URL.revokeObjectURL(url)
  snackbar.value = {
    visible: true,
    text: `${activeTab.value} report exported as CSV.`,
  }
}

function handleExportPdf() {
  const payload = getExportPayload()
  const html = buildPrintableReportHtml(payload)

  const iframe = document.createElement('iframe')
  iframe.style.position = 'fixed'
  iframe.style.right = '0'
  iframe.style.bottom = '0'
  iframe.style.width = '0'
  iframe.style.height = '0'
  iframe.style.border = '0'
  document.body.appendChild(iframe)

  const doc = iframe.contentWindow?.document
  if (!doc) {
    document.body.removeChild(iframe)
    snackbar.value = { visible: true, text: 'Unable to open print preview for PDF export.' }
    return
  }

  doc.open()
  doc.write(html)
  doc.close()

  iframe.contentWindow.focus()
  iframe.contentWindow.print()

  setTimeout(() => {
    if (iframe.parentNode) {
      iframe.parentNode.removeChild(iframe)
    }
  }, 1000)

  snackbar.value = {
    visible: true,
    text: `Print / Save as PDF opened for ${activeTab.value} report.`,
  }
}

// Detail Dialog Triggers
const reservationDetailsOpen = ref(false)
const viewingReservation = ref(null)
const reservationEditOpen = ref(false)
const editingReservation = ref(null)

const guestDetailsOpen = ref(false)
const viewingGuest = ref(null)
const guestEditOpen = ref(false)
const editingGuest = ref(null)

function openReservationDetails(res) {
  viewingReservation.value = res
  reservationDetailsOpen.value = true
}

function switchReservationToEdit(res) {
  reservationDetailsOpen.value = false
  editingReservation.value = res
  reservationEditOpen.value = true
}

function handleReservationSaved({ reservation }) {
  if (!reservation) return
  snackbar.value = { visible: true, text: `Reservation ${reservation.id} updated.` }
}

function openGuestDetails(guest) {
  viewingGuest.value = guest
  guestDetailsOpen.value = true
}

function switchGuestToEdit(guest) {
  guestDetailsOpen.value = false
  editingGuest.value = guest
  guestEditOpen.value = true
}

function openReservationFromGuest(res) {
  guestDetailsOpen.value = false
  openReservationDetails(res)
}

function handleGuestSaved({ guest }) {
  if (!guest) return
  snackbar.value = { visible: true, text: `Guest ${guest.name} updated.` }
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.reports-search-field {
  width: 100%;
  max-width: 340px;
}

@media (min-width: 600px) {
  .reports-search-field {
    min-width: 280px;
  }
}

.chart-bar {
  transition: opacity 0.16s ease;
  cursor: pointer;
}

.chart-bar:hover {
  opacity: 0.82;
}
</style>
