<script setup lang="ts">
import type { PatientSearchResult } from '@/types/clinical';

defineProps<{
    patient: PatientSearchResult;
}>();
</script>

<template>
    <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <!-- Header with Avatar and Name -->
        <div class="mb-4 flex items-start gap-4">
            <!-- Avatar -->
            <div v-if="patient.user.avatar_url" class="flex-shrink-0">
                <img
                    :src="patient.user.avatar_url"
                    :alt="patient.user.name"
                    class="h-16 w-16 rounded-full object-cover"
                />
            </div>
            <div v-else class="flex-shrink-0">
                <div class="flex h-16 w-16 items-center justify-center rounded-full bg-gray-200">
                    <span class="text-sm font-medium text-gray-600">
                        {{ patient.user.name.charAt(0).toUpperCase() }}
                    </span>
                </div>
            </div>

            <!-- Patient Info -->
            <div class="flex-1">
                <h3 class="text-lg font-semibold text-gray-900">
                    {{ patient.user.name }}
                </h3>
                <p class="text-sm text-gray-500">ID: {{ patient.user.student_id || patient.id }}</p>

                <!-- Status Badges -->
                <div class="mt-2 flex flex-wrap gap-2">
                    <span
                        v-if="patient.age != null"
                        class="inline-flex items-center rounded-full bg-blue-100 px-3 py-1 text-xs font-medium text-blue-800"
                    >
                        Age: {{ patient.age }}
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-500"
                    >
                        Age not yet provided
                    </span>
                    <span
                        v-if="patient.program"
                        class="inline-flex items-center rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-800"
                    >
                        {{ patient.program }}
                    </span>
                    <span
                        v-if="patient.role"
                        class="inline-flex items-center rounded-full bg-purple-100 px-3 py-1 text-xs font-medium text-purple-800"
                    >
                        {{ patient.role }}
                    </span>
                </div>

                <!-- Year & College -->
                <p v-if="patient.year_level || patient.college" class="mt-2 text-sm text-gray-600">
                    <span v-if="patient.year_level">{{ patient.year_level }}</span>
                    <span v-if="patient.year_level && patient.college"> • </span>
                    <span v-if="patient.college">{{ patient.college }}</span>
                </p>
            </div>

            <!-- Summary Stats -->
            <div class="flex-shrink-0 text-right">
                <div class="flex flex-col gap-3">
                    <div>
                        <p class="text-2xl font-bold text-gray-900">
                            {{ patient.total_visits ?? 0 }}
                        </p>
                        <p class="text-xs text-gray-500">Total Visits</p>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-orange-600">
                            {{ patient.active_cases ?? 0 }}
                        </p>
                        <p class="text-xs text-gray-500">Active Cases</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
