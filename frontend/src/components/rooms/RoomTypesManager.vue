<template>
  <div>
    <!-- Toolbar: Status Filter Pills, Search & Add Room Type Button -->
    <div class="d-flex flex-column flex-md-row align-stretch align-md-center justify-space-between ga-3 mb-4">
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

      <!-- Search + Add CTA -->
      <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
        <v-text-field
          v-model="searchQuery"
          placeholder="Search room type, bed, or description..."
          prepend-inner-icon="mdi-magnify"
          density="compact"
          variant="outlined"
          hide-details
          clearable
          style="min-width: 265px"
          @update:model-value="currentPage = 1"
        />

        <v-btn
          prepend-icon="mdi-plus"
          class="btn-gold px-4"
          height="40"
          @click="openAddDialog"
        >
          Add Room Type
        </v-btn>
      </div>
    </div>

    <!-- Business Rule Banner -->
    <v-alert
      variant="tonal"
      color="secondary"
      density="compact"
      icon="mdi-information-outline"
      class="mb-4 text-caption"
    >
      <strong>Booking Category Policy:</strong> Guests reserve a <em>Room Type</em> rather than a specific room number. Only <strong>Active</strong> room types are available for new reservations and new physical room assignments.
    </v-alert>

    <!-- Room Types Table -->
    <v-table class="resotel-table">
      <thead>
        <tr>
          <th>Room Type Name</th>
          <th>Description</th>
          <th>Base Price / Night</th>
          <th>Max Occupancy</th>
          <th>Bed Type</th>
          <th>Status</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <template v-if="paginatedRoomTypes.length > 0">
          <tr
            v-for="rt in paginatedRoomTypes"
            :key="rt.id"
            class="table-hover-row"
          >
            <td>
              <div class="font-weight-bold">{{ rt.name }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ rt.id }} • {{ getPhysicalRoomCountByType(rt.id) }} linked room(s)
              </div>
            </td>
            <td style="max-width: 310px">
              <div class="text-body-2 text-truncate" :title="rt.description">
                {{ rt.description }}
              </div>
            </td>
            <td class="font-weight-bold text-no-wrap">
              {{ formatCurrency(rt.base_price) }}
              <span class="text-caption text-medium-emphasis font-weight-regular">/ night</span>
            </td>
            <td class="text-no-wrap">
              <v-icon icon="mdi-account-multiple-outline" size="16" class="mr-1 text-medium-emphasis" />
              {{ rt.max_occupancy }} {{ rt.max_occupancy === 1 ? 'Guest' : 'Guests' }}
            </td>
            <td class="text-no-wrap">
              <v-icon icon="mdi-bed-king-outline" size="16" class="mr-1 text-medium-emphasis" />
              {{ rt.bed_type }}
            </td>
            <td>
              <StatusChip :status="rt.status" />
            </td>
            <td class="text-right text-no-wrap">
              <v-btn
                size="small"
                variant="tonal"
                color="primary"
                class="text-none font-weight-semibold mr-1"
                prepend-icon="mdi-eye-outline"
                @click="openViewDialog(rt)"
              >
                View
              </v-btn>
              <v-btn
                size="small"
                variant="tonal"
                color="secondary"
                class="text-none font-weight-semibold mr-1"
                prepend-icon="mdi-pencil-outline"
                @click="openEditDialog(rt)"
              >
                Edit
              </v-btn>
              <v-btn
                size="small"
                variant="text"
                :color="rt.status === 'Active' ? 'error' : 'success'"
                class="text-none font-weight-semibold"
                :prepend-icon="rt.status === 'Active' ? 'mdi-cancel' : 'mdi-check-circle-outline'"
                @click="promptToggleStatus(rt)"
              >
                {{ rt.status === 'Active' ? 'Deactivate' : 'Activate' }}
              </v-btn>
            </td>
          </tr>
        </template>
        <tr v-else>
          <td colspan="7" class="text-center py-8 text-medium-emphasis">
            <v-icon icon="mdi-bed-empty" size="28" class="mb-2 d-block mx-auto" />
            No room types match your current search or status filter.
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

    <!-- Pagination Footer -->
    <v-divider class="mt-2 mb-3" />
    <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
      <div class="text-caption text-medium-emphasis">
        Showing
        <span class="font-weight-semibold">{{ paginationRangeText }}</span>
        of
        <span class="font-weight-semibold">{{ filteredRoomTypes.length }}</span>
        sample room types
      </div>

      <div class="d-flex align-center ga-3">
        <div class="d-flex align-center ga-2">
          <span class="text-caption text-medium-emphasis">Rows:</span>
          <v-select
            v-model="itemsPerPage"
            :items="[4, 6, 10]"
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

    <!-- Add / Edit Room Type Dialog -->
    <v-dialog v-model="formDialog" max-width="580" persistent>
      <v-card class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <span class="dummy-badge mb-1">
              {{ isEditMode ? 'Edit Sample Category' : 'New Sample Category' }}
            </span>
            <h3 class="text-h6 font-weight-bold">
              {{ isEditMode ? 'Edit Room Type' : 'Add Room Type' }}
            </h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="closeFormDialog" />
        </div>

        <v-divider class="mb-4" />

        <v-form ref="formRef" @submit.prevent="handleSaveRoomType">
          <v-row dense>
            <v-col cols="12" sm="8">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Room Type Name *
              </label>
              <v-text-field
                v-model="formData.name"
                placeholder="e.g., Premier Ocean Suite"
                :rules="rules.name"
              />
            </v-col>

            <v-col cols="12" sm="4">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Status *
              </label>
              <v-select
                v-model="formData.status"
                :items="ROOM_TYPE_STATUSES"
                :rules="rules.required"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Base Price per Night (₱) *
              </label>
              <v-text-field
                v-model.number="formData.base_price"
                type="number"
                min="100"
                step="100"
                prefix="₱"
                placeholder="3500"
                :rules="rules.basePrice"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Maximum Occupancy (Guests) *
              </label>
              <v-text-field
                v-model.number="formData.max_occupancy"
                type="number"
                min="1"
                max="12"
                placeholder="2"
                :rules="rules.maxOccupancy"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Bed Type Configuration *
              </label>
              <v-select
                v-model="formData.bed_type"
                :items="BED_TYPE_OPTIONS"
                placeholder="Select bed configuration"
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
                placeholder="Describe room layout, signature amenities, and views..."
                :rules="rules.description"
              />
            </v-col>
          </v-row>

          <v-alert
            v-if="isEditMode && originalStatus === 'Active' && formData.status === 'Inactive'"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-3 text-caption"
          >
            Setting this Room Type to <strong>Inactive</strong> will require confirmation and will hide it from new reservation offerings and new physical room creation.
          </v-alert>

          <v-divider class="my-4" />

          <div class="d-flex justify-end ga-2">
            <v-btn variant="text" class="text-none" @click="closeFormDialog">
              Cancel
            </v-btn>
            <v-btn type="submit" class="btn-gold px-5">
              {{ isEditMode ? 'Save Changes' : 'Create Room Type' }}
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- View Room Type Details Dialog -->
    <v-dialog v-model="viewDialog" max-width="500">
      <v-card v-if="viewingRoomType" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <span class="dummy-badge mb-1">Room Category Details (Sample)</span>
            <h3 class="text-h6 font-weight-bold">{{ viewingRoomType.name }}</h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="viewDialog = false" />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Category ID</span>
            <span class="font-weight-semibold">{{ viewingRoomType.id }}</span>
          </div>
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Status</span>
            <StatusChip :status="viewingRoomType.status" />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Base Price per Night</span>
            <span class="text-subtitle-2 font-weight-bold">
              {{ formatCurrency(viewingRoomType.base_price) }} / night
            </span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Maximum Occupancy</span>
            <span class="font-weight-semibold">
              {{ viewingRoomType.max_occupancy }} {{ viewingRoomType.max_occupancy === 1 ? 'Guest' : 'Guests' }}
            </span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Bed Type</span>
            <span class="font-weight-semibold">{{ viewingRoomType.bed_type }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Linked Physical Rooms</span>
            <span class="font-weight-semibold">
              {{ getPhysicalRoomCountByType(viewingRoomType.id) }} room(s)
            </span>
          </div>
          <div>
            <div class="text-medium-emphasis mb-1">Description</div>
            <div class="pa-3 rounded-lg bg-surface-variant text-body-2">
              {{ viewingRoomType.description }}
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
            @click="switchFromViewToEdit(viewingRoomType)"
          >
            Edit Category
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Deactivation Confirmation Dialog -->
    <v-dialog v-model="confirmDeactivateDialog" max-width="460" persistent>
      <v-card v-if="pendingDeactivationTarget" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="error" variant="tonal" size="44">
            <v-icon icon="mdi-alert-outline" size="24" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Confirm Room Type Deactivation
            </h3>
            <span class="text-caption text-medium-emphasis">
              {{ pendingDeactivationTarget.name }} ({{ pendingDeactivationTarget.id }})
            </span>
          </div>
        </div>

        <p class="text-body-2 text-medium-emphasis mb-3">
          Are you sure you want to set <strong>{{ pendingDeactivationTarget.name }}</strong> to
          <strong>Inactive</strong>?
        </p>

        <v-alert
          type="warning"
          variant="tonal"
          density="compact"
          class="text-caption mb-4"
        >
          Inactive room types cannot be offered for new reservations and cannot be selected when creating new physical rooms.
          <div class="mt-1">
            Currently linked physical rooms:
            <strong>{{ getPhysicalRoomCountByType(pendingDeactivationTarget.id) }}</strong>
          </div>
        </v-alert>

        <div class="d-flex justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none"
            @click="cancelDeactivation"
          >
            Cancel
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            @click="confirmDeactivation"
          >
            Deactivate Room Type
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
  BED_TYPE_OPTIONS,
  ROOM_TYPE_STATUSES,
} from '@/composables/useRoomsManagement'

const emit = defineEmits(['notify'])

const {
  roomTypes,
  getPhysicalRoomCountByType,
  addRoomType,
  updateRoomType,
  isRoomTypeNameTaken,
  formatCurrency,
} = useRoomsManagement()

// Search, Filter & Pagination State
const statusFilterOptions = ['All', 'Active', 'Inactive']
const selectedStatus = ref('All')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(6)

function getStatusCount(status) {
  if (status === 'All') return roomTypes.value.length
  return roomTypes.value.filter((rt) => rt.status === status).length
}

function handleStatusFilter(status) {
  selectedStatus.value = status
  currentPage.value = 1
}

function resetFilters() {
  selectedStatus.value = 'All'
  searchQuery.value = ''
  currentPage.value = 1
}

const filteredRoomTypes = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  return roomTypes.value.filter((rt) => {
    const matchesStatus =
      selectedStatus.value === 'All' || rt.status === selectedStatus.value
    if (!matchesStatus) return false
    if (!q) return true

    return (
      rt.name.toLowerCase().includes(q) ||
      rt.id.toLowerCase().includes(q) ||
      rt.description.toLowerCase().includes(q) ||
      rt.bed_type.toLowerCase().includes(q)
    )
  })
})

const totalPages = computed(() =>
  Math.max(1, Math.ceil(filteredRoomTypes.value.length / itemsPerPage.value))
)

const paginatedRoomTypes = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  return filteredRoomTypes.value.slice(start, start + itemsPerPage.value)
})

const paginationRangeText = computed(() => {
  const total = filteredRoomTypes.value.length
  if (total === 0) return '0–0'
  const start = (currentPage.value - 1) * itemsPerPage.value + 1
  const end = Math.min(start + itemsPerPage.value - 1, total)
  return `${start}–${end}`
})

// Add / Edit Form Dialog State
const formDialog = ref(false)
const formRef = ref(null)
const isEditMode = ref(false)
const editingId = ref(null)
const originalStatus = ref('Active')

const formData = ref({
  name: '',
  description: '',
  base_price: 3500,
  max_occupancy: 2,
  bed_type: '1 King Bed',
  status: 'Active',
})

const rules = {
  required: [(v) => !!v || 'This field is required.'],
  name: [
    (v) => !!(v && v.trim()) || 'Room type name is required.',
    (v) => (v && v.trim().length >= 3) || 'Must be at least 3 characters.',
    (v) =>
      !isRoomTypeNameTaken(v, editingId.value) ||
      'A room type with this name already exists.',
  ],
  basePrice: [
    (v) => (v !== null && v !== '' && !Number.isNaN(Number(v))) || 'Base price is required.',
    (v) => Number(v) >= 500 || 'Base price must be at least ₱500.',
    (v) => Number(v) <= 250000 || 'Base price cannot exceed ₱250,000.',
  ],
  maxOccupancy: [
    (v) => (v !== null && v !== '' && Number.isInteger(Number(v))) || 'Enter a whole number of guests.',
    (v) => Number(v) >= 1 || 'Occupancy must be at least 1 guest.',
    (v) => Number(v) <= 12 || 'Occupancy cannot exceed 12 guests.',
  ],
  description: [
    (v) => !!(v && v.trim()) || 'Description is required.',
    (v) => (v && v.trim().length >= 12) || 'Please provide at least 12 characters.',
  ],
}

function openAddDialog() {
  isEditMode.value = false
  editingId.value = null
  originalStatus.value = 'Active'
  formData.value = {
    name: '',
    description: '',
    base_price: 3500,
    max_occupancy: 2,
    bed_type: '1 King Bed',
    status: 'Active',
  }
  formDialog.value = true
}

function openEditDialog(rt) {
  isEditMode.value = true
  editingId.value = rt.id
  originalStatus.value = rt.status
  formData.value = {
    name: rt.name,
    description: rt.description,
    base_price: rt.base_price,
    max_occupancy: rt.max_occupancy,
    bed_type: rt.bed_type,
    status: rt.status,
  }
  formDialog.value = true
}

function closeFormDialog() {
  formDialog.value = false
}

// Deactivation Confirmation State
const confirmDeactivateDialog = ref(false)
const pendingDeactivationTarget = ref(null)
const pendingSaveFromForm = ref(false)

async function handleSaveRoomType() {
  if (!formRef.value) return
  const { valid } = await formRef.value.validate()
  if (!valid) return

  // If deactivating an active room type (or creating an inactive one), require confirmation
  if (
    formData.value.status === 'Inactive' &&
    (!isEditMode.value || originalStatus.value === 'Active')
  ) {
    pendingDeactivationTarget.value = {
      id: editingId.value || 'NEW',
      name: formData.value.name,
    }
    pendingSaveFromForm.value = true
    confirmDeactivateDialog.value = true
    return
  }

  commitFormSave()
}

function commitFormSave() {
  if (isEditMode.value && editingId.value) {
    updateRoomType(editingId.value, { ...formData.value })
    emit('notify', `Room type "${formData.value.name}" updated.`)
  } else {
    const created = addRoomType({ ...formData.value })
    emit('notify', `Room type "${created.name}" (${created.id}) created.`)
  }
  formDialog.value = false
}

function promptToggleStatus(rt) {
  if (rt.status === 'Active') {
    pendingDeactivationTarget.value = rt
    pendingSaveFromForm.value = false
    confirmDeactivateDialog.value = true
  } else {
    updateRoomType(rt.id, { ...rt, status: 'Active' })
    emit('notify', `Room type "${rt.name}" activated.`)
  }
}

function confirmDeactivation() {
  if (pendingSaveFromForm.value) {
    commitFormSave()
  } else if (pendingDeactivationTarget.value) {
    const rt = pendingDeactivationTarget.value
    updateRoomType(rt.id, { ...rt, status: 'Inactive' })
    emit('notify', `Room type "${rt.name}" deactivated.`)
  }
  confirmDeactivateDialog.value = false
  pendingDeactivationTarget.value = null
  pendingSaveFromForm.value = false
}

function cancelDeactivation() {
  confirmDeactivateDialog.value = false
  pendingDeactivationTarget.value = null
  pendingSaveFromForm.value = false
}

// View Details Dialog
const viewDialog = ref(false)
const viewingRoomType = ref(null)

function openViewDialog(rt) {
  viewingRoomType.value = rt
  viewDialog.value = true
}

function switchFromViewToEdit(rt) {
  viewDialog.value = false
  openEditDialog(rt)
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
