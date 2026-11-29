<template>
  <div>
    <!-- Simplified Page Header with Single Contextual Primary Action -->
    <PageHeader
      title="Rooms"
      subtitle="Manage your hotel's room inventory."
      :show-sample-badge="false"
    >
      <template #actions>
        <v-btn
          prepend-icon="mdi-plus"
          class="btn-gold px-4"
          height="40"
          @click="handlePrimaryAddAction"
        >
          {{ activeTab === 'room-types' ? 'Add Room Type' : 'Add Physical Room' }}
        </v-btn>
      </template>
    </PageHeader>

    <!-- Minimalist Summary Cards (Dynamically derived from dummy room records) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in roomsSummaryStats"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-semibold text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold" style="letter-spacing: -0.02em; line-height: 1.15">
              {{ card.value }}
            </div>
          </div>

          <div
            class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
            :style="{
              backgroundColor: isDark && card.darkIconBg ? card.darkIconBg : card.iconBg,
            }"
          >
            <v-icon
              :icon="card.icon"
              :color="isDark && card.darkIconColor ? card.darkIconColor : card.iconColor"
              size="22"
            />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Main Tabbed Workspace Card: 1. Room Types | 2. Physical Rooms -->
    <v-card class="resotel-card overflow-hidden">
      <div class="rooms-tabs-header px-4 pt-2">
        <v-tabs
          v-model="activeTab"
          color="secondary"
          density="comfortable"
          class="rooms-tabs"
        >
          <v-tab value="room-types" class="text-none font-weight-bold">
            Room Types
            <v-chip
              size="x-small"
              color="secondary"
              variant="tonal"
              class="ml-2 font-weight-bold"
            >
              {{ roomTypes.length }}
            </v-chip>
          </v-tab>

          <v-tab value="physical-rooms" class="text-none font-weight-bold">
            Physical Rooms
            <v-chip
              size="x-small"
              color="secondary"
              variant="tonal"
              class="ml-2 font-weight-bold"
            >
              {{ physicalRooms.length }}
            </v-chip>
          </v-tab>
        </v-tabs>
      </div>

      <v-divider />

      <div class="pa-4 pa-sm-5">
        <v-window v-model="activeTab">
          <!-- Tab 1: Room Types Management -->
          <v-window-item value="room-types" eager>
            <RoomTypesManager
              ref="roomTypesManagerRef"
              @notify="showFeedback"
            />
          </v-window-item>

          <!-- Tab 2: Physical Rooms Management -->
          <v-window-item value="physical-rooms" eager>
            <PhysicalRoomsManager
              ref="physicalRoomsManagerRef"
              @notify="showFeedback"
            />
          </v-window-item>
        </v-window>
      </div>
    </v-card>

    <!-- Action Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      color="primary"
      location="bottom end"
      timeout="3000"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-check-circle" color="#D5AD52" size="20" />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          color="secondary"
          class="text-none"
          @click="snackbar.show = false"
        >
          Dismiss
        </v-btn>
      </template>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import RoomTypesManager from '@/components/rooms/RoomTypesManager.vue'
import PhysicalRoomsManager from '@/components/rooms/PhysicalRoomsManager.vue'
import { useRoomsManagement } from '@/composables/useRoomsManagement'
import { useAppTheme } from '@/composables/useAppTheme'

const { isDark } = useAppTheme()
const { roomTypes, physicalRooms, roomsSummaryStats } = useRoomsManagement()

const activeTab = ref('room-types')
const roomTypesManagerRef = ref(null)
const physicalRoomsManagerRef = ref(null)

const snackbar = ref({
  show: false,
  message: '',
})

function showFeedback(message) {
  snackbar.value.message = message
  snackbar.value.show = true
}

function handlePrimaryAddAction() {
  if (activeTab.value === 'room-types') {
    roomTypesManagerRef.value?.openAddDialog()
  } else {
    physicalRoomsManagerRef.value?.openAddDialog()
  }
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.rooms-tabs-header {
  background-color: rgba(20, 43, 73, 0.015);
}

.v-theme--resotelDark .rooms-tabs-header {
  background-color: rgba(255, 255, 255, 0.015);
}
</style>
