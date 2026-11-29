<template>
  <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-4 ga-3">
    <div>
      <div class="d-flex align-center ga-2">
        <h1 class="text-h5 font-weight-bold">{{ title }}</h1>
        <span v-if="showSampleBadge" class="dummy-badge">
          <v-icon icon="mdi-database-outline" size="13" />
          Dummy Data Preview
        </span>
      </div>
      <p v-if="subtitle" class="text-body-2 text-medium-emphasis mt-1 mb-0">
        {{ subtitle }}
      </p>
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
defineProps({
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  actionText: {
    type: String,
    default: '',
  },
  actionIcon: {
    type: String,
    default: 'mdi-plus',
  },
  showSampleBadge: {
    type: Boolean,
    default: true,
  },
})

defineEmits(['action'])
</script>
