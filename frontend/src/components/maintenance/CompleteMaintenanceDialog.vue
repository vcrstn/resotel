<template>
  <v-dialog
    :model-value="modelValue"
    max-width="520"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="request" class="resotel-card">
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Complete Maintenance Request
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

      <v-form ref="formRef" class="px-5 py-4" @submit.prevent="handleConfirm">
        <div class="summary-box px-4 py-3 rounded-lg mb-3 tabular-nums text-body-2">
          <div class="d-flex align-center justify-space-between mb-1">
            <span class="font-weight-bold">{{ request.id }}</span>
            <StatusChip :status="request.status" />
          </div>
          <div class="d-flex justify-space-between mt-2">
            <span class="text-medium-emphasis">Location</span>
            <span class="font-weight-semibold">
              {{ request.locationLabel }}
              <span v-if="request.roomTypeName" class="text-caption text-medium-emphasis">
                ({{ request.roomTypeName }})
              </span>
            </span>
          </div>
          <div v-if="request.locationType === 'Guest Room'" class="d-flex justify-space-between mt-1">
            <span class="text-medium-emphasis">Current Room Status</span>
            <span class="font-weight-semibold">{{ request.roomStatus }}</span>
          </div>
          <div class="d-flex justify-space-between mt-1">
            <span class="text-medium-emphasis">Technician &amp; Category</span>
            <span>{{ request.assignedTechnician }} · {{ request.category }}</span>
          </div>
        </div>

        <div class="mb-3">
          <label class="field-label">Resolution Notes</label>
          <v-textarea
            v-model="resolutionNotes"
            placeholder="Record repair details or resolution outcome..."
            rows="2"
            auto-grow
            density="compact"
            variant="outlined"
            hide-details="auto"
            :rules="[(v) => !!(v && String(v).trim()) || 'Resolution notes are required']"
          />
        </div>

        <v-checkbox
          v-if="canScheduleHousekeeping"
          v-model="scheduleHousekeeping"
          density="compact"
          hide-details
          color="secondary"
          class="mb-2"
          label="Create post-repair Housekeeping inspection task"
        />

        <div class="text-caption text-medium-emphasis mb-4">
          Completing this request records completion date and repair notes without automatically setting the room Available or changing reservations.
        </div>

        <v-divider class="mb-3" />

        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none font-weight-semibold px-4"
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            type="submit"
            class="btn-gold px-5"
            height="38"
            prepend-icon="mdi-check"
          >
            Confirm Completion
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  request: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'confirm'])

const formRef = ref(null)
const resolutionNotes = ref('')
const scheduleHousekeeping = ref(false)

const canScheduleHousekeeping = computed(() => {
  if (!props.request || props.request.locationType !== 'Guest Room') return false
  if (props.request.roomStatus === 'Occupied' || props.request.roomStatus === 'Inactive') {
    return false
  }
  return !props.request.hasActiveHousekeepingTask
})

watch(
  () => [props.modelValue, props.request?.id],
  async ([isOpen]) => {
    if (!isOpen) return
    resolutionNotes.value = ''
    scheduleHousekeeping.value = false
    await nextTick()
    formRef.value?.resetValidation()
  }
)

function closeDialog() {
  emit('update:modelValue', false)
}

async function handleConfirm() {
  if (!formRef.value || !props.request) return
  const { valid } = await formRef.value.validate()
  if (!valid) return

  emit('confirm', {
    request: props.request,
    resolutionNotes: resolutionNotes.value,
    scheduleHousekeeping: scheduleHousekeeping.value,
  })
}
</script>

<style scoped>
.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 4px;
}

.summary-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .summary-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
