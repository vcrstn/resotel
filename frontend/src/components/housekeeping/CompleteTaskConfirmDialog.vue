<template>
  <v-dialog
    :model-value="modelValue"
    max-width="480"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="task" class="resotel-card">
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Complete Housekeeping Task
        </h3>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          @click="$emit('update:modelValue', false)"
        />
      </div>

      <v-divider />

      <div class="px-5 py-4">
        <div class="summary-box px-4 py-3 rounded-lg mb-3 tabular-nums text-body-2">
          <div class="d-flex align-center justify-space-between mb-1">
            <span class="font-weight-bold">{{ task.id }}</span>
            <StatusChip :status="task.status" />
          </div>
          <div class="d-flex justify-space-between mt-2">
            <span class="text-medium-emphasis">Room</span>
            <span class="font-weight-semibold">
              Room {{ task.roomNumber }} ({{ task.roomTypeName }})
            </span>
          </div>
          <div class="d-flex justify-space-between mt-1">
            <span class="text-medium-emphasis">Current Room Status</span>
            <span class="font-weight-semibold">{{ task.roomStatus }}</span>
          </div>
          <div class="d-flex justify-space-between mt-1">
            <span class="text-medium-emphasis">Task &amp; Staff</span>
            <span>{{ task.taskType }} · {{ task.assignedStaff }}</span>
          </div>
        </div>

        <div class="text-caption text-medium-emphasis mb-4">
          Completing this task records the completion timestamp and updates housekeeping records without altering room occupancy, reservation, or maintenance statuses.
        </div>

        <v-divider class="mb-3" />

        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none font-weight-semibold px-4"
            @click="$emit('update:modelValue', false)"
          >
            Cancel
          </v-btn>
          <v-btn
            class="btn-gold px-5"
            height="38"
            prepend-icon="mdi-check"
            @click="$emit('confirm', task)"
          >
            Confirm Completion
          </v-btn>
        </div>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import StatusChip from '@/components/common/StatusChip.vue'

defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  task: {
    type: Object,
    default: null,
  },
})

defineEmits(['update:modelValue', 'confirm'])
</script>

<style scoped>
.summary-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .summary-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
