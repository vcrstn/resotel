import { describe, it } from 'node:test'
import assert from 'node:assert/strict'
import {
  parseStrictIsoDate,
  calculateStayNights,
  parsePositiveInteger,
  formatReservationCurrency,
  resolveReservationPaymentStatus,
  computeBookingSummary,
} from './bookingSummary.js'

function createRoomTypesMap() {
  return new Map([
    [
      1,
      {
        id: 1,
        name: 'Deluxe Room',
        base_price: 3500,
        max_occupancy: 2,
        status: 'active',
      },
    ],
    [
      2,
      {
        id: 2,
        name: 'Executive Suite',
        base_price: 6000,
        max_occupancy: 3,
        status: 'active',
      },
    ],
  ])
}

describe('bookingSummary utility', () => {
  it('calculates stay nights accurately and rejects invalid date ranges', () => {
    assert.equal(calculateStayNights('2026-12-29', '2026-12-31'), 2)
    assert.equal(calculateStayNights('2026-12-29', '2026-12-30'), 1)
    assert.equal(calculateStayNights('2028-02-28', '2028-03-01'), 2) // leap year

    // Same-day, reversed, empty, and impossible calendar dates return 0
    assert.equal(calculateStayNights('2026-12-29', '2026-12-29'), 0)
    assert.equal(calculateStayNights('2026-12-31', '2026-12-29'), 0)
    assert.equal(calculateStayNights('', '2026-12-31'), 0)
    assert.equal(calculateStayNights('2026-12-29', ''), 0)
    assert.equal(parseStrictIsoDate('2026-02-30'), null)
    assert.equal(calculateStayNights('2026-02-30', '2026-03-02'), 0)
  })

  it('formats Philippine peso currency consistently', () => {
    assert.equal(formatReservationCurrency(3500), '₱3,500')
    assert.equal(formatReservationCurrency(7000), '₱7,000')
    assert.equal(formatReservationCurrency(14000), '₱14,000')
    assert.equal(formatReservationCurrency(3500.5), '₱3,500.50')
    assert.equal(formatReservationCurrency(0), '₱0')
  })

  it('strictly parses positive integers and rejects zero, negatives, and decimals', () => {
    assert.equal(parsePositiveInteger(1), 1)
    assert.equal(parsePositiveInteger('2'), 2)
    assert.equal(parsePositiveInteger(0), null)
    assert.equal(parsePositiveInteger('0'), null)
    assert.equal(parsePositiveInteger(-1), null)
    assert.equal(parsePositiveInteger('-2'), null)
    assert.equal(parsePositiveInteger(1.5), null)
    assert.equal(parsePositiveInteger(''), null)
    assert.equal(parsePositiveInteger(null), null)
  })

  it('calculates ₱3,500 × 2 nights × 1 room = ₱7,000 and scales to ₱14,000 for quantity 2', () => {
    const roomTypesById = createRoomTypesMap()

    const qty1 = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2026-12-31',
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 1 }],
      guestsCount: 2,
      roomTypesById,
    })

    assert.equal(qty1.nights, 2)
    assert.equal(qty1.hasValidDateRange, true)
    assert.equal(qty1.totalRooms, 1)
    assert.equal(qty1.totalMaxOccupancy, 2)
    assert.equal(qty1.estimatedTotal, 7000)
    assert.equal(qty1.lineItems[0].subtotal, 7000)
    assert.equal(qty1.lineItems[0].breakdownText, '₱3,500 × 2 nights × 1 room')

    const qty2 = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2026-12-31',
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 2 }],
      guestsCount: 2,
      roomTypesById,
    })

    assert.equal(qty2.totalRooms, 2)
    assert.equal(qty2.totalMaxOccupancy, 4)
    assert.equal(qty2.estimatedTotal, 14000)
    assert.equal(qty2.lineItems[0].subtotal, 14000)
    assert.equal(qty2.lineItems[0].breakdownText, '₱3,500 × 2 nights × 2 rooms')
  })

  it('recalculates immediately on date changes even when availability payload is stale for previous dates', () => {
    const roomTypesById = createRoomTypesMap()

    // Stale availability from previous 2-night range (2026-12-29 to 2026-12-31)
    const staleAvailability = {
      check_in_date: '2026-12-29',
      check_out_date: '2026-12-31',
      nights: 2,
      room_types: [
        {
          room_type: roomTypesById.get(1),
          available_rooms_count: 3,
          total_reservable_rooms: 3,
          estimated_room_total: 7000, // Stale 2-night total
        },
      ],
    }

    // User just changed check-out to 2027-01-02 (4 nights) before availability finishes refetching
    const updated = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2027-01-02',
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 1 }],
      guestsCount: 2,
      roomTypesById,
      availability: staleAvailability,
    })

    assert.equal(updated.nights, 4)
    assert.equal(updated.isAvailabilityCurrent, false)
    assert.equal(updated.estimatedTotal, 14000)
    assert.equal(updated.lineItems[0].subtotal, 14000)
    assert.equal(updated.lineItems[0].breakdownText, '₱3,500 × 4 nights × 1 room')
  })

  it('calculates multi-room selections across multiple room types', () => {
    const roomTypesById = createRoomTypesMap()

    const summary = computeBookingSummary({
      checkInDate: '2026-12-20',
      checkOutDate: '2026-12-23', // 3 nights
      roomLines: [
        { key: 'r1', room_type_id: 1, quantity: 2 }, // 3500 * 3 * 2 = 21000
        { key: 'r2', room_type_id: 2, quantity: 1 }, // 6000 * 3 * 1 = 18000
      ],
      guestsCount: 4,
      roomTypesById,
    })

    assert.equal(summary.nights, 3)
    assert.equal(summary.totalRooms, 3)
    assert.equal(summary.totalMaxOccupancy, 7)
    assert.equal(summary.lineItems.length, 2)
    assert.equal(summary.lineItems[0].subtotal, 21000)
    assert.equal(summary.lineItems[1].subtotal, 18000)
    assert.equal(summary.estimatedTotal, 39000)
  })

  it('handles invalid dates and zero or negative quantities without producing bogus totals', () => {
    const roomTypesById = createRoomTypesMap()

    const invalidDates = computeBookingSummary({
      checkInDate: '2026-12-31',
      checkOutDate: '2026-12-29',
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 1 }],
      guestsCount: 2,
      roomTypesById,
    })
    assert.equal(invalidDates.hasValidDateRange, false)
    assert.equal(invalidDates.nights, 0)
    assert.equal(invalidDates.estimatedTotal, null)
    assert.equal(invalidDates.lineItems[0].subtotal, null)

    for (const badQty of [0, -1, 1.5, '', null]) {
      const invalidQty = computeBookingSummary({
        checkInDate: '2026-12-29',
        checkOutDate: '2026-12-31',
        roomLines: [{ key: 'r1', room_type_id: 1, quantity: badQty }],
        guestsCount: 2,
        roomTypesById,
      })
      assert.equal(invalidQty.hasInvalidQuantity, true)
      assert.equal(invalidQty.lineItems[0].isValidQuantity, false)
      assert.equal(invalidQty.lineItems[0].subtotal, null)
      assert.equal(invalidQty.estimatedTotal, null)
    }
  })

  it('flags unavailable room selections and quantities exceeding availability', () => {
    const roomTypesById = createRoomTypesMap()

    const availability = {
      check_in_date: '2026-12-29',
      check_out_date: '2026-12-31',
      nights: 2,
      room_types: [
        {
          room_type: roomTypesById.get(1),
          available_rooms_count: 1,
          total_reservable_rooms: 2,
        },
        {
          room_type: roomTypesById.get(2),
          available_rooms_count: 0,
          total_reservable_rooms: 1,
        },
      ],
    }

    const zeroAvail = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2026-12-31',
      roomLines: [{ key: 'r1', room_type_id: 2, quantity: 1 }],
      guestsCount: 2,
      roomTypesById,
      availability,
    })
    assert.equal(zeroAvail.hasUnavailableSelection, true)
    assert.equal(zeroAvail.lineItems[0].isUnavailable, true)

    const exceedsAvail = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2026-12-31',
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 2 }],
      guestsCount: 2,
      roomTypesById,
      availability,
    })
    assert.equal(exceedsAvail.hasUnavailableSelection, true)
    assert.equal(exceedsAvail.lineItems[0].exceedsAvailability, true)

    const withinAvail = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2026-12-31',
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 1 }],
      guestsCount: 2,
      roomTypesById,
      availability,
    })
    assert.equal(withinAvail.hasUnavailableSelection, false)
  })

  it('preserves saved rate snapshots in edit mode alongside current base prices for added rooms', () => {
    const roomTypesById = new Map([
      [1, { id: 1, name: 'Deluxe Room', base_price: 5000, max_occupancy: 2, status: 'active' }],
    ])
    const existingUnitsByRoomTypeId = new Map([
      [1, [{ id: 10, room_type_id: 1, room_id: null, rate_per_night: 3500 }]],
    ])

    const summary = computeBookingSummary({
      checkInDate: '2026-12-29',
      checkOutDate: '2026-12-31', // 2 nights
      roomLines: [{ key: 'r1', room_type_id: 1, quantity: 2 }],
      guestsCount: 2,
      roomTypesById,
      existingUnitsByRoomTypeId,
    })

    // (3500 + 5000) * 2 = 17000
    assert.equal(summary.estimatedTotal, 17000)
    assert.equal(summary.lineItems[0].subtotal, 17000)
    assert.equal(summary.lineItems[0].hasSavedSnapshot, false)
    assert.equal(summary.lineItems[0].breakdownText, '1 × ₱3,500 + 1 × ₱5,000 × 2 nights')
  })

  it('resolves payment status independently of preferred payment method', () => {
    // New reservation is always Unpaid regardless of preferred method
    const createStatus = resolveReservationPaymentStatus({
      isEditMode: false,
      editingReservation: null,
    })
    assert.deepEqual(createStatus, {
      status: 'unpaid',
      label: 'Unpaid',
      isInitialState: true,
    })

    // Edit mode reflects backend payment status
    assert.deepEqual(
      resolveReservationPaymentStatus({
        isEditMode: true,
        editingReservation: {
          payment_status: 'partial',
          payment_status_label: 'Partial',
          preferred_payment_method: 'cash',
        },
      }),
      { status: 'partial', label: 'Partial', isInitialState: false }
    )

    assert.deepEqual(
      resolveReservationPaymentStatus({
        isEditMode: true,
        editingReservation: {
          payment_status: 'paid',
          payment_status_label: 'Paid',
          preferred_payment_method: 'online',
        },
      }),
      { status: 'paid', label: 'Paid', isInitialState: false }
    )
  })
})
