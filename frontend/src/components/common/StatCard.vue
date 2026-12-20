<template>
  <v-card
    :to="item.to || undefined"
    :ripple="false"
    class="resotel-card stat-card pa-4 h-100 d-flex flex-column justify-space-between text-decoration-none"
    :class="{ 'resotel-card--interactive': Boolean(item.to) }"
  >
    <div class="d-flex align-center justify-space-between mb-3">
      <span class="text-caption text-medium-emphasis font-weight-medium text-uppercase">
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
      <span class="text-h4 font-weight-bold stat-card__value tabular-nums">
        {{ item.value }}
      </span>

      <span
        v-if="hasTrend"
        class="text-caption font-weight-bold d-inline-flex align-center tabular-nums"
        :class="trendColorClass"
      >
        <v-icon
          v-if="trendIcon"
          :icon="trendIcon"
          size="13"
          class="mr-0"
        />
        {{ item.trend }}
      </span>
    </div>

    <div
      v-if="item.subtitle"
      class="text-caption text-medium-emphasis tabular-nums mt-1 text-truncate"
    >
      {{ item.subtitle }}
    </div>
  </v-card>
</template>

<script setup>
import { computed } from 'vue'
import { useAppTheme } from '@/composables/useAppTheme'

const props = defineProps({
  item: {
    type: Object,
    required: true,
  },
})

const { isDark } = useAppTheme()

const hasTrend = computed(
  () =>
    props.item?.trend !== null &&
    props.item?.trend !== undefined &&
    String(props.item.trend).trim() !== ''
)

const trendColorClass = computed(() => {
  if (props.item?.trendUp === true) return 'text-success'
  if (props.item?.trendUp === false) return 'text-error'
  return 'text-medium-emphasis'
})

const trendIcon = computed(() => {
  if (props.item?.trendUp === true) return 'mdi-arrow-up'
  if (props.item?.trendUp === false) return 'mdi-arrow-down'
  return ''
})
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

.resotel-card--interactive.stat-card:hover .stat-icon-box {
  transform: scale(1.05);
}
</style>
