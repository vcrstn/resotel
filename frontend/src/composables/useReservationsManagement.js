import { ref, computed } from 'vue'
import { recentReservations, sampleGuests } from '@/services/dummyData'
import { useRoomsManagement } from '@/composables/useRoomsManagement'

export const RESERVATION_STATUSES = [
  'Confirmed',
  'Checked In',
  'Checked Out',
  'Cancelled',
]

export const PAYMENT_STATUSES = ['Paid', 'Partial', 'Pending', 'Unpaid']

export const PAYMENT_METHODS = ['Cash', 'Card', 'Online']

// Shared reactive frontend state for Reservations and Registered Guests
const reservations = ref(
  recentReservations.map((r) => ({
    ...r,
    history: Array.isArray(r.history) ? [...r.history] : [],
  }))
)

const guestsDirectory = ref(sampleGuests.map((g) => ({ ...g })))

export function formatDisplayDate(isoDateStr) {
  if (!isoDateStr) return ''
  const parts = String(isoDateStr).split('-')
  if (parts.length !== 3) return isoDateStr
  const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
  if (Number.isNaN(dt.getTime())) return isoDateStr
  return dt.toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

export function calculateNights(checkInIso, checkOutIso) {
  if (!checkInIso || !checkOutIso) return 0
  const start = new Date(`${checkInIso}T00:00:00`)
  const end = new Date(`${checkOutIso}T00:00:00`)
  if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) return 0
  const diffMs = end.getTime() - start.getTime()
  const nights = Math.round(diffMs / (1000 * 60 * 60 * 24))
  return nights > 0 ? nights : 0
}

export function formatPeso(amount) {
  const num = Number(amount) || 0
  return `₱${num.toLocaleString('en-PH')}`
}

function getCurrentTimestampLabel() {
  const now = new Date()
  const datePart = now.toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
  const timePart = now.toLocaleTimeString('en-US', {
    hour: '2-digit',
    minute: '2-digit',
  })
  return `${datePart} • ${timePart}`
}

export function useReservationsManagement() {
  const { roomTypes, activeRoomTypes, physicalRooms } = useRoomsManagement()

  // Summary cards dynamically derived from reservation records
  const reservationSummaryStats = computed(() => {
    const total = reservations.value.length
    const confirmed = reservations.value.filter((r) => r.status === 'Confirmed').length
    const checkedIn = reservations.value.filter((r) => r.status === 'Checked In').length
    const checkedOut = reservations.value.filter((r) => r.status === 'Checked Out').length

    return [
      {
        id: 'summary-total-reservations',
        title: 'Total Reservations',
        value: String(total),
        icon: 'mdi-calendar-multiple',
        iconBg: 'rgba(20, 34, 71, 0.1)',
        iconColor: '#142247',
        darkIconBg: 'rgba(239, 191, 4, 0.14)',
        darkIconColor: '#EFBF04',
      },
      {
        id: 'summary-confirmed',
        title: 'Confirmed',
        value: String(confirmed),
        icon: 'mdi-calendar-check-outline',
        iconBg: 'rgba(46, 125, 50, 0.12)',
        iconColor: '#2E7D32',
        darkIconBg: 'rgba(72, 187, 120, 0.15)',
        darkIconColor: '#48BB78',
      },
      {
        id: 'summary-checked-in',
        title: 'Checked In',
        value: String(checkedIn),
        icon: 'mdi-door-open',
        iconBg: 'rgba(43, 108, 176, 0.12)',
        iconColor: '#2B6CB0',
        darkIconBg: 'rgba(99, 179, 237, 0.15)',
        darkIconColor: '#63B3ED',
      },
      {
        id: 'summary-checked-out',
        title: 'Checked Out',
        value: String(checkedOut),
        icon: 'mdi-exit-run',
        iconBg: 'rgba(239, 191, 4, 0.15)',
        iconColor: '#D9AD04',
        darkIconBg: 'rgba(239, 191, 4, 0.16)',
        darkIconColor: '#EFBF04',
      },
    ]
  })

  /**
   * Checks how many rooms of a given roomTypeId are available for the requested
   * [checkInIso, checkOutIso) range.
   * - Counts reservable physical rooms of that category (excluding 'Inactive' rooms).
   * - Subtracts overlapping active reservations ('Confirmed' or 'Checked In') for that category.
   */
  function getAvailableRoomsForDateRange(
    roomTypeId,
    checkInIso,
    checkOutIso,
    excludeReservationId = null
  ) {
    if (!roomTypeId) return 0

    // Total reservable physical rooms belonging to this category (excluding Inactive and Under Maintenance)
    const totalPhysicalForType = physicalRooms.value.filter(
      (rm) =>
        rm.room_type_id === roomTypeId &&
        rm.status !== 'Inactive' &&
        rm.status !== 'Maintenance'
    ).length

    if (!checkInIso || !checkOutIso || calculateNights(checkInIso, checkOutIso) <= 0) {
      return totalPhysicalForType
    }

    const reqStart = new Date(`${checkInIso}T00:00:00`).getTime()
    const reqEnd = new Date(`${checkOutIso}T00:00:00`).getTime()

    let bookedCount = 0
    for (const res of reservations.value) {
      if (excludeReservationId && res.id === excludeReservationId) continue
      if (res.roomTypeId !== roomTypeId) continue
      if (res.status === 'Cancelled' || res.status === 'Checked Out') continue

      const resStart = new Date(`${res.checkInDate}T00:00:00`).getTime()
      const resEnd = new Date(`${res.checkOutDate}T00:00:00`).getTime()

      // Date overlap check: [reqStart, reqEnd) overlaps [resStart, resEnd)
      if (reqStart < resEnd && reqEnd > resStart) {
        bookedCount += Number(res.roomsCount) || 1
      }
    }

    return Math.max(0, totalPhysicalForType - bookedCount)
  }

  function registerNewGuest(guestPayload) {
    const highestNum = guestsDirectory.value.reduce((maxVal, item) => {
      const match = String(item.id).match(/(\d+)$/)
      const num = match ? Number(match[1]) : 0
      return num > maxVal ? num : maxVal
    }, 8)

    const rawName = (guestPayload.name || '').trim()
    const nameParts = rawName.split(/\s+/)
    const firstName = guestPayload.firstName
      ? guestPayload.firstName.trim()
      : nameParts[0] || ''
    const lastName = guestPayload.lastName
      ? guestPayload.lastName.trim()
      : nameParts.slice(1).join(' ') || ''
    const middleName = (guestPayload.middleName || '').trim()
    const fullName = [firstName, lastName].filter(Boolean).join(' ') || rawName

    const nowIso = new Date().toISOString().slice(0, 10)

    const newGuest = {
      id: `G-${String(highestNum + 1).padStart(3, '0')}`,
      firstName,
      middleName,
      lastName,
      name: fullName,
      email: (guestPayload.email || '').trim(),
      phone: (guestPayload.phone || '').trim(),
      address: (guestPayload.address || '').trim(),
      registeredAt: guestPayload.registeredAt || nowIso,
    }
    guestsDirectory.value.unshift(newGuest)
    return newGuest
  }

  function addReservation(payload) {
    // Generate sequential reservation ID
    const highestSuffix = reservations.value.reduce((maxVal, item) => {
      const match = String(item.id).match(/(\d+)$/)
      const num = match ? Number(match[1]) : 1100
      return num > maxVal ? num : maxVal
    }, 1124)

    const nextId = `RSV-2026-${highestSuffix + 1}`

    let guestRecord = null
    if (payload.isNewGuest) {
      guestRecord = registerNewGuest({
        name: payload.newGuestName,
        email: payload.newGuestEmail,
        phone: payload.newGuestPhone,
      })
    } else {
      guestRecord = guestsDirectory.value.find((g) => g.id === payload.guestId)
    }

    const selectedType = roomTypes.value.find((rt) => rt.id === payload.roomTypeId)
    const nights = calculateNights(payload.checkInDate, payload.checkOutDate)
    const roomsCount = Number(payload.roomsCount) || 1
    const baseRate = selectedType ? Number(selectedType.base_price) : 0
    const totalAmount = baseRate * nights * roomsCount
    const timestamp = getCurrentTimestampLabel()

    // Business Rule: Guests reserve a Room Type rather than a specific physical room.
    // Physical room assignment is handled separately at check-in.
    const newReservation = {
      id: nextId,
      guestId: guestRecord ? guestRecord.id : 'G-000',
      guestName: guestRecord ? guestRecord.name : payload.newGuestName,
      guestEmail: guestRecord ? guestRecord.email : payload.newGuestEmail,
      guestPhone: guestRecord ? guestRecord.phone : payload.newGuestPhone,
      roomTypeId: payload.roomTypeId,
      roomType: selectedType ? selectedType.name : 'Deluxe Room',
      roomNumber: 'Unassigned',
      checkInDate: payload.checkInDate,
      checkOutDate: payload.checkOutDate,
      checkIn: formatDisplayDate(payload.checkInDate),
      checkOut: formatDisplayDate(payload.checkOutDate),
      nights,
      guestsCount: Number(payload.guestsCount) || 1,
      roomsCount,
      baseRate,
      totalAmount,
      amount: formatPeso(totalAmount),
      paymentMethod: payload.paymentMethod || 'Card',
      paymentStatus: payload.paymentStatus || 'Pending',
      status: payload.status || 'Confirmed',
      createdAt: timestamp,
      history: [
        {
          action: `Reservation created (${roomsCount} × ${selectedType ? selectedType.name : 'Room'})`,
          timestamp,
        },
      ],
    }

    reservations.value.unshift(newReservation)
    return newReservation
  }

  function updateReservation(id, payload) {
    const idx = reservations.value.findIndex((r) => r.id === id)
    if (idx === -1) return null

    const existing = reservations.value[idx]
    const guestRecord = guestsDirectory.value.find((g) => g.id === payload.guestId)
    const selectedType = roomTypes.value.find((rt) => rt.id === payload.roomTypeId)
    const nights = calculateNights(payload.checkInDate, payload.checkOutDate)
    const roomsCount = Number(payload.roomsCount) || 1
    const baseRate = selectedType ? Number(selectedType.base_price) : existing.baseRate
    const totalAmount = baseRate * nights * roomsCount
    const timestamp = getCurrentTimestampLabel()

    const updatedHistory = [...(existing.history || [])]
    if (existing.status !== payload.status) {
      updatedHistory.push({
        action: `Status updated from ${existing.status} to ${payload.status}`,
        timestamp,
      })
    } else {
      updatedHistory.push({
        action: 'Reservation details updated',
        timestamp,
      })
    }

    const updated = {
      ...existing,
      guestId: guestRecord ? guestRecord.id : existing.guestId,
      guestName: guestRecord ? guestRecord.name : existing.guestName,
      guestEmail: guestRecord ? guestRecord.email : existing.guestEmail,
      guestPhone: guestRecord ? guestRecord.phone : existing.guestPhone,
      roomTypeId: payload.roomTypeId,
      roomType: selectedType ? selectedType.name : existing.roomType,
      checkInDate: payload.checkInDate,
      checkOutDate: payload.checkOutDate,
      checkIn: formatDisplayDate(payload.checkInDate),
      checkOut: formatDisplayDate(payload.checkOutDate),
      nights,
      guestsCount: Number(payload.guestsCount) || existing.guestsCount,
      roomsCount,
      baseRate,
      totalAmount,
      amount: formatPeso(totalAmount),
      paymentMethod: payload.paymentMethod,
      paymentStatus: payload.paymentStatus,
      status: payload.status,
      history: updatedHistory,
    }

    reservations.value[idx] = updated
    return updated
  }

  function updateReservationStatus(id, nextStatus) {
    const idx = reservations.value.findIndex((r) => r.id === id)
    if (idx === -1) return null

    const existing = reservations.value[idx]
    if (existing.status === nextStatus) return existing

    const timestamp = getCurrentTimestampLabel()
    const updatedHistory = [
      ...(existing.history || []),
      {
        action: `Status changed from ${existing.status} to ${nextStatus}`,
        timestamp,
      },
    ]

    reservations.value[idx] = {
      ...existing,
      status: nextStatus,
      history: updatedHistory,
    }

    return reservations.value[idx]
  }

  function updateReservationPaymentState(id, nextPaymentStatus, historyAction = '') {
    const idx = reservations.value.findIndex((r) => r.id === id)
    if (idx === -1) return null

    const existing = reservations.value[idx]
    const timestamp = getCurrentTimestampLabel()
    const updatedHistory = [...(existing.history || [])]
    if (historyAction) {
      updatedHistory.push({
        action: historyAction,
        timestamp,
      })
    }

    reservations.value[idx] = {
      ...existing,
      paymentStatus: nextPaymentStatus,
      history: updatedHistory,
    }

    return reservations.value[idx]
  }

  function applyCheckInUpdate(id, { roomId = '', roomNumber }) {
    const idx = reservations.value.findIndex((r) => r.id === id)
    if (idx === -1) return null

    const existing = reservations.value[idx]
    const timestamp = getCurrentTimestampLabel()
    const updatedHistory = [
      ...(existing.history || []),
      {
        action: `Guest checked in (Assigned Room ${roomNumber})`,
        timestamp,
      },
    ]

    reservations.value[idx] = {
      ...existing,
      status: 'Checked In',
      roomId: roomId || existing.roomId || '',
      roomNumber,
      actualCheckIn: timestamp,
      history: updatedHistory,
    }

    return reservations.value[idx]
  }

  function applyCheckOutUpdate(id, releasedRoomNumber = '') {
    const idx = reservations.value.findIndex((r) => r.id === id)
    if (idx === -1) return null

    const existing = reservations.value[idx]
    const timestamp = getCurrentTimestampLabel()
    const roomSuffix = releasedRoomNumber ? ` (Released Room ${releasedRoomNumber})` : ''
    const updatedHistory = [
      ...(existing.history || []),
      {
        action: `Guest checked out${roomSuffix}`,
        timestamp,
      },
    ]

    reservations.value[idx] = {
      ...existing,
      status: 'Checked Out',
      actualCheckOut: timestamp,
      history: updatedHistory,
    }

    return reservations.value[idx]
  }

  return {
    reservations,
    guestsDirectory,
    roomTypes,
    activeRoomTypes,
    reservationSummaryStats,
    getAvailableRoomsForDateRange,
    addReservation,
    updateReservation,
    updateReservationStatus,
    updateReservationPaymentState,
    applyCheckInUpdate,
    applyCheckOutUpdate,
    formatPeso,
    formatDisplayDate,
    calculateNights,
  }
}
