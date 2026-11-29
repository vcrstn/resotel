<template>
  <v-card class="resotel-card pa-5 h-100 d-flex flex-column justify-space-between">
    <div class="d-flex align-center justify-space-between mb-3">
      <div
        class="stat-icon-box d-flex align-center justify-center rounded-lg"
        :style="{ backgroundColor: item.iconBg }"
      >
        <v-icon :icon="item.icon" :color="item.iconColor" size="24" />
      </div>
      <span class="dummy-badge">Sample</span>
    </div>

    <div>
      <div class="text-body-2 text-medium-emphasis font-weight-medium mb-1">
        {{ item.title }}
      </div>
      <div class="d-flex align-baseline justify-space-between">
        <span class="text-h4 font-weight-bold tracking-tight">
          {{ item.value }}
        </span>
        <span
          class="text-caption font-weight-bold d-inline-flex align-center"
          :class="item.trendUp ? 'text-success' : 'text-error'"
        >
          <v-icon
            :icon="item.trendUp ? 'mdi-arrow-up' : 'mdi-arrow-down'"
            size="14"
            class="mr-1"
          />
          {{ item.trend }}
        </span>
      </div>
    </div>
  </v-card>
</template>

<script setup>
defineProps({
  item: {
    type: Object,
    required: true,
  },
})
</script>

<style scoped>
.stat-icon-box {
  width: 44px;
  height: 44px;
}
</style>
