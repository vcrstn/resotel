import { ref, computed } from 'vue'
import { sampleMaintenanceRequests } from '@/services/dummyData'
import { useRoomsManagement } from '@/composables/useRoomsManagement'
import { useHousekeepingManagement } from '@/composables/useHousekeepingManagement'

export const MAINTENANCE_LOCATION_TYPES = ['Guest Room', 'Common Area']

export const MAINTENANCE_CATEGORIES = [
  'Electrical',
  'Plumbing',
  'Air Conditioning',
  'Furniture',
  'General',
  'Other',
]

export const MAINTENANCE_PRIORITIES = ['Low', 'Normal', 'High', 'Urgent']

export const MAINTENANCE_STATUSES = ['Pending', 'In Progress', 'Completed']

// Frontend testing technician roster (without a separate employee management module)
export const MAINTENANCE_TECHNICIANS = [
  'Ramon Dela Torre',
  'Joel Navarro',
  'Arnel Soriano',
  'Danilo Mercado',
]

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

const maintenanceRequests = ref(sampleMaintenanceRequests.map((r) => ({ ...r })))

export function useMaintenanceManagement() {
  const {
    enrichedPhysicalRooms,
    setPhysicalRoomStatus,
    updatePhysicalRoomHousekeeping,
  } = useRoomsManagement()

  const { hasActiveTaskForRoom, assignTask } = useHousekeepingManagement()

  const roomLookup = computed(() => {
    const map = {}
    for (const rm of enrichedPhysicalRooms.value) {
      map[rm.id] = rm
    }
    return map
  })

  // Enriched physical rooms available for Guest Room maintenance selection (all non-Inactive rooms)
  const selectableRooms = computed(() =>
    enrichedPhysicalRooms.value
      .filter((rm) => rm.status !== 'Inactive')
      .slice()
      .sort((a, b) =>
        String(a.room_number).localeCompare(String(b.room_number), undefined, {
          numeric: true,
        })
      )
  )

  const enrichedRequests = computed(() =>
    maintenanceRequests.value.map((req) => {
      const room = req.locationType === 'Guest Room' ? roomLookup.value[req.roomId] : null
      const locationLabel =
        req.locationType === 'Guest Room'
          ? room
            ? `Room ${room.room_number}`
            : 'Unknown Room'
          : req.commonLocation || 'Common Area'
      const locationSublabel =
        req.locationType === 'Guest Room'
          ? room
            ? `${room.roomTypeName} · ${room.status}`
            : 'Guest Room'
          : 'Common Area'

      return {
        ...req,
        roomNumber: room ? room.room_number : '',
        roomTypeName: room ? room.roomTypeName : '',
        roomStatus: room ? room.status : '',
        locationLabel,
        locationSublabel,
        hasActiveHousekeepingTask:
          req.locationType === 'Guest Room' && room ? hasActiveTaskForRoom(room.id) : false,
      }
    })
  )

  const summaryStats = computed(() => {
    const total = maintenanceRequests.value.length
    const pending = maintenanceRequests.value.filter((r) => r.status === 'Pending').length
    const inProgress = maintenanceRequests.value.filter((r) => r.status === 'In Progress').length
    const completed = maintenanceRequests.value.filter((r) => r.status === 'Completed').length

    return [
      {
        id: 'mnt-total',
        title: 'Total Requests',
        value: String(total),
        icon: 'mdi-wrench-outline',
        iconBg: 'rgba(20, 34, 71, 0.1)',
        iconColor: '#142247',
        darkIconBg: 'rgba(239, 191, 4, 0.14)',
        darkIconColor: '#EFBF04',
      },
      {
        id: 'mnt-pending',
        title: 'Pending',
        value: String(pending),
        icon: 'mdi-clock-outline',
        iconBg: 'rgba(217, 119, 6, 0.13)',
        iconColor: '#D97706',
        darkIconBg: 'rgba(246, 173, 85, 0.15)',
        darkIconColor: '#F6AD55',
      },
      {
        id: 'mnt-in-progress',
        title: 'In Progress',
        value: String(inProgress),
        icon: 'mdi-tools',
        iconBg: 'rgba(43, 108, 176, 0.12)',
        iconColor: '#2B6CB0',
        darkIconBg: 'rgba(99, 179, 237, 0.15)',
        darkIconColor: '#63B3ED',
      },
      {
        id: 'mnt-completed',
        title: 'Completed',
        value: String(completed),
        icon: 'mdi-check-circle-outline',
        iconBg: 'rgba(46, 125, 50, 0.12)',
        iconColor: '#2E7D32',
        darkIconBg: 'rgba(72, 187, 120, 0.15)',
        darkIconColor: '#48BB78',
      },
    ]
  })

  function generateNextRequestId() {
    const highestSuffix = maintenanceRequests.value.reduce((maxVal, item) => {
      const match = String(item.id).match(/(\d+)$/)
      const num = match ? Number(match[1]) : 0
      return num > maxVal ? num : maxVal
    }, 0)
    return `MNT-${String(highestSuffix + 1).padStart(3, '0')}`
  }

  function validateLocationAndFields(payload) {
    const locationType = MAINTENANCE_LOCATION_TYPES.includes(payload?.locationType)
      ? payload.locationType
      : ''
    if (!locationType) {
      throw new Error('Please select a valid location type.')
    }

    let room = null
    let commonLocation = ''
    if (locationType === 'Guest Room') {
      room = roomLookup.value[payload?.roomId]
      if (!room) {
        throw new Error('Selected guest room does not exist.')
      }
      if (room.status === 'Inactive') {
        throw new Error(`Room ${room.room_number} is Inactive and cannot be selected.`)
      }
    } else {
      commonLocation = String(payload?.commonLocation || '').trim()
      if (!commonLocation) {
        throw new Error('Common area location is required.')
      }
    }

    const category = MAINTENANCE_CATEGORIES.includes(payload?.category) ? payload.category : ''
    if (!category) {
      throw new Error('Please select a valid issue category.')
    }

    const description = String(payload?.description || '').trim()
    if (!description) {
      throw new Error('Issue description is required.')
    }

    const priority = MAINTENANCE_PRIORITIES.includes(payload?.priority)
      ? payload.priority
      : 'Normal'

    const assignedTechnician = String(payload?.assignedTechnician || '').trim()
    if (!assignedTechnician) {
      throw new Error('Assigned technician is required.')
    }

    return {
      locationType,
      room,
      commonLocation,
      category,
      description,
      priority,
      assignedTechnician,
      notes: String(payload?.notes || '').trim(),
    }
  }

  function maybeMarkRoomUnderMaintenance(room, shouldMark) {
    if (!shouldMark || !room) return
    if (room.status === 'Occupied' || room.status === 'Inactive') return
    if (room.status !== 'Maintenance') {
      setPhysicalRoomStatus(room.id, 'Maintenance')
    }
  }

  function logRequest(payload) {
    const validated = validateLocationAndFields(payload)
    const timestamp = getCurrentTimestampLabel()

    const newRequest = {
      id: generateNextRequestId(),
      locationType: validated.locationType,
      roomId: validated.room ? validated.room.id : '',
      commonLocation: validated.commonLocation,
      category: validated.category,
      description: validated.description,
      priority: validated.priority,
      assignedTechnician: validated.assignedTechnician,
      dateReported: timestamp,
      status: 'Pending',
      startedAt: null,
      completedAt: null,
      resolutionNotes: '',
      notes: validated.notes,
    }

    maintenanceRequests.value.unshift(newRequest)

    // Only Guest Room major repairs optionally set Maintenance status (never alter Occupied or Common Area)
    if (validated.locationType === 'Guest Room' && payload?.markUnderMaintenance) {
      maybeMarkRoomUnderMaintenance(validated.room, true)
    }

    return newRequest
  }

  function updateRequest(requestId, payload) {
    const idx = maintenanceRequests.value.findIndex((r) => r.id === requestId)
    if (idx === -1) {
      throw new Error('Maintenance request not found.')
    }

    const existing = maintenanceRequests.value[idx]
    const merged = {
      locationType: payload?.locationType ?? existing.locationType,
      roomId: payload?.roomId !== undefined ? payload.roomId : existing.roomId,
      commonLocation:
        payload?.commonLocation !== undefined
          ? payload.commonLocation
          : existing.commonLocation,
      category: payload?.category ?? existing.category,
      description:
        payload?.description !== undefined ? payload.description : existing.description,
      priority: payload?.priority ?? existing.priority,
      assignedTechnician:
        payload?.assignedTechnician !== undefined
          ? payload.assignedTechnician
          : existing.assignedTechnician,
      notes: payload?.notes !== undefined ? payload.notes : existing.notes,
    }

    const validated = validateLocationAndFields(merged)

    // Preserve existing status (never auto-complete on edit)
    maintenanceRequests.value[idx] = {
      ...existing,
      locationType: validated.locationType,
      roomId: validated.room ? validated.room.id : '',
      commonLocation: validated.commonLocation,
      category: validated.category,
      description: validated.description,
      priority: validated.priority,
      assignedTechnician: validated.assignedTechnician,
      notes: validated.notes,
    }

    if (
      existing.status !== 'Completed' &&
      validated.locationType === 'Guest Room' &&
      payload?.markUnderMaintenance
    ) {
      maybeMarkRoomUnderMaintenance(validated.room, true)
    }

    return maintenanceRequests.value[idx]
  }

  function reassignTechnician(requestId, assignedTechnician) {
    return updateRequest(requestId, { assignedTechnician })
  }

  function startRequest(requestId) {
    const idx = maintenanceRequests.value.findIndex((r) => r.id === requestId)
    if (idx === -1) {
      throw new Error('Maintenance request not found.')
    }

    const existing = maintenanceRequests.value[idx]
    if (existing.status !== 'Pending') {
      throw new Error('Only pending maintenance requests can be started.')
    }

    const timestamp = getCurrentTimestampLabel()
    maintenanceRequests.value[idx] = {
      ...existing,
      status: 'In Progress',
      startedAt: timestamp,
    }

    return maintenanceRequests.value[idx]
  }

  function prepareRepairedRoomForHousekeeping(roomId) {
    const room = roomLookup.value[roomId]
    if (!room) return null
    if (room.status === 'Maintenance') {
      return setPhysicalRoomStatus(room.id, 'Cleaning')
    }
    return room
  }

  function completeRequest(requestId, payload = {}) {
    const idx = maintenanceRequests.value.findIndex((r) => r.id === requestId)
    if (idx === -1) {
      throw new Error('Maintenance request not found.')
    }

    const existing = maintenanceRequests.value[idx]
    if (existing.status !== 'In Progress') {
      throw new Error('Only in-progress maintenance requests can be marked completed.')
    }

    const resolutionNotes = String(payload?.resolutionNotes || '').trim()
    if (!resolutionNotes) {
      throw new Error('Resolution notes are required when completing a maintenance request.')
    }

    const timestamp = getCurrentTimestampLabel()
    const completed = {
      ...existing,
      status: 'Completed',
      completedAt: timestamp,
      resolutionNotes,
    }
    maintenanceRequests.value[idx] = completed

    let housekeepingTaskCreated = null
    if (existing.locationType === 'Guest Room' && existing.roomId) {
      const room = roomLookup.value[existing.roomId]
      if (room) {
        updatePhysicalRoomHousekeeping(room.id, {
          lastMaintenanceAt: timestamp,
          lastMaintenanceIssue: existing.description,
          lastTechnician: existing.assignedTechnician,
        })

        // Do NOT automatically mark room Available or alter Occupied rooms.
        // Only if admin explicitly requested post-repair Housekeeping AND no active HK task exists:
        if (
          payload?.scheduleHousekeeping &&
          room.status !== 'Occupied' &&
          room.status !== 'Inactive' &&
          !hasActiveTaskForRoom(room.id)
        ) {
          if (room.status === 'Maintenance') {
            setPhysicalRoomStatus(room.id, 'Cleaning')
          }
          housekeepingTaskCreated = assignTask({
            roomId: room.id,
            taskType: 'Inspection',
            assignedStaff: 'Elena Mendoza',
            priority: existing.priority === 'Urgent' ? 'High' : 'Normal',
            notes: `Post-repair check for ${existing.id}`,
          })
        }
      }
    }

    return {
      request: completed,
      room:
        existing.locationType === 'Guest Room' && existing.roomId
          ? roomLookup.value[existing.roomId] || null
          : null,
      housekeepingTaskCreated,
    }
  }

  return {
    maintenanceRequests,
    enrichedRequests,
    selectableRooms,
    summaryStats,
    logRequest,
    updateRequest,
    reassignTechnician,
    startRequest,
    completeRequest,
    prepareRepairedRoomForHousekeeping,
  }
}
