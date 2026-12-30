<template>
  <div>
    <!-- Compact Single Toolbar: Status Filter Pills + Info Tooltip + Search -->
    <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between ga-3 mb-4">
      <div class="d-flex flex-wrap align-center ga-1">
        <v-btn
          v-for="opt in statusFilterOptions"
          :key="opt.value"
          size="small"
          :variant="selectedStatus === opt.value ? 'flat' : 'tonal'"
          :class="['filter-pill', selectedStatus === opt.value ? 'btn-gold' : '']"
          class="text-none font-weight-semibold px-3"
          @click="handleStatusFilter(opt.value)"
        >
          {{ opt.title }}
          <span class="ml-1 text-caption" :style="{ opacity: selectedStatus === opt.value ? 0.92 : 0.72 }">
            ({{ getStatusCount(opt.value) }})
          </span>
        </v-btn>

        <!-- Subtle Policy Tooltip Icon -->
        <v-tooltip location="top" max-width="340">
          <template #activator="{ props }">
            <v-btn
              v-bind="props"
              icon
              variant="text"
              size="small"
              color="medium-emphasis"
              class="ml-1"
              aria-label="Room Type Booking Policy"
            >
              <v-icon icon="mdi-information-outline" size="18" />
            </v-btn>
          </template>
          <span>
            Guests reserve a room type rather than a specific room number. Only active room types can be assigned to new physical rooms or reservations.
          </span>
        </v-tooltip>
      </div>

      <!-- Compact Search Input -->
      <div style="min-width: 240px; max-width: 320px" class="w-100">
        <v-text-field
          v-model="searchQuery"
          placeholder="Search room types..."
          prepend-inner-icon="mdi-magnify"
          density="compact"
          variant="outlined"
          hide-details
          clearable
        />
      </div>
    </div>

    <!-- Load Error Alert -->
    <v-alert
      v-if="loadError"
      type="error"
      variant="tonal"
      density="compact"
      class="mb-4"
    >
      <div class="d-flex align-center justify-space-between ga-2">
        <span class="text-body-2">{{ loadError }}</span>
        <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadRoomTypes">
          Retry
        </v-btn>
      </div>
    </v-alert>

    <!-- Loading Bar -->
    <v-progress-linear
      v-if="isLoading"
      indeterminate
      color="secondary"
      height="2"
      class="mb-2 rounded"
    />

    <!-- Room Types Table -->
    <v-table class="resotel-table">
      <thead>
        <tr>
          <th>Room Type</th>
          <th>Base Price / Night</th>
          <th>Max Occupancy</th>
          <th>Bed Type</th>
          <th>Status</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <template v-if="isLoading && roomTypes.length === 0">
          <tr>
            <td colspan="6" class="text-center py-8 text-medium-emphasis">
              Loading room types...
            </td>
          </tr>
        </template>

        <template v-else-if="roomTypes.length > 0">
          <tr
            v-for="rt in roomTypes"
            :key="rt.id"
            class="clickable-row"
            tabindex="0"
            role="button"
            :aria-label="`View details for room type ${rt.name}`"
            @click="openViewDialog(rt)"
            @keydown="onClickableRowKeydown($event, () => openViewDialog(rt))"
          >
            <td class="font-weight-semibold">
              <span class="clickable-row__title">
                {{ rt.name }}
              </span>
            </td>

            <td class="font-weight-semibold text-no-wrap">
              {{ formatCurrency(rt.base_price) }}
            </td>

            <td class="text-no-wrap text-medium-emphasis">
              {{ rt.max_occupancy }} {{ rt.max_occupancy === 1 ? 'Guest' : 'Guests' }}
            </td>

            <td class="text-no-wrap text-medium-emphasis">
              {{ rt.bed_type }}
            </td>

            <td>
              <StatusChip :status="rt.status" :label="rt.status_label" />
            </td>

            <td class="text-right text-no-wrap">
              <template v-if="canManageRoomTypes">
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click.stop="openEditDialog(rt)"
                >
                  Edit
                </v-btn>

                <span class="d-inline-block" @click.stop>
                  <v-menu location="bottom end">
                    <template #activator="{ props }">
                      <v-btn
                        v-bind="props"
                        icon="mdi-dots-vertical"
                        variant="text"
                        size="small"
                        color="medium-emphasis"
                        aria-label="More actions"
                      />
                    </template>
                    <v-card min-width="180" class="resotel-card pa-1">
                      <v-list density="compact">
                        <v-list-item
                          prepend-icon="mdi-pencil-outline"
                          title="Edit Room Type"
                          @click="openEditDialog(rt)"
                        />
                        <v-list-item
                          :prepend-icon="rt.status === 'active' ? 'mdi-cancel' : 'mdi-check-circle-outline'"
                          :title="rt.status === 'active' ? 'Deactivate' : 'Activate'"
                          :base-color="rt.status === 'active' ? 'warning' : 'success'"
                          @click="promptToggleStatus(rt)"
                        />
                        <v-divider class="my-1" />
                        <v-list-item
                          prepend-icon="mdi-trash-can-outline"
                          title="Delete (Archive)"
                          base-color="error"
                          @click="promptDeleteRoomType(rt)"
                        />
                      </v-list>
                    </v-card>
                  </v-menu>
                </span>
              </template>
              <template v-else>
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click.stop="openViewDialog(rt)"
                >
                  View
                </v-btn>
              </template>
            </td>
          </tr>
        </template>

        <tr v-else>
          <td colspan="6" class="text-center py-8 text-medium-emphasis">
            <v-icon icon="mdi-bed-empty" size="28" class="mb-2 d-block mx-auto" />
            <template v-if="isTrueEmpty">
              <div class="font-weight-semibold text-high-emphasis mb-1">No room types yet</div>
              <div class="text-caption mb-3">
                Create at least one active room type before adding physical rooms.
              </div>
              <v-btn
                v-if="canManageRoomTypes"
                size="small"
                class="btn-gold text-none px-4"
                prepend-icon="mdi-plus"
                @click="openAddDialog"
              >
                Add Room Type
              </v-btn>
            </template>
            <template v-else>
              No room types match your search or filter.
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
            </template>
          </td>
        </tr>
      </tbody>
    </v-table>

    <!-- Compact Server-Side Pagination Footer -->
    <v-divider class="mt-2 mb-3" />
    <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
      <div class="text-caption text-medium-emphasis">
        Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
        <span class="font-weight-semibold">{{ meta.total }}</span>
      </div>

      <div class="d-flex align-center ga-3">
        <div class="d-flex align-center ga-2">
          <span class="text-caption text-medium-emphasis">Rows:</span>
          <v-select
            v-model="itemsPerPage"
            :items="[5, 10, 15, 25]"
            density="compact"
            variant="outlined"
            hide-details
            style="width: 96px"
            @update:model-value="handlePerPageChange"
          />
        </div>

        <v-pagination
          v-model="currentPage"
          :length="meta.last_page"
          :total-visible="5"
          density="comfortable"
          active-color="secondary"
          size="small"
          @update:model-value="loadRoomTypes"
        />
      </div>
    </div>

    <!-- Add / Edit Room Type Dialog -->
    <v-dialog v-model="formDialog" max-width="540" persistent>
      <v-card class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <h3 class="text-h6 font-weight-bold">
            {{ isEditMode ? 'Edit Room Type' : 'Add Room Type' }}
          </h3>
          <v-btn icon="mdi-close" variant="text" size="small" :disabled="isSubmitting" @click="closeFormDialog" />
        </div>

        <v-divider class="mb-4" />

        <v-alert
          v-if="formError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-4 text-body-2"
          closable
          @click:close="formError = ''"
        >
          {{ formError }}
        </v-alert>

        <v-form ref="formRef" @submit.prevent="handleSaveRoomType">
          <v-row dense>
            <v-col cols="12" sm="8">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Room Type Name *
              </label>
              <v-text-field
                v-model="formData.name"
                placeholder="e.g., Premier Ocean Suite"
                maxlength="100"
                :rules="rules.name"
                :error-messages="fieldErrors.name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('name')"
              />
            </v-col>

            <v-col cols="12" sm="4">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Status *
              </label>
              <v-select
                v-model="formData.status"
                :items="ROOM_TYPE_STATUS_OPTIONS"
                item-title="title"
                item-value="value"
                :rules="rules.required"
                :error-messages="fieldErrors.status"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('status')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Base Price / Night (₱) *
              </label>
              <v-text-field
                v-model.number="formData.base_price"
                type="number"
                min="0"
                step="0.01"
                prefix="₱"
                placeholder="3500"
                :rules="rules.basePrice"
                :error-messages="fieldErrors.base_price"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('base_price')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Max Occupancy (Guests) *
              </label>
              <v-text-field
                v-model.number="formData.max_occupancy"
                type="number"
                min="1"
                max="255"
                placeholder="2"
                :rules="rules.maxOccupancy"
                :error-messages="fieldErrors.max_occupancy"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('max_occupancy')"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Bed Type *
              </label>
              <v-combobox
                v-model="formData.bed_type"
                :items="BED_TYPE_SUGGESTIONS"
                placeholder="Select or enter bed configuration"
                maxlength="50"
                :rules="rules.bedType"
                :error-messages="fieldErrors.bed_type"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('bed_type')"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Description (Optional)
              </label>
              <v-textarea
                v-model="formData.description"
                variant="outlined"
                density="comfortable"
                rows="3"
                maxlength="2000"
                hide-details="auto"
                placeholder="Describe room layout, amenities, and views..."
                :rules="rules.description"
                :error-messages="fieldErrors.description"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('description')"
              />
            </v-col>
          </v-row>

          <v-divider class="my-4" />

          <div class="d-flex justify-end ga-2">
            <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="closeFormDialog">
              Cancel
            </v-btn>
            <v-btn type="submit" class="btn-gold px-5" :loading="isSubmitting">
              {{ isEditMode ? 'Save Changes' : 'Add Room Type' }}
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- View Room Type Details Dialog -->
    <v-dialog v-model="viewDialog" max-width="480">
      <v-card v-if="viewingRoomType" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <div class="text-caption text-medium-emphasis">Room Type #{{ viewingRoomType.id }}</div>
            <h3 class="text-h6 font-weight-bold">{{ viewingRoomType.name }}</h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="viewDialog = false" />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Status</span>
            <StatusChip :status="viewingRoomType.status" :label="viewingRoomType.status_label" />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Base Price / Night</span>
            <span class="font-weight-bold">
              {{ formatCurrency(viewingRoomType.base_price) }}
            </span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Max Occupancy</span>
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
              {{ viewingRoomType.rooms_count ?? 0 }} room(s)
            </span>
          </div>
          <div>
            <div class="text-medium-emphasis mb-1">Description</div>
            <div class="pa-3 rounded-lg bg-surface-variant text-body-2">
              {{ viewingRoomType.description || 'No description provided.' }}
            </div>
          </div>
        </div>

        <v-divider class="my-4" />

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="viewDialog = false">
            Close
          </v-btn>
          <v-btn
            v-if="canManageRoomTypes"
            class="btn-gold"
            prepend-icon="mdi-pencil-outline"
            @click="switchFromViewToEdit(viewingRoomType)"
          >
            Edit
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Deactivation Confirmation Dialog -->
    <v-dialog v-model="confirmDeactivateDialog" max-width="440" persistent>
      <v-card v-if="pendingDeactivationTarget" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="warning" variant="tonal" size="40">
            <v-icon icon="mdi-alert-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Deactivate Room Type?
            </h3>
            <span class="text-caption text-medium-emphasis">
              {{ pendingDeactivationTarget.name }}
            </span>
          </div>
        </div>

        <v-alert
          v-if="actionDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ actionDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-4">
          Inactive room types cannot be used for new reservations or assigned when creating new physical rooms. Existing rooms and reservations remain preserved.
        </p>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="cancelDeactivation">
            Cancel
          </v-btn>
          <v-btn
            color="warning"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            :loading="isSubmitting"
            @click="confirmDeactivation"
          >
            Deactivate
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Guarded Soft-Delete Confirmation Dialog -->
    <v-dialog v-model="confirmDeleteDialog" max-width="460" persistent>
      <v-card v-if="pendingDeleteTarget" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="error" variant="tonal" size="40">
            <v-icon icon="mdi-trash-can-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Delete Room Type?
            </h3>
            <span class="text-caption text-medium-emphasis">
              {{ pendingDeleteTarget.name }}
            </span>
          </div>
        </div>

        <v-alert
          v-if="actionDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ actionDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-4">
          This archives <strong>{{ pendingDeleteTarget.name }}</strong>. Deletion is blocked if physical rooms or active reservations still reference this room type—deactivate it instead to retire it safely.
        </p>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="cancelDelete">
            Cancel
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            :loading="isSubmitting"
            @click="confirmDelete"
          >
            Delete
          </v-btn>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
import { useAuth } from '@/composables/useAuth'
import { parseApiError } from '@/services/errorUtils'
import {
  useRoomTypesApi,
  BED_TYPE_SUGGESTIONS,
  ROOM_TYPE_STATUS_OPTIONS,
} from '@/composables/useRoomTypesApi'

const emit = defineEmits(['notify', 'mutated'])

const { can } = useAuth()
const canManageRoomTypes = computed(() => can('room_types.manage'))

const {
  roomTypes,
  summary,
  meta,
  isLoading,
  isSubmitting,
  loadError,
  fetchRoomTypes,
  fetchRoomTypeOptions,
  createRoomType,
  updateRoomType,
  deleteRoomType,
  formatCurrency,
} = useRoomTypesApi()

// Search, Filter & Server Pagination State
const statusFilterOptions = [
  { title: 'All', value: 'all' },
  { title: 'Active', value: 'active' },
  { title: 'Inactive', value: 'inactive' },
]
const selectedStatus = ref('all')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(10)

let searchDebounceTimer = null
let skipNextSearchWatch = false

const hasActiveFilters = computed(
  () => selectedStatus.value !== 'all' || Boolean(searchQuery.value && searchQuery.value.trim())
)

const isTrueEmpty = computed(() => summary.value.total === 0 && !hasActiveFilters.value)

function getStatusCount(statusValue) {
  if (statusValue === 'all') return summary.value.total
  if (statusValue === 'active') return summary.value.active
  if (statusValue === 'inactive') return summary.value.inactive
  return 0
}

const paginationRangeText = computed(() => {
  if (!meta.value.total || meta.value.total === 0) return '0–0'
  return `${meta.value.from}–${meta.value.to}`
})

async function loadRoomTypes() {
  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  if (selectedStatus.value !== 'all') {
    params.status = selectedStatus.value
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) {
    params.search = trimmedSearch
  }

  const res = await fetchRoomTypes(params)
  if (res && currentPage.value > meta.value.last_page) {
    currentPage.value = meta.value.last_page
    await loadRoomTypes()
  }
}

function handleStatusFilter(statusValue) {
  selectedStatus.value = statusValue
  currentPage.value = 1
  loadRoomTypes()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadRoomTypes()
}

function resetFilters() {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  if (searchQuery.value !== '') {
    skipNextSearchWatch = true
  }
  selectedStatus.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
  loadRoomTypes()
}

watch(searchQuery, () => {
  if (skipNextSearchWatch) {
    skipNextSearchWatch = false
    return
  }
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  searchDebounceTimer = setTimeout(() => {
    currentPage.value = 1
    loadRoomTypes()
  }, 300)
})

onMounted(() => {
  loadRoomTypes()
})

onBeforeUnmount(() => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
})

// Add / Edit Form Dialog State
const formDialog = ref(false)
const formRef = ref(null)
const isEditMode = ref(false)
const editingId = ref(null)
const originalStatus = ref('active')
const formError = ref('')
const fieldErrors = ref({})

const formData = ref({
  name: '',
  description: '',
  base_price: 3500,
  max_occupancy: 2,
  bed_type: '1 King Bed',
  status: 'active',
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

const rules = {
  required: [(v) => Boolean(v) || 'This field is required.'],
  name: [
    (v) => Boolean(v && String(v).trim()) || 'Room type name is required.',
    (v) => String(v || '').trim().length <= 100 || 'Must not exceed 100 characters.',
  ],
  basePrice: [
    (v) => (v !== null && v !== '' && !Number.isNaN(Number(v))) || 'Base price is required.',
    (v) => Number(v) >= 0 || 'Base price cannot be negative.',
    (v) => Number(v) <= 99999999.99 || 'Base price exceeds maximum allowed value.',
  ],
  maxOccupancy: [
    (v) => (v !== null && v !== '' && Number.isInteger(Number(v))) || 'Enter a whole number of guests.',
    (v) => Number(v) >= 1 || 'Occupancy must be at least 1 guest.',
    (v) => Number(v) <= 255 || 'Occupancy cannot exceed 255 guests.',
  ],
  bedType: [
    (v) => Boolean(v && String(v).trim()) || 'Bed type is required.',
    (v) => String(v || '').trim().length <= 50 || 'Must not exceed 50 characters.',
  ],
  description: [
    (v) => !v || String(v).trim().length <= 2000 || 'Description must not exceed 2,000 characters.',
  ],
}

function openAddDialog() {
  if (!canManageRoomTypes.value) return
  isEditMode.value = false
  editingId.value = null
  originalStatus.value = 'active'
  formError.value = ''
  fieldErrors.value = {}
  formData.value = {
    name: '',
    description: '',
    base_price: 3500,
    max_occupancy: 2,
    bed_type: '1 King Bed',
    status: 'active',
  }
  formDialog.value = true
}

function openEditDialog(rt) {
  if (!canManageRoomTypes.value) return
  isEditMode.value = true
  editingId.value = rt.id
  originalStatus.value = rt.status
  formError.value = ''
  fieldErrors.value = {}
  formData.value = {
    name: rt.name,
    description: rt.description || '',
    base_price: Number(rt.base_price),
    max_occupancy: Number(rt.max_occupancy),
    bed_type: rt.bed_type,
    status: rt.status,
  }
  formDialog.value = true
}

function closeFormDialog() {
  formDialog.value = false
  formError.value = ''
  fieldErrors.value = {}
}

// Deactivation & Delete Confirmation State
const confirmDeactivateDialog = ref(false)
const pendingDeactivationTarget = ref(null)
const pendingSaveFromForm = ref(false)
const confirmDeleteDialog = ref(false)
const pendingDeleteTarget = ref(null)
const actionDialogError = ref('')

function buildPayload() {
  const description = String(formData.value.description || '').trim()
  return {
    name: String(formData.value.name || '').trim(),
    description: description === '' ? null : description,
    base_price: Number(formData.value.base_price),
    max_occupancy: Number(formData.value.max_occupancy),
    bed_type: String(formData.value.bed_type || '').trim(),
    status: formData.value.status,
  }
}

async function handleSaveRoomType() {
  if (!formRef.value) return
  formError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  if (
    formData.value.status === 'inactive' &&
    (!isEditMode.value || originalStatus.value === 'active')
  ) {
    pendingDeactivationTarget.value = {
      id: editingId.value,
      name: String(formData.value.name || '').trim(),
    }
    pendingSaveFromForm.value = true
    actionDialogError.value = ''
    confirmDeactivateDialog.value = true
    return
  }

  await commitFormSave()
}

async function commitFormSave() {
  formError.value = ''
  fieldErrors.value = {}
  const payload = buildPayload()

  try {
    if (isEditMode.value && editingId.value) {
      const res = await updateRoomType(editingId.value, payload)
      emit('notify', res?.message || `Room type "${payload.name}" updated.`)
    } else {
      const res = await createRoomType(payload)
      emit('notify', res?.message || `Room type "${payload.name}" created.`)
    }

    formDialog.value = false
    confirmDeactivateDialog.value = false
    pendingDeactivationTarget.value = null
    pendingSaveFromForm.value = false

    await Promise.all([loadRoomTypes(), fetchRoomTypeOptions()])
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to save room type.')
    fieldErrors.value = parsed.firstFieldErrors
    formError.value = parsed.message
    confirmDeactivateDialog.value = false
    pendingDeactivationTarget.value = null
    pendingSaveFromForm.value = false
  }
}

async function promptToggleStatus(rt) {
  if (!canManageRoomTypes.value) return
  actionDialogError.value = ''

  if (rt.status === 'active') {
    pendingDeactivationTarget.value = rt
    pendingSaveFromForm.value = false
    confirmDeactivateDialog.value = true
    return
  }

  try {
    const res = await updateRoomType(rt.id, { status: 'active' })
    emit('notify', res?.message || `Room type "${rt.name}" activated.`)
    await Promise.all([loadRoomTypes(), fetchRoomTypeOptions()])
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to activate room type.')
    emit('notify', { message: parsed.message, type: 'error' })
  }
}

async function confirmDeactivation() {
  if (pendingSaveFromForm.value) {
    await commitFormSave()
    return
  }

  if (!pendingDeactivationTarget.value) return
  actionDialogError.value = ''

  try {
    const rt = pendingDeactivationTarget.value
    const res = await updateRoomType(rt.id, { status: 'inactive' })
    emit('notify', res?.message || `Room type "${rt.name}" deactivated.`)
    confirmDeactivateDialog.value = false
    pendingDeactivationTarget.value = null
    await Promise.all([loadRoomTypes(), fetchRoomTypeOptions()])
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to deactivate room type.')
    actionDialogError.value = parsed.message
  }
}

function cancelDeactivation() {
  confirmDeactivateDialog.value = false
  pendingDeactivationTarget.value = null
  pendingSaveFromForm.value = false
  actionDialogError.value = ''
}

function promptDeleteRoomType(rt) {
  if (!canManageRoomTypes.value) return
  pendingDeleteTarget.value = rt
  actionDialogError.value = ''
  confirmDeleteDialog.value = true
}

async function confirmDelete() {
  if (!pendingDeleteTarget.value) return
  actionDialogError.value = ''

  try {
    const rt = pendingDeleteTarget.value
    const res = await deleteRoomType(rt.id)
    emit('notify', res?.message || `Room type "${rt.name}" deleted.`)
    confirmDeleteDialog.value = false
    pendingDeleteTarget.value = null
    await Promise.all([loadRoomTypes(), fetchRoomTypeOptions()])
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to delete room type.')
    actionDialogError.value = parsed.message
  }
}

function cancelDelete() {
  confirmDeleteDialog.value = false
  pendingDeleteTarget.value = null
  actionDialogError.value = ''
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
  refresh: loadRoomTypes,
})
</script>

<style scoped>
/* Prevent Vuetify's --v-border-opacity active overlay from washing out pagination text contrast */
:deep(.v-pagination__item--is-active .v-btn__overlay) {
  opacity: 0 !important;
}
</style>
