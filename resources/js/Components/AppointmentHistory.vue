<template>
  <div class="appointment-history">
    <h2 class="text-xl font-bold mb-4">Appointment History</h2>
    <div class="mb-4 flex gap-2">
      <button v-for="status in statuses" :key="status" @click="selectedStatus = status" :class="['px-3 py-1 rounded', selectedStatus === status ? 'bg-blue-600 text-white' : 'bg-gray-200']">
        {{ statusLabels[status] }}
      </button>
    </div>
    <div v-if="loading" class="text-center py-8">
      Loading...
    </div>
    <div v-else>
      <div v-if="filteredAppointments.length === 0" class="text-gray-500">No appointments found.</div>
      <ul>
        <li v-for="appt in filteredAppointments" :key="appt.id" class="border-b py-2 flex justify-between items-center">
          <div>
            <div class="font-semibold">{{ appt.date }} {{ appt.time }}</div>
            <div class="text-sm text-gray-600">Status: {{ statusLabels[appt.status] }}</div>
          </div>
          <span v-if="shouldShowNotification(appt)" class="ml-2 text-xs bg-yellow-200 text-yellow-800 px-2 py-1 rounded">{{ notificationLabel(appt) }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';

const statuses = ['all', 'pending', 'upcoming', 'done', 'cancelled'];
const statusLabels = {
  all: 'All',
  pending: 'Pending',
  upcoming: 'Upcoming',
  done: 'Done',
  cancelled: 'Cancelled',
};

const selectedStatus = ref('all');
const appointments = ref([]);
const loading = ref(true);

onMounted(async () => {
  await fetchAppointments();
});

async function fetchAppointments() {
  loading.value = true;
  try {
    // Use the new backend route for appointment history
    const { data } = await axios.get('/student/appointments/history');
    appointments.value = data;
  } catch (e) {
    // handle error
  } finally {
    loading.value = false;
  }
}

const filteredAppointments = computed(() => {
  if (selectedStatus.value === 'all') return appointments.value;
  return appointments.value.filter(a => a.status === selectedStatus.value);
});

function shouldShowNotification(appt) {
  // Example: show notification for upcoming, rejected, accepted
  return ['upcoming', 'rejected', 'accepted'].includes(appt.status);
}

function notificationLabel(appt) {
  if (appt.status === 'upcoming') return 'Upcoming';
  if (appt.status === 'rejected') return 'Rejected';
  if (appt.status === 'accepted') return 'Accepted';
  return '';
}
</script>

<style scoped>
.appointment-history {
  max-width: 600px;
  margin: 0 auto;
}
</style>
