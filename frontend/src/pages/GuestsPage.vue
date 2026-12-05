<template>
  <div>
    <!-- Page Header -->
    <PageHeader
      title="Guests"
      subtitle="Manage guest profiles and information."
      action-text="Add Guest"
      @action="openCreateDialog"
    />

    <!-- Dynamic Summary Cards (Derived from guest and reservation records) -->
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
        <!-- Guest Category Filter Pills -->
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="filter in categoryFilters"
            :key="filter.key"
            size="small"
            :variant="selectedCategory === filter.key ? 'flat' : 'tonal'"
            :class="selectedCategory === filter.key ? 'btn-gold' : ''"
            class="text-none font-weight-semibold px-3"
            @click="selectCategory(filter.key)"
          >
            {{ filter.label }}
            <span
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedCategory === filter.key ? 0.92 : 0.72 }"
            >
              ({{ getCategoryCount(filter.key) }})
            </span>
          </v-btn>
        </div>

        <!-- Search Input (Widened so full placeholder is visible without truncation) -->
        <div class="d-flex align-center ga-2">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search name, email, or phone..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="guest-search-field"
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

      <!-- Sortable Guest Directory Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th class="sortable-th" @click="toggleSort('name')">
              <span class="d-inline-flex align-center ga-1">
                Guest Name
                <v-icon :icon="getSortIcon('name')" size="14" />
              </span>
            </th>
            <th class="sortable-th" @click="toggleSort('email')">
              <span class="d-inline-flex align-center ga-1">
                Email Address
                <v-icon :icon="getSortIcon('email')" size="14" />
              </span>
            </th>
            <th>Contact Number</th>
            <th class="sortable-th" @click="toggleSort('totalReservations')">
              <span class="d-inline-flex align-center ga-1">
                Total Reservations
                <v-icon :icon="getSortIcon('totalReservations')" size="14" />
              </span>
            </th>
            <th class="sortable-th" @click="toggleSort('lastStayDate')">
              <span class="d-inline-flex align-center ga-1">
                Last Stay
                <v-icon :icon="getSortIcon('lastStayDate')" size="14" />
              </span>
            </th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="paginatedGuests.length > 0">
            <tr
              v-for="guest in paginatedGuests"
              :key="guest.id"
              class="table-hover-row"
            >
              <td class="py-2">
                <div class="d-flex align-center flex-wrap ga-2">
                  <span class="font-weight-semibold">{{ guest.fullDisplayName || guest.name }}</span>
                  <StatusChip
                    v-if="guest.isCurrentlyStaying"
                    status="Checked In"
                    :label="guest.currentStayLabel"
                  />
                </div>
                <div class="text-caption text-medium-emphasis tabular-nums guest-id-sublabel">
                  {{ guest.id }}
                </div>
              </td>

              <td class="text-medium-emphasis">
                {{ guest.email }}
              </td>

              <td class="text-no-wrap tabular-nums">
                {{ guest.phone }}
              </td>

              <td class="font-weight-semibold tabular-nums">
                {{ guest.totalReservations }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ guest.lastStayLabel }}
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  size="small"
                  variant="text"
                  color="primary"
                  class="text-none font-weight-semibold"
                  @click="openViewDialog(guest)"
                >
                  View
                </v-btn>

                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none font-weight-semibold"
                  @click="openEditDialog(guest)"
                >
                  Edit
                </v-btn>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="6" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-account-search-outline" size="26" class="mb-2 d-block mx-auto" />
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
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Compact Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis tabular-nums">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ sortedGuests.length }}</span>
          {{ sortedGuests.length === 1 ? 'guest' : 'guests' }}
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
    </v-card>

    <!-- Add / Edit Guest Modal -->
    <GuestFormDialog
      v-model="formDialog"
      :editing-guest="editingGuest"
      @saved="handleGuestSaved"
    />

    <!-- Guest Profile & Reservation History Modal -->
    <GuestDetailsDialog
      v-model="detailsDialog"
      :guest="activeViewingGuest"
      @edit="switchFromViewToEdit"
      @inspect-reservation="openReservationInspection"
      @new-reservation="openNewReservationForGuest"
    />

    <!-- Linked Reservation Details Modal (Reusing Reservations Module Component) -->
    <ReservationDetailsDialog
      v-model="reservationDetailDialog"
      :reservation="activeInspectingReservation"
      @edit="openEditReservationFromDetails"
    />

    <!-- Reused Add / Edit Reservation Modal (with Preselected Guest support) -->
    <ReservationFormDialog
      v-model="reservationFormDialog"
      :editing-reservation="editingReservationRecord"
      :preselected-guest-id="preselectedGuestId"
      @saved="handleReservationSaved"
    />

    <!-- Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      color="primary"
      location="bottom end"
      timeout="3000"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-check-circle" color="#EFBF04" size="20" />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          color="secondary"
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
import { ref, computed, watch } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import GuestFormDialog from '@/components/guests/GuestFormDialog.vue'
import GuestDetailsDialog from '@/components/guests/GuestDetailsDialog.vue'
import ReservationDetailsDialog from '@/components/reservations/ReservationDetailsDialog.vue'
import ReservationFormDialog from '@/components/reservations/ReservationFormDialog.vue'
import { useGuestsManagement } from '@/composables/useGuestsManagement'
import { useReservationsManagement } from '@/composables/useReservationsManagement'
import { useAppTheme } from '@/composables/useAppTheme'

const { isDark } = useAppTheme()
const { enrichedGuests, guestSummaryStats } = useGuestsManagement()
const { reservations } = useReservationsManagement()

// Filters & Search
const categoryFilters = [
  { key: 'all', label: 'All' },
  { key: 'staying', label: 'Currently Staying' },
  { key: 'returning', label: 'Returning Guests' },
  { key: 'new', label: 'New This Month' },
]

const selectedCategory = ref('all')
const searchQuery = ref('')

// Sorting
const sortKey = ref('name')
const sortOrder = ref('asc')

// Pagination
const currentPage = ref(1)
const itemsPerPage = ref(8)

const hasActiveFilters = computed(
  () =>
    selectedCategory.value !== 'all' ||
    !!(searchQuery.value && searchQuery.value.trim())
)

function matchesCategory(guest, categoryKey) {
  if (categoryKey === 'staying') return guest.isCurrentlyStaying
  if (categoryKey === 'returning') return guest.isReturningGuest
  if (categoryKey === 'new') return guest.isNewThisMonth
  return true
}

function getCategoryCount(categoryKey) {
  if (categoryKey === 'all') return enrichedGuests.value.length
  return enrichedGuests.value.filter((g) => matchesCategory(g, categoryKey)).length
}

function selectCategory(categoryKey) {
  selectedCategory.value = categoryKey
  currentPage.value = 1
}

function resetFilters() {
  selectedCategory.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
}

function toggleSort(key) {
  if (sortKey.value === key) {
    sortOrder.value = sortOrder.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = key
    sortOrder.value = key === 'totalReservations' || key === 'lastStayDate' ? 'desc' : 'asc'
  }
}

function getSortIcon(key) {
  if (sortKey.value !== key) return 'mdi-unfold-more-horizontal'
  return sortOrder.value === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down'
}

const filteredGuests = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()

  return enrichedGuests.value.filter((guest) => {
    if (!matchesCategory(guest, selectedCategory.value)) return false
    if (!q) return true

    return (
      (guest.fullDisplayName || guest.name).toLowerCase().includes(q) ||
      guest.id.toLowerCase().includes(q) ||
      (guest.email || '').toLowerCase().includes(q) ||
      (guest.phone || '').toLowerCase().includes(q)
    )
  })
})

const sortedGuests = computed(() => {
  const list = [...filteredGuests.value]
  const key = sortKey.value
  const dir = sortOrder.value === 'asc' ? 1 : -1

  return list.sort((a, b) => {
    if (key === 'totalReservations') {
      return (a.totalReservations - b.totalReservations) * dir
    }

    const valA = String(a[key] || '').toLowerCase()
    const valB = String(b[key] || '').toLowerCase()
    if (valA < valB) return -1 * dir
    if (valA > valB) return 1 * dir
    return 0
  })
})

const totalPages = computed(() =>
  Math.max(1, Math.ceil(sortedGuests.value.length / itemsPerPage.value))
)

watch(totalPages, (maxPages) => {
  if (currentPage.value > maxPages) {
    currentPage.value = maxPages
  }
})

const paginatedGuests = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  return sortedGuests.value.slice(start, start + itemsPerPage.value)
})

const paginationRangeText = computed(() => {
  const total = sortedGuests.value.length
  if (total === 0) return '0–0'
  const start = (currentPage.value - 1) * itemsPerPage.value + 1
  const end = Math.min(start + itemsPerPage.value - 1, total)
  return `${start}–${end}`
})

// Guest Dialog State
const formDialog = ref(false)
const editingGuest = ref(null)

const detailsDialog = ref(false)
const viewingGuestId = ref(null)

// Reactive computed reference so GuestDetailsDialog stays live after edits or new reservations
const activeViewingGuest = computed(() =>
  enrichedGuests.value.find((g) => g.id === viewingGuestId.value) || null
)

// Reservation Details & Add/Edit Reservation State (Reusing Reservations module dialogs)
const reservationDetailDialog = ref(false)
const inspectingReservationId = ref(null)

const activeInspectingReservation = computed(() =>
  reservations.value.find((r) => r.id === inspectingReservationId.value) || null
)

const reservationFormDialog = ref(false)
const editingReservationRecord = ref(null)
const preselectedGuestId = ref('')

const snackbar = ref({
  show: false,
  message: '',
})

function showFeedback(message) {
  snackbar.value.message = message
  snackbar.value.show = true
}

function openCreateDialog() {
  editingGuest.value = null
  formDialog.value = true
}

function openEditDialog(guest) {
  editingGuest.value = guest
  formDialog.value = true
}

function openViewDialog(guest) {
  viewingGuestId.value = guest.id
  detailsDialog.value = true
}

function switchFromViewToEdit(guest) {
  detailsDialog.value = false
  openEditDialog(guest)
}

function openReservationInspection(reservation) {
  inspectingReservationId.value = reservation.id
  reservationDetailDialog.value = true
}

function openEditReservationFromDetails(reservation) {
  reservationDetailDialog.value = false
  editingReservationRecord.value = reservation
  preselectedGuestId.value = ''
  reservationFormDialog.value = true
}

function openNewReservationForGuest(guest) {
  detailsDialog.value = false
  editingReservationRecord.value = null
  preselectedGuestId.value = guest.id
  reservationFormDialog.value = true
}

function handleGuestSaved({ mode, guest }) {
  if (mode === 'create') {
    showFeedback(`Guest profile for ${guest.name} registered.`)
  } else {
    showFeedback(`Guest profile for ${guest.name} updated.`)
  }
}

function handleReservationSaved({ mode, reservation }) {
  if (mode === 'create') {
    showFeedback(`Reservation ${reservation.id} created for ${reservation.guestName}.`)
  } else {
    showFeedback(`Reservation ${reservation.id} updated.`)
  }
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

.sortable-th {
  cursor: pointer;
  user-select: none;
  transition: opacity 0.14s ease;
}

.sortable-th:hover {
  opacity: 1 !important;
}

.table-hover-row {
  transition: background-color 0.14s ease;
}

.table-hover-row:hover {
  background-color: rgba(239, 191, 4, 0.05);
}
</style>
