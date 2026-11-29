<template>
  <div>
    <PageHeader
      title="Maintenance"
      subtitle="Monitor facility maintenance requests and room repairs."
      action-text="Log Request"
    />

    <v-card class="resotel-card pa-8 text-center">
      <v-avatar size="68" color="warning" variant="tonal" class="mb-4">
        <v-icon icon="mdi-tools" size="34" />
      </v-avatar>
      <h2 class="text-h6 font-weight-bold mb-2">Maintenance Module Placeholder</h2>
      <p class="text-body-2 text-medium-emphasis mx-auto mb-0" style="max-width: 520px">
        This placeholder page is ready for future Maintenance module development, including work orders, room repair tracking, and preventative maintenance logs.
      </p>
    </v-card>
  </div>
</template>

<script setup>
import PageHeader from '@/components/common/PageHeader.vue'
</script>
