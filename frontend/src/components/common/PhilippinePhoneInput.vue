<template>
  <v-text-field
    :model-value="localDigits"
    type="tel"
    inputmode="numeric"
    autocomplete="tel-national"
    :placeholder="placeholder"
    :maxlength="PH_MOBILE_DIGIT_LENGTH"
    :density="density"
    :variant="variant"
    :hide-details="hideDetails"
    :disabled="disabled"
    :rules="computedRules"
    :error-messages="errorMessages"
    class="ph-phone-input tabular-nums"
    @keydown="handleKeydown"
    @paste="handlePaste"
    @update:model-value="handleInput"
  >
    <template #prepend-inner>
      <span class="ph-phone-prefix" aria-hidden="true">{{ PH_COUNTRY_CODE }}</span>
    </template>
  </v-text-field>
</template>

<script setup>
import { computed } from 'vue'
import {
  PH_COUNTRY_CODE,
  PH_MOBILE_DIGIT_LENGTH,
  extractPhilippineMobileDigits,
  validatePhilippineMobile,
} from '@/utils/guestValidation'

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  required: {
    type: Boolean,
    default: true,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  placeholder: {
    type: String,
    default: '9171234567',
  },
  density: {
    type: String,
    default: 'compact',
  },
  variant: {
    type: String,
    default: 'outlined',
  },
  hideDetails: {
    type: [Boolean, String],
    default: 'auto',
  },
  errorMessages: {
    type: [String, Array],
    default: () => [],
  },
  rules: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:modelValue'])

const localDigits = computed(() => extractPhilippineMobileDigits(props.modelValue))

const computedRules = computed(() => [
  (v) => validatePhilippineMobile(v, { required: props.required }),
  ...props.rules,
])

function emitFromDigits(digits) {
  const cleaned = String(digits || '').replace(/\D/g, '').slice(0, PH_MOBILE_DIGIT_LENGTH)
  emit('update:modelValue', cleaned ? `${PH_COUNTRY_CODE}${cleaned}` : '')
}

function handleInput(val) {
  const digits = extractPhilippineMobileDigits(val)
  emitFromDigits(digits)
}

function handlePaste(event) {
  const pastedText = event.clipboardData?.getData('text') || ''
  if (!pastedText) return

  event.preventDefault()
  const digits = extractPhilippineMobileDigits(pastedText)
  emitFromDigits(digits)
}

function handleKeydown(event) {
  // Allow navigation, editing, and clipboard/select shortcuts
  if (event.ctrlKey || event.metaKey || event.altKey) return

  const allowedKeys = [
    'Backspace',
    'Delete',
    'Tab',
    'ArrowLeft',
    'ArrowRight',
    'Home',
    'End',
    'Enter',
  ]
  if (allowedKeys.includes(event.key)) return

  // Block non-numeric characters
  if (!/^\d$/.test(event.key)) {
    event.preventDefault()
    return
  }

  // Prevent typing beyond 10 digits unless replacing a selection
  const target = event.target
  const hasSelection =
    target &&
    typeof target.selectionStart === 'number' &&
    typeof target.selectionEnd === 'number' &&
    target.selectionEnd > target.selectionStart

  if (localDigits.value.length >= PH_MOBILE_DIGIT_LENGTH && !hasSelection) {
    event.preventDefault()
  }
}
</script>

<style scoped>
.ph-phone-prefix {
  display: inline-flex;
  align-items: center;
  font-size: 0.875rem;
  font-weight: 600;
  letter-spacing: 0.01em;
  color: rgba(var(--v-theme-on-surface), 0.78);
  padding-right: 8px;
  margin-right: 2px;
  border-right: 1px solid rgba(var(--v-theme-on-surface), 0.16);
  user-select: none;
  pointer-events: none;
  white-space: nowrap;
}
</style>
