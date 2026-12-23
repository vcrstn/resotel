<template>
  <div
    class="resotel-logo d-inline-flex"
    :class="[
      stacked ? 'flex-column align-center text-center' : 'align-center',
      compact ? 'ga-0' : 'ga-3',
    ]"
  >
    <!-- Official Arched Gold Resotel Emblem -->
    <svg
      :width="iconSize"
      :height="iconSize"
      viewBox="0 0 64 64"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      class="resotel-logo__svg flex-shrink-0"
      role="img"
      aria-label="Resotel Logo"
    >
      <defs>
        <linearGradient :id="gradientId" x1="12%" y1="6%" x2="88%" y2="94%">
          <stop offset="0%" stop-color="#F6D58B" />
          <stop offset="50%" stop-color="#E5B45C" />
          <stop offset="100%" stop-color="#C89340" />
        </linearGradient>
      </defs>
      <!-- Outer pointed arch -->
      <path
        d="M12 56 V32 C12 18 22 10 32 6 C42 10 52 18 52 32 V56"
        :stroke="strokeValue"
        stroke-width="2.4"
        stroke-linejoin="round"
      />
      <!-- Middle pointed arch -->
      <path
        d="M18 56 V34 C18 23 25 17 32 14 C39 17 46 23 46 34 V56"
        :stroke="strokeValue"
        stroke-width="2"
        stroke-linejoin="round"
      />
      <!-- Inner doorway pointed arch -->
      <path
        d="M24.5 56 V37 C24.5 29 28 25.5 32 23 C36 25.5 39.5 29 39.5 37 V56"
        :stroke="strokeValue"
        stroke-width="2"
        stroke-linejoin="round"
      />
      <!-- Horizontal side transoms -->
      <path
        d="M12 31 H21 M43 31 H52"
        :stroke="strokeValue"
        stroke-width="2"
        stroke-linecap="round"
      />
      <!-- Central pillar with diamond star finial -->
      <path
        d="M32 38 V56"
        :stroke="strokeValue"
        stroke-width="2"
        stroke-linecap="round"
      />
      <path
        d="M32 32.5 L34.6 36.2 L32 39.9 L29.4 36.2 Z"
        :fill="strokeValue"
      />
      <!-- Flared base accents -->
      <path
        d="M8.5 56 H24.5 M39.5 56 H55.5"
        :stroke="strokeValue"
        stroke-width="2.4"
        stroke-linecap="round"
      />
    </svg>

    <div v-if="!compact" class="resotel-logo__text">
      <div
        class="resotel-logo__title"
        :style="{
          color: lightText ? '#E8CFA0' : 'rgb(var(--v-theme-on-surface))',
          fontSize: titleSize,
        }"
      >
        RESOTEL
      </div>
      <div
        v-if="showTagline"
        class="resotel-logo__tagline"
        :style="{
          color: lightText ? '#CBD5E1' : '#9E7A16',
          fontSize: taglineSize,
        }"
      >
        Stay. Relax. Reconnect.
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, useId } from 'vue'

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

const gradientId = `resotelArchGold-${useId()}`
const strokeValue = computed(() => props.iconColor || `url(#${gradientId})`)
</script>

<style scoped>
.resotel-logo__svg {
  display: block;
}

.resotel-logo__title {
  font-family: var(--font-display);
  font-weight: 500;
  letter-spacing: 0.24em;
  line-height: 1.1;
}

.resotel-logo__tagline {
  font-family: var(--font-display);
  font-style: italic;
  letter-spacing: 0.06em;
  font-weight: 400;
  opacity: 0.88;
  margin-top: 2px;
}
</style>
