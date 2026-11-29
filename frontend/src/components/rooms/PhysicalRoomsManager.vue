<template>
  <div>
    <!-- Status Filter Pills Row -->
    <div class="d-flex flex-column flex-lg-row align-stretch align-lg-center justify-space-between ga-3 mb-3">
      <div class="d-flex flex-wrap align-center ga-1">
        <v-btn
          v-for="st in statusFilterOptions"
          :key="st"
          size="small"
          :variant="selectedStatus === st ? 'flat' : 'tonal'"
          :class="selectedStatus === st ? 'btn-gold' : ''"
          class="text-none font-weight-semibold px-3"
          @click="handleStatusFilter(st)"
        >
          {{ st }}
          <span class="ml-1 text-caption" :style="{ opacity: selectedStatus === st ? 0.92 : 0.72 }">
            ({{ getStatusCount(st) }})
          </span>
        </v-btn>
      </div>

      <div class="d-flex justify-end">
        <v-btn
          prepend-icon="mdi-plus"
          class="btn-gold px-4"
          height="40"
          @click="openAddDialog"
        >
          Add Room
        </v-btn>
      </div>
    </div>

    <!-- Search & Multi-Filter Row: Room Number Search, Room Type Filter, Floor Filter -->
    <v-row dense class="mb-4">
      <v-col cols="12" sm="4" md="4">
        <v-text-field
          v-model="searchQuery"
          placeholder="Search by room number (e.g., 304)..."
          prepend-inner-icon="mdi-magnify"
          density="compact"
          variant="outlined"
          hide-details
          clearable
          @update:model-value="currentPage = 1"
        />
      </v-col>

      <v-col cols="12" sm="4" md="4">
        <v-select
          v-model="selectedRoomTypeId"
          :items="roomTypeFilterItems"
          item-title="title"
          item-value="value"
          prepend-inner-icon="mdi-bed-outline"
          density="compact"
          variant="outlined"
          hide-details
          @update:model-value="currentPage = 1"
        />
      </v-col>

      <v-col cols="12" sm="4" md="4">
        <div class="d-flex align-center ga-2">
          <v-select
            v-model="selectedFloor"
            :items="floorFilterItems"
            prepend-inner-icon="mdi-layers-outline"
            density="compact"
            variant="outlined"
            hide-details
            class="flex-grow-1"
            @update:model-value="currentPage = 1"
          />

          <v-btn
            v-if="hasActiveFilters"
            variant="tonal"
            color="secondary"
            size="small"
            height="40"
            class="text-none font-weight-semibold px-3"
            @click="resetFilters"
          >
            Reset
          </v-btn>
        </div>
      </v-col>
    </v-row>

    <!-- Operational Status Business Rule Banner -->
    <v-alert
      variant="tonal"
      color="info"
      density="compact"
      icon="mdi-Information-outline"
      class="mb-4 text-caption"
    >
      <strong>Operational Condition Note:</strong> Physical room status reflects current front-desk / housekeeping condition (<em>Available</em>, <em>Occupied</em>, <em>Cleaning</em>, <em>Maintenance</em>, <em>Inactive</em>). Front-desk staff assign physical rooms at check-in; future date availability is determined by reservation overlap per room category.
    </v-alert>

    <!-- Physical Rooms Table -->
    <v-table class="resotel-table">
      <thead>
        <tr>
          <th>Room Number</th>
          <th>Room Type</th>
          <th>Floor</th>
          <th>Status</th>
          <th>Description</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <template v-if="paginatedRooms.length > 0">
          <tr
            v-for="room in paginatedRooms"
            :key="room.id"
            class="table-hover-row"
          >
            <td>
              <div class="d-flex align-center ga-2">
                <v-avatar size="34" color="primary" variant="tonal" class="font-weight-bold text-body-2">
                  {{ room.room_number }}
                </v-avatar>
                <div>
                  <div class="font-weight-bold">Room {{ room.room_number }}</div>
                  <div class="text-caption text-medium-emphasis">{{ room.id }}</div>
                </div>
              </div>
            </td>

            <td>
              <div class="font-weight-semibold">{{ room.roomTypeName }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ formatCurrency(room.basePrice) }} / night
                <span
                  v-if="room.roomTypeStatus === 'Inactive'"
                  class="text-error font-weight-semibold ml-1"
                >
                  (Inactive Type)
                </span>
              </div>
            </td>

            <td class="text-no-wrap">
              <v-chip size="x-small" variant="outlined" class="font-weight-medium">
                {{ room.floor }}
              </v-chip>
            </td>

            <td>
              <StatusChip :status="room.status" />
            </td>

            <td style="max-width: 300px">
              <div class="text-body-2 text-truncate" :title="room.description">
                {{ room.description || '—' }}
              </div>
            </td>

            <td class="text-right text-no-wrap">
              <v-btn
                size="small"
                variant="tonal"
                color="primary"
                class="text-none font-weight-semibold mr-1"
                prepend-icon="mdi-eye-outline"
                @click="openViewDialog(room)"
              >
                View
              </v-btn>

              <v-btn
                size="small"
                variant="tonal"
                color="secondary"
                class="text-none font-weight-semibold mr-1"
                prepend-icon="mdi-pencil-outline"
                @click="openEditDialog(room)"
              >
                Edit
              </v-btn>

              <!-- Quick Status Change Menu with Confirmation for Important Transitions -->
              <v-menu location="bottom end">
                <template #activator="{ props }">
                  <v-btn
                    v-bind="props"
                    size="small"
                    variant="text"
                    class="text-none font-weight-semibold"
                    append-icon="mdi-chevron-down"
                  >
                    Status
                  </v-btn>
                </template>
                <v-card min-width="195" class="resotel-card pa-1">
                  <div class="text-caption font-weight-bold px-3 py-1 text-medium-emphasis">
                    Set Operational Status
                  </div>
                  <v-divider class="mb-1" />
                  <v-list density="compact">
                    <v-list-item
                      v-for="st in PHYSICAL_ROOM_STATUSES"
                      :key="st"
                      :disabled="room.status === st"
                      :title="st"
                      @click="handleQuickStatusChange(room, st)"
                    >
                      <template #append>
                        <v-icon
                          v-if="room.status === st"
                          icon="mdi-check"
                          size="16"
                          color="secondary"
                        />
                      </template>
                    </v-list-item>
                  </v-list>
                </v-card>
              </v-menu>
            </td>
          </tr>
        </template>

        <tr v-else>
          <td colspan="6" class="text-center py-8 text-medium-emphasis">
            <v-icon icon="mdi-door-closed-lock" size="28" class="mb-2 d-block mx-auto" />
            No physical rooms match your current search or filter selection.
            <div class="mt-2">
              <v-btn
                size="small"
                variant="text"
                color="secondary"
                class="text-none"
                @click="resetFilters"
              >
                Reset All Filters
              </v-btn>
            </div>
          </td>
        </tr>
      </tbody>
    </v-table>

    <!-- Pagination Footer -->
    <v-divider class="mt-2 mb-3" />
    <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
      <div class="text-caption text-medium-emphasis">
        Showing
        <span class="font-weight-semibold">{{ paginationRangeText }}</span>
        of
        <span class="font-weight-semibold">{{ filteredRooms.length }}</span>
        sample physical rooms
      </div>

      <div class="d-flex align-center ga-3">
        <div class="d-flex align-center ga-2">
          <span class="text-caption text-medium-emphasis">Rows:</span>
          <v-select
            v-model="itemsPerPage"
            :items="[5, 8, 12]"
            density="compact"
            variant="outlined"
            hide-details
            style="width: 74px"
            @update:model-value="currentPage = 1"
          />
        </div>

        <v-pagination
          v-model="currentPage"
          :length="totalPages"
          :total-visible="5"
          density="comfortable"
          active-color="secondary"
          size="small"
        />
      </div>
    </div>

    <!-- Add / Edit Physical Room Dialog -->
    <v-dialog v-model="formDialog" max-width="560" persistent>
      <v-card class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <span class="dummy-badge mb-1">
              {{ isEditMode ? 'Edit Sample Physical Room' : 'New Sample Physical Room' }}
            </span>
            <h3 class="text-h6 font-weight-bold">
              {{ isEditMode ? `Edit Room ${originalRoomNumber}` : 'Add Physical Room' }}
            </h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="closeFormDialog" />
        </div>

        <v-divider class="mb-4" />

        <v-form ref="formRef" @submit.prevent="handleSaveRoom">
          <v-row dense>
            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Room Number (Unique) *
              </label>
              <v-text-field
                v-model="formData.room_number"
                placeholder="e.g., 305 or 502A"
                prepend-inner-icon="mdi-pound"
                :rules="rules.roomNumber"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Floor *
              </label>
              <v-select
                v-model="formData.floor"
                :items="FLOOR_OPTIONS"
                placeholder="Select floor"
                :rules="rules.required"
              />
            </v-col>

            <v-col cols="12" sm="7">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Room Type {{ !isEditMode ? '(Active Categories Only)' : '' }} *
              </label>
              <v-select
                v-model="formData.room_type_id"
                :items="selectableRoomTypesForForm"
                item-title="displayLabel"
                item-value="id"
                placeholder="Select room category"
                :rules="rules.roomType"
              />
            </v-col>

            <v-col cols="12" sm="5">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Operational Status *
              </label>
              <v-select
                v-model="formData.status"
                :items="PHYSICAL_ROOM_STATUSES"
                :rules="rules.required"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Operational Description / Notes *
              </label>
              <v-textarea
                v-model="formData.description"
                variant="outlined"
                density="comfortable"
                rows="3"
                hide-details="auto"
                placeholder="Location wing, view orientation, accessibility notes, or maintenance remarks..."
                :rules="rules.description"
              />
            </v-col>
          </v-row>

          <v-alert
            v-if="requiresStatusConfirmation(originalStatus, formData.status)"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-3 text-caption"
          >
            Changing room status to <strong>{{ formData.status }}</strong> affects operational readiness and will ask for confirmation before saving.
          </v-alert>

          <v-divider class="my-4" />

          <div class="d-flex justify-end ga-2">
            <v-btn variant="text" class="text-none" @click="closeFormDialog">
              Cancel
            </v-btn>
            <v-btn type="submit" class="btn-gold px-5">
              {{ isEditMode ? 'Save Room Changes' : 'Create Physical Room' }}
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- View Physical Room Details Dialog -->
    <v-dialog v-model="viewDialog" max-width="500">
      <v-card v-if="viewingRoom" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <span class="dummy-badge mb-1">Physical Room Record (Sample)</span>
            <h3 class="text-h6 font-weight-bold">Room {{ viewingRoom.room_number }}</h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="viewDialog = false" />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Internal Room ID</span>
            <span class="font-weight-semibold">{{ viewingRoom.id }}</span>
          </div>
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Operational Status</span>
            <StatusChip :status="viewingRoom.status" />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Room Category</span>
            <span class="font-weight-semibold">{{ viewingRoom.roomTypeName }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Category Base Rate</span>
            <span class="font-weight-bold">{{ formatCurrency(viewingRoom.basePrice) }} / night</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Floor Level</span>
            <span class="font-weight-semibold">{{ viewingRoom.floor }}</span>
          </div>
          <div>
            <div class="text-medium-emphasis mb-1">Description &amp; Notes</div>
            <div class="pa-3 rounded-lg bg-surface-variant text-body-2">
              {{ viewingRoom.description || 'No description provided.' }}
            </div>
          </div>
        </div>

        <v-divider class="my-4" />

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="viewDialog = false">
            Close
          </v-btn>
          <v-btn
            class="btn-gold"
            prepend-icon="mdi-pencil-outline"
            @click="switchFromViewToEdit(viewingRoom)"
          >
            Edit Room
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Important Status Change Confirmation Dialog -->
    <v-dialog v-model="confirmStatusDialog" max-width="460" persistent>
      <v-card v-if="pendingStatusChange" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar
            :color="pendingStatusChange.nextStatus === 'Inactive' ? 'error' : 'warning'"
            variant="tonal"
            size="44"
          >
            <v-icon icon="mdi-shield-alert-outline" size="24" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Confirm Room Status Change
            </h3>
            <span class="text-caption text-medium-emphasis">
              Room {{ pendingStatusChange.roomNumber }}
            </span>
          </div>
        </div>

        <p class="text-body-2 text-medium-emphasis mb-3">
          Are you sure you want to change the status of
          <strong>Room {{ pendingStatusChange.roomNumber }}</strong>
          from <strong>{{ pendingStatusChange.previousStatus }}</strong> to
          <strong>{{ pendingStatusChange.nextStatus }}</strong>?
        </p>

        <v-alert
          :type="pendingStatusChange.nextStatus === 'Inactive' ? 'error' : 'warning'"
          variant="tonal"
          density="compact"
          class="text-caption mb-4"
        >
          {{ getStatusChangeAdvisory(pendingStatusChange.nextStatus) }}
        </v-alert>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="cancelPendingStatusChange">
            Cancel
          </v-btn>
          <v-btn
            :color="pendingStatusChange.nextStatus === 'Inactive' ? 'error' : 'warning'"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            @click="confirmPendingStatusChange"
          >
            Confirm ({{ pendingStatusChange.nextStatus }})
          </v-btn>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import {
  useRoomsManagement,
  FLOOR_OPTIONS,
  PHYSICAL_ROOM_STATUSES,
} from '@/composables/useRoomsManagement'

const emit = defineEmits(['notify'])

const {
  roomTypes,
  activeRoomTypes,
  enrichedPhysicalRooms,
  addPhysicalRoom,
  updatePhysicalRoom,
  isRoomNumberTaken,
  formatCurrency,
} = useRoomsManagement()

// Search, Multi-Filters & Pagination State
const statusFilterOptions = ['All', ...PHYSICAL_ROOM_STATUSES]
const selectedStatus = ref('All')
const selectedRoomTypeId = ref('All')
const selectedFloor = ref('All')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(8)

const roomTypeFilterItems = computed(() => [
  { title: 'All Room Types', value: 'All' },
  ...roomTypes.value.map((rt) => ({
    title: `${rt.name}${rt.status === 'Inactive' ? ' (Inactive)' : ''}`,
    value: rt.id,
  })),
])

const floorFilterItems = computed(() => ['All Floors', ...FLOOR_OPTIONS])

const hasActiveFilters = computed(
  () =>
    selectedStatus.value !== 'All' ||
    selectedRoomTypeId.value !== 'All' ||
    (selectedFloor.value !== 'All' && selectedFloor.value !== 'All Floors') ||
    !!(searchQuery.value && searchQuery.value.trim())
)

function getStatusCount(status) {
  if (status === 'All') return enrichedPhysicalRooms.value.length
  return enrichedPhysicalRooms.value.filter((r) => r.status === status).length
}

function handleStatusFilter(status) {
  selectedStatus.value = status
  currentPage.value = 1
}

function resetFilters() {
  selectedStatus.value = 'All'
  selectedRoomTypeId.value = 'All'
  selectedFloor.value = 'All Floors'
  searchQuery.value = ''
  currentPage.value = 1
}

const filteredRooms = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  const floorFilter =
    selectedFloor.value === 'All' || selectedFloor.value === 'All Floors'
      ? null
      : selectedFloor.value

  return enrichedPhysicalRooms.value.filter((room) => {
    if (selectedStatus.value !== 'All' && room.status !== selectedStatus.value) {
      return false
    }
    if (
      selectedRoomTypeId.value !== 'All' &&
      room.room_type_id !== selectedRoomTypeId.value
    ) {
      return false
    }
    if (floorFilter && room.floor !== floorFilter) {
      return false
    }
    if (!q) return true

    return (
      room.room_number.toLowerCase().includes(q) ||
      room.roomTypeName.toLowerCase().includes(q) ||
      room.floor.toLowerCase().includes(q) ||
      (room.description || '').toLowerCase().includes(q)
    )
  })
})

const totalPages = computed(() =>
  Math.max(1, Math.ceil(filteredRooms.value.length / itemsPerPage.value))
)

const paginatedRooms = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  return filteredRooms.value.slice(start, start + itemsPerPage.value)
})

const paginationRangeText = computed(() => {
  const total = filteredRooms.value.length
  if (total === 0) return '0–0'
  const start = (currentPage.value - 1) * itemsPerPage.value + 1
  const end = Math.min(start + itemsPerPage.value - 1, total)
  return `${start}–${end}`
})

// Add / Edit Physical Room Form Dialog
const formDialog = ref(false)
const formRef = ref(null)
const isEditMode = ref(false)
const editingId = ref(null)
const originalRoomNumber = ref('')
const originalStatus = ref('Available')

const formData = ref({
  room_type_id: '',
  room_number: '',
  floor: '1st Floor',
  status: 'Available',
  description: '',
})

/**
 * Business Rule:
 * - Only Active room types are available when creating new physical rooms.
 * - When editing an existing room whose current type was later deactivated,
 *   we still allow viewing it or switching to an Active room type.
 */
const selectableRoomTypesForForm = computed(() => {
  const list = [...activeRoomTypes.value]
  if (isEditMode.value && formData.value.room_type_id) {
    const alreadyInList = list.some((rt) => rt.id === formData.value.room_type_id)
    if (!alreadyInList) {
      const currentRt = roomTypes.value.find((rt) => rt.id === formData.value.room_type_id)
      if (currentRt) list.push(currentRt)
    }
  }
  return list.map((rt) => ({
    ...rt,
    displayLabel: `${rt.name} (${formatCurrency(rt.base_price)}/night)${
      rt.status === 'Inactive' ? ' [Inactive]' : ''
    }`,
  }))
})

const rules = {
  required: [(v) => !!v || 'This field is required.'],
  roomNumber: [
    (v) => !!(v && String(v).trim()) || 'Room number is required.',
    (v) =>
      /^[A-Za-z0-9-]{2,8}$/.test(String(v).trim()) ||
      'Use 2–8 alphanumeric characters (e.g., 101, 304, 502A).',
    (v) =>
      !isRoomNumberTaken(v, editingId.value) ||
      'This room number is already assigned to another physical room.',
  ],
  roomType: [
    (v) => !!v || 'Please select a room type.',
    (v) => {
      if (!isEditMode.value) {
        const found = activeRoomTypes.value.find((rt) => rt.id === v)
        return !!found || 'Only Active room types can be assigned to new physical rooms.'
      }
      return true
    },
  ],
  description: [
    (v) => !!(v && v.trim()) || 'Description is required.',
    (v) => (v && v.trim().length >= 8) || 'Please enter at least 8 characters.',
  ],
}

function openAddDialog() {
  isEditMode.value = false
  editingId.value = null
  originalRoomNumber.value = ''
  originalStatus.value = 'Available'
  formData.value = {
    room_type_id: activeRoomTypes.value[0]?.id || '',
    room_number: '',
    floor: '1st Floor',
    status: 'Available',
    description: '',
  }
  formDialog.value = true
}

function openEditDialog(room) {
  isEditMode.value = true
  editingId.value = room.id
  originalRoomNumber.value = room.room_number
  originalStatus.value = room.status
  formData.value = {
    room_type_id: room.room_type_id,
    room_number: room.room_number,
    floor: room.floor,
    status: room.status,
    description: room.description,
  }
  formDialog.value = true
}

function closeFormDialog() {
  formDialog.value = false
}

// Important Status Change Confirmation Logic
const confirmStatusDialog = ref(false)
const pendingStatusChange = ref(null)

function requiresStatusConfirmation(prevStatus, nextStatus) {
  if (!nextStatus) return false
  if (isEditMode.value && prevStatus === nextStatus) return false
  // Confirm when placing a room into Maintenance, Inactive, or releasing from Occupied
  return (
    nextStatus === 'Maintenance' ||
    nextStatus === 'Inactive' ||
    (isEditMode.value && prevStatus === 'Occupied' && nextStatus !== 'Occupied')
  )
}

function getStatusChangeAdvisory(nextStatus) {
  switch (nextStatus) {
    case 'Maintenance':
      return 'Placing a room Under Maintenance removes it from immediate front-desk check-in assignment and increments the Under Maintenance summary count.'
    case 'Inactive':
      return 'Marking a physical room as Inactive takes it out of operational service until reactivated.'
    case 'Available':
      return 'Confirming Available indicates housekeeping/inspection is complete and the room is operationally ready for check-in assignment.'
    default:
      return 'This action updates the operational condition of the physical room and refreshes the summary statistics.'
  }
}

async function handleSaveRoom() {
  if (!formRef.value) return
  const { valid } = await formRef.value.validate()
  if (!valid) return

  if (requiresStatusConfirmation(originalStatus.value, formData.value.status)) {
    pendingStatusChange.value = {
      source: 'form',
      roomId: editingId.value,
      roomNumber: formData.value.room_number,
      previousStatus: isEditMode.value ? originalStatus.value : 'Available',
      nextStatus: formData.value.status,
    }
    confirmStatusDialog.value = true
    return
  }

  commitFormSave()
}

function commitFormSave() {
  if (isEditMode.value && editingId.value) {
    updatePhysicalRoom(editingId.value, { ...formData.value })
    emit('notify', `Room ${formData.value.room_number} updated.`)
  } else {
    const created = addPhysicalRoom({ ...formData.value })
    emit('notify', `Room ${created.room_number} added to ${created.floor}.`)
  }
  formDialog.value = false
}

function handleQuickStatusChange(room, nextStatus) {
  if (room.status === nextStatus) return

  if (
    nextStatus === 'Maintenance' ||
    nextStatus === 'Inactive' ||
    room.status === 'Occupied' ||
    room.status === 'Maintenance'
  ) {
    pendingStatusChange.value = {
      source: 'quick',
      room,
      roomId: room.id,
      roomNumber: room.room_number,
      previousStatus: room.status,
      nextStatus,
    }
    confirmStatusDialog.value = true
    return
  }

  updatePhysicalRoom(room.id, { ...room, status: nextStatus })
  emit('notify', `Room ${room.room_number} status changed to ${nextStatus}.`)
}

function confirmPendingStatusChange() {
  if (!pendingStatusChange.value) return

  if (pendingStatusChange.value.source === 'form') {
    commitFormSave()
  } else if (pendingStatusChange.value.source === 'quick') {
    const { room, nextStatus } = pendingStatusChange.value
    updatePhysicalRoom(room.id, { ...room, status: nextStatus })
    emit('notify', `Room ${room.room_number} status updated to ${nextStatus}.`)
  }

  confirmStatusDialog.value = false
  pendingStatusChange.value = null
}

function cancelPendingStatusChange() {
  confirmStatusDialog.value = false
  pendingStatusChange.value = null
}

// View Details Dialog
const viewDialog = ref(false)
const viewingRoom = ref(null)

function openViewDialog(room) {
  viewingRoom.value = room
  viewDialog.value = true
}

function switchFromViewToEdit(room) {
  viewDialog.value = false
  openEditDialog(room)
}

defineExpose({
  openAddDialog,
})
</script>

<style scoped>
.table-hover-row {
  transition: background-color 0.14s ease;
}

.table-hover-row:hover {
  background-color: rgba(213, 173, 82, 0.06);
}
</style>
