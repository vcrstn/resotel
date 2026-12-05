import { ref, computed } from 'vue'
import { sampleHousekeepingTasks } from '@/services/dummyData'
import { useRoomsManagement } from '@/composables/useRoomsManagement'

export const HOUSEKEEPING_TASK_TYPES = ['Cleaning', 'Room Preparation', 'Inspection']
export const HOUSEKEEPING_PRIORITIES = ['Low', 'Normal', 'High']
export const HOUSEKEEPING_STATUSES = ['Pending', 'In Progress', 'Completed']
export const HOUSEKEEPING_STAFF = [
  'Elena Mendoza',
  'Marco Reyes',
  'Liza Villanueva',
  'Carlo Bautista',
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

const housekeepingTasks = ref(sampleHousekeepingTasks.map((t) => ({ ...t })))

export function useHousekeepingManagement() {
  const { enrichedPhysicalRooms, updatePhysicalRoomHousekeeping } = useRoomsManagement()

  const roomLookup = computed(() => {
    const map = {}
    for (const rm of enrichedPhysicalRooms.value) {
      map[rm.id] = rm
    }
    return map
  })

  // Dynamically enrich each housekeeping task with live physical room & room type info
  const enrichedTasks = computed(() =>
    housekeepingTasks.value.map((task) => {
      const room = roomLookup.value[task.roomId]
      return {
        ...task,
        roomNumber: room ? room.room_number : '—',
        roomTypeName: room ? room.roomTypeName : 'Unassigned',
        roomFloor: room ? room.floor : '',
        roomStatus: room ? room.status : 'Unknown',
      }
    })
  )

  // Only rooms not under Maintenance or Inactive are eligible for new housekeeping assignments
  const eligibleRooms = computed(() =>
    enrichedPhysicalRooms.value
      .filter((rm) => rm.status !== 'Maintenance' && rm.status !== 'Inactive')
      .slice()
      .sort((a, b) =>
        String(a.room_number).localeCompare(String(b.room_number), undefined, {
          numeric: true,
        })
      )
  )

  const summaryStats = computed(() => {
    const total = housekeepingTasks.value.length
    const pending = housekeepingTasks.value.filter((t) => t.status === 'Pending').length
    const inProgress = housekeepingTasks.value.filter((t) => t.status === 'In Progress').length
    const completed = housekeepingTasks.value.filter((t) => t.status === 'Completed').length

    return [
      {
        id: 'hk-total',
        title: 'Total Tasks',
        value: String(total),
        icon: 'mdi-clipboard-list-outline',
        iconBg: 'rgba(20, 34, 71, 0.1)',
        iconColor: '#142247',
        darkIconBg: 'rgba(239, 191, 4, 0.14)',
        darkIconColor: '#EFBF04',
      },
      {
        id: 'hk-pending',
        title: 'Pending',
        value: String(pending),
        icon: 'mdi-clock-outline',
        iconBg: 'rgba(217, 119, 6, 0.13)',
        iconColor: '#D97706',
        darkIconBg: 'rgba(246, 173, 85, 0.15)',
        darkIconColor: '#F6AD55',
      },
      {
        id: 'hk-in-progress',
        title: 'In Progress',
        value: String(inProgress),
        icon: 'mdi-broom',
        iconBg: 'rgba(43, 108, 176, 0.12)',
        iconColor: '#2B6CB0',
        darkIconBg: 'rgba(99, 179, 237, 0.15)',
        darkIconColor: '#63B3ED',
      },
      {
        id: 'hk-completed',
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

  function generateNextTaskId() {
    const highestSuffix = housekeepingTasks.value.reduce((maxVal, item) => {
      const match = String(item.id).match(/(\d+)$/)
      const num = match ? Number(match[1]) : 0
      return num > maxVal ? num : maxVal
    }, 0)
    return `HK-${String(highestSuffix + 1).padStart(3, '0')}`
  }

  function validateRoomEligibility(roomId) {
    const room = roomLookup.value[roomId]
    if (!room) {
      throw new Error('Selected physical room does not exist.')
    }
    if (room.status === 'Maintenance') {
      throw new Error(
        `Room ${room.room_number} is currently under Maintenance and cannot be assigned a housekeeping task.`
      )
    }
    if (room.status === 'Inactive') {
      throw new Error(`Room ${room.room_number} is Inactive and cannot be assigned a task.`)
    }
    return room
  }

  function assignTask(payload) {
    const room = validateRoomEligibility(payload?.roomId)

    const taskType = HOUSEKEEPING_TASK_TYPES.includes(payload?.taskType)
      ? payload.taskType
      : ''
    if (!taskType) {
      throw new Error('Please select a valid task type.')
    }

    const assignedStaff = String(payload?.assignedStaff || '').trim()
    if (!assignedStaff) {
      throw new Error('Assigned staff is required.')
    }

    const priority = HOUSEKEEPING_PRIORITIES.includes(payload?.priority)
      ? payload.priority
      : 'Normal'

    const newTask = {
      id: generateNextTaskId(),
      roomId: room.id,
      taskType,
      assignedStaff,
      priority,
      status: 'Pending',
      notes: String(payload?.notes || '').trim(),
      createdAt: getCurrentTimestampLabel(),
      startedAt: null,
      completedAt: null,
    }

    housekeepingTasks.value.unshift(newTask)
    return newTask
  }

  function updateTask(taskId, payload) {
    const idx = housekeepingTasks.value.findIndex((t) => t.id === taskId)
    if (idx === -1) {
      throw new Error('Housekeeping task not found.')
    }

    const existing = housekeepingTasks.value[idx]
    const targetRoomId = payload?.roomId || existing.roomId
    if (targetRoomId !== existing.roomId || existing.status !== 'Completed') {
      validateRoomEligibility(targetRoomId)
    }

    const taskType = HOUSEKEEPING_TASK_TYPES.includes(payload?.taskType)
      ? payload.taskType
      : existing.taskType
    const assignedStaff =
      payload?.assignedStaff !== undefined
        ? String(payload.assignedStaff || '').trim()
        : existing.assignedStaff
    if (!assignedStaff) {
      throw new Error('Assigned staff is required.')
    }
    const priority = HOUSEKEEPING_PRIORITIES.includes(payload?.priority)
      ? payload.priority
      : existing.priority

    housekeepingTasks.value[idx] = {
      ...existing,
      roomId: targetRoomId,
      taskType,
      assignedStaff,
      priority,
      notes:
        payload?.notes !== undefined
          ? String(payload.notes || '').trim()
          : existing.notes,
    }

    return housekeepingTasks.value[idx]
  }

  function reassignTask(taskId, assignedStaff) {
    return updateTask(taskId, { assignedStaff })
  }

  function startTask(taskId) {
    const idx = housekeepingTasks.value.findIndex((t) => t.id === taskId)
    if (idx === -1) {
      throw new Error('Housekeeping task not found.')
    }

    const existing = housekeepingTasks.value[idx]
    if (existing.status !== 'Pending') {
      throw new Error('Only pending tasks can be started.')
    }

    const timestamp = getCurrentTimestampLabel()
    housekeepingTasks.value[idx] = {
      ...existing,
      status: 'In Progress',
      startedAt: timestamp,
    }
    return housekeepingTasks.value[idx]
  }

  function completeTask(taskId) {
    const idx = housekeepingTasks.value.findIndex((t) => t.id === taskId)
    if (idx === -1) {
      throw new Error('Housekeeping task not found.')
    }

    const existing = housekeepingTasks.value[idx]
    if (existing.status !== 'In Progress') {
      throw new Error('Only in-progress tasks can be marked as completed.')
    }

    const timestamp = getCurrentTimestampLabel()
    const completedTask = {
      ...existing,
      status: 'Completed',
      completedAt: timestamp,
    }
    housekeepingTasks.value[idx] = completedTask

    // Sync housekeeping metadata on the physical room record WITHOUT overwriting occupancy, reservation, or maintenance status
    const room = roomLookup.value[existing.roomId]
    if (room) {
      updatePhysicalRoomHousekeeping(room.id, {
        lastHousekeepingAt: timestamp,
        lastHousekeepingTask: existing.taskType,
        lastCleanedBy: existing.assignedStaff,
      })
    }

    return {
      task: completedTask,
      room: roomLookup.value[existing.roomId] || null,
    }
  }

  function hasActiveTaskForRoom(roomId) {
    if (!roomId) return false
    return housekeepingTasks.value.some(
      (t) => t.roomId === roomId && (t.status === 'Pending' || t.status === 'In Progress')
    )
  }

  return {
    housekeepingTasks,
    enrichedTasks,
    eligibleRooms,
    summaryStats,
    hasActiveTaskForRoom,
    assignTask,
    updateTask,
    reassignTask,
    startTask,
    completeTask,
  }
}
