<template>
  <div>
    <PageHeader
      title="Settings"
      subtitle="Configure hotel preferences, rates, and system options."
    />

    <v-card class="resotel-card pa-8 text-center">
      <v-avatar size="68" color="primary" variant="tonal" class="mb-4">
        <v-icon icon="mdi-cog-outline" size="34" />
      </v-avatar>
      <h2 class="text-h6 font-weight-bold mb-2">Settings Module Placeholder</h2>
      <p class="text-body-2 text-medium-emphasis mx-auto mb-0" style="max-width: 520px">
        This placeholder page is ready for future hotel profile configuration, tax & billing preferences, role permissions, and notification settings.
      </p>
    </v-card>
  </div>
</template>

<script setup>
import PageHeader from '@/components/common/PageHeader.vue'
</script>
