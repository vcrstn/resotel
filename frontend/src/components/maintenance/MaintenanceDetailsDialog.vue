<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="request" class="resotel-card pa-5">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between mb-3">
        <div>
          <div class="text-caption text-medium-emphasis">Maintenance Request</div>
          <div class="d-flex align-center ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold tabular-nums">{{ request.id }}</h3>
            <StatusChip :status="request.status" />
          </div>
        </div>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          aria-label="Close"
          @click="$emit('update:modelValue', false)"
        />
      </div>

      <v-divider class="mb-4" />

      <div class="detail-section pa-4 rounded-lg text-body-2 mb-3 tabular-nums">
        <v-row dense>
          <v-col cols="12" sm="6">
            <div class="text-caption text-medium-emphasis">Location</div>
            <div class="font-weight-semibold">
              {{ request.locationLabel }}
            </div>
            <div class="text-caption text-medium-emphasis">
              {{ request.locationSublabel }}
            </div>
          </v-col>

          <v-col cols="12" sm="6">
            <div class="text-caption text-medium-emphasis">Issue Category</div>
            <div class="font-weight-semibold">{{ request.category }}</div>
          </v-col>

          <v-col cols="12" sm="6" class="mt-2">
            <div class="text-caption text-medium-emphasis">Priority</div>
            <div class="font-weight-semibold">{{ request.priority }}</div>
          </v-col>

          <v-col cols="12" sm="6" class="mt-2">
            <div class="text-caption text-medium-emphasis">Assigned Technician</div>
            <div class="font-weight-semibold">{{ request.assignedTechnician }}</div>
          </v-col>

          <v-col cols="12" sm="6" class="mt-2">
            <div class="text-caption text-medium-emphasis">Date Reported</div>
            <div>{{ request.dateReported }}</div>
          </v-col>

          <v-col v-if="request.completedAt" cols="12" sm="6" class="mt-2">
            <div class="text-caption text-medium-emphasis">Completion Date</div>
            <div>{{ request.completedAt }}</div>
          </v-col>

          <v-col cols="12" class="mt-3">
            <div class="text-caption text-medium-emphasis">Description</div>
            <div class="font-weight-medium">{{ request.description }}</div>
          </v-col>

          <v-col v-if="request.notes" cols="12" class="mt-2">
            <div class="text-caption text-medium-emphasis">Notes</div>
            <div>{{ request.notes }}</div>
          </v-col>
        </v-row>
      </div>

      <div
        v-if="request.resolutionNotes"
        class="detail-section pa-4 rounded-lg text-body-2 mb-3"
      >
        <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
          Resolution Notes
        </div>
        <div>{{ request.resolutionNotes }}</div>
      </div>

      <v-divider class="my-4" />

      <div class="d-flex flex-wrap justify-end ga-2">
        <v-btn
          variant="text"
          class="text-none font-weight-semibold"
          @click="$emit('update:modelValue', false)"
        >
          Close
        </v-btn>

        <v-btn
          v-if="request.locationType === 'Guest Room' && request.status === 'Completed' && !request.hasActiveHousekeepingTask && request.roomStatus !== 'Inactive'"
          variant="tonal"
          color="primary"
          prepend-icon="mdi-broom"
          class="text-none font-weight-semibold"
          @click="$emit('coordinate-housekeeping', request)"
        >
          Schedule Housekeeping
        </v-btn>

        <v-btn
          v-if="request.status !== 'Completed'"
          class="btn-gold"
          prepend-icon="mdi-pencil-outline"
          @click="$emit('edit', request)"
        >
          Edit Request
        </v-btn>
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
  request: {
    type: Object,
    default: null,
  },
})

defineEmits(['update:modelValue', 'edit', 'coordinate-housekeeping'])
</script>

<style scoped>
.detail-section {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .detail-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
