<template>
  <div>
    <PageHeader
      title="Reports"
      subtitle="View reports and analytics."
    >
      <template #actions>
        <v-btn
          variant="outlined"
          prepend-icon="mdi-calendar-range"
          append-icon="mdi-chevron-down"
          class="text-none font-weight-semibold"
        >
          Last 30 Days
        </v-btn>
      </template>
    </PageHeader>

    <!-- Category Tabs matching Reports UI Mockup -->
    <div class="d-flex flex-wrap ga-2 mb-5">
      <v-btn
        v-for="tab in reportTabs"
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

    <v-row>
      <v-col cols="12" md="7">
        <v-card class="resotel-card pa-6 h-100">
          <div class="text-subtitle-2 text-medium-emphasis mb-1">Revenue Overview (Sample Data)</div>
          <div class="d-flex align-baseline ga-3 mb-6">
            <span class="text-h4 font-weight-bold">₱245,800</span>
            <span class="text-caption font-weight-bold text-success">+15% vs last period</span>
          </div>

          <!-- Sample Gold Bar Chart Preview -->
          <div class="d-flex align-end justify-space-between ga-2 pt-4" style="height: 160px">
            <div
              v-for="(bar, idx) in sampleBars"
              :key="idx"
              class="flex-grow-1 d-flex flex-column align-center"
            >
              <div
                class="w-100 rounded-t"
                :style="{
                  height: bar.height + 'px',
                  maxWidth: '28px',
                  backgroundColor: '#D5AD52',
                }"
              />
              <span class="text-caption text-medium-emphasis mt-2" style="font-size: 0.7rem">
                {{ bar.label }}
              </span>
            </div>
          </div>
        </v-card>
      </v-col>

      <v-col cols="12" md="5">
        <v-card class="resotel-card pa-6 h-100 d-flex flex-column align-center justify-center text-center">
          <div class="text-subtitle-1 font-weight-bold mb-4">Occupancy Rate (Sample)</div>
          <v-progress-circular
            :model-value="78"
            :size="136"
            :width="14"
            color="secondary"
          >
            <span class="text-h5 font-weight-bold">78%</span>
          </v-progress-circular>
          <span class="text-caption font-weight-bold text-success mt-4">+8% this month</span>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'

const reportTabs = ['Reservations', 'Revenue', 'Occupancy', 'Guests']
const activeTab = ref('Reservations')

const sampleBars = [
  { label: 'W1', height: 55 },
  { label: 'W2', height: 75 },
  { label: 'W3', height: 68 },
  { label: 'W4', height: 92 },
  { label: 'W5', height: 84 },
  { label: 'W6', height: 112 },
  { label: 'W7', height: 98 },
  { label: 'W8', height: 128 },
]
</script>
