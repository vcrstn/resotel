<template>
  <div>
    <PageHeader
      title="Check-in / Check-out"
      subtitle="Manage guest check-ins and check-outs."
    />

    <!-- Dual Action Cards matching Check-in / Check-out UI Mockup -->
    <v-row>
      <v-col cols="12" md="6">
        <v-card class="resotel-card pa-8 text-center h-100 d-flex flex-column align-center justify-center">
          <v-avatar size="76" color="primary" variant="tonal" class="mb-4">
            <v-icon icon="mdi-door-open" size="38" />
          </v-avatar>
          <h2 class="text-h6 font-weight-bold mb-1">Check In</h2>
          <p class="text-body-2 text-medium-emphasis mb-6">
            Start a new guest stay and assign room keys.
          </p>
          <v-btn
            :to="{ name: 'CheckIn' }"
            class="btn-navy px-8"
            height="42"
            append-icon="mdi-arrow-right"
          >
            Proceed
          </v-btn>
        </v-card>
      </v-col>

      <v-col cols="12" md="6">
        <v-card class="resotel-card pa-8 text-center h-100 d-flex flex-column align-center justify-center">
          <v-avatar size="76" color="secondary" variant="tonal" class="mb-4">
            <v-icon icon="mdi-exit-run" size="38" />
          </v-avatar>
          <h2 class="text-h6 font-weight-bold mb-1">Check Out</h2>
          <p class="text-body-2 text-medium-emphasis mb-6">
            End a guest stay, settle final folio charges, and release room.
          </p>
          <v-btn
            :to="{ name: 'CheckOut' }"
            class="btn-navy px-8"
            height="42"
            append-icon="mdi-arrow-right"
          >
            Proceed
          </v-btn>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import PageHeader from '@/components/common/PageHeader.vue'
</script>
