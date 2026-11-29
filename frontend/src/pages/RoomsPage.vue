<template>
  <div>
    <PageHeader
      title="Rooms"
      subtitle="Manage your hotel rooms and room types."
      action-text="Add Room"
    />

    <!-- Filter Pills matching Rooms UI Mockup -->
    <div class="d-flex flex-wrap ga-2 mb-6">
      <v-btn
        v-for="tab in filterTabs"
        :key="tab"
        :class="activeTab === tab ? 'btn-gold' : ''"
        :variant="activeTab === tab ? 'flat' : 'tonal'"
        size="small"
        class="text-none font-weight-semibold px-4"
        @click="activeTab = tab"
      >
        {{ tab }}
      </v-btn>
    </div>

    <!-- Sample Room Cards Grid -->
    <v-row>
      <v-col
        v-for="room in filteredRooms"
        :key="room.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card overflow-hidden h-100 d-flex flex-column">
          <!-- Architectural Room Banner Placeholder -->
          <div class="room-preview-banner d-flex flex-column justify-space-between pa-4">
            <div class="d-flex justify-space-between align-center">
              <span class="text-caption font-weight-bold px-2 py-1 rounded bg-surface">
                Room {{ room.number }}
              </span>
              <span class="text-caption text-white font-weight-medium">
                {{ room.floor }}
              </span>
            </div>
            <div class="d-flex align-center ga-2 text-white">
              <v-icon icon="mdi-bed-king-outline" size="22" color="#D5AD52" />
              <span class="text-caption">{{ room.capacity }}</span>
            </div>
          </div>

          <v-card-text class="pa-5 flex-grow-1 d-flex flex-column justify-space-between">
            <div>
              <h3 class="text-subtitle-1 font-weight-bold mb-1">
                {{ room.name }}
              </h3>
              <div class="text-body-2 font-weight-semibold mb-3">
                {{ room.pricePerNight }}
                <span class="text-caption text-medium-emphasis font-weight-regular">/ night</span>
              </div>
              <StatusChip :status="room.status" />
            </div>

            <v-btn
              variant="outlined"
              block
              class="mt-5 text-none font-weight-semibold"
              append-icon="mdi-arrow-right"
            >
              View Details
            </v-btn>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { sampleRooms } from '@/services/dummyData'

const filterTabs = ['All', 'Available', 'Occupied', 'Maintenance']
const activeTab = ref('All')

const filteredRooms = computed(() => {
  if (activeTab.value === 'All') return sampleRooms
  return sampleRooms.filter((r) => r.status === activeTab.value)
})
</script>

<style scoped>
.room-preview-banner {
  height: 150px;
  background:
    radial-gradient(circle at 75% 25%, rgba(213, 173, 82, 0.32) 0%, transparent 55%),
    linear-gradient(145deg, #1E3A5F 0%, #142B49 60%, #0E1D31 100%);
}
</style>
