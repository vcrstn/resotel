<template>
  <div>
    <!-- Compact Toolbar: Status Filter Pills + Search & Filters -->
    <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
      <!-- Status Filter Pills (counts from global backend summary) -->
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
          @update:model-value="handleFilterChange"
        />

        <v-select
          v-model="selectedFloor"
          :items="floorFilterItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          style="min-width: 140px"
          @update:model-value="handleFilterChange"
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
        <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadRooms">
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

    <!-- Physical Rooms Table -->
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
        <template v-if="isLoading && rooms.length === 0">
          <tr>
            <td colspan="5" class="text-center py-8 text-medium-emphasis">
              Loading physical rooms...
            </td>
          </tr>
        </template>

        <template v-else-if="rooms.length > 0">
          <tr
            v-for="room in rooms"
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
              <span class="font-weight-medium">{{ room.room_type?.name || 'Unassigned Category' }}</span>
              <span
                v-if="room.room_type?.status === 'inactive'"
                class="text-caption text-error font-weight-semibold ml-1"
              >
                (Inactive)
              </span>
            </td>

            <td class="text-no-wrap text-medium-emphasis">
              {{ formatFloorLabel(room.floor) }}
            </td>

            <td>
              <StatusChip :status="room.status" :label="room.status_label" />
            </td>

            <td class="text-right text-no-wrap">
              <v-btn
                v-if="canManageRooms"
                size="small"
                variant="text"
                color="secondary"
                class="text-none font-weight-semibold"
                @click.stop="openEditDialog(room)"
              >
                Edit
              </v-btn>

              <!-- Compact Overflow Menu for Operational Status & Guarded Delete -->
              <span v-if="canUpdateStatus || canManageRooms" class="d-inline-block" @click.stop>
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
                  <v-card min-width="215" class="resotel-card pa-1">
                    <template v-if="canUpdateStatus">
                      <div class="text-caption font-weight-semibold px-3 py-1 text-medium-emphasis">
                        Change Status
                      </div>
                      <v-divider class="mb-1" />

                      <v-list v-if="room.status === 'occupied'" density="compact">
                        <v-list-item
                          disabled
                          prepend-icon="mdi-lock-outline"
                          title="Occupied (Check-Out only)"
                        />
                      </v-list>

                      <v-list v-else-if="getAllowedTargetsForRoom(room).length === 0" density="compact">
                        <v-list-item
                          disabled
                          prepend-icon="mdi-lock-outline"
                          title="No manual transitions allowed"
                        />
                      </v-list>

                      <v-list v-else density="compact">
                        <v-list-item
                          v-for="target in getAllowedTargetsForRoom(room)"
                          :key="target.value"
                          :title="target.title"
                          :subtitle="target.requiresReason ? 'Reason required' : undefined"
                          @click="openStatusDialog(room, target)"
                        />
                      </v-list>
                    </template>

                    <template v-if="canManageRooms">
                      <v-divider v-if="canUpdateStatus" class="my-1" />
                      <v-list density="compact">
                        <v-list-item
                          prepend-icon="mdi-trash-can-outline"
                          title="Delete (Archive)"
                          base-color="error"
                          @click="promptDeleteRoom(room)"
                        />
                      </v-list>
                    </template>
                  </v-card>
                </v-menu>
              </span>

              <v-btn
                v-if="!canManageRooms && !canUpdateStatus"
                size="small"
                variant="text"
                color="secondary"
                class="text-none font-weight-semibold"
                @click.stop="openViewDialog(room)"
              >
                View
              </v-btn>
            </td>
          </tr>
        </template>

        <tr v-else>
          <td colspan="5" class="text-center py-8 text-medium-emphasis">
            <v-icon icon="mdi-door-closed-lock" size="28" class="mb-2 d-block mx-auto" />
            <template v-if="isTrueEmpty">
              <div class="font-weight-semibold text-high-emphasis mb-1">No physical rooms yet</div>
              <div class="text-caption mb-3">
                <template v-if="activeRoomTypeOptions.length === 0">
                  Create an active room type first, then add physical rooms to your inventory.
                </template>
                <template v-else>
                  Add your first physical room to start managing inventory and availability.
                </template>
              </div>
              <v-btn
                v-if="canManageRooms && activeRoomTypeOptions.length > 0"
                size="small"
                class="btn-gold text-none px-4"
                prepend-icon="mdi-plus"
                @click="openAddDialog"
              >
                Add Physical Room
              </v-btn>
            </template>
            <template v-else>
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
          @update:model-value="loadRooms"
        />
      </div>
    </div>

    <!-- Add / Edit Physical Room Dialog -->
    <v-dialog v-model="formDialog" max-width="560" persistent>
      <v-card class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <h3 class="text-h6 font-weight-bold">
            {{ isEditMode ? `Edit Room ${originalRoomNumber}` : 'Add Physical Room' }}
          </h3>
          <v-btn icon="mdi-close" variant="text" size="small" :disabled="isSubmitting" @click="closeFormDialog" />
        </div>

        <v-divider class="mb-4" />

        <v-alert
          v-if="!isEditMode && activeRoomTypeOptions.length === 0"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-4 text-body-2"
        >
          No active room types are available. Create or activate a Room Type before adding a physical room.
        </v-alert>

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

        <v-form ref="formRef" @submit.prevent="handleSaveRoom">
          <v-row dense>
            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Room Number *
              </label>
              <v-text-field
                v-model="formData.room_number"
                placeholder="e.g., 305 or 502A"
                maxlength="10"
                :rules="rules.roomNumber"
                :error-messages="fieldErrors.room_number"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('room_number')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Floor *
              </label>
              <v-select
                v-model="formData.floor"
                :items="formFloorOptions"
                item-title="title"
                item-value="value"
                placeholder="Select floor"
                :rules="rules.floor"
                :error-messages="fieldErrors.floor"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('floor')"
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
                :error-messages="fieldErrors.room_type_id"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('room_type_id')"
              />
            </v-col>

            <v-col cols="12" sm="5">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Status *
              </label>
              <v-select
                v-model="formData.status"
                :items="editableStatusOptions"
                item-title="title"
                item-value="value"
                :rules="rules.required"
                :error-messages="fieldErrors.status"
                :disabled="isSubmitting || (isEditMode && originalStatus === 'occupied')"
                :hint="isEditMode && originalStatus === 'occupied' ? 'Managed by Check-In / Check-Out' : undefined"
                persistent-hint
                @update:model-value="clearFieldError('status')"
              />
            </v-col>

            <v-col v-if="isEditMode && formData.status !== originalStatus" cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Status Change Reason {{ editStatusRequiresReason ? '*' : '(Optional)' }}
              </label>
              <v-text-field
                v-model="formData.status_reason"
                maxlength="255"
                placeholder="Explain why this room status is changing..."
                :rules="editStatusRequiresReason ? [(v) => Boolean(v && v.trim()) || 'Reason is required for this status transition.'] : []"
                :error-messages="fieldErrors.status_reason || fieldErrors.reason"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('status_reason'); clearFieldError('reason')"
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
                placeholder="Location wing, view orientation, or notes..."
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
            <v-btn
              type="submit"
              class="btn-gold px-5"
              :loading="isSubmitting"
              :disabled="!isEditMode && activeRoomTypeOptions.length === 0"
            >
              {{ isEditMode ? 'Save Changes' : 'Add Physical Room' }}
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- View Physical Room Details Dialog (with Recent Status Logs) -->
    <v-dialog v-model="viewDialog" max-width="540">
      <v-card v-if="viewingRoom" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <div class="text-caption text-medium-emphasis">Room #{{ viewingRoom.id }}</div>
            <h3 class="text-h6 font-weight-bold">Room {{ viewingRoom.room_number }}</h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="viewDialog = false" />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Status</span>
            <StatusChip :status="viewingRoom.status" :label="viewingRoom.status_label" />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Room Type</span>
            <span class="font-weight-semibold">{{ viewingRoom.room_type?.name || 'Unassigned Category' }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Base Price / Night</span>
            <span class="font-weight-bold">{{ formatCurrency(viewingRoom.room_type?.base_price ?? 0) }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Floor</span>
            <span class="font-weight-semibold">{{ formatFloorLabel(viewingRoom.floor) }}</span>
          </div>
          <div>
            <div class="text-medium-emphasis mb-1">Description</div>
            <div class="pa-3 rounded-lg bg-surface-variant text-body-2">
              {{ viewingRoom.description || 'No description provided.' }}
            </div>
          </div>

          <!-- Recent Status History -->
          <div class="mt-1">
            <div class="text-medium-emphasis font-weight-semibold mb-2">Recent Status History</div>
            <v-progress-linear v-if="isLoadingDetails" indeterminate color="secondary" height="2" class="mb-2" />
            <div
              v-else-if="viewingStatusLogs.length === 0"
              class="text-caption text-medium-emphasis pa-3 rounded-lg bg-surface-variant"
            >
              No status history recorded yet.
            </div>
            <div v-else class="d-flex flex-column ga-2" style="max-height: 200px; overflow-y: auto">
              <div
                v-for="log in viewingStatusLogs"
                :key="log.id"
                class="pa-2 rounded-lg bg-surface-variant text-caption"
              >
                <div class="d-flex align-center justify-space-between ga-2 mb-1">
                  <span class="font-weight-semibold text-high-emphasis">
                    {{ log.from_status_label || 'Initial' }} → {{ log.to_status_label || log.to_status }}
                  </span>
                  <span class="text-medium-emphasis">{{ formatDateTime(log.created_at) }}</span>
                </div>
                <div v-if="log.reason" class="text-medium-emphasis">{{ log.reason }}</div>
                <div v-if="log.changed_by_user?.name" class="text-medium-emphasis mt-1">
                  By {{ log.changed_by_user.name }}
                </div>
              </div>
            </div>
          </div>
        </div>

        <v-divider class="my-4" />

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="viewDialog = false">
            Close
          </v-btn>
          <v-btn
            v-if="canManageRooms"
            class="btn-gold"
            prepend-icon="mdi-pencil-outline"
            @click="switchFromViewToEdit(viewingRoom)"
          >
            Edit
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Operational Status Change Dialog (with Reason Input & Backend Error Display) -->
    <v-dialog v-model="statusDialog" max-width="460" persistent>
      <v-card v-if="pendingStatusChange" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar
            :color="pendingStatusChange.target.value === 'inactive' ? 'error' : 'warning'"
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
              Room {{ pendingStatusChange.room.room_number }}
            </span>
          </div>
        </div>

        <v-alert
          v-if="statusDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ statusDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-3">
          Change <strong>Room {{ pendingStatusChange.room.room_number }}</strong> from
          <strong>{{ pendingStatusChange.room.status_label || getRoomStatusLabel(pendingStatusChange.room.status) }}</strong> to
          <strong>{{ pendingStatusChange.target.title }}</strong>?
        </p>

        <v-form ref="statusFormRef" @submit.prevent="confirmStatusChange">
          <label class="text-caption font-weight-semibold d-block mb-1">
            Reason {{ pendingStatusChange.target.requiresReason ? '*' : '(Optional)' }}
          </label>
          <v-textarea
            v-model="statusReason"
            variant="outlined"
            density="comfortable"
            rows="2"
            maxlength="255"
            hide-details="auto"
            :placeholder="pendingStatusChange.target.reasonPlaceholder"
            :rules="pendingStatusChange.target.requiresReason ? [(v) => Boolean(v && v.trim()) || 'A reason is required for this transition.'] : []"
            :error-messages="statusFieldErrors.reason || statusFieldErrors.status"
            :disabled="isSubmitting"
          />

          <div class="d-flex justify-end ga-2 mt-4">
            <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="closeStatusDialog">
              Cancel
            </v-btn>
            <v-btn
              type="submit"
              :color="pendingStatusChange.target.value === 'inactive' ? 'error' : 'warning'"
              variant="flat"
              class="text-none font-weight-semibold px-4"
              :loading="isSubmitting"
            >
              Confirm Change
            </v-btn>
          </div>
        </v-form>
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
              Delete Physical Room?
            </h3>
            <span class="text-caption text-medium-emphasis">
              Room {{ pendingDeleteTarget.room_number }}
            </span>
          </div>
        </div>

        <v-alert
          v-if="deleteDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ deleteDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-4">
          This archives <strong>Room {{ pendingDeleteTarget.room_number }}</strong>. Deletion is blocked if the room is occupied, assigned to an active reservation, or has open housekeeping/maintenance work. Set the room to <strong>Inactive</strong> instead for temporary retirement.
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
import { useRoomTypesApi } from '@/composables/useRoomTypesApi'
import {
  useRoomsApi,
  FLOOR_OPTIONS,
  ROOM_STATUS_OPTIONS,
  CREATE_ROOM_STATUS_OPTIONS,
  formatFloorLabel,
  getRoomStatusLabel,
  getAllowedManualTargetStatuses,
} from '@/composables/useRoomsApi'

const emit = defineEmits(['notify', 'mutated'])

const { can } = useAuth()
const canManageRooms = computed(() => can('rooms.manage'))
const canUpdateStatus = computed(() => can('rooms.update_status'))
const canConfirmReadiness = computed(() => can('housekeeping.confirm_readiness'))
const canVerifyMaintenance = computed(() => can('maintenance.verify_close'))

const {
  roomTypeOptions,
  activeRoomTypeOptions,
  fetchRoomTypeOptions,
  formatCurrency,
} = useRoomTypesApi()

const {
  rooms,
  summary,
  meta,
  isLoading,
  isSubmitting,
  loadError,
  fetchRooms,
  fetchRoomDetails,
  createRoom,
  updateRoom,
  updateRoomStatus,
  deleteRoom,
} = useRoomsApi()

// Search, Multi-Filters & Server Pagination State
const statusFilterOptions = [
  { title: 'All', value: 'all' },
  ...ROOM_STATUS_OPTIONS,
]
const selectedStatus = ref('all')
const selectedRoomTypeId = ref('all')
const selectedFloor = ref('all')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(10)

let searchDebounceTimer = null
let skipNextSearchWatch = false

const roomTypeFilterItems = computed(() => [
  { title: 'All Room Types', value: 'all' },
  ...roomTypeOptions.value.map((rt) => ({
    title: rt.status === 'inactive' ? `${rt.name} (Inactive)` : rt.name,
    value: rt.id,
  })),
])

const floorFilterItems = computed(() => [
  { title: 'All Floors', value: 'all' },
  ...FLOOR_OPTIONS,
])

const hasActiveFilters = computed(
  () =>
    selectedStatus.value !== 'all' ||
    selectedRoomTypeId.value !== 'all' ||
    selectedFloor.value !== 'all' ||
    Boolean(searchQuery.value && searchQuery.value.trim())
)

const isTrueEmpty = computed(() => summary.value.total === 0 && !hasActiveFilters.value)

function getStatusCount(statusValue) {
  if (statusValue === 'all') return summary.value.total
  return summary.value[statusValue] ?? 0
}

const paginationRangeText = computed(() => {
  if (!meta.value.total || meta.value.total === 0) return '0–0'
  return `${meta.value.from}–${meta.value.to}`
})

async function loadRooms() {
  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  if (selectedStatus.value !== 'all') {
    params.status = selectedStatus.value
  }
  if (selectedRoomTypeId.value !== 'all') {
    params.room_type_id = selectedRoomTypeId.value
  }
  if (selectedFloor.value !== 'all') {
    params.floor = selectedFloor.value
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) {
    params.search = trimmedSearch
  }

  const res = await fetchRooms(params)
  if (res && currentPage.value > meta.value.last_page) {
    currentPage.value = meta.value.last_page
    await loadRooms()
  }
}

function handleStatusFilter(statusValue) {
  selectedStatus.value = statusValue
  currentPage.value = 1
  loadRooms()
}

function handleFilterChange() {
  currentPage.value = 1
  loadRooms()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadRooms()
}

function resetFilters() {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  if (searchQuery.value !== '') {
    skipNextSearchWatch = true
  }
  selectedStatus.value = 'all'
  selectedRoomTypeId.value = 'all'
  selectedFloor.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
  loadRooms()
}

watch(searchQuery, () => {
  if (skipNextSearchWatch) {
    skipNextSearchWatch = false
    return
  }
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  searchDebounceTimer = setTimeout(() => {
    currentPage.value = 1
    loadRooms()
  }, 300)
})

onMounted(async () => {
  await Promise.all([fetchRoomTypeOptions(), loadRooms()])
})

onBeforeUnmount(() => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
})

function getAllowedTargetsForRoom(room) {
  return getAllowedManualTargetStatuses(room.status, {
    canManageRooms: canManageRooms.value,
    canConfirmReadiness: canConfirmReadiness.value,
    canVerifyMaintenance: canVerifyMaintenance.value,
  })
}

// Add / Edit Physical Room Form Dialog
const formDialog = ref(false)
const formRef = ref(null)
const isEditMode = ref(false)
const editingId = ref(null)
const originalRoomNumber = ref('')
const originalStatus = ref('available')
const formError = ref('')
const fieldErrors = ref({})

const formData = ref({
  room_type_id: null,
  room_number: '',
  floor: 1,
  status: 'available',
  status_reason: '',
  description: '',
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

const formFloorOptions = computed(() => {
  const options = [...FLOOR_OPTIONS]
  const currentFloor = Number(formData.value.floor)
  if (Number.isInteger(currentFloor) && !options.some((opt) => opt.value === currentFloor)) {
    options.push({ title: formatFloorLabel(currentFloor), value: currentFloor })
  }
  return options
})

const selectableRoomTypesForForm = computed(() => {
  const list = [...activeRoomTypeOptions.value]
  if (isEditMode.value && formData.value.room_type_id) {
    const alreadyInList = list.some((rt) => rt.id === formData.value.room_type_id)
    if (!alreadyInList) {
      const currentRt = roomTypeOptions.value.find((rt) => rt.id === formData.value.room_type_id)
      if (currentRt) list.push(currentRt)
    }
  }
  return list.map((rt) => ({
    ...rt,
    displayLabel: `${rt.name} (${formatCurrency(rt.base_price)}/night)${
      rt.status === 'inactive' ? ' [Inactive]' : ''
    }`,
  }))
})

const editableStatusOptions = computed(() => {
  if (!isEditMode.value) {
    return CREATE_ROOM_STATUS_OPTIONS
  }

  if (originalStatus.value === 'occupied') {
    return [{ title: 'Occupied', value: 'occupied' }]
  }

  const currentOption = ROOM_STATUS_OPTIONS.find((opt) => opt.value === originalStatus.value)
  const allowedTargets = getAllowedManualTargetStatuses(originalStatus.value, {
    canManageRooms: canManageRooms.value,
    canConfirmReadiness: canConfirmReadiness.value,
    canVerifyMaintenance: canVerifyMaintenance.value,
  })

  return currentOption ? [currentOption, ...allowedTargets] : allowedTargets
})

const editStatusRequiresReason = computed(() => {
  if (!isEditMode.value || formData.value.status === originalStatus.value) return false
  return (
    (originalStatus.value === 'cleaning' && formData.value.status === 'available') ||
    (originalStatus.value === 'maintenance' && formData.value.status === 'available')
  )
})

const rules = {
  required: [(v) => Boolean(v) || 'This field is required.'],
  floor: [
    (v) =>
      (v !== null && v !== undefined && v !== '' && Number.isInteger(Number(v))) ||
      'Please select a floor.',
  ],
  roomNumber: [
    (v) => Boolean(v && String(v).trim()) || 'Room number is required.',
    (v) => String(v || '').trim().length <= 10 || 'Room number must not exceed 10 characters.',
  ],
  roomType: [
    (v) => Boolean(v) || 'Please select a room type.',
  ],
  description: [
    (v) => !v || String(v).trim().length <= 2000 || 'Description must not exceed 2,000 characters.',
  ],
}

async function openAddDialog() {
  if (!canManageRooms.value) return
  await fetchRoomTypeOptions()
  isEditMode.value = false
  editingId.value = null
  originalRoomNumber.value = ''
  originalStatus.value = 'available'
  formError.value = ''
  fieldErrors.value = {}
  formData.value = {
    room_type_id: activeRoomTypeOptions.value[0]?.id ?? null,
    room_number: '',
    floor: 1,
    status: 'available',
    status_reason: '',
    description: '',
  }
  formDialog.value = true
}

async function openEditDialog(room) {
  if (!canManageRooms.value) return
  await fetchRoomTypeOptions()
  isEditMode.value = true
  editingId.value = room.id
  originalRoomNumber.value = room.room_number
  originalStatus.value = room.status
  formError.value = ''
  fieldErrors.value = {}
  formData.value = {
    room_type_id: room.room_type_id,
    room_number: room.room_number,
    floor: Number(room.floor),
    status: room.status,
    status_reason: '',
    description: room.description || '',
  }
  formDialog.value = true
}

function closeFormDialog() {
  formDialog.value = false
  formError.value = ''
  fieldErrors.value = {}
}

async function handleSaveRoom() {
  if (!formRef.value) return
  formError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  const description = String(formData.value.description || '').trim()
  const payload = {
    room_type_id: Number(formData.value.room_type_id),
    room_number: String(formData.value.room_number || '').trim(),
    floor: Number(formData.value.floor),
    description: description === '' ? null : description,
  }

  if (!isEditMode.value) {
    payload.status = formData.value.status
  } else if (formData.value.status !== originalStatus.value) {
    payload.status = formData.value.status
    const reason = String(formData.value.status_reason || '').trim()
    if (reason) {
      payload.status_reason = reason
    }
  }

  try {
    if (isEditMode.value && editingId.value) {
      const res = await updateRoom(editingId.value, payload)
      emit('notify', res?.message || `Room ${payload.room_number} updated.`)
    } else {
      const res = await createRoom(payload)
      emit('notify', res?.message || `Room ${payload.room_number} added.`)
    }

    formDialog.value = false
    await loadRooms()
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to save physical room.')
    fieldErrors.value = parsed.firstFieldErrors
    formError.value = parsed.message
  }
}

// Operational Status Change Dialog (PATCH /api/rooms/{room}/status)
const statusDialog = ref(false)
const statusFormRef = ref(null)
const pendingStatusChange = ref(null)
const statusReason = ref('')
const statusDialogError = ref('')
const statusFieldErrors = ref({})

function openStatusDialog(room, target) {
  pendingStatusChange.value = { room, target }
  statusReason.value = ''
  statusDialogError.value = ''
  statusFieldErrors.value = {}
  statusDialog.value = true
}

function closeStatusDialog() {
  statusDialog.value = false
  pendingStatusChange.value = null
  statusReason.value = ''
  statusDialogError.value = ''
  statusFieldErrors.value = {}
}

async function confirmStatusChange() {
  if (!pendingStatusChange.value) return
  statusDialogError.value = ''
  statusFieldErrors.value = {}

  if (statusFormRef.value) {
    const { valid } = await statusFormRef.value.validate()
    if (!valid) return
  }

  const { room, target } = pendingStatusChange.value
  const trimmedReason = String(statusReason.value || '').trim()

  try {
    const res = await updateRoomStatus(room.id, {
      status: target.value,
      reason: trimmedReason === '' ? null : trimmedReason,
    })
    emit('notify', res?.message || `Room ${room.room_number} marked ${target.title}.`)
    closeStatusDialog()
    await loadRooms()
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update room status.')
    statusFieldErrors.value = parsed.firstFieldErrors
    statusDialogError.value = parsed.message
  }
}

// Guarded Soft-Delete Confirmation Dialog
const confirmDeleteDialog = ref(false)
const pendingDeleteTarget = ref(null)
const deleteDialogError = ref('')

function promptDeleteRoom(room) {
  if (!canManageRooms.value) return
  pendingDeleteTarget.value = room
  deleteDialogError.value = ''
  confirmDeleteDialog.value = true
}

async function confirmDelete() {
  if (!pendingDeleteTarget.value) return
  deleteDialogError.value = ''

  try {
    const room = pendingDeleteTarget.value
    const res = await deleteRoom(room.id)
    emit('notify', res?.message || `Room ${room.room_number} deleted.`)
    confirmDeleteDialog.value = false
    pendingDeleteTarget.value = null
    await loadRooms()
    emit('mutated')
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to delete physical room.')
    deleteDialogError.value = parsed.message
  }
}

function cancelDelete() {
  confirmDeleteDialog.value = false
  pendingDeleteTarget.value = null
  deleteDialogError.value = ''
}

// View Details Dialog with Status History
const viewDialog = ref(false)
const viewingRoom = ref(null)
const viewingStatusLogs = ref([])
const isLoadingDetails = ref(false)

async function openViewDialog(room) {
  viewingRoom.value = room
  viewingStatusLogs.value = []
  viewDialog.value = true
  isLoadingDetails.value = true

  try {
    const detailed = await fetchRoomDetails(room.id)
    if (detailed && viewingRoom.value?.id === room.id) {
      viewingRoom.value = detailed
      viewingStatusLogs.value = Array.isArray(detailed.status_logs) ? detailed.status_logs : []
    }
  } catch {
    // Keep basic room details visible even if history fetch fails
  } finally {
    isLoadingDetails.value = false
  }
}

function switchFromViewToEdit(room) {
  viewDialog.value = false
  openEditDialog(room)
}

function formatDateTime(isoString) {
  if (!isoString) return ''
  const dt = new Date(isoString)
  if (Number.isNaN(dt.getTime())) return isoString
  return dt.toLocaleString('en-PH', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}

defineExpose({
  openAddDialog,
  refresh: loadRooms,
})
</script>

<style scoped>
/* Prevent Vuetify's --v-border-opacity active overlay from washing out pagination text contrast */
:deep(.v-pagination__item--is-active .v-btn__overlay) {
  opacity: 0 !important;
}
</style>
