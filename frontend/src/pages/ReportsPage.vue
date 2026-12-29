<template>
  <div>
    <!-- Page Header with Date Range Dropdown + Permission-Gated Export Menu -->
    <PageHeader title="Reports" :info="MODULE_INFO.reports">
      <template #actions>
        <div class="d-flex flex-wrap align-center ga-2">
          <!-- Date Range Dropdown -->
          <v-menu location="bottom end">
            <template #activator="{ props: menuProps }">
              <v-btn
                v-bind="menuProps"
                variant="outlined"
                height="40"
                prepend-icon="mdi-calendar-range"
                append-icon="mdi-chevron-down"
                class="text-none font-weight-semibold"
                :disabled="!canViewReports"
              >
                {{ activeDateRangeLabel }}
              </v-btn>
            </template>

            <v-card min-width="210" class="resotel-card pa-1">
              <v-list density="compact">
                <v-list-item
                  v-for="preset in REPORT_DATE_RANGE_PRESETS"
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

          <!-- Export Dropdown (Strictly gated by reports.export) -->
          <v-menu v-if="canExportReports" location="bottom end">
            <template #activator="{ props: menuProps }">
              <v-btn
                v-bind="menuProps"
                class="btn-gold px-4"
                height="40"
                prepend-icon="mdi-download-outline"
                append-icon="mdi-chevron-down"
                :loading="isExporting"
                :disabled="isExporting || !canViewReports || Boolean(customRangeError)"
              >
                Export
              </v-btn>
            </template>

            <v-card min-width="180" class="resotel-card pa-1">
              <v-list density="compact">
                <v-list-item
                  prepend-icon="mdi-file-pdf-box"
                  title="Print / Save PDF"
                  :disabled="isExporting"
                  @click="handleExportPdf"
                />
                <v-list-item
                  prepend-icon="mdi-file-delimited-outline"
                  title="Export CSV"
                  :disabled="isExporting"
                  @click="handleExportCsv"
                />
              </v-list>
            </v-card>
          </v-menu>
        </div>
      </template>
    </PageHeader>

    <!-- Permission / Error / Truncation Banners -->
    <v-alert
      v-if="!canViewReports"
      type="warning"
      variant="tonal"
      density="compact"
      class="mb-4 text-body-2"
    >
      You do not have permission to view reports.
    </v-alert>

    <template v-else>
      <!-- Custom Date Range Picker Bar -->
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
            @update:model-value="handleCustomDateChange"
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
            @update:model-value="handleCustomDateChange"
          />
        </div>
        <span v-if="customRangeError" class="text-caption text-error font-weight-medium">
          {{ customRangeError }}
        </span>
      </v-card>

      <!-- Export Error or Truncation Notices -->
      <v-alert
        v-if="exportErrorMessage"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4 text-body-2"
        closable
        @click:close="exportErrorMessage = ''"
      >
        {{ exportErrorMessage }}
      </v-alert>

      <v-alert
        v-if="truncationNotice"
        type="warning"
        variant="tonal"
        density="compact"
        class="mb-4 text-body-2"
        closable
        @click:close="truncationNotice = ''"
      >
        {{ truncationNotice }}
      </v-alert>

      <!-- Category Tabs -->
      <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-4">
        <div class="d-flex flex-wrap ga-2">
          <v-btn
            v-for="tab in REPORT_CATEGORY_OPTIONS"
            :key="tab.value"
            :class="['filter-pill', activeCategory === tab.value ? 'btn-gold' : '']"
            :variant="activeCategory === tab.value ? 'flat' : 'tonal'"
            size="small"
            class="text-none font-weight-semibold px-4"
            @click="selectCategory(tab.value)"
          >
            {{ tab.title }}
          </v-btn>
        </div>

        <v-btn
          variant="text"
          size="small"
          prepend-icon="mdi-refresh"
          color="medium-emphasis"
          class="text-none font-weight-semibold"
          :loading="activeState.isLoading"
          @click="loadActiveReport"
        >
          Refresh
        </v-btn>
      </div>

      <v-alert
        v-if="activeState.loadError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ activeState.loadError }}</span>
          <v-btn
            size="x-small"
            variant="text"
            color="error"
            class="text-none font-weight-semibold"
            @click="loadActiveReport"
          >
            Retry
          </v-btn>
        </div>
      </v-alert>

      <v-progress-linear
        v-if="activeState.isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-3 rounded"
      />

      <!-- Authoritative Backend KPI Summary Strip -->
      <v-row dense class="mb-4">
        <v-col
          v-for="card in summaryCards"
          :key="card.id"
          cols="12"
          sm="6"
          :lg="summaryCards.length === 3 ? 4 : 3"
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
            </div>

            <div
              class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
              :style="{
                backgroundColor: isDark ? 'rgba(239, 191, 4, 0.14)' : 'rgba(20, 34, 71, 0.08)',
              }"
            >
              <v-icon
                :icon="card.icon"
                :color="isDark ? '#E5B45C' : '#142247'"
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
            <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-3">
              <h2 class="text-subtitle-1 font-weight-bold mb-0">
                {{ activeChartMeta.title }}
              </h2>
              <span class="text-caption text-medium-emphasis tabular-nums">
                {{ resolvedPeriodDisplay }}
              </span>
            </div>

            <!-- Responsive Bar Chart (Reservations / Revenue / Guests) -->
            <div v-if="hasChartActivity && activeChartMeta.type === 'bar'" class="my-auto">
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
                    :fill="bar.value > 0 ? (isDark ? '#E5B45C' : '#C89340') : (isDark ? 'rgba(255,255,255,0.08)' : 'rgba(20,34,71,0.08)')"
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
            <div v-else-if="activeChartMeta.type === 'line' && lineChartGeometry.points.length > 0" class="my-auto">
              <svg viewBox="0 0 600 205" class="w-100" style="max-height: 215px">
                <defs>
                  <linearGradient id="reportsOccGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" :stop-color="isDark ? '#E5B45C' : '#C89340'" stop-opacity="0.2" />
                    <stop offset="100%" :stop-color="isDark ? '#E5B45C' : '#C89340'" stop-opacity="0" />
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
                  :stroke="isDark ? '#E5B45C' : '#142247'"
                  stroke-width="2.5"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  :points="lineChartGeometry.polyline"
                />
                <g :fill="isDark ? '#E5B45C' : '#142247'">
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
              v-else-if="activeState.isLoading"
              class="d-flex flex-column align-center justify-center py-8 text-medium-emphasis text-body-2"
            >
              Loading trend chart...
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

        <!-- Right Card: Authoritative Breakdown / Occupancy Rate -->
        <v-col cols="12" md="5">
          <v-card class="resotel-card pa-5 h-100 d-flex flex-column justify-space-between">
            <div class="d-flex align-center justify-space-between mb-3 ga-2">
              <h2 class="text-subtitle-1 font-weight-bold mb-0">
                {{ activeBreakdownMeta.title }}
              </h2>
              <span
                v-if="activeCategory === 'occupancy'"
                class="text-caption text-medium-emphasis tabular-nums"
              >
                <template v-if="activeState.summary">
                  {{ activeState.summary.operational_total ?? 0 }} operational rooms
                </template>
                <template v-else>—</template>
              </span>
            </div>

            <!-- Occupancy Circular Gauge -->
            <div v-if="activeCategory === 'occupancy'" class="d-flex justify-center my-2">
              <v-progress-circular
                :model-value="occupancyGaugeValue"
                :size="126"
                :width="13"
                color="secondary"
              >
                <span class="text-h5 font-weight-bold tabular-nums">
                  {{ activeState.summary ? `${Math.round(Number(activeState.summary.occupancy_rate || 0))}%` : '—' }}
                </span>
              </v-progress-circular>
            </div>

            <!-- Breakdown Bars -->
            <div v-if="breakdownItems.length > 0" class="d-flex flex-column ga-3 my-auto">
              <div
                v-for="item in breakdownItems"
                :key="item.key"
                class="tabular-nums"
              >
                <div class="d-flex align-center justify-space-between text-body-2 mb-1">
                  <span class="font-weight-medium">{{ item.label }}</span>
                  <span class="font-weight-semibold">
                    {{ item.displayValue }}
                  </span>
                </div>
                <v-progress-linear
                  :model-value="item.percent"
                  :color="isDark && item.darkColor ? item.darkColor : item.color"
                  bg-color="rgba(148, 163, 184, 0.16)"
                  height="7"
                  rounded
                />
              </div>
            </div>

            <div
              v-else
              class="d-flex flex-column align-center justify-center py-6 text-medium-emphasis text-body-2 my-auto"
            >
              No breakdown data available.
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Server-Paginated Report Details Table Card -->
      <v-card class="resotel-card pa-4 pa-sm-5">
        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between ga-3 mb-4">
          <div class="text-subtitle-1 font-weight-bold">
            {{ activeTableTitle }}
            <span class="text-caption text-medium-emphasis font-weight-regular ml-1 tabular-nums">
              ({{ activeState.meta.total }})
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
            />
          </div>
        </div>

        <v-table class="resotel-table">
          <thead>
            <tr>
              <th v-for="col in activeColumns" :key="col.key">
                {{ col.label }}
              </th>
            </tr>
          </thead>

          <tbody>
            <tr v-if="activeState.isLoading && activeState.data.length === 0">
              <td :colspan="activeColumns.length" class="text-center py-8 text-medium-emphasis">
                Loading {{ activeCategoryLabel.toLowerCase() }} report...
              </td>
            </tr>

            <template v-else-if="activeState.data.length > 0">
              <!-- 1. Reservations Rows -->
              <template v-if="activeCategory === 'reservations'">
                <tr v-for="row in activeState.data" :key="row.id">
                  <td class="font-weight-semibold text-no-wrap tabular-nums">
                    <button
                      v-if="canViewReservations"
                      type="button"
                      class="id-link font-weight-semibold tabular-nums text-no-wrap"
                      @click="openReservationDetails(row)"
                    >
                      {{ row.reservation_code }}
                    </button>
                    <span v-else>{{ row.reservation_code }}</span>
                  </td>
                  <td class="font-weight-medium">
                    {{ row.primary_guest?.full_name || `Guest #${row.primary_guest_id ?? '—'}` }}
                  </td>
                  <td>{{ summarizeReservationRoomTypes(row) }}</td>
                  <td class="text-no-wrap text-medium-emphasis tabular-nums">
                    {{ formatStayDate(row.check_in_date) }}
                  </td>
                  <td class="text-no-wrap text-medium-emphasis tabular-nums">
                    {{ formatStayDate(row.check_out_date) }}
                  </td>
                  <td>
                    <StatusChip :status="row.status || 'pending'" :label="row.status_label" />
                  </td>
                </tr>
              </template>

              <!-- 2. Revenue Rows -->
              <template v-else-if="activeCategory === 'revenue'">
                <tr v-for="row in activeState.data" :key="row.id">
                  <td class="font-weight-semibold text-no-wrap tabular-nums">
                    {{ row.payment_code }}
                  </td>
                  <td class="font-weight-semibold text-no-wrap tabular-nums">
                    <button
                      v-if="canViewReservations && row.reservation?.id"
                      type="button"
                      class="id-link font-weight-semibold tabular-nums text-no-wrap"
                      @click="openReservationDetailsById(row.reservation)"
                    >
                      {{ row.reservation.reservation_code }}
                    </button>
                    <span v-else>{{ row.reservation?.reservation_code || '—' }}</span>
                  </td>
                  <td class="font-weight-medium">
                    {{ row.guest?.full_name || '—' }}
                  </td>
                  <td class="text-no-wrap">
                    <v-chip
                      size="x-small"
                      variant="tonal"
                      :color="row.transaction_type === 'refund' ? 'warning' : 'info'"
                      class="font-weight-semibold"
                    >
                      {{ row.transaction_type_label || row.transaction_type }}
                    </v-chip>
                  </td>
                  <td
                    class="font-weight-semibold tabular-nums text-no-wrap"
                    :class="row.transaction_type === 'refund' ? 'text-warning' : ''"
                  >
                    {{ formatLedgerAmount(row) }}
                  </td>
                  <td class="text-no-wrap">{{ row.method_label || row.method }}</td>
                  <td>
                    <StatusChip :status="row.status || 'completed'" :label="row.status_label" />
                  </td>
                  <td class="text-no-wrap text-medium-emphasis tabular-nums">
                    {{ formatPaymentDate(row.paid_at) }}
                  </td>
                </tr>
              </template>

              <!-- 3. Occupancy Rows -->
              <template v-else-if="activeCategory === 'occupancy'">
                <tr v-for="row in activeState.data" :key="row.id">
                  <td class="font-weight-semibold text-no-wrap tabular-nums">
                    Room {{ row.room_number }}
                  </td>
                  <td>{{ row.room_type?.name || '—' }}</td>
                  <td>
                    <StatusChip :status="row.status || 'available'" :label="row.status_label" />
                  </td>
                  <td>
                    <template v-if="row.current_reservation">
                      <button
                        v-if="canViewReservations"
                        type="button"
                        class="id-link font-weight-semibold tabular-nums text-no-wrap"
                        @click="openReservationDetailsById(row.current_reservation)"
                      >
                        {{ row.current_reservation.reservation_code }}
                      </button>
                      <span v-else class="font-weight-semibold tabular-nums">
                        {{ row.current_reservation.reservation_code }}
                      </span>
                      <span
                        v-if="row.current_reservation.guest_name"
                        class="text-caption text-medium-emphasis ml-1"
                      >
                        ({{ row.current_reservation.guest_name }})
                      </span>
                    </template>
                    <span v-else class="text-medium-emphasis">—</span>
                  </td>
                </tr>
              </template>

              <!-- 4. Guests Rows -->
              <template v-else>
                <tr v-for="row in activeState.data" :key="row.id">
                  <td>
                    <button
                      v-if="canViewGuests"
                      type="button"
                      class="id-link font-weight-semibold"
                      @click="openGuestDetails(row)"
                    >
                      {{ row.full_name }}
                    </button>
                    <span v-else class="font-weight-semibold">{{ row.full_name }}</span>
                    <div class="text-caption text-medium-emphasis tabular-nums">#{{ row.id }}</div>
                  </td>
                  <td>
                    <div>{{ row.email || '—' }}</div>
                    <div class="text-caption text-medium-emphasis tabular-nums">
                      {{ row.phone || '—' }}
                    </div>
                  </td>
                  <td class="font-weight-semibold tabular-nums">
                    {{ row.total_reservations ?? row.primary_reservations_count ?? 0 }}
                  </td>
                  <td class="text-no-wrap text-medium-emphasis tabular-nums">
                    {{ formatGuestDisplayDate(row.last_stay_date) }}
                  </td>
                  <td>
                    <v-chip
                      :color="
                        row.classification === 'returning'
                          ? 'secondary'
                          : row.classification === 'new'
                            ? 'success'
                            : 'primary'
                      "
                      variant="tonal"
                      size="small"
                      class="font-weight-semibold px-3"
                    >
                      {{ row.classification_label || row.classification || 'Regular' }}
                    </v-chip>
                  </td>
                </tr>
              </template>
            </template>

            <tr v-else-if="activeState.loadError">
              <td :colspan="activeColumns.length" class="text-center py-8 text-medium-emphasis">
                <v-icon
                  icon="mdi-alert-circle-outline"
                  color="error"
                  size="26"
                  class="mb-2 d-block mx-auto"
                />
                <div class="font-weight-semibold text-high-emphasis mb-1">
                  Unable to load {{ activeCategoryLabel.toLowerCase() }} report
                </div>
                <div class="text-caption mb-3">{{ activeState.loadError }}</div>
                <v-btn
                  size="small"
                  variant="tonal"
                  color="error"
                  class="text-none font-weight-semibold px-4"
                  @click="loadActiveReport"
                >
                  Retry
                </v-btn>
              </td>
            </tr>

            <tr v-else>
              <td :colspan="activeColumns.length" class="text-center py-8 text-medium-emphasis">
                <v-icon icon="mdi-file-search-outline" size="26" class="mb-2 d-block mx-auto" />
                No {{ activeCategoryLabel.toLowerCase() }} records match the selected date range or search query.
              </td>
            </tr>
          </tbody>
        </v-table>

        <!-- Server-Side Pagination Footer -->
        <template v-if="activeState.meta.total > 0">
          <v-divider class="mt-2 mb-3" />
          <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
            <div class="text-caption text-medium-emphasis tabular-nums">
              Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
              <span class="font-weight-semibold">{{ activeState.meta.total }}</span>
            </div>

            <div class="d-flex align-center ga-3">
              <div class="d-flex align-center ga-2">
                <span class="text-caption text-medium-emphasis">Rows:</span>
                <v-select
                  :model-value="itemsPerPage"
                  :items="[10, 15, 25, 50]"
                  density="compact"
                  variant="outlined"
                  hide-details
                  style="width: 78px"
                  @update:model-value="handlePerPageChange"
                />
              </div>

              <v-pagination
                :model-value="currentPage"
                :length="activeState.meta.last_page"
                :total-visible="5"
                density="compact"
                active-color="secondary"
                @update:model-value="handlePageChange"
              />
            </div>
          </div>
        </template>
      </v-card>

      <!-- Read-Only Shared API Detail Dialogs (Redirects edit/cancel to respective module) -->
      <ReservationApiDetailsDialog
        v-if="canViewReservations"
        v-model="reservationDetailsOpen"
        :reservation="viewingReservation"
        @edit="redirectToReservationModule"
        @cancel="redirectToReservationModule"
      />

      <GuestApiDetailsDialog
        v-if="canViewGuests"
        v-model="guestDetailsOpen"
        :guest="viewingGuest"
        @edit="redirectToGuestModule"
        @new-reservation="redirectToNewReservationForGuest"
        @inspect-reservation="openReservationFromGuest"
      />
    </template>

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
import ReservationApiDetailsDialog from '@/components/reservations/ReservationApiDetailsDialog.vue'
import GuestApiDetailsDialog from '@/components/guests/GuestApiDetailsDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import {
  useReportsApi,
  REPORT_CATEGORY_OPTIONS,
  REPORT_DATE_RANGE_PRESETS,
} from '@/composables/useReportsApi'
import {
  formatPaymentCurrency,
  formatPaymentCurrencyCompact,
  formatPaymentDate,
} from '@/composables/usePaymentsApi'
import { formatStayDate } from '@/composables/useReservationsApi'
import { formatGuestDisplayDate } from '@/composables/useGuestsApi'
import { getTodayManilaIsoDate } from '@/composables/useFrontDeskApi'
import { parseApiError } from '@/services/errorUtils'

const router = useRouter()
const { isDark } = useAppTheme()
const { can } = useAuth()

const {
  activeCategory,
  activeReport,
  isExporting,
  setActiveCategory,
  fetchReport,
  exportCategoryReport,
  cancelPendingReportRequest,
} = useReportsApi()

// Database-driven RBAC permissions
const canViewReports = computed(() => can('reports.view'))
const canExportReports = computed(() => can('reports.export'))
const canViewReservations = computed(() => can('reservations.view'))
const canViewGuests = computed(() => can('guests.view'))

// Asia/Manila ISO date helpers
function parseIsoParts(iso) {
  const [y, m, d] = String(iso || '').split('-').map(Number)
  if (!y || !m || !d) return null
  return { y, m, d }
}

function formatDateParts(y, m, d) {
  return `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`
}

function shiftIsoDays(iso, deltaDays) {
  const parts = parseIsoParts(iso)
  if (!parts) return iso
  const dt = new Date(Date.UTC(parts.y, parts.m - 1, parts.d + deltaDays))
  return formatDateParts(dt.getUTCFullYear(), dt.getUTCMonth() + 1, dt.getUTCDate())
}

function resolveManilaPresetBounds(presetKey, customFrom, customTo) {
  const todayIso = getTodayManilaIsoDate()
  const parts = parseIsoParts(todayIso)
  if (!parts) {
    return { date_from: '', date_to: '', label: 'Last 30 Days' }
  }

  switch (presetKey) {
    case 'today':
      return { date_from: todayIso, date_to: todayIso, label: 'Today' }

    case 'last_7_days':
      return { date_from: shiftIsoDays(todayIso, -6), date_to: todayIso, label: 'Last 7 Days' }

    case 'this_month':
      return {
        date_from: formatDateParts(parts.y, parts.m, 1),
        date_to: todayIso,
        label: 'This Month',
      }

    case 'last_month': {
      const firstOfPrev = new Date(Date.UTC(parts.y, parts.m - 2, 1))
      const lastOfPrev = new Date(Date.UTC(parts.y, parts.m - 1, 0))
      return {
        date_from: formatDateParts(
          firstOfPrev.getUTCFullYear(),
          firstOfPrev.getUTCMonth() + 1,
          firstOfPrev.getUTCDate()
        ),
        date_to: formatDateParts(
          lastOfPrev.getUTCFullYear(),
          lastOfPrev.getUTCMonth() + 1,
          lastOfPrev.getUTCDate()
        ),
        label: 'Last Month',
      }
    }

    case 'this_year':
      return {
        date_from: formatDateParts(parts.y, 1, 1),
        date_to: formatDateParts(parts.y, 12, 31),
        label: 'This Year',
      }

    case 'custom': {
      const start = customFrom || todayIso
      const end = customTo || start
      return {
        date_from: start,
        date_to: end,
        label: `${formatStayDate(start)} – ${formatStayDate(end)}`,
      }
    }

    case 'last_30_days':
    default:
      return { date_from: shiftIsoDays(todayIso, -29), date_to: todayIso, label: 'Last 30 Days' }
  }
}

const initialTodayIso = getTodayManilaIsoDate()
const selectedRangePreset = ref('last_30_days')
const customStartDate = ref(shiftIsoDays(initialTodayIso, -29))
const customEndDate = ref(initialTodayIso)

const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(15)

const exportErrorMessage = ref('')
const truncationNotice = ref('')
const snackbar = ref({ visible: false, text: '' })

let searchDebounceTimer = null
let isSwitchingCategory = false

function clearSearchTimer() {
  if (searchDebounceTimer !== null) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

const activeState = activeReport

const activeCategoryLabel = computed(
  () =>
    REPORT_CATEGORY_OPTIONS.find((opt) => opt.value === activeCategory.value)?.title ||
    'Reservations'
)

const customRangeError = computed(() => {
  if (selectedRangePreset.value !== 'custom') return ''
  if (!customStartDate.value || !customEndDate.value) {
    return 'Select both start and end dates.'
  }
  if (customStartDate.value > customEndDate.value) {
    return 'End date must be on or after start date.'
  }
  return ''
})

const dateBounds = computed(() =>
  resolveManilaPresetBounds(
    selectedRangePreset.value,
    customStartDate.value,
    customEndDate.value
  )
)

const activeDateRangeLabel = computed(() => {
  if (selectedRangePreset.value === 'custom') {
    return dateBounds.value.label
  }
  return (
    REPORT_DATE_RANGE_PRESETS.find((p) => p.key === selectedRangePreset.value)?.label ||
    'Last 30 Days'
  )
})

const resolvedPeriodDisplay = computed(() => {
  const mp = activeState.value.metaPeriod
  if (mp?.date_from && mp?.date_to) {
    return `${formatStayDate(mp.date_from)} – ${formatStayDate(mp.date_to)}`
  }
  return dateBounds.value.label
})

// Authoritative KPI summary cards strictly from backend summary ('—' when null)
const summaryCards = computed(() => {
  const s = activeState.value.summary
  const fmtInt = (v) => (s && v !== null && v !== undefined ? String(v) : '—')

  if (activeCategory.value === 'revenue') {
    return [
      {
        id: 'rep-rev-billed',
        title: 'Total Billed',
        value: s ? formatPaymentCurrencyCompact(s.total_billed) : '—',
        icon: 'mdi-cash-multiple',
      },
      {
        id: 'rep-rev-collected',
        title: 'Net Collected',
        value: s ? formatPaymentCurrencyCompact(s.net_collected) : '—',
        icon: 'mdi-check-decagram-outline',
      },
      {
        id: 'rep-rev-outstanding',
        title: 'Outstanding Balance',
        value: s ? formatPaymentCurrency(s.outstanding_balance) : '—',
        icon: 'mdi-clock-alert-outline',
      },
    ]
  }

  if (activeCategory.value === 'occupancy') {
    return [
      {
        id: 'rep-occ-rate',
        title: 'Occupancy Rate',
        value:
          s && s.occupancy_rate !== null && s.occupancy_rate !== undefined
            ? `${Math.round(Number(s.occupancy_rate))}%`
            : '—',
        icon: 'mdi-chart-donut',
      },
      {
        id: 'rep-occ-occupied',
        title: 'Occupied Rooms',
        value: fmtInt(s?.occupied),
        icon: 'mdi-account-key-outline',
      },
      {
        id: 'rep-occ-available',
        title: 'Available Rooms',
        value: fmtInt(s?.available),
        icon: 'mdi-bed-outline',
      },
      {
        id: 'rep-occ-maint',
        title: 'Under Maintenance',
        value: fmtInt(s?.maintenance),
        icon: 'mdi-tools',
      },
    ]
  }

  if (activeCategory.value === 'guests') {
    return [
      {
        id: 'rep-gst-total',
        title: 'Total Guests',
        value: fmtInt(s?.total_guests),
        icon: 'mdi-account-group-outline',
      },
      {
        id: 'rep-gst-new',
        title: 'New Guests',
        value: fmtInt(s?.new_guests),
        icon: 'mdi-account-plus-outline',
      },
      {
        id: 'rep-gst-returning',
        title: 'Returning Guests',
        value: fmtInt(s?.returning_guests),
        icon: 'mdi-account-star-outline',
      },
    ]
  }

  return [
    {
      id: 'rep-rsv-total',
      title: 'Total Reservations',
      value: fmtInt(s?.total),
      icon: 'mdi-calendar-multiple',
    },
    {
      id: 'rep-rsv-confirmed',
      title: 'Confirmed Reservations',
      value: fmtInt(s?.confirmed),
      icon: 'mdi-calendar-check-outline',
    },
    {
      id: 'rep-rsv-checked-in',
      title: 'Checked-In Reservations',
      value: fmtInt(s?.checked_in),
      icon: 'mdi-door-open',
    },
    {
      id: 'rep-rsv-checked-out',
      title: 'Checked-Out Reservations',
      value: fmtInt(s?.checked_out),
      icon: 'mdi-exit-run',
    },
  ]
})

const activeChartMeta = computed(() => {
  switch (activeCategory.value) {
    case 'revenue':
      return {
        title: 'Revenue Trends (Net Collected)',
        type: 'bar',
        unit: 'PHP',
        isCurrency: true,
        isPercent: false,
      }
    case 'occupancy':
      return {
        title: 'Occupancy Trends',
        type: 'line',
        unit: '%',
        isCurrency: false,
        isPercent: true,
      }
    case 'guests':
      return {
        title: 'Guest Activity Trends',
        type: 'bar',
        unit: 'guests',
        isCurrency: false,
        isPercent: false,
      }
    default:
      return {
        title: 'Reservation Trends',
        type: 'bar',
        unit: 'reservations',
        isCurrency: false,
        isPercent: false,
      }
  }
})

const activeBreakdownMeta = computed(() => {
  switch (activeCategory.value) {
    case 'revenue':
      return { title: 'Collected by Method' }
    case 'occupancy':
      return { title: 'Physical Room Status' }
    case 'guests':
      return { title: 'Guest Classification' }
    default:
      return { title: 'Status Distribution' }
  }
})

const BREAKDOWN_COLOR_MAP = {
  confirmed: { color: '#142247', darkColor: '#6CA6DF' },
  checked_in: { color: '#2B6CB0', darkColor: '#7FA9E0' },
  checked_out: { color: '#C89340', darkColor: '#E5B45C' },
  pending: { color: '#D97706', darkColor: '#E5A854' },
  cancelled: { color: '#C53030', darkColor: '#E57373' },
  no_show: { color: '#64748B', darkColor: '#78869F' },
  card: { color: '#142247', darkColor: '#6CA6DF' },
  cash: { color: '#2E7D32', darkColor: '#5CC18A' },
  online: { color: '#C89340', darkColor: '#E5B45C' },
  occupied: { color: '#C89340', darkColor: '#E5B45C' },
  available: { color: '#142247', darkColor: '#5CC18A' },
  cleaning: { color: '#2B6CB0', darkColor: '#6CA6DF' },
  maintenance: { color: '#D97706', darkColor: '#E5A854' },
  returning: { color: '#C89340', darkColor: '#E5B45C' },
  new: { color: '#142247', darkColor: '#6CA6DF' },
  regular: { color: '#2B6CB0', darkColor: '#7FA9E0' },
}

const occupancyGaugeValue = computed(() => {
  const rate = Number(activeState.value.summary?.occupancy_rate)
  return Number.isFinite(rate) ? Math.min(100, Math.max(0, rate)) : 0
})

const breakdownItems = computed(() => {
  const raw = Array.isArray(activeState.value.breakdown) ? activeState.value.breakdown : []
  if (raw.length === 0) return []

  const isRevenue = activeCategory.value === 'revenue'
  const denominator = isRevenue
    ? raw.reduce((sum, item) => sum + Math.max(0, Number(item.amount) || 0), 0)
    : activeCategory.value === 'occupancy'
      ? Number(activeState.value.summary?.operational_total) || 0
      : raw.reduce((sum, item) => sum + Math.max(0, Number(item.count) || 0), 0)

  return raw.map((item) => {
    const palette = BREAKDOWN_COLOR_MAP[item.key] || { color: '#142247', darkColor: '#63B3ED' }
    const numericVal = isRevenue ? Math.max(0, Number(item.amount) || 0) : Number(item.count) || 0
    const percent =
      denominator > 0 ? Math.min(100, Math.round((numericVal / denominator) * 100)) : 0

    return {
      key: item.key || item.label,
      label: item.label || item.key,
      displayValue: isRevenue
        ? formatPaymentCurrencyCompact(item.amount)
        : String(item.count ?? 0),
      percent,
      color: palette.color,
      darkColor: palette.darkColor,
    }
  })
})

const activeTableTitle = computed(() => {
  switch (activeCategory.value) {
    case 'revenue':
      return 'Payment Transactions'
    case 'occupancy':
      return 'Physical Room Occupancy'
    case 'guests':
      return 'Guest Activity'
    default:
      return 'Reservation Records'
  }
})

const activeSearchPlaceholder = computed(() => {
  switch (activeCategory.value) {
    case 'revenue':
      return 'Search payment code, reservation, or guest...'
    case 'occupancy':
      return 'Search room number, type, or status...'
    case 'guests':
      return 'Search guest name, email, or phone...'
    default:
      return 'Search reservation code, guest, or room type...'
  }
})

const activeColumns = computed(() => {
  switch (activeCategory.value) {
    case 'revenue':
      return [
        { key: 'payment_code', label: 'Payment Code' },
        { key: 'reservation_code', label: 'Reservation Code' },
        { key: 'guest_name', label: 'Guest Name' },
        { key: 'transaction_type', label: 'Type' },
        { key: 'amount', label: 'Amount' },
        { key: 'method', label: 'Payment Method' },
        { key: 'status', label: 'Status' },
        { key: 'paid_at', label: 'Payment Date' },
      ]
    case 'occupancy':
      return [
        { key: 'room_number', label: 'Room Number' },
        { key: 'room_type', label: 'Room Type' },
        { key: 'status', label: 'Room Status' },
        { key: 'current_reservation', label: 'Current Reservation' },
      ]
    case 'guests':
      return [
        { key: 'full_name', label: 'Guest Name' },
        { key: 'contact', label: 'Contact Information' },
        { key: 'total_reservations', label: 'Total Reservations' },
        { key: 'last_stay_date', label: 'Last Stay' },
        { key: 'classification', label: 'Classification' },
      ]
    default:
      return [
        { key: 'reservation_code', label: 'Reservation Code' },
        { key: 'guest_name', label: 'Guest Name' },
        { key: 'room_type', label: 'Room Type' },
        { key: 'check_in_date', label: 'Check-in Date' },
        { key: 'check_out_date', label: 'Check-out Date' },
        { key: 'status', label: 'Reservation Status' },
      ]
  }
})

const paginationRangeText = computed(() => {
  const m = activeState.value.meta
  if (!m.total) return '0'
  const from = m.from || (currentPage.value - 1) * itemsPerPage.value + 1
  const to = m.to || Math.min(currentPage.value * itemsPerPage.value, m.total)
  return `${from}–${to}`
})

// Chart Geometry Helpers
const hasChartActivity = computed(() => {
  const s = activeState.value.series || []
  return s.length > 0 && s.some((pt) => Number(pt.value) > 0)
})

function formatChartTooltipValue(val) {
  if (activeChartMeta.value.isCurrency) return formatPaymentCurrencyCompact(val)
  if (activeChartMeta.value.isPercent) return `${val}%`
  return `${val} ${activeChartMeta.value.unit || ''}`.trim()
}

const barChartGeometry = computed(() => {
  const series = activeState.value.series || []
  const maxRaw = Math.max(1, ...series.map((s) => Math.max(0, Number(s.value) || 0)))
  const chartLeft = 64
  const chartRight = 572
  const chartBottom = 152
  const chartHeight = 128

  const count = Math.max(1, series.length)
  const slotWidth = (chartRight - chartLeft) / count
  const barWidth = Math.min(34, Math.max(14, slotWidth * 0.48))

  const bars = series.map((pt, idx) => {
    const val = Math.max(0, Number(pt.value) || 0)
    const ratio = val / maxRaw
    const h = val > 0 ? Math.max(6, Math.round(ratio * chartHeight)) : 3
    const x = chartLeft + idx * slotWidth + (slotWidth - barWidth) / 2
    const y = chartBottom - h
    return {
      ...pt,
      value: Number(pt.value) || 0,
      x,
      y,
      width: barWidth,
      height: h,
    }
  })

  const fmtTick = (v) =>
    activeChartMeta.value.isCurrency
      ? formatPaymentCurrencyCompact(Math.round(v))
      : String(Math.round(v))

  const yTicks = [
    { y: 24, label: fmtTick(maxRaw) },
    { y: 68, label: fmtTick(maxRaw * 0.66) },
    { y: 112, label: fmtTick(maxRaw * 0.33) },
    { y: 156, label: fmtTick(0) },
  ]

  return { bars, yTicks }
})

const lineChartGeometry = computed(() => {
  const series = activeState.value.series || []
  if (series.length === 0) return { points: [], polyline: '', areaPath: '' }

  const left = 64
  const right = 560
  const bottom = 152
  const height = 128
  const step = series.length > 1 ? (right - left) / (series.length - 1) : 0

  const points = series.map((pt, idx) => {
    const val = Math.min(100, Math.max(0, Number(pt.value) || 0))
    const x = series.length === 1 ? (left + right) / 2 : left + idx * step
    const y = bottom - (val / 100) * height
    return { ...pt, value: val, x, y }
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

// Row Formatting Helpers
function summarizeReservationRoomTypes(row) {
  const lines = Array.isArray(row?.reservation_rooms)
    ? row.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
  if (lines.length === 0) return '—'
  const names = [...new Set(lines.map((l) => l.room_type?.name).filter(Boolean))]
  if (names.length === 0) return `${lines.length} ${lines.length === 1 ? 'Room' : 'Rooms'}`
  if (names.length === 1) return lines.length > 1 ? `${names[0]} ×${lines.length}` : names[0]
  return `${names[0]} +${names.length - 1}`
}

function formatLedgerAmount(payment) {
  const base = formatPaymentCurrency(payment?.amount)
  return payment?.transaction_type === 'refund' ? `-${base}` : base
}

// Data Loading
function buildReportQueryParams() {
  const params = {
    date_from: dateBounds.value.date_from,
    date_to: dateBounds.value.date_to,
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  const trimmed = String(searchQuery.value || '').trim()
  if (trimmed) {
    params.search = trimmed
  }
  return params
}

async function loadActiveReport() {
  if (!canViewReports.value || customRangeError.value) return
  clearSearchTimer()
  await fetchReport(activeCategory.value, buildReportQueryParams())
}

function selectCategory(category) {
  if (activeCategory.value === category) return
  clearSearchTimer()
  isSwitchingCategory = true
  setActiveCategory(category)
  searchQuery.value = ''
  currentPage.value = 1
  exportErrorMessage.value = ''
  truncationNotice.value = ''
  isSwitchingCategory = false
  loadActiveReport()
}

function selectDatePreset(key) {
  selectedRangePreset.value = key
  currentPage.value = 1
  exportErrorMessage.value = ''
  truncationNotice.value = ''
  if (key !== 'custom' || !customRangeError.value) {
    loadActiveReport()
  }
}

function handleCustomDateChange() {
  currentPage.value = 1
  exportErrorMessage.value = ''
  truncationNotice.value = ''
  if (!customRangeError.value) {
    loadActiveReport()
  }
}

function handlePerPageChange(nextPerPage) {
  clearSearchTimer()
  itemsPerPage.value = nextPerPage
  currentPage.value = 1
  loadActiveReport()
}

function handlePageChange(nextPage) {
  clearSearchTimer()
  currentPage.value = nextPage
  loadActiveReport()
}

watch(
  searchQuery,
  () => {
    if (isSwitchingCategory) return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      currentPage.value = 1
      loadActiveReport()
    }, 300)
  },
  { flush: 'sync' }
)

onMounted(async () => {
  if (canViewReports.value) {
    await loadActiveReport()
  }
})

onBeforeUnmount(() => {
  clearSearchTimer()
  cancelPendingReportRequest()
})

// ============================================================================
// Full-Dataset Export Helpers (CSV & Print/PDF from Backend Export Endpoint)
// ============================================================================
function escapeCsvCell(value) {
  const str = String(value ?? '')
  if (/[",\r\n]/.test(str)) {
    return `"${str.replace(/"/g, '""')}"`
  }
  return str
}

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
}

function buildSafeFilename(category, dateFrom, dateTo) {
  const clean = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9_-]/g, '')
  const cat = clean(category) || 'report'
  const from = clean(dateFrom) || 'start'
  const to = clean(dateTo) || 'end'
  return `resotel-${cat}-report-${from}-to-${to}.csv`
}

function buildExportSummaryRows(category, summary) {
  if (!summary) return []
  if (category === 'revenue') {
    return [
      { title: 'Total Billed', value: formatPaymentCurrency(summary.total_billed) },
      { title: 'Total Collected', value: formatPaymentCurrency(summary.total_collected) },
      { title: 'Total Refunded', value: formatPaymentCurrency(summary.total_refunded) },
      { title: 'Net Collected', value: formatPaymentCurrency(summary.net_collected) },
      { title: 'Outstanding Balance', value: formatPaymentCurrency(summary.outstanding_balance) },
    ]
  }
  if (category === 'occupancy') {
    return [
      { title: 'Occupancy Rate', value: `${Math.round(Number(summary.occupancy_rate || 0))}%` },
      { title: 'Operational Rooms', value: String(summary.operational_total ?? 0) },
      { title: 'Occupied', value: String(summary.occupied ?? 0) },
      { title: 'Available', value: String(summary.available ?? 0) },
      { title: 'Cleaning', value: String(summary.cleaning ?? 0) },
      { title: 'Maintenance', value: String(summary.maintenance ?? 0) },
    ]
  }
  if (category === 'guests') {
    return [
      { title: 'Total Guests', value: String(summary.total_guests ?? 0) },
      { title: 'New Guests', value: String(summary.new_guests ?? 0) },
      { title: 'Returning Guests', value: String(summary.returning_guests ?? 0) },
    ]
  }
  return [
    { title: 'Total Reservations', value: String(summary.total ?? 0) },
    { title: 'Confirmed', value: String(summary.confirmed ?? 0) },
    { title: 'Checked In', value: String(summary.checked_in ?? 0) },
    { title: 'Checked Out', value: String(summary.checked_out ?? 0) },
    { title: 'Pending', value: String(summary.pending ?? 0) },
    { title: 'Cancelled', value: String(summary.cancelled ?? 0) },
  ]
}

function mapExportRows(category, rows) {
  const list = Array.isArray(rows) ? rows : []

  if (category === 'revenue') {
    return list.map((row) => ({
      payment_code: row.payment_code || '',
      reservation_code: row.reservation?.reservation_code || '—',
      guest_name: row.guest?.full_name || '—',
      transaction_type: row.transaction_type_label || row.transaction_type || '',
      amount: formatLedgerAmount(row),
      method: row.method_label || row.method || '',
      status: row.status_label || row.status || '',
      paid_at: formatPaymentDate(row.paid_at),
    }))
  }

  if (category === 'occupancy') {
    return list.map((row) => ({
      room_number: `Room ${row.room_number}`,
      room_type: row.room_type?.name || '—',
      status: row.status_label || row.status || '',
      current_reservation: row.current_reservation
        ? `${row.current_reservation.reservation_code}${row.current_reservation.guest_name ? ` (${row.current_reservation.guest_name})` : ''}`
        : '—',
    }))
  }

  if (category === 'guests') {
    return list.map((row) => ({
      full_name: row.full_name || '',
      contact: [row.email, row.phone].filter(Boolean).join(' • ') || '—',
      total_reservations: String(row.total_reservations ?? row.primary_reservations_count ?? 0),
      last_stay_date: formatGuestDisplayDate(row.last_stay_date),
      classification: row.classification_label || row.classification || 'Regular',
    }))
  }

  return list.map((row) => ({
    reservation_code: row.reservation_code || '',
    guest_name: row.primary_guest?.full_name || `Guest #${row.primary_guest_id ?? '—'}`,
    room_type: summarizeReservationRoomTypes(row),
    check_in_date: formatStayDate(row.check_in_date),
    check_out_date: formatStayDate(row.check_out_date),
    status: row.status_label || row.status || '',
  }))
}

function buildCsvDocument({ title, periodLabel, summaryRows, columns, rows, exportMeta }) {
  const lines = []
  lines.push(escapeCsvCell(`Resotel — ${title}`))
  lines.push(`${escapeCsvCell('Date Range')},${escapeCsvCell(periodLabel)}`)
  lines.push(`${escapeCsvCell('Exported At')},${escapeCsvCell(new Date().toLocaleString('en-US', { timeZone: 'Asia/Manila' }))}`)
  if (exportMeta?.truncated) {
    lines.push(
      `${escapeCsvCell('Notice')},${escapeCsvCell(
        `Export truncated to ${exportMeta.exported_count} of ${exportMeta.total_matching} matching records (maximum ${exportMeta.max_rows} rows).`
      )}`
    )
  }
  lines.push('')

  lines.push(`${escapeCsvCell('Metric')},${escapeCsvCell('Value')}`)
  for (const card of summaryRows) {
    lines.push(`${escapeCsvCell(card.title)},${escapeCsvCell(card.value)}`)
  }
  lines.push('')

  lines.push(columns.map((c) => escapeCsvCell(c.label)).join(','))
  for (const row of rows) {
    lines.push(columns.map((c) => escapeCsvCell(row[c.key])).join(','))
  }

  return `\uFEFF${lines.join('\r\n')}`
}

function buildPrintableHtmlDocument({ title, periodLabel, summaryRows, columns, rows, exportMeta }) {
  const summaryHtml = summaryRows
    .map(
      (c) => `
      <div class="kpi">
        <div class="kpi-label">${escapeHtml(c.title)}</div>
        <div class="kpi-val">${escapeHtml(c.value)}</div>
      </div>`
    )
    .join('')

  const truncationHtml = exportMeta?.truncated
    ? `<div class="truncation-banner">Notice: Export contains the first ${escapeHtml(exportMeta.exported_count)} of ${escapeHtml(exportMeta.total_matching)} matching records (backend export limit: ${escapeHtml(exportMeta.max_rows)} rows).</div>`
    : ''

  const headersHtml = columns.map((c) => `<th>${escapeHtml(c.label)}</th>`).join('')
  const rowsHtml =
    rows.length > 0
      ? rows
          .map(
            (r) =>
              `<tr>${columns.map((c) => `<td>${escapeHtml(r[c.key])}</td>`).join('')}</tr>`
          )
          .join('')
      : `<tr><td colspan="${columns.length}" style="text-align:center;color:#64748b;padding:20px;">No records found for this period.</td></tr>`

  return `<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <title>Resotel — ${escapeHtml(title)}</title>
  <style>
    body { font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; color: #142247; margin: 28px; }
    .brand { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #EFBF04; padding-bottom: 12px; margin-bottom: 16px; }
    .brand h1 { font-size: 20px; margin: 0 0 4px 0; color: #142247; }
    .meta { font-size: 12px; color: #475569; }
    .truncation-banner { background: #fffbeb; border: 1px solid #f59e0b; color: #92400e; border-radius: 6px; padding: 8px 12px; font-size: 12px; margin-bottom: 16px; }
    .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 20px; }
    .kpi { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; background: #f8fafc; }
    .kpi-label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 4px; }
    .kpi-val { font-size: 18px; font-weight: 700; color: #142247; font-variant-numeric: tabular-nums; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: 0.04em; background: #142247; color: #ffffff; padding: 8px 10px; }
    td { border-bottom: 1px solid #e2e8f0; padding: 8px 10px; font-variant-numeric: tabular-nums; }
    tr:nth-child(even) td { background: #f8fafc; }
  </style>
</head>
<body>
  <div class="brand">
    <div>
      <h1>Resotel — ${escapeHtml(title)}</h1>
      <div class="meta">Period: ${escapeHtml(periodLabel)}</div>
    </div>
    <div class="meta">Generated: ${escapeHtml(new Date().toLocaleString('en-US', { timeZone: 'Asia/Manila' }))} (Asia/Manila)</div>
  </div>
  ${truncationHtml}
  <div class="kpis">${summaryHtml}</div>
  <table>
    <thead><tr>${headersHtml}</tr></thead>
    <tbody>${rowsHtml}</tbody>
  </table>
</body>
</html>`
}

async function fetchFullExportDataset() {
  exportErrorMessage.value = ''
  truncationNotice.value = ''

  const params = {
    date_from: dateBounds.value.date_from,
    date_to: dateBounds.value.date_to,
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) {
    params.search = trimmedSearch
  }

  const response = await exportCategoryReport(activeCategory.value, params)
  if (!response) return null

  if (response.export_meta?.truncated) {
    truncationNotice.value = `Export truncated: includes the first ${response.export_meta.exported_count} of ${response.export_meta.total_matching} matching records (backend limit: ${response.export_meta.max_rows} rows). Narrow the date range or search query for a complete export.`
  }

  return response
}

async function handleExportCsv() {
  if (!canExportReports.value || isExporting.value || customRangeError.value) return

  try {
    const response = await fetchFullExportDataset()
    if (!response) return

    const mp = response.meta_period || dateBounds.value
    const periodLabel = `${mp.date_from} to ${mp.date_to} (Asia/Manila)`
    const csv = buildCsvDocument({
      title: `${activeCategoryLabel.value} Report`,
      periodLabel,
      summaryRows: buildExportSummaryRows(response.category, response.summary),
      columns: activeColumns.value,
      rows: mapExportRows(response.category, response.data),
      exportMeta: response.export_meta,
    })

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = buildSafeFilename(response.category, mp.date_from, mp.date_to)
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)

    snackbar.value = {
      visible: true,
      text: response.export_meta?.truncated
        ? `${activeCategoryLabel.value} CSV exported (${response.export_meta.exported_count} of ${response.export_meta.total_matching} rows — truncated at limit).`
        : `${activeCategoryLabel.value} report exported as CSV (${response.export_meta?.exported_count ?? response.data.length} rows).`,
    }
  } catch (error) {
    exportErrorMessage.value = parseApiError(error, 'Unable to export CSV report.').message
  }
}

async function handleExportPdf() {
  if (!canExportReports.value || isExporting.value || customRangeError.value) return

  try {
    const response = await fetchFullExportDataset()
    if (!response) return

    const mp = response.meta_period || dateBounds.value
    const periodLabel = `${formatStayDate(mp.date_from)} – ${formatStayDate(mp.date_to)}`
    const html = buildPrintableHtmlDocument({
      title: `${activeCategoryLabel.value} Report`,
      periodLabel,
      summaryRows: buildExportSummaryRows(response.category, response.summary),
      columns: activeColumns.value,
      rows: mapExportRows(response.category, response.data),
      exportMeta: response.export_meta,
    })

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
      exportErrorMessage.value = 'Unable to open print preview for PDF export.'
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
      text: response.export_meta?.truncated
        ? `Print / Save as PDF opened (${response.export_meta.exported_count} of ${response.export_meta.total_matching} rows — truncated at limit).`
        : `Print / Save as PDF opened for ${activeCategoryLabel.value} report.`,
    }
  } catch (error) {
    exportErrorMessage.value = parseApiError(error, 'Unable to prepare printable report.').message
  }
}

// ============================================================================
// Read-Only Detail Dialog Handlers (Redirects edits to authoritative modules)
// ============================================================================
const reservationDetailsOpen = ref(false)
const viewingReservation = ref(null)

const guestDetailsOpen = ref(false)
const viewingGuest = ref(null)

function openReservationDetails(res) {
  if (!canViewReservations.value || !res) return
  viewingReservation.value = res
  reservationDetailsOpen.value = true
}

function openReservationDetailsById(summaryObj) {
  if (!canViewReservations.value || !summaryObj?.id) return
  viewingReservation.value = {
    id: summaryObj.id,
    reservation_code: summaryObj.reservation_code,
    status: summaryObj.status || 'confirmed',
    status_label: summaryObj.status_label,
    check_in_date: summaryObj.check_in_date,
    check_out_date: summaryObj.check_out_date,
  }
  reservationDetailsOpen.value = true
}

function openGuestDetails(guest) {
  if (!canViewGuests.value || !guest) return
  viewingGuest.value = guest
  guestDetailsOpen.value = true
}

function openReservationFromGuest(res) {
  guestDetailsOpen.value = false
  openReservationDetails(res)
}

function redirectToReservationModule(res) {
  reservationDetailsOpen.value = false
  if (!canViewReservations.value) return
  const code = res?.reservation_code
  router.push({
    path: '/reservations',
    query: code ? { search: code } : undefined,
  })
}

function redirectToGuestModule(guest) {
  guestDetailsOpen.value = false
  if (!canViewGuests.value) return
  const queryText = String(guest?.email || guest?.full_name || '').trim()
  router.push({
    path: '/guests',
    query: queryText ? { search: queryText } : undefined,
  })
}

function redirectToNewReservationForGuest(guest) {
  guestDetailsOpen.value = false
  if (!canViewReservations.value || !guest?.id) return
  router.push({
    path: '/reservations',
    query: { guest_id: String(guest.id) },
  })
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
