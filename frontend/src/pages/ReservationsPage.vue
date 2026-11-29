<template>
  <div>
    <PageHeader
      title="Reservations"
      subtitle="View and manage all reservations."
      action-text="New Reservation"
    />

    <!-- Filter Tabs matching Reservations UI Mockup -->
    <div class="d-flex flex-wrap ga-2 mb-5">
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

    <v-card class="resotel-card pa-4">
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Guest Name</th>
            <th>Room</th>
            <th>Check-In</th>
            <th>Check-Out</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in filteredReservations" :key="item.id">
            <td class="font-weight-semibold">{{ item.id }}</td>
            <td>{{ item.guestName }}</td>
            <td>{{ item.roomType }}</td>
            <td>{{ item.checkIn }}</td>
            <td>{{ item.checkOut }}</td>
            <td>
              <StatusChip :status="item.status" />
            </td>
            <td class="text-right">
              <v-btn
                size="small"
                variant="tonal"
                color="info"
                class="text-none font-weight-semibold mr-1"
              >
                View
              </v-btn>
              <v-btn icon="mdi-dots-vertical" variant="text" size="small" />
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { recentReservations } from '@/services/dummyData'

const filterTabs = ['All', 'Confirmed', 'Checked In', 'Checked Out', 'Cancelled']
const activeTab = ref('All')

const filteredReservations = computed(() => {
  if (activeTab.value === 'All') return recentReservations
  return recentReservations.filter((r) => r.status === activeTab.value)
})
</script>
