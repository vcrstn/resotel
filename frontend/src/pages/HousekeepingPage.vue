<template>
  <div>
    <PageHeader
      title="Housekeeping"
      subtitle="Track room cleaning schedules and housekeeping assignments."
      action-text="Assign Task"
    />

    <v-card class="resotel-card pa-8 text-center">
      <v-avatar size="68" color="secondary" variant="tonal" class="mb-4">
        <v-icon icon="mdi-broom" size="34" />
      </v-avatar>
      <h2 class="text-h6 font-weight-bold mb-2">Housekeeping Module Placeholder</h2>
      <p class="text-body-2 text-medium-emphasis mx-auto mb-0" style="max-width: 520px">
        This placeholder page is ready for future Housekeeping module development, including room cleaning statuses, staff assignments, and inspection checklists.
      </p>
    </v-card>
  </div>
</template>

<script setup>
import PageHeader from '@/components/common/PageHeader.vue'
</script>
