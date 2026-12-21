<template>
  <div
    class="resotel-logo d-inline-flex"
    :class="[
      stacked ? 'flex-column align-center text-center' : 'align-center',
      compact ? 'ga-0' : 'ga-3',
    ]"
  >
    <!-- Architectural Hotel Crest SVG matching uploaded Resotel brand logo -->
    <svg
      :width="iconSize"
      :height="iconSize"
      viewBox="0 0 120 105"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      class="resotel-logo__svg flex-shrink-0"
      aria-label="Resotel Logo"
    >
      <defs>
        <linearGradient id="resotelGold" x1="10%" y1="0%" x2="90%" y2="100%">
          <stop offset="0%" stop-color="#F8DA5B" />
          <stop offset="50%" stop-color="#EFBF04" />
          <stop offset="100%" stop-color="#C29B03" />
        </linearGradient>
      </defs>

      <!-- Left Building Wing -->
      <path d="M22 78 V48 L40 36 V78 H33 V50 L28 54 V78 Z" :fill="fillValue" />

      <!-- Center Main Tower -->
      <path
        d="M44 74 V24 L60 12 L76 24 V74 H68 V27 L60 21 L53 27 V74 Z"
        :fill="fillValue"
      />

      <!-- Right Building Wing -->
      <path d="M68 78 V32 L98 50 V82 H89 V53 L76 44 V78 Z" :fill="fillValue" />

      <!-- Central Archway & 4-Pane Window -->
      <path
        d="M47 78 C47 67 73 67 73 78"
        :stroke="fillValue"
        stroke-width="4.5"
        stroke-linecap="round"
        fill="none"
      />
      <rect x="55" y="70" width="4" height="4" rx="0.6" :fill="fillValue" />
      <rect x="61" y="70" width="4" height="4" rx="0.6" :fill="fillValue" />
      <rect x="55" y="75.5" width="4" height="4" rx="0.6" :fill="fillValue" />
      <rect x="61" y="75.5" width="4" height="4" rx="0.6" :fill="fillValue" />

      <!-- Sweeping Golden Horizon Wave -->
      <path
        d="M10 89 Q54 71 110 89 Q56 79 10 89 Z"
        :fill="fillValue"
      />
    </svg>

    <div v-if="!compact" class="resotel-logo__text">
      <div
        class="resotel-logo__title font-weight-bold"
        :style="{
          color: lightText ? '#FFFFFF' : 'rgb(var(--v-theme-on-surface))',
          fontSize: titleSize,
        }"
      >
        RESOTEL
      </div>
      <div
        v-if="showTagline"
        class="resotel-logo__tagline"
        :style="{ fontSize: taglineSize }"
      >
        Stay. Relax. Reconnect.
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  stacked: {
    type: Boolean,
    default: true,
  },
  compact: {
    type: Boolean,
    default: false,
  },
  showTagline: {
    type: Boolean,
    default: true,
  },
  lightText: {
    type: Boolean,
    default: true,
  },
  iconColor: {
    type: String,
    default: '',
  },
  iconSize: {
    type: [Number, String],
    default: 56,
  },
  titleSize: {
    type: String,
    default: '1.25rem',
  },
  taglineSize: {
    type: String,
    default: '0.68rem',
  },
})

const fillValue = computed(() => props.iconColor || 'url(#resotelGold)')
</script>

<style scoped>
.resotel-logo__title {
  font-family: var(--font-display);
  font-weight: 700;
  letter-spacing: 0.16em;
  line-height: 1.15;
}

.resotel-logo__tagline {
  font-family: var(--font-sans);
  color: #EFBF04;
  letter-spacing: 0.08em;
  font-weight: 500;
  margin-top: 2px;
}
</style>
