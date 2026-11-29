<template>
  <div>
    <!-- Page Header -->
    <PageHeader
      title="Reservations"
      subtitle="Manage guest bookings and reservation records."
      action-text="Add Reservation"
      @action="openCreateDialog"
    />

    <!-- Dynamic Summary Cards (Derived from reservation records) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in reservationSummaryStats"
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

    <!-- Main Reservations Workspace Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Compact Single Toolbar: Reservation Status Pills + Payment Filter + Search -->
      <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
        <!-- Reservation Status Filter Pills -->
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="st in statusFilterOptions"
            :key="st"
            size="small"
            :variant="selectedReservationStatus === st ? 'flat' : 'tonal'"
            :class="selectedReservationStatus === st ? 'btn-gold' : ''"
            class="text-none font-weight-semibold px-3"
            @click="handleStatusFilter(st)"
          >
            {{ st }}
            <span
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedReservationStatus === st ? 0.92 : 0.72 }"
            >
              ({{ getStatusCount(st) }})
            </span>
          </v-btn>
        </div>

        <!-- Payment Status Filter & Search -->
        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-select
            v-model="selectedPaymentStatus"
            :items="paymentFilterItems"
            density="compact"
            variant="outlined"
            hide-details
            style="min-width: 155px"
            @update:model-value="currentPage = 1"
          />

          <v-text-field
            v-model="searchQuery"
            placeholder="Search ID or guest name..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            style="min-width: 240px"
            @update:model-value="currentPage = 1"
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

      <!-- Sortable & Responsive Reservations Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th class="sortable-th" @click="toggleSort('id')">
              <span class="d-inline-flex align-center ga-1">
                Reservation ID
                <v-icon :icon="getSortIcon('id')" size="14" />
              </span>
            </th>
            <th class="sortable-th" @click="toggleSort('guestName')">
              <span class="d-inline-flex align-center ga-1">
                Guest Name
                <v-icon :icon="getSortIcon('guestName')" size="14" />
              </span>
            </th>
            <th>Room Type</th>
            <th class="sortable-th" @click="toggleSort('checkInDate')">
              <span class="d-inline-flex align-center ga-1">
                Check-in
                <v-icon :icon="getSortIcon('checkInDate')" size="14" />
              </span>
            </th>
            <th class="sortable-th" @click="toggleSort('checkOutDate')">
              <span class="d-inline-flex align-center ga-1">
                Check-out
                <v-icon :icon="getSortIcon('checkOutDate')" size="14" />
              </span>
            </th>
            <th class="sortable-th" @click="toggleSort('totalAmount')">
              <span class="d-inline-flex align-center ga-1">
                Total Amount
                <v-icon :icon="getSortIcon('totalAmount')" size="14" />
              </span>
            </th>
            <th>Payment Status</th>
            <th>Reservation Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="paginatedReservations.length > 0">
            <tr
              v-for="item in paginatedReservations"
              :key="item.id"
              class="table-hover-row"
            >
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                {{ item.id }}
              </td>

              <td class="font-weight-medium">
                {{ item.guestName }}
              </td>

              <td>
                <span>{{ item.roomType }}</span>
                <span
                  v-if="item.roomsCount && item.roomsCount > 1"
                  class="text-caption text-medium-emphasis ml-1 tabular-nums"
                >
                  (×{{ item.roomsCount }})
                </span>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ item.checkIn }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ item.checkOut }}
              </td>

              <td class="font-weight-semibold text-no-wrap tabular-nums">
                {{ item.amount }}
              </td>

              <td>
                <StatusChip :status="item.paymentStatus || 'Paid'" />
              </td>

              <td>
                <StatusChip :status="item.status" />
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  size="small"
                  variant="text"
                  color="primary"
                  class="text-none font-weight-semibold"
                  @click="openViewDialog(item)"
                >
                  View
                </v-btn>

                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click="openEditDialog(item)"
                >
                  Edit
                </v-btn>

                <!-- Contextual Overflow Action Menu -->
                <v-menu location="bottom end">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-dots-vertical"
                      variant="text"
                      size="small"
                      color="medium-emphasis"
                      aria-label="More actions"
                    />
                  </template>

                  <v-card min-width="190" class="resotel-card pa-1">
                    <v-list density="compact">
                      <v-list-item
                        prepend-icon="mdi-eye-outline"
                        title="View Details"
                        @click="openViewDialog(item)"
                      />
                      <v-list-item
                        prepend-icon="mdi-pencil-outline"
                        title="Edit Reservation"
                        @click="openEditDialog(item)"
                      />
                      <v-divider class="my-1" />
                      <div class="text-caption font-weight-semibold px-3 py-1 text-medium-emphasis">
                        Update Status
                      </div>
                      <v-list-item
                        v-for="st in RESERVATION_STATUSES"
                        :key="st"
                        :disabled="item.status === st"
                        :title="st"
                        :base-color="st === 'Cancelled' ? 'error' : undefined"
                        @click="promptStatusChange(item, st)"
                      >
                        <template #append>
                          <v-icon
                            v-if="item.status === st"
                            icon="mdi-check"
                            size="16"
                            color="secondary"
                          />
                        </template>
                      </v-list-item>
                    </v-list>
                  </v-card>
                </v-menu>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-calendar-search-outline" size="26" class="mb-2 d-block mx-auto" />
              No reservations match your search or filter criteria.
              <div class="mt-2">
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none"
                  @click="resetFilters"
                >
                  Reset Filters
                </v-btn>
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Compact Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis tabular-nums">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ sortedReservations.length }}</span>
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
            density="comfortable"
            active-color="secondary"
            size="small"
          />
        </div>
      </div>
    </v-card>

    <!-- Create / Edit Reservation Dialog -->
    <ReservationFormDialog
      v-model="formDialog"
      :editing-reservation="editingReservation"
      @saved="handleReservationSaved"
    />

    <!-- Reservation Details Preview Dialog -->
    <ReservationDetailsDialog
      v-model="detailsDialog"
      :reservation="viewingReservation"
      @edit="switchFromViewToEdit"
    />

    <!-- Confirmation Dialog for Important Status Changes -->
    <v-dialog v-model="confirmStatusDialog" max-width="440" persistent>
      <v-card v-if="pendingStatusChange" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar
            :color="pendingStatusChange.nextStatus === 'Cancelled' ? 'error' : 'warning'"
            variant="tonal"
            size="40"
          >
            <v-icon icon="mdi-alert-circle-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Confirm Status Update
            </h3>
            <span class="text-caption text-medium-emphasis tabular-nums">
              {{ pendingStatusChange.reservation.id }} • {{ pendingStatusChange.reservation.guestName }}
            </span>
          </div>
        </div>

        <p class="text-body-2 text-medium-emphasis mb-4">
          Are you sure you want to update this reservation from
          <strong>{{ pendingStatusChange.reservation.status }}</strong> to
          <strong>{{ pendingStatusChange.nextStatus }}</strong>?
        </p>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="cancelStatusChange">
            Cancel
          </v-btn>
          <v-btn
            :color="pendingStatusChange.nextStatus === 'Cancelled' ? 'error' : 'secondary'"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            @click="confirmStatusChange"
          >
            Confirm
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      color="primary"
      location="bottom end"
      timeout="3000"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-check-circle" color="#D5AD52" size="20" />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          color="secondary"
          class="text-none"
          @click="snackbar.show = false"
        >
          Dismiss
        </v-btn>
      </template>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import ReservationFormDialog from '@/components/reservations/ReservationFormDialog.vue'
import ReservationDetailsDialog from '@/components/reservations/ReservationDetailsDialog.vue'
import {
  useReservationsManagement,
  RESERVATION_STATUSES,
  PAYMENT_STATUSES,
} from '@/composables/useReservationsManagement'
import { useAppTheme } from '@/composables/useAppTheme'

const { isDark } = useAppTheme()
const {
  reservations,
  reservationSummaryStats,
  updateReservationStatus,
} = useReservationsManagement()

// Filters & Search
const statusFilterOptions = ['All', ...RESERVATION_STATUSES]
const paymentFilterItems = ['All Payments', ...PAYMENT_STATUSES]

const selectedReservationStatus = ref('All')
const selectedPaymentStatus = ref('All Payments')
const searchQuery = ref('')

// Sorting
const sortKey = ref('id')
const sortOrder = ref('desc')

// Pagination
const currentPage = ref(1)
const itemsPerPage = ref(8)

const hasActiveFilters = computed(
  () =>
    selectedReservationStatus.value !== 'All' ||
    selectedPaymentStatus.value !== 'All Payments' ||
    !!(searchQuery.value && searchQuery.value.trim())
)

function getStatusCount(status) {
  if (status === 'All') return reservations.value.length
  return reservations.value.filter((r) => r.status === status).length
}

function handleStatusFilter(status) {
  selectedReservationStatus.value = status
  currentPage.value = 1
}

function resetFilters() {
  selectedReservationStatus.value = 'All'
  selectedPaymentStatus.value = 'All Payments'
  searchQuery.value = ''
  currentPage.value = 1
}

function toggleSort(key) {
  if (sortKey.value === key) {
    sortOrder.value = sortOrder.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = key
    sortOrder.value = 'asc'
  }
}

function getSortIcon(key) {
  if (sortKey.value !== key) return 'mdi-unfold-more-horizontal'
  return sortOrder.value === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down'
}

const filteredReservations = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  const payFilter =
    selectedPaymentStatus.value === 'All Payments'
      ? null
      : selectedPaymentStatus.value

  return reservations.value.filter((res) => {
    if (
      selectedReservationStatus.value !== 'All' &&
      res.status !== selectedReservationStatus.value
    ) {
      return false
    }

    const resPayStatus = res.paymentStatus || 'Paid'
    if (payFilter && resPayStatus !== payFilter) {
      return false
    }

    if (!q) return true

    return (
      res.id.toLowerCase().includes(q) ||
      res.guestName.toLowerCase().includes(q) ||
      (res.guestEmail || '').toLowerCase().includes(q) ||
      res.roomType.toLowerCase().includes(q)
    )
  })
})

const sortedReservations = computed(() => {
  const list = [...filteredReservations.value]
  const key = sortKey.value
  const dir = sortOrder.value === 'asc' ? 1 : -1

  return list.sort((a, b) => {
    if (key === 'totalAmount') {
      const numA = Number(a.totalAmount) || 0
      const numB = Number(b.totalAmount) || 0
      return (numA - numB) * dir
    }

    const valA = String(a[key] || '').toLowerCase()
    const valB = String(b[key] || '').toLowerCase()
    if (valA < valB) return -1 * dir
    if (valA > valB) return 1 * dir
    return 0
  })
})

const totalPages = computed(() =>
  Math.max(1, Math.ceil(sortedReservations.value.length / itemsPerPage.value))
)

const paginatedReservations = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  return sortedReservations.value.slice(start, start + itemsPerPage.value)
})

const paginationRangeText = computed(() => {
  const total = sortedReservations.value.length
  if (total === 0) return '0–0'
  const start = (currentPage.value - 1) * itemsPerPage.value + 1
  const end = Math.min(start + itemsPerPage.value - 1, total)
  return `${start}–${end}`
})

// Dialogs & Interactions
const formDialog = ref(false)
const editingReservation = ref(null)

const detailsDialog = ref(false)
const viewingReservation = ref(null)

const confirmStatusDialog = ref(false)
const pendingStatusChange = ref(null)

const snackbar = ref({
  show: false,
  message: '',
})

function showFeedback(message) {
  snackbar.value.message = message
  snackbar.value.show = true
}

function openCreateDialog() {
  editingReservation.value = null
  formDialog.value = true
}

function openEditDialog(reservation) {
  editingReservation.value = reservation
  formDialog.value = true
}

function openViewDialog(reservation) {
  viewingReservation.value = reservation
  detailsDialog.value = true
}

function switchFromViewToEdit(reservation) {
  detailsDialog.value = false
  openEditDialog(reservation)
}

function handleReservationSaved({ mode, reservation }) {
  if (mode === 'create') {
    showFeedback(`Reservation ${reservation.id} created for ${reservation.guestName}.`)
  } else {
    showFeedback(`Reservation ${reservation.id} updated.`)
  }
}

function promptStatusChange(reservation, nextStatus) {
  if (reservation.status === nextStatus) return

  if (
    nextStatus === 'Cancelled' ||
    nextStatus === 'Checked Out' ||
    reservation.status === 'Cancelled'
  ) {
    pendingStatusChange.value = { reservation, nextStatus }
    confirmStatusDialog.value = true
    return
  }

  updateReservationStatus(reservation.id, nextStatus)
  showFeedback(`Reservation ${reservation.id} marked ${nextStatus}.`)
}

function confirmStatusChange() {
  if (!pendingStatusChange.value) return
  const { reservation, nextStatus } = pendingStatusChange.value
  updateReservationStatus(reservation.id, nextStatus)
  showFeedback(`Reservation ${reservation.id} updated to ${nextStatus}.`)
  confirmStatusDialog.value = false
  pendingStatusChange.value = null
}

function cancelStatusChange() {
  confirmStatusDialog.value = false
  pendingStatusChange.value = null
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.sortable-th {
  cursor: pointer;
  user-select: none;
  transition: opacity 0.14s ease;
}

.sortable-th:hover {
  opacity: 1 !important;
}

.table-hover-row {
  transition: background-color 0.14s ease;
}

.table-hover-row:hover {
  background-color: rgba(213, 173, 82, 0.05);
}
</style>
