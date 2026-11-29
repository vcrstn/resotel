<template>
  <v-card
    :to="item.to"
    :ripple="false"
    class="resotel-card resotel-card--interactive stat-card pa-4 h-100 d-flex flex-column justify-space-between text-decoration-none"
  >
    <div class="d-flex align-center justify-space-between mb-3">
      <div
        class="stat-icon-box d-flex align-center justify-center rounded-lg"
        :style="{
          backgroundColor: isDark && item.darkIconBg ? item.darkIconBg : item.iconBg,
        }"
      >
        <v-icon
          :icon="item.icon"
          :color="isDark && item.darkIconColor ? item.darkIconColor : item.iconColor"
          size="22"
        />
      </div>

      <div class="d-flex align-center ga-1">
        <span class="dummy-badge">Sample</span>
        <v-icon
          icon="mdi-arrow-top-right"
          size="16"
          class="stat-card__arrow text-medium-emphasis"
        />
      </div>
    </div>

    <div>
      <div class="text-caption text-medium-emphasis font-weight-semibold text-uppercase tracking-wide mb-1">
        {{ item.title }}
      </div>

      <div class="d-flex align-baseline justify-space-between flex-wrap ga-1">
        <span class="text-h4 font-weight-bold stat-card__value">
          {{ item.value }}
        </span>

        <div class="d-inline-flex align-center ga-1">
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
      </div>

      <div
        v-if="item.moduleLabel"
        class="stat-card__footer d-flex align-center justify-space-between mt-2 pt-2"
      >
        <span class="text-caption text-medium-emphasis">{{ item.moduleLabel }}</span>
        <v-icon icon="mdi-chevron-right" size="15" class="stat-card__chevron text-medium-emphasis" />
      </div>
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
  width: 42px;
  height: 42px;
  transition: transform 0.18s ease;
}

.stat-card__value {
  letter-spacing: -0.02em;
  line-height: 1.15;
}

.stat-card__footer {
  border-top: 1px dashed rgba(148, 163, 184, 0.22);
}

.stat-card__arrow,
.stat-card__chevron {
  transition: transform 0.18s ease, color 0.18s ease;
}

.stat-card:hover .stat-icon-box {
  transform: scale(1.05);
}

.stat-card:hover .stat-card__arrow {
  transform: translate(2px, -2px);
  color: #D5AD52 !important;
}

.stat-card:hover .stat-card__chevron {
  transform: translateX(3px);
  color: #D5AD52 !important;
}
</style>
