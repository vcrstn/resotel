<template>
  <v-dialog
    :model-value="modelValue"
    max-width="700"
    persistent
    @update:model-value="handleDialogToggle"
  >
    <v-card class="resotel-card guest-modal-card">
      <!-- Fixed Header -->
      <div class="guest-modal-header d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          {{ isEditMode ? 'Edit Guest' : 'Add Guest' }}
        </h3>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          :disabled="isSubmitting"
          @click="closeDialog"
        />
      </div>

      <v-divider class="flex-shrink-0" />

      <!-- Form with Independently Scrollable Body & Fixed Footer -->
      <v-form ref="formRef" class="guest-modal-form" @submit.prevent="handleSubmit">
        <div class="guest-modal-body px-5 py-4">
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

          <!-- 1. PERSONAL INFORMATION -->
          <div class="mb-2">
            <span class="section-heading">Personal Information</span>
          </div>

          <v-row dense class="mb-3">
            <v-col cols="12" sm="4">
              <label class="field-label">First Name *</label>
              <v-text-field
                v-model="form.first_name"
                placeholder="Maria"
                maxlength="100"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.first_name"
                :error-messages="fieldErrors.first_name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('first_name')"
              />
            </v-col>

            <v-col cols="12" sm="4">
              <label class="field-label">Middle Name (Optional)</label>
              <v-text-field
                v-model="form.middle_name"
                placeholder="Lopez"
                maxlength="100"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.middle_name"
                :error-messages="fieldErrors.middle_name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('middle_name')"
              />
            </v-col>

            <v-col cols="12" sm="4">
              <label class="field-label">Last Name *</label>
              <v-text-field
                v-model="form.last_name"
                placeholder="Santos"
                maxlength="100"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.last_name"
                :error-messages="fieldErrors.last_name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('last_name')"
              />
            </v-col>
          </v-row>

          <v-divider class="mb-3" />

          <!-- 2. CONTACT INFORMATION -->
          <div class="mb-2">
            <span class="section-heading">Contact Information</span>
          </div>

          <v-row dense class="mb-3">
            <v-col cols="12" sm="6">
              <label class="field-label">Email Address (Optional)</label>
              <v-text-field
                v-model="form.email"
                type="email"
                placeholder="maria@email.com (leave blank for walk-in)"
                maxlength="255"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.email"
                :error-messages="fieldErrors.email"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('email')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="field-label">Contact Number *</label>
              <PhilippinePhoneInput
                v-model="form.phone"
                required
                :error-messages="fieldErrors.phone"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('phone')"
              />
            </v-col>

            <v-col cols="12" class="mt-1">
              <label class="field-label">Address (Optional)</label>
              <v-text-field
                v-model="form.address"
                placeholder="Street, City, Province"
                maxlength="255"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.address"
                :error-messages="fieldErrors.address"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('address')"
              />
            </v-col>
          </v-row>

          <v-divider class="mb-3" />

          <!-- 3. IDENTIFICATION & ADDITIONAL DETAILS -->
          <div class="mb-2">
            <span class="section-heading">Identification &amp; Notes (Optional)</span>
          </div>

          <v-row dense>
            <v-col cols="12" :sm="isOtherNationality ? 6 : 4">
              <label class="field-label">Nationality</label>
              <v-select
                v-model="form.nationality"
                :items="GUEST_NATIONALITY_OPTIONS"
                placeholder="Select nationality"
                clearable
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.nationality"
                :error-messages="fieldErrors.nationality"
                :disabled="isSubmitting"
                @update:model-value="handleNationalityChange"
              />
            </v-col>

            <v-col v-if="isOtherNationality" cols="12" sm="6">
              <label class="field-label">Specify Nationality *</label>
              <v-text-field
                v-model="form.custom_nationality"
                placeholder="e.g., Spanish, Singaporean"
                maxlength="60"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.custom_nationality"
                :error-messages="fieldErrors.custom_nationality"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('custom_nationality')"
              />
            </v-col>

            <v-col cols="12" :sm="isOtherNationality ? 6 : 4">
              <label class="field-label">ID Type</label>
              <v-select
                v-model="form.id_type"
                :items="GUEST_ID_TYPES"
                placeholder="Select ID type"
                clearable
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.id_type"
                :error-messages="fieldErrors.id_type"
                :disabled="isSubmitting"
                @update:model-value="handleIdTypeChange"
              />
            </v-col>

            <v-col cols="12" :sm="isOtherNationality ? 6 : 4">
              <div class="d-flex align-center justify-space-between mb-1">
                <label class="field-label mb-0">ID Number</label>
                <span class="id-limit-hint tabular-nums">
                  {{ (form.id_number || '').length }} / {{ maxIdNumberLength }}
                </span>
              </div>
              <v-text-field
                v-model="form.id_number"
                placeholder="e.g., P1234567A"
                :maxlength="maxIdNumberLength"
                :hint="`Max ${maxIdNumberLength} characters`"
                density="compact"
                variant="outlined"
                hide-details="auto"
                class="tabular-nums"
                :rules="rules.id_number"
                :error-messages="fieldErrors.id_number"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('id_number')"
              />
            </v-col>

            <v-col cols="12" class="mt-2">
              <label class="field-label">Notes</label>
              <v-textarea
                v-model="form.notes"
                placeholder="VIP preferences, accessibility needs, or stay remarks..."
                rows="2"
                maxlength="2000"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.notes"
                :error-messages="fieldErrors.notes"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('notes')"
              />
            </v-col>
          </v-row>
        </div>

        <v-divider class="flex-shrink-0" />

        <!-- Fixed Footer -->
        <div class="guest-modal-footer d-flex align-center justify-end ga-2 px-5 py-3">
          <v-btn
            variant="text"
            size="small"
            class="text-none font-weight-semibold px-3"
            :disabled="isSubmitting"
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            type="submit"
            class="btn-gold px-5"
            height="38"
            :loading="isSubmitting"
            :disabled="isSubmitting"
          >
            {{ isEditMode ? 'Save Changes' : 'Add Guest' }}
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import PhilippinePhoneInput from '@/components/common/PhilippinePhoneInput.vue'
import { useGuestsApi } from '@/composables/useGuestsApi'
import { parseApiError } from '@/services/errorUtils'
import {
  GUEST_ID_TYPES,
  GUEST_NATIONALITY_OPTIONS,
  GUEST_NATIONALITY_OTHER,
  GUEST_PREDEFINED_NATIONALITIES,
  getIdNumberMaxLength,
  normalizePhilippineMobile,
  validateIdNumber,
} from '@/utils/guestValidation'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  editingGuest: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const { isSubmitting, createGuest, updateGuest } = useGuestsApi()

const formRef = ref(null)
const formError = ref('')
const fieldErrors = ref({})

const isEditMode = computed(() => Boolean(props.editingGuest?.id))

function createEmptyForm() {
  return {
    first_name: '',
    middle_name: '',
    last_name: '',
    email: '',
    phone: '',
    address: '',
    id_type: null,
    id_number: '',
    nationality: null,
    custom_nationality: '',
    notes: '',
  }
}

const form = ref(createEmptyForm())

const isOtherNationality = computed(
  () => form.value.nationality === GUEST_NATIONALITY_OTHER
)

const maxIdNumberLength = computed(() =>
  getIdNumberMaxLength(form.value.id_type)
)

watch(
  [() => props.modelValue, () => props.editingGuest],
  async ([open, editingGuest], prev) => {
    const [wasOpen, prevEditingGuest] = prev || [false, null]
    if (!open) return
    if (wasOpen && editingGuest === prevEditingGuest) return

    formError.value = ''
    fieldErrors.value = {}

    if (editingGuest) {
      const storedNationality = String(editingGuest.nationality || '').trim()
      const isPredefined = GUEST_PREDEFINED_NATIONALITIES.includes(storedNationality)
      const storedIdType = String(editingGuest.id_type || '').trim()

      form.value = {
        first_name: editingGuest.first_name || '',
        middle_name: editingGuest.middle_name || '',
        last_name: editingGuest.last_name || '',
        email: editingGuest.email || '',
        phone: normalizePhilippineMobile(editingGuest.phone) || editingGuest.phone || '',
        address: editingGuest.address || '',
        id_type: storedIdType && GUEST_ID_TYPES.includes(storedIdType) ? storedIdType : (storedIdType ? 'Other' : null),
        id_number: editingGuest.id_number || '',
        nationality: storedNationality
          ? (isPredefined ? storedNationality : GUEST_NATIONALITY_OTHER)
          : null,
        custom_nationality: storedNationality && !isPredefined ? storedNationality : '',
        notes: editingGuest.notes || '',
      }
    } else {
      form.value = createEmptyForm()
    }

    await nextTick()
    if (props.modelValue) {
      formRef.value?.resetValidation()
    }
  },
  { immediate: true }
)

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

function handleNationalityChange(value) {
  clearFieldError('nationality')
  clearFieldError('custom_nationality')
  if (value !== GUEST_NATIONALITY_OTHER) {
    form.value.custom_nationality = ''
  }
}

function handleIdTypeChange(value) {
  clearFieldError('id_type')
  clearFieldError('id_number')
  const limit = getIdNumberMaxLength(value)
  if (form.value.id_number && form.value.id_number.length > limit) {
    form.value.id_number = form.value.id_number.slice(0, limit)
  }
}

const rules = {
  first_name: [
    (v) => Boolean(v && String(v).trim()) || 'First name is required.',
    (v) => String(v || '').trim().length <= 100 || 'Max 100 characters.',
  ],
  middle_name: [
    (v) => !v || String(v).trim().length <= 100 || 'Max 100 characters.',
  ],
  last_name: [
    (v) => Boolean(v && String(v).trim()) || 'Last name is required.',
    (v) => String(v || '').trim().length <= 100 || 'Max 100 characters.',
  ],
  email: [
    (v) => {
      const trimmed = String(v || '').trim()
      if (!trimmed) return true
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed) || 'Enter a valid email address.'
    },
    (v) => !v || String(v).trim().length <= 255 || 'Max 255 characters.',
  ],
  address: [
    (v) => !v || String(v).trim().length <= 255 || 'Max 255 characters.',
  ],
  nationality: [
    (v) => !v || GUEST_NATIONALITY_OPTIONS.includes(v) || 'Select a valid nationality.',
  ],
  custom_nationality: [
    (v) => {
      if (!isOtherNationality.value) return true
      const trimmed = String(v || '').trim()
      if (!trimmed) return 'Please specify the nationality.'
      if (trimmed.length < 2) return 'Enter at least 2 characters.'
      if (trimmed.length > 60) return 'Max 60 characters.'
      if (trimmed.toLowerCase() === GUEST_NATIONALITY_OTHER.toLowerCase()) {
        return 'Enter a specific nationality instead of "Others".'
      }
      return true
    },
  ],
  id_type: [
    (v) => !v || GUEST_ID_TYPES.includes(v) || 'Select a valid ID type.',
  ],
  id_number: [
    (v) => validateIdNumber(v, form.value.id_type),
  ],
  notes: [
    (v) => !v || String(v).trim().length <= 2000 || 'Max 2,000 characters.',
  ],
}

function handleDialogToggle(value) {
  if (!value && isSubmitting.value) return
  emit('update:modelValue', value)
}

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

function buildPayload() {
  const payload = {
    first_name: String(form.value.first_name || '').trim(),
    middle_name: String(form.value.middle_name || '').trim() || null,
    last_name: String(form.value.last_name || '').trim(),
    email: String(form.value.email || '').trim() || null,
    phone: normalizePhilippineMobile(form.value.phone),
    address: String(form.value.address || '').trim() || null,
    id_type: form.value.id_type || null,
    id_number: String(form.value.id_number || '').trim() || null,
    nationality: form.value.nationality || null,
    notes: String(form.value.notes || '').trim() || null,
  }

  if (payload.nationality === GUEST_NATIONALITY_OTHER) {
    payload.custom_nationality = String(form.value.custom_nationality || '').trim()
  }

  return payload
}

async function handleSubmit() {
  if (!formRef.value || isSubmitting.value) return
  formError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  const payload = buildPayload()

  try {
    if (isEditMode.value && props.editingGuest) {
      const response = await updateGuest(props.editingGuest.id, payload)
      emit('saved', {
        mode: 'edit',
        guest: response?.data,
        message: response?.message,
      })
    } else {
      const response = await createGuest(payload)
      emit('saved', {
        mode: 'create',
        guest: response?.data,
        message: response?.message,
      })
    }

    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to save guest profile.')
    fieldErrors.value = parsed.firstFieldErrors
    formError.value = parsed.message
  }
}
</script>

<style scoped>
.guest-modal-card {
  max-height: min(90vh, 760px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.guest-modal-header,
.guest-modal-footer {
  flex-shrink: 0;
}

.guest-modal-form {
  display: flex;
  flex-direction: column;
  flex: 1 1 auto;
  min-height: 0;
  overflow: hidden;
}

.guest-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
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

.id-limit-hint {
  font-size: 0.7rem;
  opacity: 0.62;
}
</style>
