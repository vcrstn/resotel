<template>
  <div>
    <PageHeader
      title="Guests"
      subtitle="Manage your hotel guests."
      action-text="Add Guest"
    />

    <v-card class="resotel-card pa-4">
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Total Stays</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="guest in sampleGuests" :key="guest.id">
            <td class="font-weight-semibold">{{ guest.id }}</td>
            <td class="font-weight-medium">{{ guest.name }}</td>
            <td class="text-medium-emphasis">{{ guest.email }}</td>
            <td>{{ guest.phone }}</td>
            <td>{{ guest.totalStays }}</td>
            <td class="text-right">
              <v-btn
                size="small"
                variant="tonal"
                color="info"
                class="text-none font-weight-semibold mr-1"
              >
                View
              </v-btn>
              <v-btn icon="mdi-dots-vertical" variant="text" size="small" />
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
</template>

<script setup>
import PageHeader from '@/components/common/PageHeader.vue'
import { sampleGuests } from '@/services/dummyData'
</script>
