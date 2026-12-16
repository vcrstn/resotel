<template>
  <v-dialog
    :model-value="modelValue"
    max-width="680"
    persistent
    @update:model-value="handleDialogToggle"
  >
    <v-card class="resotel-card guest-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3">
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

      <v-divider />

      <!-- Form Body -->
      <v-form ref="formRef" class="px-5 py-4 guest-modal-body" @submit.prevent="handleSubmit">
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
            <v-text-field
              v-model="form.phone"
              placeholder="+63 912 345 6789"
              maxlength="30"
              density="compact"
              variant="outlined"
              hide-details="auto"
              class="tabular-nums"
              :rules="rules.phone"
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
          <v-col cols="12" sm="4">
            <label class="field-label">Nationality</label>
            <v-text-field
              v-model="form.nationality"
              placeholder="e.g., Filipino"
              maxlength="60"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.nationality"
              :error-messages="fieldErrors.nationality"
              :disabled="isSubmitting"
              @update:model-value="clearFieldError('nationality')"
            />
          </v-col>

          <v-col cols="12" sm="4">
            <label class="field-label">ID Type</label>
            <v-combobox
              v-model="form.id_type"
              :items="GUEST_ID_TYPE_SUGGESTIONS"
              placeholder="Select or enter ID"
              maxlength="30"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.id_type"
              :error-messages="fieldErrors.id_type"
              :disabled="isSubmitting"
              @update:model-value="clearFieldError('id_type')"
            />
          </v-col>

          <v-col cols="12" sm="4">
            <label class="field-label">ID Number</label>
            <v-text-field
              v-model="form.id_number"
              placeholder="e.g., P1234567A"
              maxlength="60"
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

          <v-col cols="12" class="mt-1">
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

        <v-divider class="mt-4 mb-3" />

        <!-- Footer -->
        <div class="d-flex align-center justify-end ga-2">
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
import { useGuestsApi, GUEST_ID_TYPE_SUGGESTIONS } from '@/composables/useGuestsApi'
import { parseApiError } from '@/services/errorUtils'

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
    id_type: '',
    id_number: '',
    nationality: '',
    notes: '',
  }
}

const form = ref(createEmptyForm())

watch(
  [() => props.modelValue, () => props.editingGuest],
  async ([open, editingGuest], prev) => {
    const [wasOpen, prevEditingGuest] = prev || [false, null]
    if (!open) return
    if (wasOpen && editingGuest === prevEditingGuest) return

    formError.value = ''
    fieldErrors.value = {}

    if (editingGuest) {
      form.value = {
        first_name: editingGuest.first_name || '',
        middle_name: editingGuest.middle_name || '',
        last_name: editingGuest.last_name || '',
        email: editingGuest.email || '',
        phone: editingGuest.phone || '',
        address: editingGuest.address || '',
        id_type: editingGuest.id_type || '',
        id_number: editingGuest.id_number || '',
        nationality: editingGuest.nationality || '',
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
  phone: [
    (v) => Boolean(v && String(v).trim()) || 'Contact number is required.',
    (v) => String(v || '').trim().length <= 30 || 'Max 30 characters.',
  ],
  address: [
    (v) => !v || String(v).trim().length <= 255 || 'Max 255 characters.',
  ],
  nationality: [
    (v) => !v || String(v).trim().length <= 60 || 'Max 60 characters.',
  ],
  id_type: [
    (v) => !v || String(v).trim().length <= 30 || 'Max 30 characters.',
  ],
  id_number: [
    (v) => !v || String(v).trim().length <= 60 || 'Max 60 characters.',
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

async function handleSubmit() {
  if (!formRef.value || isSubmitting.value) return
  formError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  try {
    if (isEditMode.value && props.editingGuest) {
      const response = await updateGuest(props.editingGuest.id, { ...form.value })
      emit('saved', {
        mode: 'edit',
        guest: response?.data,
        message: response?.message,
      })
    } else {
      const response = await createGuest({ ...form.value })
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
  max-height: 92vh;
  display: flex;
  flex-direction: column;
}

.guest-modal-body {
  overflow-y: auto;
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
</style>
