<template>
  <div>
    <!-- Compact Toolbar: Status Filter Pills + Search & Filters -->
    <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
      <!-- Status Filter Pills -->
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

      <!-- Compact Filters: Room Type, Floor & Search -->
      <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
        <v-select
          v-model="selectedRoomTypeId"
          :items="roomTypeFilterItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          style="min-width: 175px"
          @update:model-value="currentPage = 1"
        />

        <v-select
          v-model="selectedFloor"
          :items="floorFilterItems"
          density="compact"
          variant="outlined"
          hide-details
          style="min-width: 140px"
          @update:model-value="currentPage = 1"
        />

        <v-text-field
          v-model="searchQuery"
          placeholder="Search room #..."
          prepend-inner-icon="mdi-magnify"
          density="compact"
          variant="outlined"
          hide-details
          clearable
          style="min-width: 190px"
          @update:model-value="currentPage = 1"
        />

        <v-btn
          v-if="hasActiveFilters"
          variant="text"
          color="secondary"
          size="small"
          class="text-none font-weight-semibold"
          @click="resetFilters"
        >
          Reset
        </v-btn>
      </div>
    </div>

    <!-- Minimalist Physical Rooms Table: Room Number | Room Type | Floor | Status | Actions -->
    <v-table class="resotel-table">
      <thead>
        <tr>
          <th>Room Number</th>
          <th>Room Type</th>
          <th>Floor</th>
          <th>Status</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <template v-if="paginatedRooms.length > 0">
          <tr
            v-for="room in paginatedRooms"
            :key="room.id"
            class="clickable-row"
            tabindex="0"
            role="button"
            :aria-label="`View details for Room ${room.room_number}`"
            @click="openViewDialog(room)"
            @keydown="onClickableRowKeydown($event, () => openViewDialog(room))"
          >
            <td class="font-weight-bold text-no-wrap">
              <span class="clickable-row__title">
                Room {{ room.room_number }}
              </span>
            </td>

            <td>
              <span class="font-weight-medium">{{ room.roomTypeName }}</span>
              <span
                v-if="room.roomTypeStatus === 'Inactive'"
                class="text-caption text-error font-weight-semibold ml-1"
              >
                (Inactive)
              </span>
            </td>

            <td class="text-no-wrap text-medium-emphasis">
              {{ room.floor }}
            </td>

            <td>
              <StatusChip :status="room.status" />
            </td>

            <td class="text-right text-no-wrap">
              <v-btn
                size="small"
                variant="text"
                color="secondary"
                class="text-none font-weight-semibold"
                @click.stop="openEditDialog(room)"
              >
                Edit
              </v-btn>

              <!-- Compact Overflow Menu for Quick Status Change -->
              <span class="d-inline-block" @click.stop>
                <v-menu location="bottom end">
                <template #activator="{ props }">
                  <v-btn
                    v-bind="props"
                    icon="mdi-dots-vertical"
                    variant="text"
                    size="small"
                    color="medium-emphasis"
                    aria-label="Room actions"
                  />
                </template>
                <v-card min-width="185" class="resotel-card pa-1">
                  <div class="text-caption font-weight-semibold px-3 py-1 text-medium-emphasis">
                    Change Status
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
              </span>
            </td>
          </tr>
        </template>

        <tr v-else>
          <td colspan="5" class="text-center py-8 text-medium-emphasis">
            <v-icon icon="mdi-door-closed-lock" size="26" class="mb-2 d-block mx-auto" />
            No physical rooms match your search or filters.
            <div class="mt-2">
              <v-btn
                size="small"
                variant="text"
                color="secondary"
                class="text-none"
                @click="resetFilters"
              >
                Reset Filters
              </v-btn>
            </div>
          </td>
        </tr>
      </tbody>
    </v-table>

    <!-- Compact Pagination Footer -->
    <v-divider class="mt-2 mb-3" />
    <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
      <div class="text-caption text-medium-emphasis">
        Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
        <span class="font-weight-semibold">{{ filteredRooms.length }}</span>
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
            style="width: 72px"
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
    <v-dialog v-model="formDialog" max-width="540" persistent>
      <v-card class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <h3 class="text-h6 font-weight-bold">
            {{ isEditMode ? `Edit Room ${originalRoomNumber}` : 'Add Physical Room' }}
          </h3>
          <v-btn icon="mdi-close" variant="text" size="small" @click="closeFormDialog" />
        </div>

        <v-divider class="mb-4" />

        <v-form ref="formRef" @submit.prevent="handleSaveRoom">
          <v-row dense>
            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Room Number *
              </label>
              <v-text-field
                v-model="formData.room_number"
                placeholder="e.g., 305 or 502A"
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
                Room Type *
              </label>
              <v-select
                v-model="formData.room_type_id"
                :items="selectableRoomTypesForForm"
                item-title="displayLabel"
                item-value="id"
                placeholder="Select room type"
                :rules="rules.roomType"
              />
            </v-col>

            <v-col cols="12" sm="5">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Status *
              </label>
              <v-select
                v-model="formData.status"
                :items="PHYSICAL_ROOM_STATUSES"
                :rules="rules.required"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Description *
              </label>
              <v-textarea
                v-model="formData.description"
                variant="outlined"
                density="comfortable"
                rows="3"
                hide-details="auto"
                placeholder="Location wing, view orientation, or notes..."
                :rules="rules.description"
              />
            </v-col>
          </v-row>

          <v-divider class="my-4" />

          <div class="d-flex justify-end ga-2">
            <v-btn variant="text" class="text-none" @click="closeFormDialog">
              Cancel
            </v-btn>
            <v-btn type="submit" class="btn-gold px-5">
              {{ isEditMode ? 'Save Changes' : 'Add Physical Room' }}
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- View Physical Room Details Dialog (Includes ID, Base Rate & Description) -->
    <v-dialog v-model="viewDialog" max-width="480">
      <v-card v-if="viewingRoom" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <div class="text-caption text-medium-emphasis">{{ viewingRoom.id }}</div>
            <h3 class="text-h6 font-weight-bold">Room {{ viewingRoom.room_number }}</h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="viewDialog = false" />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Status</span>
            <StatusChip :status="viewingRoom.status" />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Room Type</span>
            <span class="font-weight-semibold">{{ viewingRoom.roomTypeName }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Base Price / Night</span>
            <span class="font-weight-bold">{{ formatCurrency(viewingRoom.basePrice) }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Floor</span>
            <span class="font-weight-semibold">{{ viewingRoom.floor }}</span>
          </div>
          <div>
            <div class="text-medium-emphasis mb-1">Description</div>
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
            Edit
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Important Status Change Confirmation Dialog -->
    <v-dialog v-model="confirmStatusDialog" max-width="440" persistent>
      <v-card v-if="pendingStatusChange" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar
            :color="pendingStatusChange.nextStatus === 'Inactive' ? 'error' : 'warning'"
            variant="tonal"
            size="40"
          >
            <v-icon icon="mdi-shield-alert-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Confirm Status Change
            </h3>
            <span class="text-caption text-medium-emphasis">
              Room {{ pendingStatusChange.roomNumber }}
            </span>
          </div>
        </div>

        <p class="text-body-2 text-medium-emphasis mb-4">
          Change <strong>Room {{ pendingStatusChange.roomNumber }}</strong> from
          <strong>{{ pendingStatusChange.previousStatus }}</strong> to
          <strong>{{ pendingStatusChange.nextStatus }}</strong>?
        </p>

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
            Confirm
          </v-btn>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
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
const selectedFloor = ref('All Floors')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(8)

const roomTypeFilterItems = computed(() => [
  { title: 'All Room Types', value: 'All' },
  ...roomTypes.value.map((rt) => ({
    title: rt.name,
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
  return (
    nextStatus === 'Maintenance' ||
    nextStatus === 'Inactive' ||
    (isEditMode.value && prevStatus === 'Occupied' && nextStatus !== 'Occupied')
  )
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
    emit('notify', `Room ${created.room_number} added.`)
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
  emit('notify', `Room ${room.room_number} marked ${nextStatus}.`)
}

function confirmPendingStatusChange() {
  if (!pendingStatusChange.value) return

  if (pendingStatusChange.value.source === 'form') {
    commitFormSave()
  } else if (pendingStatusChange.value.source === 'quick') {
    const { room, nextStatus } = pendingStatusChange.value
    updatePhysicalRoom(room.id, { ...room, status: nextStatus })
    emit('notify', `Room ${room.room_number} marked ${nextStatus}.`)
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
