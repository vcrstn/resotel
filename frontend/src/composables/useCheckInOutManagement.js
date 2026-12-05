import { computed } from 'vue'
import { useReservationsManagement } from '@/composables/useReservationsManagement'
import { useRoomsManagement } from '@/composables/useRoomsManagement'
import { usePaymentsManagement } from '@/composables/usePaymentsManagement'

function resolveActualCheckInLabel(reservation) {
  if (!reservation) return '—'
  if (reservation.actualCheckIn) return reservation.actualCheckIn
  const checkedInEntry = (reservation.history || []).find((entry) =>
    String(entry.action || '').toLowerCase().includes('checked in')
  )
  return checkedInEntry?.timestamp || reservation.checkIn || '—'
}

export function useCheckInOutManagement() {
  const { reservations, applyCheckInUpdate, applyCheckOutUpdate } = useReservationsManagement()
  const { physicalRooms, setPhysicalRoomStatus } = useRoomsManagement()
  const { getReservationPaymentSummary } = usePaymentsManagement()

  const activeAssignedRoomNumbers = computed(() => {
    const set = new Set()
    for (const r of reservations.value) {
      if (
        r.status === 'Checked In' &&
        r.roomNumber &&
        String(r.roomNumber).toLowerCase() !== 'unassigned'
      ) {
        set.add(String(r.roomNumber).trim())
      }
    }
    return set
  })

  // Reservations scheduled for arrival (Confirmed status)
  const checkInQueue = computed(() =>
    reservations.value
      .filter((r) => r.status === 'Confirmed')
      .slice()
      .sort((a, b) => (a.checkInDate > b.checkInDate ? 1 : -1))
  )

  // Currently checked-in guests enriched with actual check-in timestamp and payment balance
  const checkOutQueue = computed(() =>
    reservations.value
      .filter((r) => r.status === 'Checked In')
      .map((r) => {
        const paymentSummary = getReservationPaymentSummary(r)
        const assignedRoom =
          physicalRooms.value.find(
            (rm) =>
              (r.roomId && rm.id === r.roomId) ||
              (r.roomNumber && String(rm.room_number) === String(r.roomNumber))
          ) || null

        return {
          ...r,
          actualCheckInLabel: resolveActualCheckInLabel(r),
          paymentSummary,
          outstandingBalance: paymentSummary.outstandingBalance,
          assignedRoom,
        }
      })
  )

  function getAvailableRoomsForReservation(reservation) {
    if (!reservation?.roomTypeId) return []
    return physicalRooms.value
      .filter(
        (rm) =>
          rm.room_type_id === reservation.roomTypeId &&
          rm.status === 'Available' &&
          !activeAssignedRoomNumbers.value.has(String(rm.room_number).trim())
      )
      .slice()
      .sort((a, b) => String(a.room_number).localeCompare(String(b.room_number), undefined, { numeric: true }))
  }

  function findPhysicalRoomForReservation(reservation) {
    if (!reservation) return null
    return (
      physicalRooms.value.find(
        (rm) =>
          (reservation.roomId && rm.id === reservation.roomId) ||
          (reservation.roomNumber &&
            String(reservation.roomNumber).toLowerCase() !== 'unassigned' &&
            String(rm.room_number) === String(reservation.roomNumber))
      ) || null
    )
  }

  function confirmCheckIn(reservationId, physicalRoomId) {
    const reservation = reservations.value.find((r) => r.id === reservationId)
    if (!reservation) {
      throw new Error('Reservation not found.')
    }
    if (reservation.status !== 'Confirmed') {
      throw new Error('Only confirmed reservations scheduled for arrival can be checked in.')
    }

    const room = physicalRooms.value.find((rm) => rm.id === physicalRoomId)
    if (!room) {
      throw new Error('Please select an available physical room.')
    }
    if (room.room_type_id !== reservation.roomTypeId) {
      throw new Error('Selected room does not match the reserved room type.')
    }
    if (room.status !== 'Available') {
      throw new Error(`Room ${room.room_number} is currently ${room.status} and cannot be assigned.`)
    }
    if (activeAssignedRoomNumbers.value.has(String(room.room_number).trim())) {
      throw new Error(`Room ${room.room_number} is already assigned to another checked-in guest.`)
    }

    const updatedRoom = setPhysicalRoomStatus(room.id, 'Occupied')
    const updatedReservation = applyCheckInUpdate(reservation.id, {
      roomId: room.id,
      roomNumber: room.room_number,
    })

    return {
      reservation: updatedReservation,
      room: updatedRoom,
    }
  }

  function confirmCheckOut(reservationId) {
    const reservation = reservations.value.find((r) => r.id === reservationId)
    if (!reservation) {
      throw new Error('Reservation not found.')
    }
    if (reservation.status !== 'Checked In') {
      throw new Error('Only currently checked-in reservations can be checked out.')
    }

    const paymentSummary = getReservationPaymentSummary(reservation)
    const room = findPhysicalRoomForReservation(reservation)
    const releasedRoomNumber = room?.room_number || (
      reservation.roomNumber && String(reservation.roomNumber).toLowerCase() !== 'unassigned'
        ? reservation.roomNumber
        : ''
    )

    const updatedReservation = applyCheckOutUpdate(reservation.id, releasedRoomNumber)

    let updatedRoom = room
    if (room && room.status !== 'Maintenance' && room.status !== 'Inactive') {
      updatedRoom = setPhysicalRoomStatus(room.id, 'Available')
    }

    return {
      reservation: updatedReservation,
      room: updatedRoom,
      paymentSummary,
    }
  }

  return {
    checkInQueue,
    checkOutQueue,
    getAvailableRoomsForReservation,
    confirmCheckIn,
    confirmCheckOut,
  }
}
