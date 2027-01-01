<template>
  <div>
    <!-- Page Header (Permission-Gated Add Guest CTA) -->
    <PageHeader
      title="Guests"
      :info="MODULE_INFO.guests"
      :action-text="canCreateGuest ? 'Add Guest' : ''"
      @action="openCreateDialog"
    />

    <!-- Global Summary Cards (Derived from backend Phase 3C.1 summary metadata) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in guestSummaryStats"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold kpi-value" style="letter-spacing: -0.02em; line-height: 1.15">
              {{ card.value }}
            </div>
          </div>

          <div
            class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
            :style="{
              backgroundColor: isDark && card.darkIconBg ? card.darkIconBg : card.iconBg,
            }"
          >
            <v-icon
              :icon="card.icon"
              :color="isDark && card.darkIconColor ? card.darkIconColor : card.iconColor"
              size="22"
            />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Main Guest Directory Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Compact Toolbar: Category Filter Pills + Search -->
      <div class="d-flex flex-column flex-md-row align-stretch align-md-center justify-space-between ga-3 mb-4">
        <!-- Guest Category Filter Pills (Global backend counts) -->
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="filter in GUEST_CATEGORY_OPTIONS"
            :key="filter.value"
            size="small"
            :variant="selectedCategory === filter.value ? 'flat' : 'tonal'"
            :class="['filter-pill', selectedCategory === filter.value ? 'btn-gold' : '']"
            class="text-none font-weight-semibold px-3"
            @click="selectCategory(filter.value)"
          >
            {{ filter.title }}
            <span
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedCategory === filter.value ? 0.92 : 0.72 }"
            >
              ({{ getCategoryCount(filter.value) }})
            </span>
          </v-btn>
        </div>

        <!-- Search Input -->
        <div class="d-flex align-center ga-2">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search name, email, phone, or ID number..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="guest-search-field"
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
          <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadGuests">
            Retry
          </v-btn>
        </div>
      </v-alert>

      <!-- Loading Indicator -->
      <v-progress-linear
        v-if="isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Guest Directory Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Guest Name</th>
            <th>Email Address</th>
            <th>Contact Number</th>
            <th>Total Reservations</th>
            <th>Last Stay</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="isLoading && guests.length === 0">
            <tr>
              <td colspan="6" class="text-center py-8 text-medium-emphasis">
                Loading guest directory...
              </td>
            </tr>
          </template>

          <template v-else-if="guests.length > 0">
            <tr
              v-for="guest in guests"
              :key="guest.id"
              class="clickable-row"
              tabindex="0"
              role="button"
              :aria-label="`View details for ${guest.full_name}`"
              @click="openViewDialog(guest)"
              @keydown="onClickableRowKeydown($event, () => openViewDialog(guest))"
            >
              <td class="py-2">
                <div class="d-flex align-center flex-wrap ga-2">
                  <span class="clickable-row__title font-weight-semibold">
                    {{ guest.full_name }}
                  </span>
                  <StatusChip
                    v-if="guest.is_currently_staying"
                    status="checked_in"
                    label="Currently Staying"
                  />
                </div>
                <div class="text-caption text-medium-emphasis tabular-nums guest-id-sublabel">
                  #{{ guest.id }}
                </div>
              </td>

              <td class="text-medium-emphasis">
                {{ guest.email || '—' }}
              </td>

              <td class="text-no-wrap tabular-nums">
                {{ guest.phone || '—' }}
              </td>

              <td class="font-weight-semibold tabular-nums">
                {{ guest.primary_reservations_count ?? 0 }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ formatGuestDisplayDate(guest.last_stay_date) }}
              </td>

              <td class="text-right text-no-wrap">
                <template v-if="canUpdateGuest || canDeleteGuest">
                  <v-btn
                    v-if="canUpdateGuest"
                    size="small"
                    variant="text"
                    color="secondary"
                    class="text-none font-weight-semibold"
                    @click.stop="openEditDialog(guest)"
                  >
                    Edit
                  </v-btn>

                  <span v-if="canDeleteGuest" class="d-inline-block" @click.stop>
                    <v-menu location="bottom end">
                      <template #activator="{ props }">
                        <v-btn
                          v-bind="props"
                          icon="mdi-dots-vertical"
                          variant="text"
                          size="small"
                          color="medium-emphasis"
                          aria-label="Guest actions"
                        />
                      </template>
                      <v-card min-width="180" class="resotel-card pa-1">
                        <v-list density="compact">
                          <v-list-item
                            v-if="canUpdateGuest"
                            prepend-icon="mdi-pencil-outline"
                            title="Edit Guest"
                            @click="openEditDialog(guest)"
                          />
                          <v-divider v-if="canUpdateGuest" class="my-1" />
                          <v-list-item
                            prepend-icon="mdi-trash-can-outline"
                            title="Delete (Archive)"
                            base-color="error"
                            @click="promptDeleteGuest(guest)"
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
                    @click.stop="openViewDialog(guest)"
                  >
                    View
                  </v-btn>
                </template>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="6" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-account-search-outline" size="28" class="mb-2 d-block mx-auto" />
              <template v-if="isTrueEmpty">
                <div class="font-weight-semibold text-high-emphasis mb-1">No guest profiles yet</div>
                <div class="text-caption mb-3">
                  Register your first guest profile to begin creating reservations and tracking stay history.
                </div>
                <v-btn
                  v-if="canCreateGuest"
                  size="small"
                  class="btn-gold text-none px-4"
                  prepend-icon="mdi-plus"
                  @click="openCreateDialog"
                >
                  Add Guest
                </v-btn>
              </template>
              <template v-else>
                No guest profiles match your search or filter.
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

      <!-- Server-Side Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis tabular-nums">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ meta.total }}</span>
          {{ meta.total === 1 ? 'guest' : 'guests' }}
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
              style="width: 78px"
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
            @update:model-value="loadGuests"
          />
        </div>
      </div>
    </v-card>

    <!-- Add / Edit Guest Modal -->
    <GuestApiFormDialog
      v-model="formDialog"
      :editing-guest="editingGuest"
      @saved="handleGuestSaved"
    />

    <!-- Guest Profile & Live Reservation History Modal -->
    <GuestApiDetailsDialog
      v-model="detailsDialog"
      :guest="viewingGuest"
      @edit="switchFromViewToEdit"
      @inspect-reservation="handleInspectReservation"
      @new-reservation="handleNewReservationForGuest"
    />

    <!-- Guarded Delete Confirmation Dialog -->
    <v-dialog v-if="canDeleteGuest" v-model="confirmDeleteDialog" max-width="460" persistent>
      <v-card v-if="pendingDeleteGuest" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="error" variant="tonal" size="40">
            <v-icon icon="mdi-trash-can-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Delete Guest Profile?
            </h3>
            <span class="text-caption text-medium-emphasis">
              {{ pendingDeleteGuest.full_name }} (#{{ pendingDeleteGuest.id }})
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
          This archives <strong>{{ pendingDeleteGuest.full_name }}</strong>. Deletion is blocked by the system if this guest is referenced by any reservations or payment records.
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
            :disabled="isSubmitting"
            @click="confirmDelete"
          >
            Delete
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      :color="snackbar.type === 'error' ? 'error' : 'primary'"
      location="bottom end"
      timeout="3500"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon
          :icon="snackbar.type === 'error' ? 'mdi-alert-circle' : 'mdi-check-circle'"
          :color="snackbar.type === 'error' ? 'white' : '#EFBF04'"
          size="20"
        />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          :color="snackbar.type === 'error' ? 'white' : 'secondary'"
          class="text-none"
          @click="snackbar.show = false"
        >
          Dismiss
        </v-btn>
      </template>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import GuestApiFormDialog from '@/components/guests/GuestApiFormDialog.vue'
import GuestApiDetailsDialog from '@/components/guests/GuestApiDetailsDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
import { parseApiError } from '@/services/errorUtils'
import {
  useGuestsApi,
  GUEST_CATEGORY_OPTIONS,
  formatGuestDisplayDate,
} from '@/composables/useGuestsApi'

const route = useRoute()
const router = useRouter()
const { isDark } = useAppTheme()
const { can } = useAuth()

const canCreateGuest = computed(() => can('guests.create'))
const canUpdateGuest = computed(() => can('guests.update'))
const canDeleteGuest = computed(() => can('guests.delete'))
const canStartNewReservation = computed(
  () => can('reservations.view') && can('reservations.create')
)

const {
  guests,
  summary,
  meta,
  guestSummaryStats,
  isLoading,
  isSubmitting,
  loadError,
  fetchGuests,
  deleteGuest,
} = useGuestsApi()

// Category Filter, Search & Server Pagination
const selectedCategory = ref('all')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(10)

let searchDebounceTimer = null
let skipNextSearchWatch = false
let isComponentActive = true

const hasActiveFilters = computed(
  () => selectedCategory.value !== 'all' || Boolean(searchQuery.value && searchQuery.value.trim())
)

const isTrueEmpty = computed(() => summary.value.total === 0 && !hasActiveFilters.value)

function getCategoryCount(categoryValue) {
  if (categoryValue === 'all') return summary.value.total
  if (categoryValue === 'staying') return summary.value.currently_staying
  if (categoryValue === 'returning') return summary.value.returning
  if (categoryValue === 'new') return summary.value.new_this_month
  return 0
}

const paginationRangeText = computed(() => {
  if (!meta.value.total || meta.value.total === 0) return '0–0'
  return `${meta.value.from}–${meta.value.to}`
})

function clearSearchDebounce() {
  if (searchDebounceTimer) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

async function loadGuests() {
  clearSearchDebounce()

  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  if (selectedCategory.value !== 'all') {
    params.category = selectedCategory.value
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) {
    params.search = trimmedSearch
  }

  const res = await fetchGuests(params)
  if (res && currentPage.value > meta.value.last_page) {
    currentPage.value = meta.value.last_page
    await loadGuests()
  }
}

function selectCategory(categoryValue) {
  selectedCategory.value = categoryValue
  currentPage.value = 1
  loadGuests()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadGuests()
}

function resetFilters() {
  clearSearchDebounce()
  if (searchQuery.value !== '') {
    skipNextSearchWatch = true
  }
  selectedCategory.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
  loadGuests()
}

watch(searchQuery, () => {
  if (skipNextSearchWatch) {
    skipNextSearchWatch = false
    return
  }
  clearSearchDebounce()
  searchDebounceTimer = setTimeout(() => {
    searchDebounceTimer = null
    currentPage.value = 1
    loadGuests()
  }, 300)
})

// Route query consumption (`?search=...` from Reports module or external links)
async function consumeRouteQueryParams({ isInitialMount = false } = {}) {
  const rawSearchParam = Array.isArray(route.query.search)
    ? route.query.search[0]
    : route.query.search
  const rawSearch = typeof rawSearchParam === 'string' ? rawSearchParam.trim() : ''
  const hasSearchParam = Object.prototype.hasOwnProperty.call(route.query, 'search')

  if (hasSearchParam) {
    const cleanedQuery = { ...route.query }
    delete cleanedQuery.search
    await router.replace({ query: cleanedQuery }).catch(() => {})
    if (!isComponentActive) return
  }

  if (rawSearch) {
    clearSearchDebounce()
    if (searchQuery.value !== rawSearch) {
      skipNextSearchWatch = true
    }
    selectedCategory.value = 'all'
    searchQuery.value = rawSearch
    currentPage.value = 1
    await loadGuests()
    return
  }

  if (isInitialMount) {
    await loadGuests()
  }
}

onMounted(() => {
  consumeRouteQueryParams({ isInitialMount: true })
})

watch(
  () => route.query.search,
  (nextSearch) => {
    const raw = Array.isArray(nextSearch) ? nextSearch[0] : nextSearch
    if (typeof raw === 'string' && raw.trim()) {
      consumeRouteQueryParams({ isInitialMount: false })
    } else if (Object.prototype.hasOwnProperty.call(route.query, 'search')) {
      const cleanedQuery = { ...route.query }
      delete cleanedQuery.search
      router.replace({ query: cleanedQuery }).catch(() => {})
    }
  }
)

onBeforeUnmount(() => {
  isComponentActive = false
  clearSearchDebounce()
})

// Dialog State
const formDialog = ref(false)
const editingGuest = ref(null)

const detailsDialog = ref(false)
const viewingGuest = ref(null)

const confirmDeleteDialog = ref(false)
const pendingDeleteGuest = ref(null)
const deleteDialogError = ref('')

// Feedback Snackbar
const snackbar = ref({
  show: false,
  message: '',
  type: 'success',
})

function showFeedback(message, type = 'success') {
  snackbar.value = { show: true, message, type }
}

function openCreateDialog() {
  if (!canCreateGuest.value) return
  editingGuest.value = null
  formDialog.value = true
}

function openEditDialog(guest) {
  if (!canUpdateGuest.value) return
  editingGuest.value = guest
  formDialog.value = true
}

function openViewDialog(guest) {
  viewingGuest.value = guest
  detailsDialog.value = true
}

function switchFromViewToEdit(guest) {
  detailsDialog.value = false
  openEditDialog(guest)
}

function handleInspectReservation(reservation) {
  detailsDialog.value = false
  router.push({
    name: 'Reservations',
    query: reservation?.reservation_code ? { search: reservation.reservation_code } : undefined,
  })
}

function handleNewReservationForGuest(guest) {
  if (!canStartNewReservation.value) return
  detailsDialog.value = false
  router.push({
    name: 'Reservations',
    query: guest?.id ? { guest_id: String(guest.id) } : undefined,
  })
}

async function handleGuestSaved({ mode, guest, message }) {
  const displayName = guest?.full_name || 'Guest'
  showFeedback(
    message ||
      (mode === 'create'
        ? `Guest profile for ${displayName} registered.`
        : `Guest profile for ${displayName} updated.`)
  )
  await loadGuests()
  if (viewingGuest.value && guest?.id && viewingGuest.value.id === guest.id) {
    viewingGuest.value = guests.value.find((item) => item.id === guest.id) || guest
  }
}

function promptDeleteGuest(guest) {
  if (!canDeleteGuest.value) return
  pendingDeleteGuest.value = guest
  deleteDialogError.value = ''
  confirmDeleteDialog.value = true
}

async function confirmDelete() {
  if (!canDeleteGuest.value || !pendingDeleteGuest.value || isSubmitting.value) return
  deleteDialogError.value = ''

  try {
    const guest = pendingDeleteGuest.value
    const res = await deleteGuest(guest.id)
    showFeedback(res?.message || `Guest profile for ${guest.full_name} deleted.`)
    confirmDeleteDialog.value = false
    pendingDeleteGuest.value = null
    await loadGuests()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to delete guest profile.')
    deleteDialogError.value = parsed.message
  }
}

function cancelDelete() {
  confirmDeleteDialog.value = false
  pendingDeleteGuest.value = null
  deleteDialogError.value = ''
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.guest-search-field {
  min-width: 280px;
}

@media (min-width: 600px) {
  .guest-search-field {
    min-width: 310px;
  }
}

.guest-id-sublabel {
  font-size: 0.74rem;
  line-height: 1.25;
  margin-top: 2px;
}
</style>
