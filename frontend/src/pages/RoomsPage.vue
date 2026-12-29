<template>
  <div>
    <!-- Simplified Page Header with Permission-Gated Contextual Primary Action -->
    <PageHeader title="Rooms" :info="MODULE_INFO.rooms">
      <template #actions>
        <v-btn
          v-if="canAddCurrentTab"
          prepend-icon="mdi-plus"
          class="btn-gold px-4"
          height="40"
          @click="handlePrimaryAddAction"
        >
          {{ activeTab === 'room-types' ? 'Add Room Type' : 'Add Physical Room' }}
        </v-btn>
      </template>
    </PageHeader>

    <!-- Global Summary Cards (derived from backend aggregate summary metadata) -->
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
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold kpi-value" style="letter-spacing: -0.02em; line-height: 1.15">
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
              {{ roomTypesSummary.total }}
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
              {{ roomsSummary.total }}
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
              @mutated="handleRoomTypesMutated"
            />
          </v-window-item>

          <!-- Tab 2: Physical Rooms Management -->
          <v-window-item value="physical-rooms" eager>
            <PhysicalRoomsManager
              ref="physicalRoomsManagerRef"
              @notify="showFeedback"
              @mutated="handleRoomsMutated"
            />
          </v-window-item>
        </v-window>
      </div>
    </v-card>

    <!-- Action Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      :color="snackbar.type === 'error' ? 'error' : 'primary'"
      location="bottom end"
      timeout="3500"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon
          :icon="snackbar.type === 'error' ? 'mdi-alert-circle' : 'mdi-check-circle'"
          :color="snackbar.type === 'error' ? 'white' : '#EFBF04'"
          size="20"
        />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          :color="snackbar.type === 'error' ? 'white' : 'secondary'"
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
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import RoomTypesManager from '@/components/rooms/RoomTypesManager.vue'
import PhysicalRoomsManager from '@/components/rooms/PhysicalRoomsManager.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { useRoomTypesApi } from '@/composables/useRoomTypesApi'
import { useRoomsApi } from '@/composables/useRoomsApi'

const { isDark } = useAppTheme()
const { can } = useAuth()
const { summary: roomTypesSummary } = useRoomTypesApi()
const { summary: roomsSummary, roomsSummaryStats } = useRoomsApi()

const activeTab = ref('room-types')
const roomTypesManagerRef = ref(null)
const physicalRoomsManagerRef = ref(null)

const canAddCurrentTab = computed(() =>
  activeTab.value === 'room-types' ? can('room_types.manage') : can('rooms.manage')
)

const snackbar = ref({
  show: false,
  message: '',
  type: 'success',
})

function showFeedback(payload) {
  if (typeof payload === 'string') {
    snackbar.value = { show: true, message: payload, type: 'success' }
    return
  }
  snackbar.value = {
    show: true,
    message: payload?.message || '',
    type: payload?.type || 'success',
  }
}

function handlePrimaryAddAction() {
  if (activeTab.value === 'room-types') {
    roomTypesManagerRef.value?.openAddDialog()
  } else {
    physicalRoomsManagerRef.value?.openAddDialog()
  }
}

function handleRoomTypesMutated() {
  physicalRoomsManagerRef.value?.refresh()
}

function handleRoomsMutated() {
  roomTypesManagerRef.value?.refresh()
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.rooms-tabs-header {
  background-color: rgba(20, 34, 71, 0.015);
}

.v-theme--resotelDark .rooms-tabs-header {
  background-color: rgba(255, 255, 255, 0.015);
}
</style>
