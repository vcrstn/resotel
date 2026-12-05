import { computed } from 'vue'
import {
  useReservationsManagement,
  formatDisplayDate,
  formatPeso,
} from '@/composables/useReservationsManagement'

export function useGuestsManagement() {
  const { reservations, guestsDirectory } = useReservationsManagement()

  /**
   * Enriches each guest profile with dynamically derived reservation statistics
   * from the live shared reservations state:
   * - guestReservations: all reservations associated with the guest
   * - totalReservations: total count of reservations for this guest
   * - completedStays: count of reservations with 'Checked Out' status
   * - upcomingReservations: count of reservations with 'Confirmed' status
   * - isCurrentlyStaying: whether the guest currently has a 'Checked In' reservation
   * - isReturningGuest: whether the guest has more than 1 non-cancelled reservation
   * - isNewThisMonth: registered in November 2026 (or current month)
   * - lastStayDate: most recent check-in/stay date
   * - lastStayLabel: formatted date of most recent stay
   */
  const enrichedGuests = computed(() => {
    const now = new Date()
    const currentYearMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`

    return guestsDirectory.value.map((guest) => {
      const associated = reservations.value
        .filter(
          (res) =>
            res.guestId === guest.id ||
            (res.guestEmail &&
              guest.email &&
              res.guestEmail.toLowerCase() === guest.email.toLowerCase())
        )
        .sort((a, b) => (a.checkInDate < b.checkInDate ? 1 : -1))

      const totalReservations = associated.length
      const completedStaysList = associated
        .filter((r) => r.status === 'Checked Out')
        .sort((a, b) => ((a.checkOutDate || a.checkInDate) < (b.checkOutDate || b.checkInDate) ? 1 : -1))
      const completedStays = completedStaysList.length
      const upcomingReservations = associated.filter((r) => r.status === 'Confirmed').length

      // Active checked-in reservation & actual assigned physical room (never derived from room type)
      const checkedInReservation = associated.find((r) => r.status === 'Checked In') || null
      const isCurrentlyStaying = !!checkedInReservation
      const rawAssignedRoom = checkedInReservation?.roomNumber
      const currentRoomNumber =
        rawAssignedRoom && String(rawAssignedRoom).trim().toLowerCase() !== 'unassigned'
          ? String(rawAssignedRoom).trim()
          : null
      const currentStayLabel = isCurrentlyStaying
        ? currentRoomNumber
          ? `Checked In · Room ${currentRoomNumber}`
          : 'Checked In'
        : ''

      const validStaysCount = associated.filter((r) => r.status !== 'Cancelled').length
      const isReturningGuest = validStaysCount > 1

      const regMonth = (guest.registeredAt || '').slice(0, 7)
      const isNewThisMonth = regMonth === '2026-11' || regMonth === currentYearMonth

      // Last Stay reflects the most recent completed (Checked Out) stay, where applicable
      const lastCompletedStay = completedStaysList[0] || null
      const lastStayDate = lastCompletedStay ? lastCompletedStay.checkInDate : ''
      const lastStayLabel = lastCompletedStay
        ? formatDisplayDate(lastCompletedStay.checkInDate)
        : 'No stays yet'

      const fullDisplayName =
        [guest.firstName, guest.middleName, guest.lastName]
          .filter((part) => !!(part && part.trim()))
          .join(' ') || guest.name

      return {
        ...guest,
        fullDisplayName,
        reservations: associated,
        totalReservations,
        completedStays,
        upcomingReservations,
        isCurrentlyStaying,
        currentRoomNumber,
        currentStayLabel,
        isReturningGuest,
        isNewThisMonth,
        lastStayDate,
        lastStayLabel,
      }
    })
  })

  // Summary Cards derived directly from enrichedGuests
  const guestSummaryStats = computed(() => {
    const list = enrichedGuests.value
    const total = list.length
    const newThisMonth = list.filter((g) => g.isNewThisMonth).length
    const currentlyStaying = list.filter((g) => g.isCurrentlyStaying).length
    const returning = list.filter((g) => g.isReturningGuest).length

    return [
      {
        id: 'summary-total-guests',
        title: 'Total Guests',
        value: String(total),
        icon: 'mdi-account-group-outline',
        iconBg: 'rgba(20, 34, 71, 0.1)',
        iconColor: '#142247',
        darkIconBg: 'rgba(239, 191, 4, 0.14)',
        darkIconColor: '#EFBF04',
      },
      {
        id: 'summary-new-guests',
        title: 'New Guests This Month',
        value: String(newThisMonth),
        icon: 'mdi-account-plus-outline',
        iconBg: 'rgba(46, 125, 50, 0.12)',
        iconColor: '#2E7D32',
        darkIconBg: 'rgba(72, 187, 120, 0.15)',
        darkIconColor: '#48BB78',
      },
      {
        id: 'summary-currently-staying',
        title: 'Currently Staying',
        value: String(currentlyStaying),
        icon: 'mdi-bed-outline',
        iconBg: 'rgba(43, 108, 176, 0.12)',
        iconColor: '#2B6CB0',
        darkIconBg: 'rgba(99, 179, 237, 0.15)',
        darkIconColor: '#63B3ED',
      },
      {
        id: 'summary-returning-guests',
        title: 'Returning Guests',
        value: String(returning),
        icon: 'mdi-account-star-outline',
        iconBg: 'rgba(239, 191, 4, 0.15)',
        iconColor: '#D9AD04',
        darkIconBg: 'rgba(239, 191, 4, 0.16)',
        darkIconColor: '#EFBF04',
      },
    ]
  })

  function isGuestEmailTaken(email, excludeId = null) {
    const normalized = (email || '').trim().toLowerCase()
    if (!normalized) return false
    return guestsDirectory.value.some(
      (g) => g.id !== excludeId && (g.email || '').trim().toLowerCase() === normalized
    )
  }

  function addGuest(payload) {
    const highestNum = guestsDirectory.value.reduce((maxVal, item) => {
      const match = String(item.id).match(/(\d+)$/)
      const num = match ? Number(match[1]) : 0
      return num > maxVal ? num : maxVal
    }, 8)

    const firstName = (payload.firstName || '').trim()
    const middleName = (payload.middleName || '').trim()
    const lastName = (payload.lastName || '').trim()
    const displayName = [firstName, lastName].filter(Boolean).join(' ')
    const nowIso = new Date().toISOString().slice(0, 10)

    const newGuest = {
      id: `G-${String(highestNum + 1).padStart(3, '0')}`,
      firstName,
      middleName,
      lastName,
      name: displayName,
      email: (payload.email || '').trim(),
      phone: (payload.phone || '').trim(),
      address: (payload.address || '').trim(),
      registeredAt: nowIso,
    }

    guestsDirectory.value.unshift(newGuest)
    return newGuest
  }

  function updateGuest(id, payload) {
    const idx = guestsDirectory.value.findIndex((g) => g.id === id)
    if (idx === -1) return null

    const firstName = (payload.firstName || '').trim()
    const middleName = (payload.middleName || '').trim()
    const lastName = (payload.lastName || '').trim()
    const displayName = [firstName, lastName].filter(Boolean).join(' ')
    const email = (payload.email || '').trim()
    const phone = (payload.phone || '').trim()
    const address = (payload.address || '').trim()

    const updated = {
      ...guestsDirectory.value[idx],
      firstName,
      middleName,
      lastName,
      name: displayName,
      email,
      phone,
      address,
    }

    guestsDirectory.value[idx] = updated

    // Keep linked reservations in sync with updated guest contact details
    for (let i = 0; i < reservations.value.length; i++) {
      if (reservations.value[i].guestId === id) {
        reservations.value[i] = {
          ...reservations.value[i],
          guestName: displayName,
          guestEmail: email,
          guestPhone: phone,
        }
      }
    }

    return updated
  }

  return {
    guestsDirectory,
    enrichedGuests,
    guestSummaryStats,
    isGuestEmailTaken,
    addGuest,
    updateGuest,
    formatDisplayDate,
    formatPeso,
  }
}
