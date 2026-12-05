<template>
  <v-dialog
    :model-value="modelValue"
    max-width="860"
    persistent
    content-class="reservation-modal-dialog"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card class="resotel-card reservation-modal-card">
      <!-- ==================================================================
           HEADER: Title + Close (X) Only
           ================================================================== -->
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          {{ isEditMode ? `Edit Reservation` : 'Add Reservation' }}
        </h3>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          @click="closeDialog"
        />
      </div>

      <v-divider />

      <!-- ==================================================================
           COMPACT FORM BODY (Fits desktop viewport with zero scrolling)
           ================================================================== -->
      <v-form ref="formRef" class="px-5 py-4" @submit.prevent="handleSubmit">
        <v-row dense class="reservation-grid">
          <!-- LEFT COLUMN: Guest & Booking Details -->
          <v-col cols="12" md="7" class="pr-md-4">
            <!-- 1. GUEST -->
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="section-heading">Guest</span>
              <button
                v-if="!isEditMode"
                type="button"
                class="new-guest-link text-caption font-weight-semibold"
                @click="form.isNewGuest = !form.isNewGuest"
              >
                {{ form.isNewGuest ? 'Select Registered Guest' : '+ New Guest' }}
              </button>
            </div>

            <div class="mb-3">
              <template v-if="!form.isNewGuest">
                <label class="field-label">Registered Guest</label>
                <v-autocomplete
                  v-model="form.guestId"
                  :items="guestAutocompleteItems"
                  item-title="displayLabel"
                  item-value="id"
                  placeholder="Search guest by name or email..."
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  :rules="rules.guestId"
                >
                  <template #selection="{ item }">
                    <div class="py-0 leading-tight">
                      <div class="text-body-2 font-weight-semibold">
                        {{ item.raw.name }}
                      </div>
                      <div class="text-caption text-medium-emphasis" style="font-size: 0.72rem; line-height: 1.15">
                        {{ item.raw.email }}
                      </div>
                    </div>
                  </template>
                  <template #item="{ props: itemProps, item }">
                    <v-list-item
                      v-bind="itemProps"
                      :title="item.raw.name"
                      :subtitle="`${item.raw.email} • ${item.raw.phone}`"
                    />
                  </template>
                </v-autocomplete>
              </template>

              <template v-else>
                <v-row dense>
                  <v-col cols="12" sm="4">
                    <label class="field-label">Full Name</label>
                    <v-text-field
                      v-model="form.newGuestName"
                      placeholder="Clara Reyes"
                      density="compact"
                      variant="outlined"
                      hide-details="auto"
                      :rules="rules.newGuestName"
                    />
                  </v-col>
                  <v-col cols="12" sm="4">
                    <label class="field-label">Email</label>
                    <v-text-field
                      v-model="form.newGuestEmail"
                      type="email"
                      placeholder="clara@email.com"
                      density="compact"
                      variant="outlined"
                      hide-details="auto"
                      :rules="rules.newGuestEmail"
                    />
                  </v-col>
                  <v-col cols="12" sm="4">
                    <label class="field-label">Phone</label>
                    <v-text-field
                      v-model="form.newGuestPhone"
                      placeholder="+63 917 000 0000"
                      density="compact"
                      variant="outlined"
                      hide-details="auto"
                      :rules="rules.newGuestPhone"
                    />
                  </v-col>
                </v-row>
              </template>
            </div>

            <!-- 2. BOOKING DETAILS -->
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="section-heading">Booking Details</span>

              <!-- Compact Contextual Availability Indicator -->
              <span
                v-if="selectedRoomType"
                class="availability-pill tabular-nums"
                :class="availableRoomsCount > 0 ? 'availability-pill--ok' : 'availability-pill--none'"
              >
                <span class="availability-dot" />
                {{ availableRoomsCount }} {{ availableRoomsCount === 1 ? 'room' : 'rooms' }} available
              </span>
            </div>

            <!-- Row 1: Check-in & Check-out -->
            <v-row dense class="mb-1">
              <v-col cols="12" sm="6">
                <label class="field-label">Check-in</label>
                <v-text-field
                  v-model="form.checkInDate"
                  type="date"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.checkInDate"
                />
              </v-col>

              <v-col cols="12" sm="6">
                <label class="field-label">Check-out</label>
                <v-text-field
                  v-model="form.checkOutDate"
                  type="date"
                  :min="form.checkInDate"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.checkOutDate"
                />
              </v-col>
            </v-row>

            <!-- Row 2: Room Type (Full Width) -->
            <v-row dense class="mb-1">
              <v-col cols="12">
                <label class="field-label">Room Type</label>
                <v-select
                  v-model="form.roomTypeId"
                  :items="selectableRoomTypeItems"
                  item-title="displayLabel"
                  item-value="id"
                  placeholder="Select room type"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  :rules="rules.roomTypeId"
                />
              </v-col>
            </v-row>

            <!-- Row 3: Rooms & Guests -->
            <v-row dense>
              <v-col cols="6">
                <label class="field-label">Rooms</label>
                <v-text-field
                  v-model.number="form.roomsCount"
                  type="number"
                  min="1"
                  :max="Math.max(1, availableRoomsCount)"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.roomsCount"
                />
              </v-col>

              <v-col cols="6">
                <div class="d-flex align-center justify-space-between">
                  <label class="field-label">Guests</label>
                  <span class="text-caption text-medium-emphasis tabular-nums" style="font-size: 0.7rem">
                    Max {{ maxAllowedGuests }}
                  </span>
                </div>
                <v-text-field
                  v-model.number="form.guestsCount"
                  type="number"
                  min="1"
                  :max="maxAllowedGuests"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.guestsCount"
                />
              </v-col>
            </v-row>
          </v-col>

          <!-- RIGHT COLUMN: Payment & Pricing Summary -->
          <v-col cols="12" md="5" class="pl-md-4 right-column-divider d-flex flex-column justify-space-between">
            <div>
              <!-- 3. PAYMENT -->
              <div class="mb-2">
                <span class="section-heading">Payment</span>
              </div>

              <v-row dense class="mb-2">
                <v-col cols="6">
                  <label class="field-label">Method</label>
                  <v-select
                    v-model="form.paymentMethod"
                    :items="PAYMENT_METHODS"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="rules.required"
                  />
                </v-col>

                <v-col cols="6">
                  <label class="field-label">Status</label>
                  <v-select
                    v-model="form.paymentStatus"
                    :items="PAYMENT_STATUSES"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="rules.required"
                  />
                </v-col>

                <v-col v-if="isEditMode" cols="12" class="mt-1">
                  <label class="field-label">Reservation Status</label>
                  <v-select
                    v-model="form.status"
                    :items="RESERVATION_STATUSES"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="rules.required"
                  />
                </v-col>
              </v-row>
            </div>

            <!-- 4. COMPACT PRICING SUMMARY CARD -->
            <div class="pricing-summary-card pa-4 rounded-lg tabular-nums mt-2">
              <div class="d-flex justify-space-between text-caption mb-1">
                <span class="text-medium-emphasis">Room Rate</span>
                <span class="font-weight-medium">{{ formatPeso(baseRate) }} / night</span>
              </div>

              <div class="d-flex justify-space-between text-caption mb-1">
                <span class="text-medium-emphasis">Nights</span>
                <span class="font-weight-medium">{{ computedNights }}</span>
              </div>

              <div class="d-flex justify-space-between text-caption mb-2">
                <span class="text-medium-emphasis">Rooms</span>
                <span class="font-weight-medium">{{ Number(form.roomsCount) || 1 }}</span>
              </div>

              <div class="d-flex align-center justify-space-between text-body-2 py-2 formula-row">
                <span class="text-medium-emphasis text-caption">
                  {{ formatPeso(baseRate) }} × {{ computedNights }} {{ computedNights === 1 ? 'night' : 'nights' }} × {{ Number(form.roomsCount) || 1 }} {{ Number(form.roomsCount) === 1 ? 'room' : 'rooms' }}
                </span>
                <span class="font-weight-semibold">{{ formatPeso(computedTotal) }}</span>
              </div>

              <v-divider class="my-2" />

              <div class="d-flex align-baseline justify-space-between pt-1">
                <span class="text-body-2 font-weight-bold">Total Amount</span>
                <span class="text-h5 font-weight-bold total-gold">
                  {{ formatPeso(computedTotal) }}
                </span>
              </div>
            </div>
          </v-col>
        </v-row>

        <v-divider class="mt-4 mb-3" />

        <!-- ================================================================
             FOOTER: Cancel + Create Reservation
             ================================================================ -->
        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            size="small"
            class="text-none font-weight-semibold px-3"
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            type="submit"
            class="btn-gold px-5"
            height="38"
          >
            {{ isEditMode ? 'Save Changes' : 'Create Reservation' }}
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import {
  useReservationsManagement,
  RESERVATION_STATUSES,
  PAYMENT_STATUSES,
  PAYMENT_METHODS,
  calculateNights,
  formatPeso,
} from '@/composables/useReservationsManagement'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  editingReservation: {
    type: Object,
    default: null,
  },
  preselectedGuestId: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const {
  guestsDirectory,
  roomTypes,
  activeRoomTypes,
  getAvailableRoomsForDateRange,
  addReservation,
  updateReservation,
} = useReservationsManagement()

const formRef = ref(null)

const isEditMode = computed(() => !!props.editingReservation)

const form = ref({
  isNewGuest: false,
  guestId: '',
  newGuestName: '',
  newGuestEmail: '',
  newGuestPhone: '',
  checkInDate: '2026-11-28',
  checkOutDate: '2026-11-30',
  roomTypeId: '',
  roomsCount: 1,
  guestsCount: 1,
  paymentMethod: 'Card',
  paymentStatus: 'Pending',
  status: 'Confirmed',
})

const guestAutocompleteItems = computed(() =>
  guestsDirectory.value.map((g) => ({
    ...g,
    displayLabel: `${g.name} (${g.email})`,
  }))
)

// Business Rule: Only Active room types are selectable for new reservations.
const selectableRoomTypeItems = computed(() => {
  const list = [...activeRoomTypes.value]
  if (isEditMode.value && form.value.roomTypeId) {
    const exists = list.some((rt) => rt.id === form.value.roomTypeId)
    if (!exists) {
      const currentRt = roomTypes.value.find((rt) => rt.id === form.value.roomTypeId)
      if (currentRt) list.push(currentRt)
    }
  }
  return list.map((rt) => ({
    ...rt,
    displayLabel: `${rt.name} — ${formatPeso(rt.base_price)}/night`,
  }))
})

const selectedRoomType = computed(() =>
  roomTypes.value.find((rt) => rt.id === form.value.roomTypeId)
)

const baseRate = computed(() =>
  selectedRoomType.value ? Number(selectedRoomType.value.base_price) : 0
)

const computedNights = computed(() =>
  calculateNights(form.value.checkInDate, form.value.checkOutDate)
)

const availableRoomsCount = computed(() =>
  getAvailableRoomsForDateRange(
    form.value.roomTypeId,
    form.value.checkInDate,
    form.value.checkOutDate,
    isEditMode.value ? props.editingReservation?.id : null
  )
)

const maxAllowedGuests = computed(() => {
  const perRoomMax = selectedRoomType.value ? Number(selectedRoomType.value.max_occupancy) : 2
  const rooms = Math.max(1, Number(form.value.roomsCount) || 1)
  return perRoomMax * rooms
})

const computedTotal = computed(() => {
  const rooms = Math.max(1, Number(form.value.roomsCount) || 1)
  return baseRate.value * computedNights.value * rooms
})

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return

    if (props.editingReservation) {
      const res = props.editingReservation
      form.value = {
        isNewGuest: false,
        guestId: res.guestId || guestsDirectory.value[0]?.id || '',
        newGuestName: '',
        newGuestEmail: '',
        newGuestPhone: '',
        checkInDate: res.checkInDate || '2026-11-25',
        checkOutDate: res.checkOutDate || '2026-11-28',
        roomTypeId: res.roomTypeId || activeRoomTypes.value[0]?.id || '',
        roomsCount: res.roomsCount || 1,
        guestsCount: res.guestsCount || 1,
        paymentMethod: res.paymentMethod || 'Card',
        paymentStatus: res.paymentStatus || 'Pending',
        status: res.status || 'Confirmed',
      }
    } else {
      const defaultType = activeRoomTypes.value[0]
      const matchedPreselected =
        props.preselectedGuestId &&
        guestsDirectory.value.some((g) => g.id === props.preselectedGuestId)
          ? props.preselectedGuestId
          : guestsDirectory.value[0]?.id || ''

      form.value = {
        isNewGuest: false,
        guestId: matchedPreselected,
        newGuestName: '',
        newGuestEmail: '',
        newGuestPhone: '',
        checkInDate: '2026-11-28',
        checkOutDate: '2026-11-30',
        roomTypeId: defaultType ? defaultType.id : '',
        roomsCount: 1,
        guestsCount: 1,
        paymentMethod: 'Card',
        paymentStatus: 'Pending',
        status: 'Confirmed',
      }
    }
  },
  { immediate: true }
)

const rules = {
  required: [(v) => !!v || 'Required.'],
  guestId: [(v) => (form.value.isNewGuest ? true : !!v || 'Select a guest.')],
  newGuestName: [
    (v) => (!form.value.isNewGuest ? true : !!(v && v.trim()) || 'Name required.'),
    (v) => (!form.value.isNewGuest ? true : (v && v.trim().length >= 3) || 'Min 3 chars.'),
  ],
  newGuestEmail: [
    (v) => (!form.value.isNewGuest ? true : !!(v && v.trim()) || 'Email required.'),
    (v) =>
      !form.value.isNewGuest
        ? true
        : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((v || '').trim()) || 'Invalid email.',
  ],
  newGuestPhone: [
    (v) => (!form.value.isNewGuest ? true : !!(v && v.trim()) || 'Phone required.'),
  ],
  checkInDate: [(v) => !!v || 'Required.'],
  checkOutDate: [
    (v) => !!v || 'Required.',
    () => computedNights.value >= 1 || 'Min 1 night after check-in.',
  ],
  roomTypeId: [
    (v) => !!v || 'Select a room type.',
    (v) => {
      if (!isEditMode.value) {
        const isActive = activeRoomTypes.value.some((rt) => rt.id === v)
        return isActive || 'Only active room types allowed.'
      }
      return true
    },
  ],
  roomsCount: [
    (v) => (v !== null && v !== '' && Number.isInteger(Number(v)) && Number(v) >= 1) || 'Min 1.',
    (v) =>
      Number(v) <= availableRoomsCount.value ||
      `Only ${availableRoomsCount.value} available.`,
  ],
  guestsCount: [
    (v) => (v !== null && v !== '' && Number.isInteger(Number(v)) && Number(v) >= 1) || 'Min 1.',
    (v) =>
      Number(v) <= maxAllowedGuests.value ||
      `Max ${maxAllowedGuests.value} guests.`,
  ],
}

function closeDialog() {
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (!formRef.value) return
  const { valid } = await formRef.value.validate()
  if (!valid) return

  if (isEditMode.value && props.editingReservation) {
    const updated = updateReservation(props.editingReservation.id, { ...form.value })
    emit('saved', { mode: 'edit', reservation: updated })
  } else {
    const created = addReservation({ ...form.value })
    emit('saved', { mode: 'create', reservation: created })
  }

  closeDialog()
}
</script>

<style scoped>
/* Prevent internal vertical scrolling and hide scrollbar on desktop */
.reservation-modal-card {
  overflow: hidden !important;
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.reservation-modal-card::-webkit-scrollbar {
  display: none;
  width: 0;
  height: 0;
}

@media (max-width: 959px) {
  .reservation-modal-card {
    max-height: 92vh;
    overflow-y: auto !important;
  }
}

.section-heading {
  font-size: 0.875rem;
  font-weight: 600;
  letter-spacing: -0.005em;
}

.field-label {
  display: block;
  font-size: 0.76rem;
  font-weight: 500;
  opacity: 0.78;
  margin-bottom: 4px;
}

.new-guest-link {
  border: none;
  background: transparent;
  color: #EFBF04;
  cursor: pointer;
  padding: 2px 4px;
  transition: opacity 0.15s ease;
}

.new-guest-link:hover {
  opacity: 0.85;
  text-decoration: underline;
}

/* Contextual Room Availability Pill */
.availability-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.74rem;
  font-weight: 600;
  padding: 2px 9px;
  border-radius: 999px;
}

.availability-pill--ok {
  color: #2E7D32;
  background: rgba(46, 125, 50, 0.12);
}

.v-theme--resotelDark .availability-pill--ok {
  color: #48BB78;
  background: rgba(72, 187, 120, 0.14);
}

.availability-pill--none {
  color: #C53030;
  background: rgba(197, 48, 48, 0.12);
}

.v-theme--resotelDark .availability-pill--none {
  color: #FC8181;
  background: rgba(252, 129, 129, 0.14);
}

.availability-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background-color: currentColor;
}

@media (min-width: 960px) {
  .right-column-divider {
    border-left: 1px solid rgba(148, 163, 184, 0.16);
  }

  .v-theme--resotelDark .right-column-divider {
    border-left: 1px solid rgba(255, 255, 255, 0.08);
  }
}

.pricing-summary-card {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .pricing-summary-card {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.formula-row {
  border-top: 1px dashed rgba(148, 163, 184, 0.2);
}

.total-gold {
  color: #EFBF04;
  letter-spacing: -0.01em;
}
</style>
