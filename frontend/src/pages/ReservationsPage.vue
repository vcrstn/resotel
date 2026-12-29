<template>
  <div>
    <!-- Page Header (Permission-Gated Add Reservation CTA) -->
    <PageHeader
      title="Reservations"
      :info="MODULE_INFO.reservations"
      :action-text="canCreateReservation ? 'Add Reservation' : ''"
      @action="openCreateDialog"
    />

    <!-- Global Summary Cards (Derived from backend Phase 3C.1 summary metadata) -->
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
      <!-- Compact Toolbar: Status Filter Pills + Payment Status Filter + Search -->
      <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
        <!-- Reservation Status Filter Pills (Global backend counts) -->
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="filter in statusFilterOptions"
            :key="filter.value"
            size="small"
            :variant="selectedReservationStatus === filter.value ? 'flat' : 'tonal'"
            :class="['filter-pill', selectedReservationStatus === filter.value ? 'btn-gold' : '']"
            class="text-none font-weight-semibold px-3"
            @click="selectReservationStatus(filter.value)"
          >
            {{ filter.title }}
            <span
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedReservationStatus === filter.value ? 0.92 : 0.72 }"
            >
              ({{ getStatusCount(filter.value) }})
            </span>
          </v-btn>
        </div>

        <!-- Payment Filter & Search -->
        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-select
            v-model="selectedPaymentStatus"
            :items="paymentFilterItems"
            item-title="title"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
            style="min-width: 155px"
            @update:model-value="handlePaymentFilterChange"
          />

          <v-text-field
            v-model="searchQuery"
            placeholder="Search code, guest name, email, or phone..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="reservation-search-field"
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
          <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadReservations">
            Retry
          </v-btn>
        </div>
      </v-alert>

      <!-- Loading Indicator -->
      <v-progress-linear
        v-if="isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Server-Paginated Reservations Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Reservation Code</th>
            <th>Guest Name</th>
            <th>Room Type</th>
            <th>Check-in</th>
            <th>Check-out</th>
            <th>Total Amount</th>
            <th>Payment Status</th>
            <th>Reservation Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="isLoading && reservations.length === 0">
            <tr>
              <td colspan="9" class="text-center py-8 text-medium-emphasis">
                Loading reservations...
              </td>
            </tr>
          </template>

          <template v-else-if="reservations.length > 0">
            <tr
              v-for="item in reservations"
              :key="item.id"
              class="clickable-row"
              tabindex="0"
              role="button"
              :aria-label="`View details for reservation ${item.reservation_code}`"
              @click="openViewDialog(item)"
              @keydown="onClickableRowKeydown($event, () => openViewDialog(item))"
            >
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <span class="clickable-row__title">
                  {{ item.reservation_code }}
                </span>
              </td>

              <td class="py-2">
                <div class="font-weight-medium">
                  {{ item.primary_guest?.full_name || `Guest #${item.primary_guest_id}` }}
                </div>
                <div class="text-caption text-medium-emphasis tabular-nums guest-id-sublabel">
                  #{{ item.primary_guest_id }}
                  <span v-if="item.guests_count"> • {{ item.guests_count }} {{ item.guests_count === 1 ? 'guest' : 'guests' }}</span>
                </div>
              </td>

              <td>
                <span>{{ summarizeRoomTypes(item) }}</span>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ formatStayDate(item.check_in_date) }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ formatStayDate(item.check_out_date) }}
              </td>

              <td class="font-weight-semibold text-no-wrap tabular-nums">
                {{ formatReservationCurrency(item.total_amount) }}
              </td>

              <td>
                <StatusChip
                  :status="item.payment_status || 'unpaid'"
                  :label="item.payment_status_label"
                />
              </td>

              <td>
                <StatusChip
                  :status="item.status"
                  :label="item.status_label"
                />
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  v-if="canUpdateReservation && canEditReservation(item)"
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click.stop="openEditDialog(item)"
                >
                  Edit
                </v-btn>
                <v-btn
                  v-else
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click.stop="openViewDialog(item)"
                >
                  View
                </v-btn>

                <!-- Contextual Overflow Action Menu (RBAC + Business-Rule Gated) -->
                <span
                  v-if="hasRowMenuActions(item)"
                  class="d-inline-block"
                  @click.stop
                >
                  <v-menu location="bottom end">
                    <template #activator="{ props }">
                      <v-btn
                        v-bind="props"
                        icon="mdi-dots-vertical"
                        variant="text"
                        size="small"
                        color="medium-emphasis"
                        aria-label="More reservation actions"
                      />
                    </template>

                    <v-card min-width="200" class="resotel-card pa-1">
                      <v-list density="compact">
                        <v-list-item
                          prepend-icon="mdi-eye-outline"
                          title="View Details"
                          @click="openViewDialog(item)"
                        />
                        <v-list-item
                          v-if="canUpdateReservation && canEditReservation(item)"
                          prepend-icon="mdi-pencil-outline"
                          title="Edit Reservation"
                          @click="openEditDialog(item)"
                        />
                        <v-list-item
                          v-if="canUpdateReservation && canConfirmReservation(item)"
                          prepend-icon="mdi-check-circle-outline"
                          title="Confirm Reservation"
                          :disabled="isSubmitting"
                          @click="handleConfirmReservation(item)"
                        />
                        <template v-if="canCancel && canCancelReservation(item)">
                          <v-divider class="my-1" />
                          <v-list-item
                            prepend-icon="mdi-cancel"
                            title="Cancel Reservation"
                            base-color="error"
                            @click="promptCancelReservation(item)"
                          />
                        </template>
                      </v-list>
                    </v-card>
                  </v-menu>
                </span>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-calendar-search-outline" size="28" class="mb-2 d-block mx-auto" />
              <template v-if="isTrueEmpty">
                <div class="font-weight-semibold text-high-emphasis mb-1">No reservations yet</div>
                <div class="text-caption mb-3">
                  Create your first reservation to begin tracking room bookings and stays.
                </div>
                <v-btn
                  v-if="canCreateReservation"
                  size="small"
                  class="btn-gold text-none px-4"
                  prepend-icon="mdi-plus"
                  @click="openCreateDialog"
                >
                  Add Reservation
                </v-btn>
              </template>
              <template v-else>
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
              </template>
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
          {{ meta.total === 1 ? 'reservation' : 'reservations' }}
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              v-model="itemsPerPage"
              :items="[5, 10, 15, 25]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 78px"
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
            @update:model-value="loadReservations"
          />
        </div>
      </div>
    </v-card>

    <!-- Create / Edit Reservation Dialog -->
    <ReservationApiFormDialog
      v-model="formDialog"
      :editing-reservation="editingReservation"
      :preselected-guest="preselectedGuest"
      @update:model-value="handleFormDialogToggle"
      @saved="handleReservationSaved"
    />

    <!-- Reservation Details Dialog -->
    <ReservationApiDetailsDialog
      v-model="detailsDialog"
      :reservation="viewingReservation"
      @edit="switchFromViewToEdit"
      @cancel="switchFromViewToCancel"
    />

    <!-- Dedicated Cancellation Dialog (POST /api/reservations/{id}/cancel) -->
    <v-dialog v-model="confirmCancelDialog" max-width="480" persistent>
      <v-card v-if="pendingCancelReservation" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="error" variant="tonal" size="40">
            <v-icon icon="mdi-cancel" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Cancel Reservation?
            </h3>
            <span class="text-caption text-medium-emphasis tabular-nums">
              {{ pendingCancelReservation.reservation_code }} •
              {{ pendingCancelReservation.primary_guest?.full_name || `Guest #${pendingCancelReservation.primary_guest_id}` }}
            </span>
          </div>
        </div>

        <v-alert
          v-if="cancelDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ cancelDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-3">
          Cancelling this reservation releases its reserved room inventory for
          <strong>{{ formatStayDate(pendingCancelReservation.check_in_date) }}</strong> –
          <strong>{{ formatStayDate(pendingCancelReservation.check_out_date) }}</strong>.
        </p>

        <div class="mb-4">
          <label class="field-label">Cancellation Reason (Optional)</label>
          <v-textarea
            v-model="cancelReason"
            placeholder="Guest requested cancellation, schedule change..."
            rows="2"
            maxlength="255"
            counter="255"
            density="compact"
            variant="outlined"
            hide-details="auto"
            :disabled="isSubmitting"
          />
        </div>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="closeCancelDialog">
            Keep Reservation
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            :loading="isSubmitting"
            :disabled="isSubmitting"
            @click="confirmCancellation"
          >
            Cancel Reservation
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      :color="snackbar.type === 'error' ? 'error' : 'primary'"
      location="bottom end"
      timeout="3800"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon
          :icon="snackbar.type === 'error' ? 'mdi-alert-circle' : 'mdi-check-circle'"
          :color="snackbar.type === 'error' ? 'white' : '#EFBF04'"
          size="20"
        />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          :color="snackbar.type === 'error' ? 'white' : 'secondary'"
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
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import ReservationApiFormDialog from '@/components/reservations/ReservationApiFormDialog.vue'
import ReservationApiDetailsDialog from '@/components/reservations/ReservationApiDetailsDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
import { useGuestsApi } from '@/composables/useGuestsApi'
import {
  useReservationsApi,
  RESERVATION_STATUS_OPTIONS,
  PAYMENT_STATUS_OPTIONS,
  formatStayDate,
  formatReservationCurrency,
  canEditReservation,
  canCancelReservation,
  canConfirmReservation,
} from '@/composables/useReservationsApi'
import { parseApiError } from '@/services/errorUtils'

const route = useRoute()
const router = useRouter()
const { isDark } = useAppTheme()
const { can } = useAuth()

const canCreateReservation = computed(() => can('reservations.create'))
const canUpdateReservation = computed(() => can('reservations.update'))
const canCancel = computed(() => can('reservations.cancel'))
const canViewGuests = computed(() => can('guests.view'))

const { fetchGuestDetails } = useGuestsApi()
const {
  reservations,
  summary,
  meta,
  reservationSummaryStats,
  isLoading,
  isSubmitting,
  loadError,
  fetchReservations,
  updateReservation,
  cancelReservation,
} = useReservationsApi()

// Status & Payment Filters, Search & Server Pagination
const statusFilterOptions = [{ title: 'All', value: 'all' }, ...RESERVATION_STATUS_OPTIONS]
const paymentFilterItems = [{ title: 'All Payments', value: 'all' }, ...PAYMENT_STATUS_OPTIONS]

const selectedReservationStatus = ref('all')
const selectedPaymentStatus = ref('all')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(10)

let searchDebounceTimer = null
let skipNextSearchWatch = false
let guestPreselectSeq = 0

const hasActiveFilters = computed(
  () =>
    selectedReservationStatus.value !== 'all' ||
    selectedPaymentStatus.value !== 'all' ||
    Boolean(searchQuery.value && searchQuery.value.trim())
)

const isTrueEmpty = computed(() => summary.value.total === 0 && !hasActiveFilters.value)

function getStatusCount(statusValue) {
  if (statusValue === 'all') return summary.value.total
  return Number(summary.value[statusValue]) || 0
}

const paginationRangeText = computed(() => {
  if (!meta.value.total || meta.value.total === 0) return '0–0'
  return `${meta.value.from}–${meta.value.to}`
})

function summarizeRoomTypes(reservation) {
  const rooms = Array.isArray(reservation?.reservation_rooms) ? reservation.reservation_rooms : []
  if (rooms.length === 0) return '—'

  const counts = new Map()
  for (const line of rooms) {
    const name = line?.room_type?.name || `Room Type #${line?.room_type_id ?? ''}`.trim()
    counts.set(name, (counts.get(name) || 0) + 1)
  }

  return Array.from(counts.entries())
    .map(([name, qty]) => (qty > 1 ? `${name} (×${qty})` : name))
    .join(', ')
}

function hasRowMenuActions(item) {
  return (
    (canUpdateReservation.value && canEditReservation(item)) ||
    (canUpdateReservation.value && canConfirmReservation(item)) ||
    (canCancel.value && canCancelReservation(item))
  )
}

function clearSearchDebounce() {
  if (searchDebounceTimer) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

async function loadReservations() {
  clearSearchDebounce()

  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  if (selectedReservationStatus.value !== 'all') {
    params.status = selectedReservationStatus.value
  }
  if (selectedPaymentStatus.value !== 'all') {
    params.payment_status = selectedPaymentStatus.value
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) {
    params.search = trimmedSearch
  }

  const res = await fetchReservations(params)
  if (res && currentPage.value > meta.value.last_page) {
    currentPage.value = meta.value.last_page
    await loadReservations()
  }
}

function selectReservationStatus(statusValue) {
  selectedReservationStatus.value = statusValue
  currentPage.value = 1
  loadReservations()
}

function handlePaymentFilterChange() {
  currentPage.value = 1
  loadReservations()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadReservations()
}

function resetFilters() {
  clearSearchDebounce()
  if (searchQuery.value !== '') {
    skipNextSearchWatch = true
  }
  selectedReservationStatus.value = 'all'
  selectedPaymentStatus.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
  loadReservations()
}

watch(searchQuery, () => {
  if (skipNextSearchWatch) {
    skipNextSearchWatch = false
    return
  }
  clearSearchDebounce()
  searchDebounceTimer = setTimeout(() => {
    searchDebounceTimer = null
    currentPage.value = 1
    loadReservations()
  }, 300)
})

// Route query consumption (`?search=...` from reservation history, `?guest_id=...` from Guests module)
async function consumeRouteQueryParams({ isInitialMount = false } = {}) {
  const rawSearch = typeof route.query.search === 'string' ? route.query.search.trim() : ''
  const rawGuestId = typeof route.query.guest_id === 'string' ? route.query.guest_id.trim() : ''

  const hasHandledParams =
    Object.prototype.hasOwnProperty.call(route.query, 'search') ||
    Object.prototype.hasOwnProperty.call(route.query, 'guest_id') ||
    Object.prototype.hasOwnProperty.call(route.query, 'new')

  if (hasHandledParams) {
    const cleanedQuery = { ...route.query }
    delete cleanedQuery.search
    delete cleanedQuery.guest_id
    delete cleanedQuery.new
    await router.replace({ query: cleanedQuery }).catch(() => {})
  }

  if (rawSearch) {
    clearSearchDebounce()
    if (searchQuery.value !== rawSearch) {
      skipNextSearchWatch = true
    }
    selectedReservationStatus.value = 'all'
    selectedPaymentStatus.value = 'all'
    searchQuery.value = rawSearch
    currentPage.value = 1
    await loadReservations()
    return
  }

  if (isInitialMount) {
    loadReservations()
  }

  if (rawGuestId) {
    const parsedGuestId = Number(rawGuestId)
    if (!Number.isInteger(parsedGuestId) || parsedGuestId <= 0) {
      showFeedback('Invalid guest ID in URL query.', 'error')
      return
    }
    if (!canCreateReservation.value) {
      showFeedback('You do not have permission to create reservations.', 'error')
      return
    }
    if (!canViewGuests.value) {
      showFeedback('Guest lookup requires guests.view permission.', 'error')
      return
    }

    const seq = ++guestPreselectSeq
    try {
      const guest = await fetchGuestDetails(parsedGuestId)
      if (seq !== guestPreselectSeq) return
      if (!guest?.id) {
        showFeedback(`Guest #${parsedGuestId} could not be found.`, 'error')
        return
      }
      editingReservation.value = null
      preselectedGuest.value = guest
      formDialog.value = true
    } catch (error) {
      if (seq !== guestPreselectSeq) return
      const parsed = parseApiError(error, `Unable to load guest #${parsedGuestId}.`)
      showFeedback(parsed.message, 'error')
    }
  }
}

onMounted(() => {
  consumeRouteQueryParams({ isInitialMount: true })
})

watch(
  () => [route.query.search, route.query.guest_id],
  ([nextSearch, nextGuestId]) => {
    if (nextSearch || nextGuestId) {
      consumeRouteQueryParams({ isInitialMount: false })
    }
  }
)

onBeforeUnmount(() => {
  clearSearchDebounce()
  guestPreselectSeq++
})

// Dialog State
const formDialog = ref(false)
const editingReservation = ref(null)
const preselectedGuest = ref(null)

const detailsDialog = ref(false)
const viewingReservation = ref(null)

const confirmCancelDialog = ref(false)
const pendingCancelReservation = ref(null)
const cancelReason = ref('')
const cancelDialogError = ref('')

// Feedback Snackbar
const snackbar = ref({
  show: false,
  message: '',
  type: 'success',
})

function showFeedback(message, type = 'success') {
  snackbar.value = { show: true, message, type }
}

function openCreateDialog() {
  if (!canCreateReservation.value) return
  editingReservation.value = null
  preselectedGuest.value = null
  formDialog.value = true
}

function openEditDialog(reservation) {
  if (!canUpdateReservation.value || !canEditReservation(reservation)) return
  preselectedGuest.value = null
  editingReservation.value = reservation
  formDialog.value = true
}

function handleFormDialogToggle(isOpen) {
  if (!isOpen) {
    preselectedGuest.value = null
  }
}

function openViewDialog(reservation) {
  viewingReservation.value = reservation
  detailsDialog.value = true
}

function switchFromViewToEdit(reservation) {
  detailsDialog.value = false
  openEditDialog(reservation)
}

function switchFromViewToCancel(reservation) {
  detailsDialog.value = false
  promptCancelReservation(reservation)
}

async function handleReservationSaved({ mode, reservation, message }) {
  const code = reservation?.reservation_code || 'Reservation'
  showFeedback(
    message ||
      (mode === 'create'
        ? `Reservation ${code} created.`
        : `Reservation ${code} updated.`)
  )
  await loadReservations()
  if (viewingReservation.value && reservation?.id && viewingReservation.value.id === reservation.id) {
    viewingReservation.value =
      reservations.value.find((item) => item.id === reservation.id) || reservation
  }
}

async function handleConfirmReservation(reservation) {
  if (!canUpdateReservation.value || !canConfirmReservation(reservation) || isSubmitting.value) {
    return
  }

  try {
    const res = await updateReservation(reservation.id, { status: 'confirmed' })
    showFeedback(res?.message || `Reservation ${reservation.reservation_code} confirmed.`)
    await loadReservations()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to confirm reservation.')
    showFeedback(parsed.message, 'error')
  }
}

function promptCancelReservation(reservation) {
  if (!canCancel.value || !canCancelReservation(reservation)) return
  pendingCancelReservation.value = reservation
  cancelReason.value = ''
  cancelDialogError.value = ''
  confirmCancelDialog.value = true
}

async function confirmCancellation() {
  if (!pendingCancelReservation.value || isSubmitting.value) return
  if (!canCancel.value || !canCancelReservation(pendingCancelReservation.value)) return
  cancelDialogError.value = ''

  try {
    const target = pendingCancelReservation.value
    const res = await cancelReservation(target.id, cancelReason.value)
    showFeedback(res?.message || `Reservation ${target.reservation_code} cancelled.`)
    confirmCancelDialog.value = false
    pendingCancelReservation.value = null
    cancelReason.value = ''
    await loadReservations()
    if (viewingReservation.value && viewingReservation.value.id === target.id) {
      viewingReservation.value =
        reservations.value.find((item) => item.id === target.id) || res?.data || viewingReservation.value
    }
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to cancel reservation.')
    cancelDialogError.value = parsed.message
  }
}

function closeCancelDialog() {
  if (isSubmitting.value) return
  confirmCancelDialog.value = false
  pendingCancelReservation.value = null
  cancelReason.value = ''
  cancelDialogError.value = ''
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.reservation-search-field {
  min-width: 260px;
}

@media (min-width: 600px) {
  .reservation-search-field {
    min-width: 290px;
  }
}

.guest-id-sublabel {
  font-size: 0.74rem;
  line-height: 1.25;
  margin-top: 2px;
}

.field-label {
  display: block;
  font-size: 0.76rem;
  font-weight: 500;
  opacity: 0.78;
  margin-bottom: 4px;
}
</style>
