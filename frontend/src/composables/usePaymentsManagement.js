import { ref, computed } from 'vue'
import { samplePayments } from '@/services/dummyData'
import {
  useReservationsManagement,
  PAYMENT_METHODS,
  formatDisplayDate,
} from '@/composables/useReservationsManagement'

export function roundCurrency(value) {
  const num = Number(value)
  if (!Number.isFinite(num)) return 0
  return Math.round(num * 100) / 100
}

export function parsePesoAmount(value) {
  if (typeof value === 'number') return Number.isFinite(value) ? roundCurrency(value) : 0
  if (value === null || value === undefined || value === '') return 0
  const cleaned = String(value).replace(/[^0-9.-]/g, '')
  const parsed = Number.parseFloat(cleaned)
  return Number.isFinite(parsed) ? roundCurrency(parsed) : 0
}

export function formatPesoExact(amount) {
  const num = roundCurrency(amount)
  return `₱${num.toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`
}

export function formatPesoCompact(amount) {
  const num = roundCurrency(amount)
  const hasCents = Math.abs(num % 1) > 0.001
  return `₱${num.toLocaleString('en-PH', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: 2,
  })}`
}

export function getTodayIsoDate() {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

// Shared reactive frontend payment ledger
const payments = ref(
  samplePayments.map((item) => ({
    ...item,
    numericAmount: parsePesoAmount(item.numericAmount ?? item.amount),
  }))
)

export { PAYMENT_METHODS }

export const REFERENCE_REQUIRED_METHODS = ['Card', 'Online']

export function usePaymentsManagement() {
  const { reservations, guestsDirectory, updateReservationPaymentState } =
    useReservationsManagement()

  function getGuestByReservation(reservation) {
    if (!reservation) return null
    return (
      guestsDirectory.value.find((g) => g.id === reservation.guestId) || {
        id: reservation.guestId || '',
        name: reservation.guestName || '',
        email: reservation.guestEmail || '',
        phone: reservation.guestPhone || '',
      }
    )
  }

  function getReservationPaymentSummary(reservation) {
    if (!reservation) {
      return {
        totalAmount: 0,
        totalPaid: 0,
        outstandingBalance: 0,
        paymentCount: 0,
        recordedPayments: [],
      }
    }

    const totalAmount = roundCurrency(
      reservation.totalAmount ?? parsePesoAmount(reservation.amount)
    )
    const recordedPayments = payments.value.filter(
      (p) => p.reservationId === reservation.id
    )
    const summedPayments = roundCurrency(
      recordedPayments.reduce(
        (sum, item) => sum + parsePesoAmount(item.numericAmount ?? item.amount),
        0
      )
    )

    // Pre-seeded Paid reservations without separate ledger entries carry full settled total
    const totalPaid =
      summedPayments === 0 && reservation.paymentStatus === 'Paid'
        ? totalAmount
        : roundCurrency(Math.min(totalAmount, summedPayments))

    const outstandingBalance = roundCurrency(Math.max(0, totalAmount - totalPaid))

    return {
      totalAmount,
      totalPaid,
      outstandingBalance,
      paymentCount: recordedPayments.length,
      recordedPayments,
    }
  }

  const eligibleReservations = computed(() =>
    reservations.value
      .filter((r) => r.status !== 'Cancelled' && r.paymentStatus !== 'Paid')
      .map((r) => {
        const metrics = getReservationPaymentSummary(r)
        const primaryGuest = getGuestByReservation(r)
        return {
          ...r,
          primaryGuestName: primaryGuest?.name || r.guestName,
          primaryGuestEmail: primaryGuest?.email || r.guestEmail || '',
          totalAmount: metrics.totalAmount,
          totalPaid: metrics.totalPaid,
          outstandingBalance: metrics.outstandingBalance,
          searchLabel: `${r.id} — ${primaryGuest?.name || r.guestName}`,
        }
      })
      .filter((r) => r.outstandingBalance > 0)
  )

  const totalCollected = computed(() =>
    roundCurrency(
      payments.value.reduce(
        (sum, p) => sum + parsePesoAmount(p.numericAmount ?? p.amount),
        0
      )
    )
  )

  const totalOutstandingBalance = computed(() =>
    roundCurrency(
      eligibleReservations.value.reduce((sum, r) => sum + r.outstandingBalance, 0)
    )
  )

  function generateNextPaymentId() {
    const highestSuffix = payments.value.reduce((maxVal, item) => {
      const match = String(item.id).match(/(\d+)$/)
      const num = match ? Number(match[1]) : 0
      return num > maxVal ? num : maxVal
    }, 0)

    return `PAY-${String(highestSuffix + 1).padStart(3, '0')}`
  }

  function recordPayment(payload) {
    const reservation = reservations.value.find((r) => r.id === payload?.reservationId)
    if (!reservation) {
      throw new Error('Selected reservation was not found.')
    }
    if (reservation.status === 'Cancelled') {
      throw new Error('Cannot record payment for a cancelled reservation.')
    }

    const summary = getReservationPaymentSummary(reservation)
    if (summary.outstandingBalance <= 0) {
      throw new Error('Selected reservation is already fully paid.')
    }

    const numericAmount = roundCurrency(parsePesoAmount(payload.amount))
    if (!Number.isFinite(numericAmount) || numericAmount <= 0) {
      throw new Error('Payment amount must be greater than zero.')
    }
    if (numericAmount > summary.outstandingBalance) {
      throw new Error(
        `Payment amount cannot exceed outstanding balance (${formatPesoExact(summary.outstandingBalance)}).`
      )
    }

    const method = PAYMENT_METHODS.includes(payload.method) ? payload.method : ''
    if (!method) {
      throw new Error('Please select a valid payment method.')
    }

    const isoDate = payload.paymentDate || getTodayIsoDate()
    const referenceNumber = (payload.referenceNumber || '').trim()
    if (REFERENCE_REQUIRED_METHODS.includes(method) && !referenceNumber) {
      throw new Error(`Reference number is required for ${method} payments.`)
    }

    const notes = (payload.notes || '').trim()
    const primaryGuest = getGuestByReservation(reservation)
    const nextId = generateNextPaymentId()

    const newPayment = {
      id: nextId,
      reservationId: reservation.id,
      guestId: primaryGuest?.id || reservation.guestId,
      guestName: primaryGuest?.name || reservation.guestName,
      numericAmount,
      amount: formatPesoCompact(numericAmount),
      method,
      status: 'Paid',
      date: formatDisplayDate(isoDate),
      paymentDate: isoDate,
      referenceNumber,
      notes,
    }

    payments.value.unshift(newPayment)

    const paidAfter = roundCurrency(summary.totalPaid + numericAmount)
    const remainingAfter = roundCurrency(Math.max(0, summary.totalAmount - paidAfter))
    const nextPaymentStatus =
      remainingAfter === 0 ? 'Paid' : paidAfter > 0 ? 'Partial' : 'Pending'

    const refSuffix = referenceNumber ? ` (Ref: ${referenceNumber})` : ''
    const historyAction =
      remainingAfter === 0
        ? `Payment ${nextId} recorded (${formatPesoCompact(numericAmount)} via ${method})${refSuffix} — Balance settled`
        : `Partial payment ${nextId} recorded (${formatPesoCompact(numericAmount)} via ${method})${refSuffix}`

    const updatedReservation = updateReservationPaymentState(
      reservation.id,
      nextPaymentStatus,
      historyAction
    )

    return {
      payment: newPayment,
      reservation: updatedReservation,
      remainingBalance: remainingAfter,
      nextPaymentStatus,
    }
  }

  return {
    payments,
    eligibleReservations,
    totalCollected,
    totalOutstandingBalance,
    getGuestByReservation,
    getReservationPaymentSummary,
    recordPayment,
  }
}
