<template>
  <div>
    <!-- Header -->
    <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-4">
      <div>
        <h2 class="text-subtitle-1 font-weight-bold mb-0">Audit Logs</h2>
        <div class="text-caption text-medium-emphasis">
          Read-only record of hotel profile, account, security, and operational activity.
        </div>
      </div>

      <v-btn
        variant="text"
        size="small"
        prepend-icon="mdi-refresh"
        color="medium-emphasis"
        class="text-none font-weight-semibold"
        :loading="isLoading"
        @click="loadLogs"
      >
        Refresh
      </v-btn>
    </div>

    <v-divider class="mb-4" />

    <!-- Search & Filters -->
    <div class="audit-filters-grid mb-4" :class="{ 'audit-filters-grid--with-reset': hasActiveFilters }">
      <div class="audit-filter-item audit-filter-search">
        <label class="audit-filter-label" for="audit-filter-search">Search</label>
        <v-text-field
          id="audit-filter-search"
          v-model="searchQuery"
          placeholder="Search staff or activity..."
          prepend-inner-icon="mdi-magnify"
          density="compact"
          variant="outlined"
          hide-details
          clearable
        />
      </div>

      <div class="audit-filter-item">
        <label class="audit-filter-label" for="audit-filter-category">Category</label>
        <v-select
          id="audit-filter-category"
          v-model="selectedCategory"
          :items="AUDIT_LOG_CATEGORY_OPTIONS"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          @update:model-value="handleImmediateFilterChange"
        />
      </div>

      <div class="audit-filter-item">
        <label class="audit-filter-label" for="audit-filter-from">From</label>
        <v-text-field
          id="audit-filter-from"
          v-model="dateFrom"
          type="date"
          density="compact"
          variant="outlined"
          hide-details
          clearable
          class="tabular-nums"
          @update:model-value="handleImmediateFilterChange"
        />
      </div>

      <div class="audit-filter-item">
        <label class="audit-filter-label" for="audit-filter-to">To</label>
        <v-text-field
          id="audit-filter-to"
          v-model="dateTo"
          type="date"
          density="compact"
          variant="outlined"
          hide-details
          clearable
          class="tabular-nums"
          @update:model-value="handleImmediateFilterChange"
        />
      </div>

      <div v-if="hasActiveFilters" class="audit-filter-reset">
        <v-btn
          variant="text"
          color="secondary"
          size="small"
          class="text-none font-weight-semibold px-3 audit-reset-btn"
          @click="handleClearFilters"
        >
          Clear Filters
        </v-btn>
      </div>
    </div>

    <!-- Error Alert -->
    <v-alert
      v-if="loadError"
      type="error"
      variant="tonal"
      density="compact"
      class="mb-4"
    >
      <div class="d-flex align-center justify-space-between ga-2">
        <span class="text-body-2">{{ loadError }}</span>
        <v-btn
          size="x-small"
          variant="text"
          color="error"
          class="text-none font-weight-semibold"
          @click="loadLogs"
        >
          Retry
        </v-btn>
      </div>
    </v-alert>

    <!-- Loading Progress Bar -->
    <v-progress-linear
      v-if="isLoading"
      indeterminate
      color="secondary"
      height="2"
      class="mb-2 rounded"
    />

    <!-- Audit Logs Table -->
    <v-table class="resotel-table audit-table">
      <thead>
        <tr>
          <th>Activity</th>
          <th>Actor</th>
          <th>Category</th>
          <th>Timestamp</th>
          <th>IP Address</th>
          <th class="text-right">Details</th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="isLoading && logs.length === 0">
          <td colspan="6" class="text-center py-8 text-medium-emphasis">
            Loading audit logs...
          </td>
        </tr>

        <template v-else-if="logs.length > 0">
          <tr
            v-for="entry in logs"
            :key="entry.id"
            class="audit-row"
            tabindex="0"
            role="button"
            @click="openDetails(entry)"
            @keydown.enter.prevent="openDetails(entry)"
          >
            <td>
              <div class="font-weight-medium">{{ entry.description }}</div>
              <div class="text-caption text-medium-emphasis">{{ entry.event }}</div>
            </td>

            <td class="text-no-wrap">
              <div v-if="entry.actor" class="font-weight-medium">
                {{ entry.actor.name }}
              </div>
              <div v-if="entry.actor?.email" class="text-caption text-medium-emphasis">
                {{ entry.actor.email }}
              </div>
              <span v-else-if="!entry.actor" class="text-caption text-medium-emphasis">
                System / Unauthenticated
              </span>
            </td>

            <td class="text-no-wrap">
              <v-chip
                size="x-small"
                variant="tonal"
                :color="categoryChipColor(entry.category)"
                class="font-weight-semibold px-2"
              >
                {{ entry.category_label }}
              </v-chip>
            </td>

            <td class="text-no-wrap tabular-nums text-medium-emphasis">
              {{ formatPaymentDateTime(entry.created_at) }}
            </td>

            <td class="text-no-wrap tabular-nums text-medium-emphasis">
              {{ entry.ip_address || '—' }}
            </td>

            <td class="text-right text-no-wrap" @click.stop>
              <v-btn
                size="small"
                variant="text"
                color="secondary"
                class="text-none font-weight-semibold"
                @click="openDetails(entry)"
              >
                View
              </v-btn>
            </td>
          </tr>
        </template>

        <tr v-else-if="!loadError">
          <td colspan="6" class="text-center py-8 text-medium-emphasis">
            <v-icon icon="mdi-shield-search" size="28" class="mb-2 d-block mx-auto" />
            <div class="font-weight-semibold text-high-emphasis mb-1">
              {{ hasActiveFilters ? 'No audit records match your filters.' : 'No audit records found.' }}
            </div>
            <div v-if="hasActiveFilters" class="mt-2">
              <v-btn
                size="small"
                variant="text"
                color="secondary"
                class="text-none"
                @click="handleClearFilters"
              >
                Clear Filters
              </v-btn>
            </div>
          </td>
        </tr>
      </tbody>
    </v-table>

    <!-- Pagination Footer -->
    <v-divider class="mt-2 mb-3" />
    <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
      <div class="text-caption text-medium-emphasis tabular-nums">
        Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
        <span class="font-weight-semibold">{{ meta.total }}</span>
        {{ meta.total === 1 ? 'record' : 'records' }}
      </div>

      <div class="d-flex align-center ga-3">
        <div class="d-flex align-center ga-2">
          <span class="text-caption text-medium-emphasis">Rows:</span>
          <v-select
            :model-value="itemsPerPage"
            :items="[10, 15, 25, 50]"
            density="compact"
            variant="outlined"
            hide-details
            style="width: 96px"
            @update:model-value="handlePerPageChange"
          />
        </div>

        <v-pagination
          :model-value="currentPage"
          :length="meta.last_page"
          :total-visible="5"
          density="comfortable"
          active-color="secondary"
          size="small"
          @update:model-value="handlePageChange"
        />
      </div>
    </div>

    <!-- Safe Audit Record Details Dialog (no raw JSON blobs) -->
    <v-dialog v-model="detailsOpen" max-width="580">
      <v-card v-if="activeEntry" class="resotel-card audit-details-card">
        <div class="d-flex align-start justify-space-between px-5 pt-4 pb-3">
          <div>
            <div class="text-caption text-medium-emphasis tabular-nums">
              Audit Record #{{ activeEntry.id }}
            </div>
            <div class="d-flex align-center flex-wrap ga-2 mt-1">
              <h3 class="text-subtitle-1 font-weight-bold mb-0">
                {{ activeEntry.description }}
              </h3>
              <v-chip
                size="x-small"
                variant="tonal"
                :color="categoryChipColor(activeEntry.category)"
                class="font-weight-semibold px-2"
              >
                {{ activeEntry.category_label }}
              </v-chip>
            </div>
          </div>
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            aria-label="Close"
            @click="detailsOpen = false"
          />
        </div>

        <v-divider />

        <div class="px-5 py-4 text-body-2 tabular-nums">
          <div class="detail-box pa-3 rounded-lg mb-3">
            <div class="detail-row">
              <span class="text-medium-emphasis">Action</span>
              <span class="font-weight-semibold">{{ activeEntry.event }}</span>
            </div>
            <div class="detail-row">
              <span class="text-medium-emphasis">Timestamp</span>
              <span>{{ formatPaymentDateTime(activeEntry.created_at) }}</span>
            </div>
            <div class="detail-row">
              <span class="text-medium-emphasis">Actor</span>
              <span class="text-right">
                <template v-if="activeEntry.actor">
                  {{ activeEntry.actor.name }}
                  <span class="text-caption text-medium-emphasis">({{ activeEntry.actor.email }})</span>
                </template>
                <template v-else>System / Unauthenticated</template>
              </span>
            </div>
            <div class="detail-row">
              <span class="text-medium-emphasis">Affected Record</span>
              <span>{{ activeEntry.subject_type }} #{{ activeEntry.subject_id }}</span>
            </div>
            <div class="detail-row">
              <span class="text-medium-emphasis">IP Address</span>
              <span>{{ activeEntry.ip_address || '—' }}</span>
            </div>
            <div v-if="activeEntry.user_agent" class="detail-row">
              <span class="text-medium-emphasis">User-Agent</span>
              <span class="text-right text-caption audit-ua-text">{{ activeEntry.user_agent }}</span>
            </div>
          </div>

          <div
            v-if="activeEntry.changed_fields && activeEntry.changed_fields.length > 0"
            class="detail-box pa-3 rounded-lg mb-3"
          >
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Changed Fields
            </div>
            <div class="d-flex flex-wrap ga-1">
              <v-chip
                v-for="field in activeEntry.changed_fields"
                :key="field"
                size="x-small"
                variant="outlined"
                class="font-weight-medium px-2"
              >
                {{ formatMetadataLabel(field) }}
              </v-chip>
            </div>
          </div>

          <div
            v-if="metadataEntries.length > 0"
            class="detail-box pa-3 rounded-lg"
          >
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Contextual Details
            </div>
            <div
              v-for="item in metadataEntries"
              :key="item.key"
              class="detail-row"
            >
              <span class="text-medium-emphasis">{{ item.label }}</span>
              <span class="text-right font-weight-medium">{{ item.value }}</span>
            </div>
          </div>
        </div>

        <v-divider />

        <div class="d-flex justify-end px-5 py-3">
          <v-btn
            variant="text"
            size="small"
            class="text-none font-weight-semibold px-4"
            @click="detailsOpen = false"
          >
            Close
          </v-btn>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { listAuditLogs, AUDIT_LOG_CATEGORY_OPTIONS } from '@/services/auditLogsService'
import { formatPaymentDateTime } from '@/composables/usePaymentsApi'
import { parseApiError } from '@/services/errorUtils'

const logs = ref([])
const meta = ref({
  current_page: 1,
  last_page: 1,
  per_page: 15,
  total: 0,
  from: 0,
  to: 0,
})
const isLoading = ref(false)
const loadError = ref('')

const searchQuery = ref('')
const selectedCategory = ref('all')
const dateFrom = ref('')
const dateTo = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(15)

const detailsOpen = ref(false)
const activeEntry = ref(null)

let searchTimer = null
let latestRequestId = 0

function clearSearchTimer() {
  if (searchTimer !== null) {
    clearTimeout(searchTimer)
    searchTimer = null
  }
}

const hasActiveFilters = computed(
  () =>
    selectedCategory.value !== 'all' ||
    Boolean(String(searchQuery.value || '').trim()) ||
    Boolean(dateFrom.value) ||
    Boolean(dateTo.value)
)

const paginationRangeText = computed(() => {
  if (meta.value.total === 0) return '0'
  const from = meta.value.from || (currentPage.value - 1) * itemsPerPage.value + 1
  const to = meta.value.to || Math.min(currentPage.value * itemsPerPage.value, meta.value.total)
  return `${from}–${to}`
})

const metadataEntries = computed(() => {
  const m = activeEntry.value?.metadata
  if (!m || typeof m !== 'object') return []
  return Object.entries(m)
    .filter(([, val]) => val !== null && val !== undefined && val !== '')
    .map(([key, val]) => ({
      key,
      label: formatMetadataLabel(key),
      value: formatMetadataValue(key, val),
    }))
})

function formatMetadataLabel(key) {
  return String(key)
    .replace(/[._]/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase())
}

function formatMetadataValue(key, val) {
  if (typeof val === 'boolean') return val ? 'Yes' : 'No'
  if (key === 'file_size_bytes' && typeof val === 'number') {
    if (val < 1024) return `${val} B`
    if (val < 1024 * 1024) return `${(val / 1024).toFixed(1)} KB`
    return `${(val / (1024 * 1024)).toFixed(2)} MB`
  }
  return String(val)
}

function categoryChipColor(category) {
  switch (category) {
    case 'hotel_profile':
      return 'secondary'
    case 'account':
      return 'info'
    case 'security':
      return 'warning'
    default:
      return 'primary'
  }
}

async function loadLogs() {
  clearSearchTimer()
  const requestId = ++latestRequestId
  isLoading.value = true
  loadError.value = ''

  try {
    const response = await listAuditLogs({
      page: currentPage.value,
      per_page: itemsPerPage.value,
      search: String(searchQuery.value || '').trim() || undefined,
      category: selectedCategory.value !== 'all' ? selectedCategory.value : undefined,
      date_from: dateFrom.value || undefined,
      date_to: dateTo.value || undefined,
    })

    if (requestId !== latestRequestId) return

    logs.value = Array.isArray(response?.data) ? response.data : []
    const incomingMeta = response?.meta || {}
    meta.value = {
      current_page: Number(incomingMeta.current_page) || 1,
      last_page: Math.max(1, Number(incomingMeta.last_page) || 1),
      per_page: Number(incomingMeta.per_page) || itemsPerPage.value,
      total: Number(incomingMeta.total) || 0,
      from: Number(incomingMeta.from) || 0,
      to: Number(incomingMeta.to) || 0,
    }
  } catch (error) {
    if (requestId !== latestRequestId) return
    loadError.value = parseApiError(error, 'Unable to load audit logs.').message
    logs.value = []
  } finally {
    if (requestId === latestRequestId) {
      isLoading.value = false
    }
  }
}

function handleImmediateFilterChange() {
  currentPage.value = 1
  loadLogs()
}

function handlePageChange(nextPage) {
  currentPage.value = nextPage
  loadLogs()
}

function handlePerPageChange(nextPerPage) {
  itemsPerPage.value = nextPerPage
  currentPage.value = 1
  loadLogs()
}

function handleClearFilters() {
  clearSearchTimer()
  searchQuery.value = ''
  selectedCategory.value = 'all'
  dateFrom.value = ''
  dateTo.value = ''
  currentPage.value = 1
  loadLogs()
}

function openDetails(entry) {
  activeEntry.value = entry
  detailsOpen.value = true
}

watch(searchQuery, () => {
  clearSearchTimer()
  searchTimer = setTimeout(() => {
    searchTimer = null
    currentPage.value = 1
    loadLogs()
  }, 300)
})

onMounted(() => {
  loadLogs()
})

onBeforeUnmount(() => {
  clearSearchTimer()
})

defineExpose({
  refresh: loadLogs,
})
</script>

<style scoped>
.audit-filters-grid {
  display: grid;
  grid-template-columns: minmax(200px, 1.4fr) repeat(3, minmax(130px, 1fr));
  gap: 10px 12px;
  align-items: end;
}

.audit-filters-grid--with-reset {
  grid-template-columns: minmax(200px, 1.4fr) repeat(3, minmax(130px, 1fr)) auto;
}

.audit-filter-item {
  min-width: 0;
}

.audit-filter-label {
  display: block;
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: rgba(20, 34, 71, 0.72);
  margin-bottom: 4px;
  line-height: 1.2;
}

.v-theme--resotelDark .audit-filter-label {
  color: rgba(244, 245, 248, 0.72);
}

.audit-filter-reset {
  display: flex;
  align-items: flex-end;
  min-height: 40px;
}

.audit-reset-btn {
  height: 40px;
}

.audit-row {
  cursor: pointer;
}

.detail-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.22);
}

.v-theme--resotelDark .detail-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.detail-row {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  padding: 4px 0;
}

.audit-ua-text {
  max-width: 340px;
  word-break: break-word;
}

/* Keep active pagination page numeral crisp in both themes, including single-page disabled state */
:deep(.v-pagination__item--is-active .v-btn__overlay) {
  opacity: 0 !important;
}

:deep(.v-pagination__item--is-active .v-btn--disabled),
:deep(.v-pagination__item--is-active .v-btn--disabled .v-btn__content) {
  opacity: 1 !important;
}

@media (max-width: 960px) {
  .audit-filters-grid,
  .audit-filters-grid--with-reset {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .audit-filter-reset {
    grid-column: span 2;
    min-height: auto;
    justify-content: flex-end;
  }

  .audit-reset-btn {
    height: 32px;
  }
}

@media (max-width: 600px) {
  .audit-filters-grid,
  .audit-filters-grid--with-reset {
    grid-template-columns: 1fr;
  }

  .audit-filter-reset {
    grid-column: span 1;
  }
}
</style>
