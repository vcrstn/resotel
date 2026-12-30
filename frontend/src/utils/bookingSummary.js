const ISO_DATE_REGEX = /^(\d{4})-(\d{2})-(\d{2})$/
const MS_PER_DAY = 1000 * 60 * 60 * 24

const PAYMENT_STATUS_LABEL_MAP = {
  unpaid: 'Unpaid',
  partial: 'Partial',
  paid: 'Paid',
  refunded: 'Refunded',
}

/**
 * Parse a strict YYYY-MM-DD calendar date into a UTC midnight timestamp (ms).
 * Rejects impossible calendar dates (e.g., 2026-02-30 or 2026-13-01).
 */
export function parseStrictIsoDate(isoDate) {
  if (typeof isoDate !== 'string') return null
  const trimmed = isoDate.trim().slice(0, 10)
  const match = ISO_DATE_REGEX.exec(trimmed)
  if (!match) return null

  const year = Number(match[1])
  const month = Number(match[2])
  const day = Number(match[3])
  if (month < 1 || month > 12 || day < 1 || day > 31) return null

  const utcMs = Date.UTC(year, month - 1, day)
  const check = new Date(utcMs)
  if (
    check.getUTCFullYear() !== year ||
    check.getUTCMonth() !== month - 1 ||
    check.getUTCDate() !== day
  ) {
    return null
  }

  return utcMs
}

/**
 * Calculate stay nights strictly from YYYY-MM-DD dates.
 * Returns 0 when either date is invalid or check-out is not strictly after check-in.
 */
export function calculateStayNights(checkInIso, checkOutIso) {
  const startUtc = parseStrictIsoDate(checkInIso)
  const endUtc = parseStrictIsoDate(checkOutIso)
  if (startUtc === null || endUtc === null) return 0

  const diffDays = Math.round((endUtc - startUtc) / MS_PER_DAY)
  return diffDays > 0 ? diffDays : 0
}

/**
 * Parse a positive integer strictly. Rejects 0, negatives, decimals, blanks, booleans, and NaN.
 */
export function parsePositiveInteger(value) {
  if (value === null || value === undefined || value === '' || typeof value === 'boolean') {
    return null
  }

  if (typeof value === 'string') {
    const trimmed = value.trim()
    if (!/^\d+$/.test(trimmed)) return null
    const parsed = Number(trimmed)
    return Number.isSafeInteger(parsed) && parsed >= 1 ? parsed : null
  }

  if (typeof value === 'number') {
    return Number.isSafeInteger(value) && value >= 1 ? value : null
  }

  return null
}

/**
 * Format an amount consistently in Philippine pesos (₱).
 */
export function formatReservationCurrency(amount) {
  const num = Number(amount)
  const safeNum = Number.isFinite(num) ? num : 0
  return `₱${safeNum.toLocaleString('en-PH', {
    minimumFractionDigits: Number.isInteger(safeNum) ? 0 : 2,
    maximumFractionDigits: 2,
  })}`
}

function toCents(amount) {
  const num = Number(amount)
  if (!Number.isFinite(num)) return 0
  return Math.round(num * 100)
}

function fromCents(cents) {
  return Math.round(cents) / 100
}

function formatLineBreakdown({ unitRateCentsList, nights }) {
  if (!Array.isArray(unitRateCentsList) || unitRateCentsList.length === 0 || nights < 1) {
    return ''
  }

  const countsByRateCents = new Map()
  for (const rateCents of unitRateCentsList) {
    countsByRateCents.set(rateCents, (countsByRateCents.get(rateCents) || 0) + 1)
  }

  const nightWord = nights === 1 ? 'night' : 'nights'

  if (countsByRateCents.size === 1) {
    const [[rateCents, qty]] = Array.from(countsByRateCents.entries())
    const roomWord = qty === 1 ? 'room' : 'rooms'
    return `${formatReservationCurrency(fromCents(rateCents))} × ${nights} ${nightWord} × ${qty} ${roomWord}`
  }

  const parts = Array.from(countsByRateCents.entries()).map(
    ([rateCents, qty]) => `${qty} × ${formatReservationCurrency(fromCents(rateCents))}`
  )
  return `${parts.join(' + ')} × ${nights} ${nightWord}`
}

/**
 * Resolve the read-only payment status indicator for the Booking Summary.
 * Strictly ignores preferred_payment_method — new reservations are always Unpaid,
 * and edited reservations reflect their backend-calculated payment_status.
 */
export function resolveReservationPaymentStatus({ isEditMode = false, editingReservation = null } = {}) {
  if (!isEditMode || !editingReservation) {
    return {
      status: 'unpaid',
      label: PAYMENT_STATUS_LABEL_MAP.unpaid,
      isInitialState: true,
    }
  }

  const rawStatus = String(editingReservation.payment_status || 'unpaid')
    .trim()
    .toLowerCase()
  const status = Object.prototype.hasOwnProperty.call(PAYMENT_STATUS_LABEL_MAP, rawStatus)
    ? rawStatus
    : 'unpaid'
  const label =
    editingReservation.payment_status_label || PAYMENT_STATUS_LABEL_MAP[status] || 'Unpaid'

  return {
    status,
    label,
    isInitialState: false,
  }
}

/**
 * Compute the full reactive Booking Summary for the Add / Edit Reservation modal.
 *
 * Uses room type nightly base_price (and preserved rate_per_night snapshots in edit mode)
 * multiplied directly by computed nights so date and quantity changes recalculate
 * immediately without waiting on stale availability estimated_room_total values.
 */
export function computeBookingSummary({
  checkInDate = '',
  checkOutDate = '',
  roomLines = [],
  guestsCount = 1,
  roomTypesById = new Map(),
  availability = null,
  existingUnitsByRoomTypeId = new Map(),
  roomsLocked = false,
  maxQuantityPerLine = 20,
} = {}) {
  const nights = calculateStayNights(checkInDate, checkOutDate)
  const hasValidDateRange = Boolean(checkInDate && checkOutDate && nights >= 1)

  const isAvailabilityCurrent = Boolean(
    hasValidDateRange &&
      availability &&
      availability.check_in_date === String(checkInDate).slice(0, 10) &&
      availability.check_out_date === String(checkOutDate).slice(0, 10)
  )

  const currentAvailabilityByRoomTypeId = new Map()
  if (isAvailabilityCurrent && Array.isArray(availability?.room_types)) {
    for (const entry of availability.room_types) {
      const rtId = parsePositiveInteger(entry?.room_type?.id)
      if (rtId !== null) {
        currentAvailabilityByRoomTypeId.set(rtId, entry)
      }
    }
  }

  const safeLines = Array.isArray(roomLines) ? roomLines : []
  const lineEstimatesByKey = new Map()
  const lineItems = []

  let totalRooms = 0
  let totalMaxOccupancy = 0
  let hasInvalidQuantity = false
  let hasUnselectedRoomLine = safeLines.length === 0
  let hasUnavailableSelection = false
  let estimatedTotalCents = 0
  let canComputeGrandTotal = hasValidDateRange && safeLines.length > 0

  for (let idx = 0; idx < safeLines.length; idx++) {
    const line = safeLines[idx] || {}
    const key = line.key ?? `line-${idx}`
    const rtId = parsePositiveInteger(line.room_type_id)
    const parsedQty = parsePositiveInteger(line.quantity)
    const isValidQuantity = parsedQty !== null && parsedQty <= maxQuantityPerLine

    if (!isValidQuantity) {
      hasInvalidQuantity = true
      canComputeGrandTotal = false
    } else {
      totalRooms += parsedQty
    }

    if (rtId === null) {
      hasUnselectedRoomLine = true
      canComputeGrandTotal = false
      lineEstimatesByKey.set(key, {
        key,
        roomTypeId: null,
        name: '',
        quantity: parsedQty,
        isValidQuantity,
        subtotal: null,
        hasSavedSnapshot: false,
        breakdownText: '',
        availableRoomsCount: null,
        isUnavailable: false,
        exceedsAvailability: false,
      })
      continue
    }

    const availEntry = currentAvailabilityByRoomTypeId.get(rtId) || null
    const catalogRoomType =
      (roomTypesById instanceof Map ? roomTypesById.get(rtId) : roomTypesById?.[rtId]) ||
      availEntry?.room_type ||
      null

    const roomTypeName = catalogRoomType?.name || `Room Type #${rtId}`
    const perRoomMaxOccupancy = Number(catalogRoomType?.max_occupancy) || 0
    if (isValidQuantity && perRoomMaxOccupancy > 0) {
      totalMaxOccupancy += perRoomMaxOccupancy * parsedQty
    }

    const availableRoomsCount =
      !roomsLocked && isAvailabilityCurrent && availEntry
        ? Math.max(0, Number(availEntry.available_rooms_count) || 0)
        : null
    const isUnavailable = availableRoomsCount !== null && availableRoomsCount <= 0
    const exceedsAvailability =
      availableRoomsCount !== null &&
      availableRoomsCount > 0 &&
      isValidQuantity &&
      parsedQty > availableRoomsCount

    if (isUnavailable || exceedsAvailability) {
      hasUnavailableSelection = true
    }

    const existingUnits =
      (existingUnitsByRoomTypeId instanceof Map
        ? existingUnitsByRoomTypeId.get(rtId)
        : existingUnitsByRoomTypeId?.[rtId]) || []

    let subtotal = null
    let subtotalCents = 0
    let hasSavedSnapshot = false
    let breakdownText = ''

    if (isValidQuantity && hasValidDateRange) {
      const preservedCount = Math.min(parsedQty, existingUnits.length)
      const addedCount = Math.max(0, parsedQty - preservedCount)
      const unitRateCentsList = []
      let missingPrice = false

      for (let i = 0; i < preservedCount; i++) {
        const savedRateCents = toCents(existingUnits[i]?.rate_per_night)
        unitRateCentsList.push(savedRateCents)
        subtotalCents += savedRateCents * nights
      }

      if (addedCount > 0) {
        const rawBasePrice =
          catalogRoomType?.base_price !== undefined && catalogRoomType?.base_price !== null
            ? catalogRoomType.base_price
            : availEntry?.room_type?.base_price

        if (rawBasePrice !== undefined && rawBasePrice !== null && Number.isFinite(Number(rawBasePrice))) {
          const basePriceCents = toCents(rawBasePrice)
          for (let i = 0; i < addedCount; i++) {
            unitRateCentsList.push(basePriceCents)
            subtotalCents += basePriceCents * nights
          }
        } else {
          missingPrice = true
        }
      }

      hasSavedSnapshot = preservedCount > 0 && addedCount === 0

      if (!missingPrice && unitRateCentsList.length === parsedQty) {
        subtotal = fromCents(subtotalCents)
        breakdownText = formatLineBreakdown({ unitRateCentsList, nights })
        estimatedTotalCents += subtotalCents
      } else {
        canComputeGrandTotal = false
      }
    } else {
      canComputeGrandTotal = false
    }

    const lineEstimate = {
      key,
      roomTypeId: rtId,
      name: roomTypeName,
      quantity: parsedQty,
      isValidQuantity,
      subtotal,
      hasSavedSnapshot,
      breakdownText,
      availableRoomsCount,
      isUnavailable,
      exceedsAvailability,
    }

    lineEstimatesByKey.set(key, lineEstimate)
    lineItems.push(lineEstimate)
  }

  const validGuestsCount = parsePositiveInteger(guestsCount)
  const exceedsMaxOccupancy =
    validGuestsCount !== null && totalMaxOccupancy > 0 && validGuestsCount > totalMaxOccupancy

  const estimatedTotal =
    canComputeGrandTotal && lineItems.length > 0 && !hasInvalidQuantity && !hasUnselectedRoomLine
      ? fromCents(estimatedTotalCents)
      : null

  return {
    nights,
    hasValidDateRange,
    isAvailabilityCurrent,
    currentAvailabilityByRoomTypeId,
    totalRooms,
    totalMaxOccupancy,
    validGuestsCount,
    exceedsMaxOccupancy,
    hasInvalidQuantity,
    hasUnselectedRoomLine,
    hasUnavailableSelection,
    lineEstimatesByKey,
    lineItems,
    estimatedTotal,
  }
}
