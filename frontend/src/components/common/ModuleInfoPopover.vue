<template>
  <v-menu
    v-model="isOpen"
    location="bottom start"
    :offset="8"
    :close-on-content-click="false"
    max-width="348"
    transition="fade-transition"
  >
    <template #activator="{ props: menuProps }">
      <v-btn
        v-bind="menuProps"
        icon
        variant="text"
        size="x-small"
        density="comfortable"
        class="module-info-trigger flex-shrink-0"
        :class="{
          'module-info-trigger--active': isOpen,
          'module-info-trigger--dark': isDark,
        }"
        :aria-label="`About ${title}`"
        :aria-expanded="isOpen"
      >
        <v-icon icon="mdi-information-outline" size="18" />
        <v-tooltip
          activator="parent"
          location="top"
          :offset="6"
          :disabled="isOpen"
          content-class="resotel-nav-tooltip"
        >
          About {{ title }}
        </v-tooltip>
      </v-btn>
    </template>

    <v-card
      class="module-info-card resotel-card"
      :class="{ 'module-info-card--dark': isDark }"
      elevation="8"
    >
      <!-- Header -->
      <div class="module-info-header d-flex align-center justify-space-between px-3 py-2">
        <div class="d-flex align-center ga-2 min-w-0">
          <span class="module-info-badge d-inline-flex align-center justify-center flex-shrink-0">
            <v-icon icon="mdi-information-outline" size="14" />
          </span>
          <span class="module-info-title text-truncate">{{ title }}</span>
        </div>

        <v-btn
          icon="mdi-close"
          variant="text"
          size="x-small"
          density="comfortable"
          aria-label="Close module guide"
          class="module-info-close flex-shrink-0"
          @click="isOpen = false"
        />
      </div>

      <v-divider />

      <!-- Compact Body -->
      <div class="module-info-body px-3 py-3">
        <!-- One-Line Description -->
        <p v-if="purpose" class="module-info-desc mb-0">{{ purpose }}</p>

        <!-- What You Can Do -->
        <section v-if="capabilities.length > 0" class="module-info-section">
          <h4 class="module-info-heading">What You Can Do</h4>
          <ul class="module-info-list">
            <li v-for="(item, idx) in capabilities" :key="`cap-${idx}`" class="module-info-list-item">
              <span class="module-info-bullet" aria-hidden="true" />
              <span>{{ item }}</span>
            </li>
          </ul>
        </section>

        <!-- Quick Start -->
        <section v-if="steps.length > 0" class="module-info-section">
          <h4 class="module-info-heading">Quick Start</h4>
          <ol class="module-info-steps">
            <li v-for="(step, idx) in steps" :key="`step-${idx}`" class="module-info-step-item">
              <span class="module-info-step-num tabular-nums" aria-hidden="true">{{ idx + 1 }}</span>
              <span>{{ step }}</span>
            </li>
          </ol>
        </section>

        <!-- Optional Tip -->
        <div v-if="note" class="module-info-tip">
          <strong class="module-info-tip-label">Tip:</strong> {{ note }}
        </div>
      </div>
    </v-card>
  </v-menu>
</template>

<script setup>
import { ref } from 'vue'
import { useAppTheme } from '@/composables/useAppTheme'

const { isDark } = useAppTheme()

defineProps({
  title: {
    type: String,
    required: true,
  },
  purpose: {
    type: String,
    default: '',
  },
  capabilities: {
    type: Array,
    default: () => [],
  },
  steps: {
    type: Array,
    default: () => [],
  },
  note: {
    type: String,
    default: '',
  },
})

const isOpen = ref(false)
</script>

<style scoped>
.module-info-trigger {
  color: rgba(var(--v-theme-on-background), 0.5) !important;
  margin-top: 2px;
  transition: color 0.16s ease, background-color 0.16s ease;
}

.module-info-trigger:hover,
.module-info-trigger:focus-visible,
.module-info-trigger--active {
  color: #142247 !important;
  background-color: rgba(20, 34, 71, 0.08) !important;
}

.module-info-trigger--dark:hover,
.module-info-trigger--dark:focus-visible,
.module-info-trigger--dark.module-info-trigger--active {
  color: #E5B45C !important;
  background-color: rgba(229, 180, 92, 0.14) !important;
}

.module-info-card {
  width: min(336px, calc(100vw - 32px));
  max-height: min(80vh, 460px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  background-color: #FFFFFF !important;
  border: 1px solid #CBD5E1 !important;
  border-radius: 12px !important;
  box-shadow: 0 10px 28px rgba(20, 34, 71, 0.12) !important;
}

.module-info-card--dark {
  background-color: #192640 !important;
  border: 1px solid #2C3B56 !important;
  box-shadow: 0 12px 32px rgba(5, 10, 24, 0.48) !important;
}

.module-info-header {
  flex-shrink: 0;
  background-color: #F8FAFC;
}

.module-info-card--dark .module-info-header {
  background-color: #142038;
}

.module-info-badge {
  width: 22px;
  height: 22px;
  border-radius: 6px;
  background-color: #FBF4E8;
  border: 1px solid #E8D3AD;
  color: #9A6B22;
}

.module-info-card--dark .module-info-badge {
  background-color: rgba(229, 180, 92, 0.16);
  border: none;
  color: #E5B45C;
}

.module-info-title {
  font-size: 0.85rem;
  font-weight: 700;
  letter-spacing: -0.01em;
}

.module-info-close {
  color: rgba(var(--v-theme-on-surface), 0.56) !important;
}

.module-info-body {
  overflow-y: auto;
  overscroll-behavior: contain;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.module-info-desc {
  font-size: 0.8rem;
  line-height: 1.42;
  color: rgba(var(--v-theme-on-surface), 0.82);
}

.module-info-section {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.module-info-heading {
  font-size: 0.65rem;
  font-weight: 700;
  letter-spacing: 0.07em;
  text-transform: uppercase;
  color: #142247;
  opacity: 0.7;
  margin: 0;
}

.module-info-card--dark .module-info-heading {
  color: #E5B45C;
  opacity: 0.92;
}

.module-info-list,
.module-info-steps {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.module-info-list-item,
.module-info-step-item {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  font-size: 0.785rem;
  line-height: 1.4;
  color: rgba(var(--v-theme-on-surface), 0.86);
}

.module-info-bullet {
  width: 5px;
  height: 5px;
  border-radius: 9999px;
  background-color: #C89340;
  margin-top: 6px;
  flex-shrink: 0;
}

.module-info-card--dark .module-info-bullet {
  background-color: #E5B45C;
}

.module-info-step-num {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 17px;
  height: 17px;
  border-radius: 9999px;
  font-size: 0.675rem;
  font-weight: 700;
  background-color: #FBF4E8;
  border: 1px solid #E8D3AD;
  color: #9A6B22;
  margin-top: 1px;
  flex-shrink: 0;
}

.module-info-card--dark .module-info-step-num {
  background-color: rgba(229, 180, 92, 0.18);
  border: none;
  color: #E5B45C;
}

.module-info-tip {
  padding: 7px 9px;
  border-radius: 7px;
  font-size: 0.74rem;
  line-height: 1.4;
  background-color: #FBF4E8;
  border-left: 2.5px solid #C89340;
  color: #142247;
}

.module-info-card--dark .module-info-tip {
  background-color: rgba(229, 180, 92, 0.1);
  border-left-color: #E5B45C;
  color: rgba(var(--v-theme-on-surface), 0.82);
}

.module-info-tip-label {
  color: #9A6B22;
  font-weight: 700;
}

.module-info-card--dark .module-info-tip-label {
  color: #E5B45C;
}
</style>
