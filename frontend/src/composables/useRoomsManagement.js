import { ref, computed } from 'vue'
import { initialRoomTypes, initialPhysicalRooms } from '@/services/dummyData'

/**
 * Shared reactive state for Rooms Management (Frontend Dummy Data State).
 * Keeps Summary Cards, Room Types tab, and Physical Rooms tab synchronized.
 */
const roomTypes = ref(initialRoomTypes.map((rt) => ({ ...rt })))
const physicalRooms = ref(initialPhysicalRooms.map((rm) => ({ ...rm })))

export const BED_TYPE_OPTIONS = [
  '1 Single Bed',
  '2 Single Beds',
  '1 Queen Bed',
  '2 Queen Beds',
  '1 King Bed',
  '2 King Beds',
  '1 King Bed + Sofa Bed',
]

export const FLOOR_OPTIONS = [
  '1st Floor',
  '2nd Floor',
  '3rd Floor',
  '4th Floor',
  '5th Floor',
]

export const PHYSICAL_ROOM_STATUSES = [
  'Available',
  'Occupied',
  'Cleaning',
  'Maintenance',
  'Inactive',
]

export const ROOM_TYPE_STATUSES = ['Active', 'Inactive']

export function useRoomsManagement() {
  // Fast lookup map of room types by id
  const roomTypeMap = computed(() => {
    const map = {}
    for (const rt of roomTypes.value) {
      map[rt.id] = rt
    }
    return map
  })

  // Only Active room types can be selected when creating new physical rooms or offering reservations
  const activeRoomTypes = computed(() =>
    roomTypes.value.filter((rt) => rt.status === 'Active')
  )

  // Enriched physical rooms with resolved room type name and price
  const enrichedPhysicalRooms = computed(() =>
    physicalRooms.value.map((room) => {
      const rt = roomTypeMap.value[room.room_type_id]
      return {
        ...room,
        roomTypeName: rt ? rt.name : 'Unassigned Category',
        roomTypeStatus: rt ? rt.status : 'Inactive',
        basePrice: rt ? rt.base_price : 0,
      }
    })
  )

  // Count how many physical rooms belong to a given room type
  function getPhysicalRoomCountByType(roomTypeId) {
    return physicalRooms.value.filter((r) => r.room_type_id === roomTypeId).length
  }

  // Dynamic Summary Cards derived directly from current physicalRooms state
  const roomsSummaryStats = computed(() => {
    const total = physicalRooms.value.length
    const available = physicalRooms.value.filter((r) => r.status === 'Available').length
    const occupied = physicalRooms.value.filter((r) => r.status === 'Occupied').length
    const maintenance = physicalRooms.value.filter((r) => r.status === 'Maintenance').length

    return [
      {
        id: 'summary-total-rooms',
        title: 'Total Rooms',
        value: String(total),
        icon: 'mdi-door-closed',
        iconBg: 'rgba(20, 34, 71, 0.1)',
        iconColor: '#142247',
        darkIconBg: 'rgba(239, 191, 4, 0.14)',
        darkIconColor: '#EFBF04',
      },
      {
        id: 'summary-available-rooms',
        title: 'Available Rooms',
        value: String(available),
        icon: 'mdi-bed-outline',
        iconBg: 'rgba(46, 125, 50, 0.12)',
        iconColor: '#2E7D32',
        darkIconBg: 'rgba(72, 187, 120, 0.15)',
        darkIconColor: '#48BB78',
      },
      {
        id: 'summary-occupied-rooms',
        title: 'Occupied Rooms',
        value: String(occupied),
        icon: 'mdi-account-key-outline',
        iconBg: 'rgba(43, 108, 176, 0.12)',
        iconColor: '#2B6CB0',
        darkIconBg: 'rgba(99, 179, 237, 0.15)',
        darkIconColor: '#63B3ED',
      },
      {
        id: 'summary-maintenance-rooms',
        title: 'Maintenance',
        value: String(maintenance),
        icon: 'mdi-tools',
        iconBg: 'rgba(217, 119, 6, 0.13)',
        iconColor: '#D97706',
        darkIconBg: 'rgba(246, 173, 85, 0.15)',
        darkIconColor: '#F6AD55',
      },
    ]
  })

  // Room Type CRUD operations (local state)
  function addRoomType(payload) {
    const nextNum = roomTypes.value.length + 1
    const newRoomType = {
      id: `RT-${String(nextNum).padStart(3, '0')}`,
      name: payload.name.trim(),
      description: payload.description.trim(),
      base_price: Number(payload.base_price),
      max_occupancy: Number(payload.max_occupancy),
      bed_type: payload.bed_type,
      status: payload.status || 'Active',
    }
    roomTypes.value.unshift(newRoomType)
    return newRoomType
  }

  function updateRoomType(id, payload) {
    const idx = roomTypes.value.findIndex((rt) => rt.id === id)
    if (idx !== -1) {
      roomTypes.value[idx] = {
        ...roomTypes.value[idx],
        name: payload.name.trim(),
        description: payload.description.trim(),
        base_price: Number(payload.base_price),
        max_occupancy: Number(payload.max_occupancy),
        bed_type: payload.bed_type,
        status: payload.status,
      }
    }
  }

  function isRoomTypeNameTaken(name, excludeId = null) {
    const normalized = (name || '').trim().toLowerCase()
    return roomTypes.value.some(
      (rt) => rt.id !== excludeId && rt.name.trim().toLowerCase() === normalized
    )
  }

  // Physical Room CRUD operations (local state)
  function addPhysicalRoom(payload) {
    const cleanNumber = String(payload.room_number).trim()
    const newRoom = {
      id: `PRM-${cleanNumber}-${Date.now().toString().slice(-3)}`,
      room_type_id: payload.room_type_id,
      room_number: cleanNumber,
      floor: payload.floor,
      status: payload.status || 'Available',
      description: (payload.description || '').trim(),
    }
    physicalRooms.value.unshift(newRoom)
    return newRoom
  }

  function updatePhysicalRoom(id, payload) {
    const idx = physicalRooms.value.findIndex((r) => r.id === id)
    if (idx !== -1) {
      physicalRooms.value[idx] = {
        ...physicalRooms.value[idx],
        room_type_id: payload.room_type_id,
        room_number: String(payload.room_number).trim(),
        floor: payload.floor,
        status: payload.status,
        description: (payload.description || '').trim(),
      }
    }
  }

  function setPhysicalRoomStatus(id, nextStatus) {
    const idx = physicalRooms.value.findIndex((r) => r.id === id)
    if (idx === -1) return null
    physicalRooms.value[idx] = {
      ...physicalRooms.value[idx],
      status: nextStatus,
    }
    return physicalRooms.value[idx]
  }

  function updatePhysicalRoomHousekeeping(id, housekeepingInfo = {}) {
    const idx = physicalRooms.value.findIndex((r) => r.id === id)
    if (idx === -1) return null
    physicalRooms.value[idx] = {
      ...physicalRooms.value[idx],
      ...housekeepingInfo,
    }
    return physicalRooms.value[idx]
  }

  function isRoomNumberTaken(roomNumber, excludeId = null) {
    const normalized = String(roomNumber || '').trim().toLowerCase()
    if (!normalized) return false
    return physicalRooms.value.some(
      (r) => r.id !== excludeId && r.room_number.trim().toLowerCase() === normalized
    )
  }

  function formatCurrency(amount) {
    const num = Number(amount) || 0
    return `₱${num.toLocaleString('en-PH')}`
  }

  return {
    roomTypes,
    physicalRooms,
    roomTypeMap,
    activeRoomTypes,
    enrichedPhysicalRooms,
    roomsSummaryStats,
    getPhysicalRoomCountByType,
    addRoomType,
    updateRoomType,
    isRoomTypeNameTaken,
    addPhysicalRoom,
    updatePhysicalRoom,
    setPhysicalRoomStatus,
    updatePhysicalRoomHousekeeping,
    isRoomNumberTaken,
    formatCurrency,
  }
}
