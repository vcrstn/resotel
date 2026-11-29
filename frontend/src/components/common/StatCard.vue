<template>
  <v-card
    :to="item.to"
    :ripple="false"
    class="resotel-card resotel-card--interactive stat-card pa-4 h-100 d-flex flex-column justify-space-between text-decoration-none"
  >
    <div class="d-flex align-center justify-space-between mb-3">
      <span class="text-caption text-medium-emphasis font-weight-semibold text-uppercase">
        {{ item.title }}
      </span>

      <div
        class="stat-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
        :style="{
          backgroundColor: isDark && item.darkIconBg ? item.darkIconBg : item.iconBg,
        }"
      >
        <v-icon
          :icon="item.icon"
          :color="isDark && item.darkIconColor ? item.darkIconColor : item.iconColor"
          size="20"
        />
      </div>
    </div>

    <div class="d-flex align-baseline justify-space-between flex-wrap ga-2">
      <span class="text-h4 font-weight-bold stat-card__value">
        {{ item.value }}
      </span>

      <span
        class="text-caption font-weight-bold d-inline-flex align-center"
        :class="item.trendUp ? 'text-success' : 'text-error'"
      >
        <v-icon
          :icon="item.trendUp ? 'mdi-arrow-up' : 'mdi-arrow-down'"
          size="13"
          class="mr-0"
        />
        {{ item.trend }}
      </span>
    </div>
  </v-card>
</template>

<script setup>
import { useAppTheme } from '@/composables/useAppTheme'

defineProps({
  item: {
    type: Object,
    required: true,
  },
})

const { isDark } = useAppTheme()
</script>

<style scoped>
.stat-icon-box {
  width: 38px;
  height: 38px;
  transition: transform 0.18s ease;
}

.stat-card__value {
  letter-spacing: -0.02em;
  line-height: 1.15;
}

.stat-card:hover .stat-icon-box {
  transform: scale(1.05);
}
</style>
