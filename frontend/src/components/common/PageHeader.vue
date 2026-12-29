<template>
  <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-4 ga-3">
    <div class="d-flex align-center ga-1 min-w-0">
      <h1 class="page-title-display">{{ title }}</h1>
      <ModuleInfoPopover
        v-if="info"
        :title="info.title || title"
        :purpose="info.purpose"
        :capabilities="info.capabilities"
        :steps="info.steps"
        :note="info.note"
      />
    </div>

    <div class="d-flex align-center ga-2">
      <slot name="actions">
        <v-btn
          v-if="actionText"
          :prepend-icon="actionIcon"
          class="btn-gold px-4"
          height="40"
          @click="$emit('action')"
        >
          {{ actionText }}
        </v-btn>
      </slot>
    </div>
  </div>
</template>

<script setup>
import ModuleInfoPopover from '@/components/common/ModuleInfoPopover.vue'

defineProps({
  title: {
    type: String,
    required: true,
  },
  info: {
    type: Object,
    default: null,
  },
  actionText: {
    type: String,
    default: '',
  },
  actionIcon: {
    type: String,
    default: 'mdi-plus',
  },
})

defineEmits(['action'])
</script>