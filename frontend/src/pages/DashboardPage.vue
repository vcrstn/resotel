<template>
  <div>
    <!-- Top Welcome Row matching uploaded Dashboard UI -->
    <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-6 ga-3">
      <div>
        <div class="d-flex align-center ga-3 flex-wrap">
          <h1 class="text-h5 font-weight-bold">Welcome back, Admin!</h1>
          <span class="dummy-badge">
            <v-icon icon="mdi-information-outline" size="13" />
            Sample / Dummy Data
          </span>
        </div>
        <p class="text-body-2 text-medium-emphasis mt-1 mb-0">
          Here's what's happening at Resotel today.
        </p>
      </div>

      <div class="text-sm-right">
        <div class="text-caption text-medium-emphasis font-weight-medium">
          {{ formattedDate }}
        </div>
        <div class="text-h6 font-weight-bold">
          {{ formattedTime }}
        </div>
      </div>
    </div>

    <!-- 4 KPI Cards Row -->
    <v-row class="mb-4">
      <v-col
        v-for="kpi in dashboardKpis"
        :key="kpi.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <StatCard :item="kpi" />
      </v-col>
    </v-row>

    <!-- Middle Analytics & Visual Row: Reservations Overview | Room Availability | Promo Card -->
    <v-row class="mb-4">
      <!-- Reservations Overview Chart Card -->
      <v-col cols="12" lg="6">
        <v-card class="resotel-card pa-5 h-100 d-flex flex-column justify-space-between">
          <div class="d-flex flex-wrap align-center justify-space-between mb-4 ga-2">
            <div>
              <h2 class="text-subtitle-1 font-weight-bold">Reservations Overview</h2>
              <span class="text-caption text-medium-emphasis">Weekly booking volume comparison (Dummy Data)</span>
            </div>
            <div class="d-flex align-center ga-4 text-caption font-weight-medium">
              <span class="d-inline-flex align-center ga-1">
                <span class="legend-dot" style="background: #142B49" />
                This Month
              </span>
              <span class="d-inline-flex align-center ga-1">
                <span class="legend-dot" style="background: #D5AD52" />
                Last Month
              </span>
            </div>
          </div>

          <!-- Clean Responsive SVG Line Chart matching mockup -->
          <div class="chart-container my-auto">
            <svg viewBox="0 0 560 210" class="w-100" style="max-height: 215px">
              <defs>
                <linearGradient id="navyAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#142B49" stop-opacity="0.16" />
                  <stop offset="100%" stop-color="#142B49" stop-opacity="0.0" />
                </linearGradient>
                <linearGradient id="goldAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#D5AD52" stop-opacity="0.22" />
                  <stop offset="100%" stop-color="#D5AD52" stop-opacity="0.0" />
                </linearGradient>
              </defs>

              <!-- Horizontal Grid Lines & Y-Axis Labels -->
              <g class="chart-grid" stroke="currentColor" stroke-opacity="0.12" stroke-width="1">
                <line x1="42" y1="25" x2="535" y2="25" />
                <line x1="42" y1="75" x2="535" y2="75" />
                <line x1="42" y1="125" x2="535" y2="125" />
                <line x1="42" y1="175" x2="535" y2="175" />
              </g>

              <g fill="currentColor" fill-opacity="0.55" font-size="11" font-weight="500">
                <text x="12" y="29">75</text>
                <text x="12" y="79">50</text>
                <text x="12" y="129">25</text>
                <text x="18" y="179">0</text>
              </g>

              <!-- Last Month Gold Area & Line -->
              <path
                d="M65,125 L140,113 L215,101 L290,103 L365,91 L440,81 L515,73 L515,175 L65,175 Z"
                fill="url(#goldAreaGrad)"
              />
              <polyline
                fill="none"
                stroke="#D5AD52"
                stroke-width="2.5"
                points="65,125 140,113 215,101 290,103 365,91 440,81 515,73"
              />
              <g fill="#D5AD52">
                <circle cx="65" cy="125" r="4" />
                <circle cx="140" cy="113" r="4" />
                <circle cx="215" cy="101" r="4" />
                <circle cx="290" cy="103" r="4" />
                <circle cx="365" cy="91" r="4" />
                <circle cx="440" cy="81" r="4" />
                <circle cx="515" cy="73" r="4" />
              </g>

              <!-- This Month Navy/Primary Line -->
              <path
                d="M65,97 L140,83 L215,79 L290,63 L365,45 L440,49 L515,43 L515,175 L65,175 Z"
                fill="url(#navyAreaGrad)"
              />
              <polyline
                fill="none"
                :stroke="isDark ? '#7FA9E0' : '#142B49'"
                stroke-width="2.75"
                points="65,97 140,83 215,79 290,63 365,45 440,49 515,43"
              />
              <g :fill="isDark ? '#7FA9E0' : '#142B49'">
                <circle cx="65" cy="97" r="4.2" />
                <circle cx="140" cy="83" r="4.2" />
                <circle cx="215" cy="79" r="4.2" />
                <circle cx="290" cy="63" r="4.2" />
                <circle cx="365" cy="45" r="4.2" />
                <circle cx="440" cy="49" r="4.2" />
                <circle cx="515" cy="43" r="4.2" />
              </g>

              <!-- X-Axis Days -->
              <g
                fill="currentColor"
                fill-opacity="0.65"
                font-size="11.5"
                font-weight="500"
                text-anchor="middle"
              >
                <text x="65" y="198">Mon</text>
                <text x="140" y="198">Tue</text>
                <text x="215" y="198">Wed</text>
                <text x="290" y="198">Thu</text>
                <text x="365" y="198">Fri</text>
                <text x="440" y="198">Sat</text>
                <text x="515" y="198">Sun</text>
              </g>
            </svg>
          </div>
        </v-card>
      </v-col>

      <!-- Room Availability Donut Card -->
      <v-col cols="12" sm="6" lg="3">
        <v-card class="resotel-card pa-5 h-100 d-flex flex-column justify-space-between">
          <div>
            <h2 class="text-subtitle-1 font-weight-bold">Room Availability</h2>
            <span class="text-caption text-medium-emphasis">Live occupancy status</span>
          </div>

          <!-- Donut Chart SVG -->
          <div class="d-flex justify-center my-4">
            <div class="donut-wrapper position-relative d-inline-flex align-center justify-center">
              <svg width="146" height="146" viewBox="0 0 146 146">
                <!-- Background Ring -->
                <circle
                  cx="73"
                  cy="73"
                  r="56"
                  fill="none"
                  stroke="rgba(148, 163, 184, 0.2)"
                  stroke-width="16"
                />
                <!-- Available Segment (Navy) -->
                <circle
                  cx="73"
                  cy="73"
                  r="56"
                  fill="none"
                  :stroke="isDark ? '#4F7CAC' : '#142B49'"
                  stroke-width="16"
                  stroke-dasharray="190 352"
                  stroke-dashoffset="88"
                  stroke-linecap="butt"
                />
                <!-- Occupied Segment (Gold) -->
                <circle
                  cx="73"
                  cy="73"
                  r="56"
                  fill="none"
                  stroke="#D5AD52"
                  stroke-width="16"
                  stroke-dasharray="135 352"
                  stroke-dashoffset="-102"
                  stroke-linecap="butt"
                />
              </svg>
              <div class="position-absolute text-center">
                <div class="text-h5 font-weight-bold">
                  {{ roomAvailabilityStats.occupancyPercentage }}%
                </div>
                <div class="text-caption text-medium-emphasis" style="font-size: 0.7rem">
                  Available
                </div>
              </div>
            </div>
          </div>

          <!-- Breakdown List -->
          <div class="d-flex flex-column ga-2">
            <div
              v-for="row in roomAvailabilityStats.breakdown"
              :key="row.label"
              class="d-flex align-center justify-space-between text-body-2"
            >
              <div class="d-flex align-center ga-2">
                <span class="legend-dot" :style="{ backgroundColor: row.color }" />
                <span class="text-medium-emphasis">{{ row.label }}</span>
              </div>
              <span class="font-weight-bold">{{ row.count }}</span>
            </div>
          </div>
        </v-card>
      </v-col>

      <!-- Brand Showcase Card matching uploaded Dashboard UI -->
      <v-col cols="12" sm="6" lg="3">
        <v-card class="resotel-card brand-showcase-card h-100 d-flex flex-column justify-end pa-5">
          <div class="brand-showcase-card__content text-center">
            <ResotelLogo
              :stacked="true"
              :icon-size="52"
              title-size="1.25rem"
              tagline-size="0.68rem"
            />
            <v-btn
              to="/rooms"
              class="btn-gold mt-4 px-5"
              height="38"
              append-icon="mdi-arrow-right"
            >
              View Rooms
            </v-btn>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Recent Reservations Table Card -->
    <v-card class="resotel-card pa-5">
      <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-4 ga-2">
        <div>
          <div class="d-flex align-center ga-2">
            <h2 class="text-subtitle-1 font-weight-bold">Recent Reservations</h2>
            <span class="dummy-badge">Dummy Data</span>
          </div>
          <p class="text-caption text-medium-emphasis mb-0">
            Latest guest bookings and check-in statuses across Resotel.
          </p>
        </div>

        <v-btn
          to="/reservations"
          variant="outlined"
          color="secondary"
          size="small"
          append-icon="mdi-arrow-right"
          class="text-none font-weight-semibold"
        >
          View All Reservations
        </v-btn>
      </div>

      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Reservation #</th>
            <th>Guest Name</th>
            <th>Room</th>
            <th>Check-In</th>
            <th>Check-Out</th>
            <th>Total</th>
            <th>Status</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="res in recentReservations" :key="res.id">
            <td class="font-weight-semibold">{{ res.id }}</td>
            <td>
              <div class="font-weight-medium">{{ res.guestName }}</div>
              <div class="text-caption text-medium-emphasis">{{ res.guestEmail }}</div>
            </td>
            <td>
              <div>{{ res.roomType }}</div>
              <div class="text-caption text-medium-emphasis">Room {{ res.roomNumber }}</div>
            </td>
            <td>{{ res.checkIn }}</td>
            <td>{{ res.checkOut }}</td>
            <td class="font-weight-semibold">{{ res.amount }}</td>
            <td>
              <StatusChip :status="res.status" />
            </td>
            <td class="text-right">
              <v-btn
                size="small"
                variant="tonal"
                color="primary"
                class="text-none font-weight-semibold"
                to="/reservations"
              >
                View
              </v-btn>
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import StatCard from '@/components/common/StatCard.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  dashboardKpis,
  roomAvailabilityStats,
  recentReservations,
} from '@/services/dummyData'

const { isDark } = useAppTheme()

const formattedDate = ref('')
const formattedTime = ref('')
let clockTimer = null

function updateClock() {
  const now = new Date()
  formattedDate.value = now.toLocaleDateString('en-US', {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
  formattedTime.value = now.toLocaleTimeString('en-US', {
    hour: '2-digit',
    minute: '2-digit',
  })
}

onMounted(() => {
  updateClock()
  clockTimer = setInterval(updateClock, 30000)
})

onUnmounted(() => {
  if (clockTimer) clearInterval(clockTimer)
})
</script>

<style scoped>
.legend-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  display: inline-block;
}

.brand-showcase-card {
  position: relative;
  overflow: hidden;
  background:
    radial-gradient(circle at 50% 25%, rgba(213, 173, 82, 0.25) 0%, transparent 60%),
    linear-gradient(165deg, #1A365D 0%, #111C2B 55%, #0B131E 100%) !important;
  color: #FFFFFF !important;
  min-height: 260px;
}

.brand-showcase-card::before {
  content: '';
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(180deg, rgba(17, 28, 43, 0.15) 0%, rgba(17, 28, 43, 0.88) 85%);
  pointer-events: none;
}

.brand-showcase-card__content {
  position: relative;
  z-index: 1;
}
</style>
