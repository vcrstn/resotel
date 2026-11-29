<template>
  <v-dialog
    :model-value="modelValue"
    max-width="640"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card class="resotel-card guest-modal-card">
      <!-- Header: Title + Close (X) Only -->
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
          @click="closeDialog"
        />
      </div>

      <v-divider />

      <!-- Compact Form Body -->
      <v-form ref="formRef" class="px-5 py-4" @submit.prevent="handleSubmit">
        <!-- 1. PERSONAL INFORMATION -->
        <div class="mb-2">
          <span class="section-heading">Personal Information</span>
        </div>

        <v-row dense class="mb-3">
          <v-col cols="12" sm="4">
            <label class="field-label">First Name</label>
            <v-text-field
              v-model="form.firstName"
              placeholder="Maria"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.firstName"
            />
          </v-col>

          <v-col cols="12" sm="4">
            <label class="field-label">Middle Name (Optional)</label>
            <v-text-field
              v-model="form.middleName"
              placeholder="Lopez"
              density="compact"
              variant="outlined"
              hide-details="auto"
            />
          </v-col>

          <v-col cols="12" sm="4">
            <label class="field-label">Last Name</label>
            <v-text-field
              v-model="form.lastName"
              placeholder="Santos"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.lastName"
            />
          </v-col>
        </v-row>

        <v-divider class="mb-3" />

        <!-- 2. CONTACT INFORMATION -->
        <div class="mb-2">
          <span class="section-heading">Contact Information</span>
        </div>

        <v-row dense>
          <v-col cols="12" sm="6">
            <label class="field-label">Email Address</label>
            <v-text-field
              v-model="form.email"
              type="email"
              placeholder="maria@email.com"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.email"
            />
          </v-col>

          <v-col cols="12" sm="6">
            <label class="field-label">Contact Number</label>
            <v-text-field
              v-model="form.phone"
              placeholder="+63 912 345 6789"
              density="compact"
              variant="outlined"
              hide-details="auto"
              class="tabular-nums"
              :rules="rules.phone"
            />
          </v-col>

          <v-col cols="12" class="mt-1">
            <label class="field-label">Address</label>
            <v-text-field
              v-model="form.address"
              placeholder="City, Province"
              density="compact"
              variant="outlined"
              hide-details="auto"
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
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            type="submit"
            class="btn-gold px-5"
            height="38"
          >
            {{ isEditMode ? 'Save Changes' : 'Add Guest' }}
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useGuestsManagement } from '@/composables/useGuestsManagement'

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

const { isGuestEmailTaken, addGuest, updateGuest } = useGuestsManagement()

const formRef = ref(null)
const isEditMode = computed(() => !!props.editingGuest)

const form = ref({
  firstName: '',
  middleName: '',
  lastName: '',
  email: '',
  phone: '',
  address: '',
})

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return

    if (props.editingGuest) {
      const g = props.editingGuest
      const fallbackParts = (g.name || '').trim().split(/\s+/)
      form.value = {
        firstName: g.firstName || fallbackParts[0] || '',
        middleName: g.middleName || '',
        lastName: g.lastName || fallbackParts.slice(1).join(' ') || '',
        email: g.email || '',
        phone: g.phone || '',
        address: g.address || '',
      }
    } else {
      form.value = {
        firstName: '',
        middleName: '',
        lastName: '',
        email: '',
        phone: '',
        address: '',
      }
    }
  },
  { immediate: true }
)

const rules = {
  firstName: [
    (v) => !!(v && v.trim()) || 'First name is required.',
    (v) => (v && v.trim().length >= 2) || 'Min 2 characters.',
  ],
  lastName: [
    (v) => !!(v && v.trim()) || 'Last name is required.',
    (v) => (v && v.trim().length >= 2) || 'Min 2 characters.',
  ],
  email: [
    (v) => !!(v && v.trim()) || 'Email address is required.',
    (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((v || '').trim()) || 'Enter a valid email address.',
    (v) =>
      !isGuestEmailTaken(v, props.editingGuest?.id) ||
      'A guest profile with this email already exists.',
  ],
  phone: [
    (v) => !!(v && v.trim()) || 'Contact number is required.',
    (v) => (v && v.trim().length >= 7) || 'Enter a valid contact number.',
  ],
}

function closeDialog() {
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (!formRef.value) return
  const { valid } = await formRef.value.validate()
  if (!valid) return

  if (isEditMode.value && props.editingGuest) {
    const updated = updateGuest(props.editingGuest.id, { ...form.value })
    emit('saved', { mode: 'edit', guest: updated })
  } else {
    const created = addGuest({ ...form.value })
    emit('saved', { mode: 'create', guest: created })
  }

  closeDialog()
}
</script>

<style scoped>
.guest-modal-card {
  overflow: hidden !important;
  scrollbar-width: none;
}

.guest-modal-card::-webkit-scrollbar {
  display: none;
  width: 0;
  height: 0;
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
