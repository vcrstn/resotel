<template>
  <div>
    <!-- Page Header (Permission-Gated Record Payment CTA) -->
    <PageHeader
      title="Payments"
      :info="MODULE_INFO.payments"
      :action-text="canRecordPayment ? 'Record Payment' : ''"
      @action="openRecordDialog"
    />

    <!-- Backend Summary KPI Cards (Strictly from API summary metadata; '—' when unavailable) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in paymentSummaryCards"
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

    <!-- Main Payments Ledger Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Primary Toolbar: Method Filter Pills + Search -->
      <div class="d-flex flex-column flex-lg-row align-stretch align-lg-center justify-space-between ga-3 mb-3">
        <!-- Payment Method Filter Pills -->
        <div class="d-flex flex-wrap align-center ga-2">
          <v-btn
            v-for="tab in methodTabs"
            :key="tab.value"
            :class="['filter-pill', selectedMethod === tab.value ? 'btn-gold' : '']"
            :variant="selectedMethod === tab.value ? 'flat' : 'tonal'"
            size="small"
            class="text-none font-weight-semibold px-3"
            @click="selectMethod(tab.value)"
          >
            {{ tab.title }}
            <span
              v-if="getMethodCount(tab.value) !== null"
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedMethod === tab.value ? 0.92 : 0.72 }"
            >
              ({{ getMethodCount(tab.value) }})
            </span>
          </v-btn>
        </div>

        <!-- Search Input -->
        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search code, ref #, guest..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="payment-search-field"
          />
        </div>
      </div>

      <!-- Secondary Filter Row: Transaction Type, Record Status, Paid Date Range & Reset -->
      <div class="payment-filters-grid mb-3" :class="{ 'payment-filters-grid--with-reset': hasActiveFilters }">
        <div class="payment-filter-item">
          <label class="payment-filter-label" for="payments-filter-type">Transaction Type</label>
          <v-select
            id="payments-filter-type"
            v-model="selectedTransactionType"
            :items="transactionTypeFilterItems"
            item-title="title"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="handleImmediateFilterChange"
          />
        </div>

        <div class="payment-filter-item">
          <label class="payment-filter-label" for="payments-filter-status">Record Status</label>
          <v-select
            id="payments-filter-status"
            v-model="selectedStatus"
            :items="statusFilterItems"
            item-title="title"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="handleImmediateFilterChange"
          />
        </div>

        <div class="payment-filter-item">
          <label class="payment-filter-label" for="payments-filter-paid-from">Paid From</label>
          <v-text-field
            id="payments-filter-paid-from"
            v-model="paidFrom"
            type="date"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="tabular-nums"
            @update:model-value="handleImmediateFilterChange"
          />
        </div>

        <div class="payment-filter-item">
          <label class="payment-filter-label" for="payments-filter-paid-to">Paid To</label>
          <v-text-field
            id="payments-filter-paid-to"
            v-model="paidTo"
            type="date"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="tabular-nums"
            @update:model-value="handleImmediateFilterChange"
          />
        </div>

        <div v-if="hasActiveFilters" class="payment-filter-reset">
          <v-btn
            variant="text"
            color="secondary"
            size="small"
            class="text-none font-weight-semibold px-3 payment-reset-btn"
            @click="handleResetFilters"
          >
            Reset
          </v-btn>
        </div>
      </div>

      <!-- Active Scoped Query Chips (reservation_id / guest_id) -->
      <div
        v-if="scopedReservationId || scopedGuestId"
        class="d-flex flex-wrap align-center ga-2 mb-3"
      >
        <v-chip
          v-if="scopedReservationId"
          size="small"
          color="secondary"
          variant="tonal"
          closable
          class="font-weight-semibold tabular-nums"
          @click:close="clearScopedReservation"
        >
          Filtered by Reservation #{{ scopedReservationId }}
        </v-chip>

        <v-chip
          v-if="scopedGuestId"
          size="small"
          color="secondary"
          variant="tonal"
          closable
          class="font-weight-semibold tabular-nums"
          @click:close="clearScopedGuest"
        >
          Filtered by Guest #{{ scopedGuestId }}
        </v-chip>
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
          <v-btn
            size="x-small"
            variant="text"
            color="error"
            class="text-none"
            @click="loadPayments"
          >
            Retry
          </v-btn>
        </div>
      </v-alert>

      <!-- Loading Progress Bar -->
      <v-progress-linear
        v-if="isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Payments Ledger Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Code</th>
            <th>Reservation</th>
            <th>Type</th>
            <th class="text-right">Amount</th>
            <th>Method</th>
            <th>Status</th>
            <th>Paid At</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="isLoading && payments.length === 0">
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              Loading payment transactions...
            </td>
          </tr>

          <template v-else-if="payments.length > 0">
            <tr
              v-for="pay in payments"
              :key="pay.id"
              class="payment-row"
              @click="openDetailsDialog(pay)"
            >
              <td class="font-weight-semibold tabular-nums text-no-wrap">
                {{ pay.payment_code }}
              </td>

              <td class="text-no-wrap">
                <div class="font-weight-semibold tabular-nums">
                  {{ pay.reservation?.reservation_code || `#${pay.reservation_id}` }}
                </div>
                <div v-if="pay.guest?.full_name" class="text-caption text-medium-emphasis">
                  {{ pay.guest.full_name }}
                </div>
              </td>

              <td class="text-no-wrap">
                <v-chip
                  :color="pay.transaction_type === 'refund' ? 'secondary' : 'primary'"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold px-2"
                >
                  <v-icon
                    :icon="pay.transaction_type === 'refund' ? 'mdi-cash-refund' : 'mdi-cash-plus'"
                    size="12"
                    start
                  />
                  {{ pay.transaction_type_label || (pay.transaction_type === 'refund' ? 'Refund' : 'Payment') }}
                </v-chip>
              </td>

              <td
                class="text-right font-weight-semibold tabular-nums text-no-wrap"
                :class="getRowAmountClass(pay)"
              >
                {{ pay.transaction_type === 'refund' ? '-' : '' }}{{ formatPaymentCurrency(pay.amount) }}
              </td>

              <td class="text-no-wrap">
                <div class="font-weight-bold text-capitalize">
                  {{ pay.method_label || pay.method }}
                </div>
                <div
                  v-if="pay.reference_number"
                  class="d-inline-flex align-center ga-1 text-caption text-medium-emphasis tabular-nums"
                  @click.stop
                >
                  <v-tooltip location="top" :text="pay.reference_number">
                    <template #activator="{ props: tipProps }">
                      <span v-bind="tipProps" class="payment-ref-text">
                        {{ shortenPaymentReference(pay.reference_number) }}
                      </span>
                    </template>
                  </v-tooltip>

                  <v-btn
                    :icon="copiedPaymentId === pay.id ? 'mdi-check' : 'mdi-content-copy'"
                    variant="text"
                    density="compact"
                    size="x-small"
                    :color="copiedPaymentId === pay.id ? 'success' : 'medium-emphasis'"
                    class="payment-copy-btn"
                    :aria-label="`Copy full reference ${pay.reference_number}`"
                    title="Copy full reference"
                    @click="copyReference(pay)"
                  />
                </div>
              </td>

              <td>
                <StatusChip
                  :status="pay.status || 'completed'"
                  :label="pay.status_label"
                />
              </td>

              <td class="text-medium-emphasis tabular-nums text-no-wrap">
                <div>{{ formatPaymentDate(pay.paid_at) }}</div>
                <div class="text-caption">
                  {{ formatPaymentTimeOnly(pay.paid_at) }}
                </div>
              </td>

              <td class="text-right text-no-wrap" @click.stop>
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click="openDetailsDialog(pay)"
                >
                  Details
                </v-btn>

                <span v-if="hasRowActionMenu(pay)" class="d-inline-block">
                  <v-menu location="bottom end">
                    <template #activator="{ props: menuProps }">
                      <v-btn
                        v-bind="menuProps"
                        icon="mdi-dots-vertical"
                        variant="text"
                        size="small"
                        color="medium-emphasis"
                        aria-label="More payment actions"
                      />
                    </template>

                    <v-card min-width="190" class="resotel-card pa-1">
                      <v-list density="compact">
                        <v-list-item
                          prepend-icon="mdi-eye-outline"
                          title="View Details"
                          @click="openDetailsDialog(pay)"
                        />
                        <v-list-item
                          v-if="canRefund && canRefundPayment(pay)"
                          prepend-icon="mdi-cash-refund"
                          title="Issue Refund"
                          @click="openRefundDialog(pay)"
                        />
                        <template v-if="canVoid && canVoidPayment(pay)">
                          <v-divider class="my-1" />
                          <v-list-item
                            prepend-icon="mdi-cancel"
                            title="Void Transaction"
                            base-color="error"
                            @click="openVoidDialog(pay)"
                          />
                        </template>
                      </v-list>
                    </v-card>
                  </v-menu>
                </span>
                <span v-else class="action-menu-spacer d-inline-block" aria-hidden="true" />
              </td>
            </tr>
          </template>

          <tr v-else-if="loadError">
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon
                icon="mdi-alert-circle-outline"
                color="error"
                size="28"
                class="mb-2 d-block mx-auto"
              />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                Unable to load payment transactions
              </div>
              <div class="text-caption mb-3">{{ loadError }}</div>
              <v-btn
                size="small"
                variant="tonal"
                color="error"
                class="text-none font-weight-semibold px-4"
                @click="loadPayments"
              >
                Retry
              </v-btn>
            </td>
          </tr>

          <tr v-else>
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-credit-card-search-outline" size="28" class="mb-2 d-block mx-auto" />
              <template v-if="isTrueEmpty">
                <div class="font-weight-semibold text-high-emphasis mb-1">
                  No payment transactions yet
                </div>
                <div class="text-caption mb-3">
                  Record a guest payment to begin tracking hotel collections and reservation balances.
                </div>
                <v-btn
                  v-if="canRecordPayment"
                  size="small"
                  class="btn-gold text-none px-4"
                  prepend-icon="mdi-plus"
                  @click="openRecordDialog"
                >
                  Record Payment
                </v-btn>
              </template>
              <template v-else>
                <div>No payment records match your search or filter criteria.</div>
                <div class="mt-2">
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
          {{ meta.total === 1 ? 'transaction' : 'transactions' }}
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
              style="width: 96px"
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
            @update:model-value="loadPayments"
          />
        </div>
      </div>
    </v-card>

    <!-- Record Payment Dialog -->
    <RecordPaymentApiDialog
      v-if="canRecordPayment"
      v-model="recordDialogOpen"
      :preselected-reservation-id="scopedReservationId"
      @recorded="handlePaymentRecorded"
    />

    <!-- Payment Details Dialog -->
    <PaymentApiDetailsDialog
      v-model="detailsDialogOpen"
      :payment="selectedPayment"
      @refund="handleOpenRefundFromDetails"
      @void="handleOpenVoidFromDetails"
    />

    <!-- Refund Payment Dialog (Admin / Manager via payments.refund) -->
    <RefundPaymentApiDialog
      v-if="canRefund"
      v-model="refundDialogOpen"
      :payment="actionPayment"
      @refunded="handlePaymentRefunded"
    />

    <!-- Void Payment Dialog (Admin / Manager via payments.void) -->
    <VoidPaymentApiDialog
      v-if="canVoid"
      v-model="voidDialogOpen"
      :payment="actionPayment"
      @voided="handlePaymentVoided"
    />

    <!-- Confirmation Snackbar -->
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
import { useRoute, useRouter } from 'vue-router'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import RecordPaymentApiDialog from '@/components/payments/RecordPaymentApiDialog.vue'
import PaymentApiDetailsDialog from '@/components/payments/PaymentApiDetailsDialog.vue'
import RefundPaymentApiDialog from '@/components/payments/RefundPaymentApiDialog.vue'
import VoidPaymentApiDialog from '@/components/payments/VoidPaymentApiDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  usePaymentsApi,
  PAYMENT_TRANSACTION_TYPE_OPTIONS,
  PAYMENT_RECORD_STATUS_OPTIONS,
  formatPaymentCurrency,
  formatPaymentCurrencyCompact,
  formatPaymentDate,
  canRefundPayment,
  canVoidPayment,
} from '@/composables/usePaymentsApi'

const route = useRoute()
const router = useRouter()
const { can } = useAuth()
const { isDark } = useAppTheme()

const {
  payments,
  meta,
  summary,
  isLoading,
  loadError,
  fetchPayments,
  refreshPayments,
} = usePaymentsApi()

// Permission checks (database-driven RBAC via useAuth().can())
const canRecordPayment = computed(() => can('payments.record'))
const canRefund = computed(() => can('payments.refund'))
const canVoid = computed(() => can('payments.void'))

// Filter & pagination state
const methodTabs = [
  { title: 'All', value: 'all' },
  { title: 'Online', value: 'online' },
  { title: 'Cash', value: 'cash' },
  { title: 'Card', value: 'card' },
]

const transactionTypeFilterItems = [
  { title: 'All Types', value: 'all' },
  ...PAYMENT_TRANSACTION_TYPE_OPTIONS,
]

const statusFilterItems = [
  { title: 'All Statuses', value: 'all' },
  ...PAYMENT_RECORD_STATUS_OPTIONS,
]

const selectedMethod = ref('all')
const selectedTransactionType = ref('all')
const selectedStatus = ref('all')
const paidFrom = ref('')
const paidTo = ref('')
const searchQuery = ref('')
const scopedReservationId = ref(null)
const scopedGuestId = ref(null)

const currentPage = ref(1)
const itemsPerPage = ref(15)

// Dialog state
const recordDialogOpen = ref(false)
const detailsDialogOpen = ref(false)
const refundDialogOpen = ref(false)
const voidDialogOpen = ref(false)
const selectedPayment = ref(null)
const actionPayment = ref(null)

const snackbar = ref({
  visible: false,
  text: '',
})

const copiedPaymentId = ref(null)
let copyFeedbackTimer = null
let searchDebounceTimer = null
let isHydratingFromRoute = false

function clearCopyTimer() {
  if (copyFeedbackTimer !== null) {
    clearTimeout(copyFeedbackTimer)
    copyFeedbackTimer = null
  }
}

function shortenPaymentReference(value) {
  const raw = String(value || '').trim()
  if (!raw) return ''
  if (raw.length <= 16) return raw
  return `${raw.slice(0, 8)}…${raw.slice(-4)}`
}

async function copyReference(payment) {
  const fullRef = String(payment?.reference_number || '').trim()
  if (!fullRef) return

  let copied = false
  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(fullRef)
      copied = true
    } catch {
      copied = false
    }
  }

  if (!copied && typeof document !== 'undefined') {
    const textarea = document.createElement('textarea')
    textarea.value = fullRef
    textarea.setAttribute('readonly', '')
    textarea.style.position = 'fixed'
    textarea.style.opacity = '0'
    document.body.appendChild(textarea)
    textarea.select()
    try {
      copied = document.execCommand('copy')
    } catch {
      copied = false
    }
    document.body.removeChild(textarea)
  }

  if (copied) {
    clearCopyTimer()
    copiedPaymentId.value = payment.id
    copyFeedbackTimer = setTimeout(() => {
      copiedPaymentId.value = null
      copyFeedbackTimer = null
    }, 1800)
    showSnackbar('Reference number copied to clipboard.')
  } else {
    showSnackbar('Unable to copy reference number.')
  }
}

function clearSearchTimer() {
  if (searchDebounceTimer !== null) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

function parseOptionalPositiveInt(value) {
  if (value === null || value === undefined || value === '') return null
  const num = Number(value)
  return Number.isInteger(num) && num > 0 ? num : null
}

function formatPaymentTimeOnly(isoValue) {
  if (!isoValue) return ''
  const dt = new Date(String(isoValue).trim())
  if (Number.isNaN(dt.getTime())) return ''
  return dt.toLocaleTimeString('en-US', {
    timeZone: 'Asia/Manila',
    hour: 'numeric',
    minute: '2-digit',
  })
}

// KPI Cards strictly derived from backend summary metadata; shows '—' when summary is null
const paymentSummaryCards = computed(() => {
  const s = summary.value
  return [
    {
      id: 'summary-net-collected',
      title: 'Net Collected',
      value: s ? formatPaymentCurrencyCompact(s.net_collected) : '—',
      subtitle: s
        ? `${s.total_transactions} ${s.total_transactions === 1 ? 'transaction' : 'transactions'}`
        : '—',
      icon: 'mdi-cash-check',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'summary-total-collected',
      title: 'Total Collected',
      value: s ? formatPaymentCurrencyCompact(s.total_collected) : '—',
      subtitle: s
        ? `${s.by_status.completed} completed · ${s.by_transaction_type.payment} payments`
        : '—',
      icon: 'mdi-cash-plus',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(72, 187, 120, 0.15)',
      darkIconColor: '#48BB78',
    },
    {
      id: 'summary-total-refunded',
      title: 'Total Refunded',
      value: s ? formatPaymentCurrencyCompact(s.total_refunded) : '—',
      subtitle: s
        ? `${s.by_transaction_type.refund} refunds · ${s.by_status.voided} voided`
        : '—',
      icon: 'mdi-cash-refund',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
    {
      id: 'summary-outstanding-balance',
      title: 'Outstanding Balance',
      value: s ? formatPaymentCurrencyCompact(s.total_outstanding_balance) : '—',
      subtitle: s ? 'Across matching active bookings' : '—',
      icon: 'mdi-scale-balance',
      iconBg: 'rgba(239, 191, 4, 0.15)',
      iconColor: '#D9AD04',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
  ]
})

function getMethodCount(methodValue) {
  const s = summary.value
  if (!s) return null
  if (selectedMethod.value !== 'all') {
    return methodValue === selectedMethod.value ? (s.by_method?.[methodValue] ?? null) : null
  }
  if (methodValue === 'all') return s.total_transactions
  return s.by_method?.[methodValue] ?? null
}

const hasActiveFilters = computed(
  () =>
    selectedMethod.value !== 'all' ||
    selectedTransactionType.value !== 'all' ||
    selectedStatus.value !== 'all' ||
    Boolean(paidFrom.value) ||
    Boolean(paidTo.value) ||
    Boolean(String(searchQuery.value || '').trim()) ||
    Boolean(scopedReservationId.value) ||
    Boolean(scopedGuestId.value)
)

const isTrueEmpty = computed(
  () => !hasActiveFilters.value && meta.value.total === 0 && payments.value.length === 0
)

const paginationRangeText = computed(() => {
  if (meta.value.total === 0) return '0'
  const from = meta.value.from || (currentPage.value - 1) * itemsPerPage.value + 1
  const to = meta.value.to || Math.min(currentPage.value * itemsPerPage.value, meta.value.total)
  return `${from}–${to}`
})

function getRowAmountClass(pay) {
  if (pay.status === 'voided') return 'text-medium-emphasis text-decoration-line-through'
  if (pay.transaction_type === 'refund') return 'text-warning'
  return ''
}

function hasRowActionMenu(pay) {
  return (canRefund.value && canRefundPayment(pay)) || (canVoid.value && canVoidPayment(pay))
}

function buildQueryParams() {
  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }

  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  if (selectedMethod.value !== 'all') params.method = selectedMethod.value
  if (selectedTransactionType.value !== 'all') {
    params.transaction_type = selectedTransactionType.value
  }
  if (selectedStatus.value !== 'all') params.status = selectedStatus.value
  if (paidFrom.value) params.paid_from = paidFrom.value
  if (paidTo.value) params.paid_to = paidTo.value
  if (scopedReservationId.value) params.reservation_id = scopedReservationId.value
  if (scopedGuestId.value) params.guest_id = scopedGuestId.value

  return params
}

async function loadPayments() {
  clearSearchTimer()
  await fetchPayments(buildQueryParams())
}

function selectMethod(methodValue) {
  if (selectedMethod.value === methodValue) return
  selectedMethod.value = methodValue
  currentPage.value = 1
  loadPayments()
}

function handleImmediateFilterChange() {
  currentPage.value = 1
  loadPayments()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadPayments()
}

function stripScopedQueryParam(paramName) {
  if (!(paramName in route.query)) return
  const nextQuery = { ...route.query }
  delete nextQuery[paramName]
  router.replace({ query: nextQuery })
}

function clearScopedReservation() {
  scopedReservationId.value = null
  currentPage.value = 1
  stripScopedQueryParam('reservation_id')
  loadPayments()
}

function clearScopedGuest() {
  scopedGuestId.value = null
  currentPage.value = 1
  stripScopedQueryParam('guest_id')
  loadPayments()
}

function handleResetFilters() {
  clearSearchTimer()
  isHydratingFromRoute = true
  selectedMethod.value = 'all'
  selectedTransactionType.value = 'all'
  selectedStatus.value = 'all'
  paidFrom.value = ''
  paidTo.value = ''
  searchQuery.value = ''
  scopedReservationId.value = null
  scopedGuestId.value = null
  currentPage.value = 1
  isHydratingFromRoute = false

  if (route.query.reservation_id || route.query.guest_id || route.query.search) {
    const nextQuery = { ...route.query }
    delete nextQuery.reservation_id
    delete nextQuery.guest_id
    delete nextQuery.search
    router.replace({ query: nextQuery })
  }

  loadPayments()
}

function hydrateFromRouteQuery({ syncSearch = true } = {}) {
  isHydratingFromRoute = true
  scopedReservationId.value = parseOptionalPositiveInt(route.query.reservation_id)
  scopedGuestId.value = parseOptionalPositiveInt(route.query.guest_id)
  if (syncSearch) {
    searchQuery.value = typeof route.query.search === 'string' ? route.query.search.trim() : ''
  }
  currentPage.value = 1
  isHydratingFromRoute = false
}

watch(
  searchQuery,
  () => {
    if (isHydratingFromRoute) return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      currentPage.value = 1
      loadPayments()
    }, 300)
  },
  { flush: 'sync' }
)

watch(
  () => [route.query.reservation_id, route.query.guest_id, route.query.search],
  ([resId, guestId, qSearch], [, , prevQSearch] = []) => {
    const nextResId = parseOptionalPositiveInt(resId)
    const nextGuestId = parseOptionalPositiveInt(guestId)
    const nextSearch = typeof qSearch === 'string' ? qSearch.trim() : ''
    const prevSearch = typeof prevQSearch === 'string' ? prevQSearch.trim() : ''

    const searchQueryParamChanged = nextSearch !== prevSearch
    const changed =
      nextResId !== scopedReservationId.value ||
      nextGuestId !== scopedGuestId.value ||
      (searchQueryParamChanged && nextSearch !== String(searchQuery.value || '').trim())

    if (!changed) return
    hydrateFromRouteQuery({ syncSearch: searchQueryParamChanged })
    loadPayments()
  }
)

onMounted(() => {
  hydrateFromRouteQuery()
  loadPayments()
})

onBeforeUnmount(() => {
  clearSearchTimer()
  clearCopyTimer()
})

// Dialog handlers
function openRecordDialog() {
  if (!canRecordPayment.value) return
  recordDialogOpen.value = true
}

function openDetailsDialog(payment) {
  selectedPayment.value = payment
  detailsDialogOpen.value = true
}

function openRefundDialog(payment) {
  if (!canRefund.value) return
  actionPayment.value = payment
  refundDialogOpen.value = true
}

function openVoidDialog(payment) {
  if (!canVoid.value) return
  actionPayment.value = payment
  voidDialogOpen.value = true
}

function handleOpenRefundFromDetails(payment) {
  detailsDialogOpen.value = false
  openRefundDialog(payment)
}

function handleOpenVoidFromDetails(payment) {
  detailsDialogOpen.value = false
  openVoidDialog(payment)
}

function showSnackbar(text) {
  snackbar.value = {
    visible: true,
    text,
  }
}

async function handlePaymentRecorded(response) {
  await refreshPayments()
  if (response?.isDemoSimulation) {
    showSnackbar('Demo payment recorded successfully.')
    return
  }

  const payment = response?.data
  const resSummary = response?.summary
  const code = payment?.payment_code || 'Payment'
  const amountText = payment ? formatPaymentCurrency(payment.amount) : ''
  const resCode = resSummary?.reservation_code || payment?.reservation?.reservation_code || ''
  const statusLabel = resSummary?.payment_status_label || resSummary?.payment_status || ''

  const detailParts = [
    `${code}${amountText ? ` (${amountText})` : ''} recorded`,
    resCode ? `for ${resCode}` : '',
    statusLabel ? `— Status: ${statusLabel}` : '',
  ].filter(Boolean)

  showSnackbar(detailParts.join(' '))
}

async function handlePaymentRefunded(response) {
  await refreshPayments()
  const refund = response?.data
  const resSummary = response?.summary
  const code = refund?.payment_code || 'Refund'
  const amountText = refund ? formatPaymentCurrency(refund.amount) : ''
  const statusLabel = resSummary?.payment_status_label || resSummary?.payment_status || ''

  showSnackbar(
    `${code}${amountText ? ` (${amountText})` : ''} issued${statusLabel ? ` — Reservation status: ${statusLabel}` : ''}.`
  )
}

async function handlePaymentVoided(response) {
  await refreshPayments()
  if (
    payments.value.length === 0 &&
    currentPage.value > 1 &&
    meta.value.last_page < currentPage.value
  ) {
    currentPage.value = Math.max(1, meta.value.last_page)
    await loadPayments()
  }

  const voided = response?.data
  const resSummary = response?.summary
  const code = voided?.payment_code || 'Transaction'
  const statusLabel = resSummary?.payment_status_label || resSummary?.payment_status || ''

  showSnackbar(
    `${code} voided${statusLabel ? ` — Reservation status: ${statusLabel}` : ''}.`
  )
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.payment-search-field {
  min-width: 290px;
}

.payment-filters-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 10px 12px;
  align-items: end;
}

.payment-filters-grid--with-reset {
  grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
}

.payment-filter-item {
  min-width: 0;
}

.payment-filter-label {
  display: block;
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: rgba(20, 34, 71, 0.72);
  margin-bottom: 4px;
  line-height: 1.2;
}

.v-theme--resotelDark .payment-filter-label {
  color: rgba(244, 245, 248, 0.72);
}

.payment-filter-reset {
  display: flex;
  align-items: flex-end;
  min-height: 40px;
}

.payment-reset-btn {
  height: 40px;
}

.payment-row {
  cursor: pointer;
}

.payment-ref-text {
  cursor: default;
}

.payment-copy-btn {
  opacity: 0.72;
  transition: opacity 0.15s ease;
}

.payment-copy-btn:hover {
  opacity: 1;
}

.action-menu-spacer {
  width: 28px;
}

/* Keep active pagination page numeral crisp in both themes, including single-page disabled state */
:deep(.v-pagination__item--is-active .v-btn__overlay) {
  opacity: 0 !important;
}

:deep(.v-pagination__item--is-active .v-btn--disabled),
:deep(.v-pagination__item--is-active .v-btn--disabled .v-btn__content) {
  opacity: 1 !important;
}

@media (max-width: 1100px) {
  .payment-filters-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .payment-filter-reset {
    grid-column: span 2;
    min-height: auto;
    justify-content: flex-end;
  }

  .payment-reset-btn {
    height: 32px;
  }
}

@media (max-width: 600px) {
  .payment-search-field {
    min-width: 100%;
  }

  .payment-filters-grid {
    grid-template-columns: 1fr;
  }

  .payment-filter-reset {
    grid-column: span 1;
  }
}
</style>
