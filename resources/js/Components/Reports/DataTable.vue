<script setup lang="ts">
interface Column {
    key: string;
    label: string;
    align?: 'left' | 'right' | 'center';
}

defineProps<{
    columns: Column[];
    rows: Record<string, string | number | undefined>[];
    emptyMessage?: string;
}>();
</script>

<template>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-gray-500"
                        :class="column.align === 'right' ? 'text-right' : column.align === 'center' ? 'text-center' : 'text-left'"
                    >
                        {{ column.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(row, index) in rows"
                    :key="index"
                    class="border-b border-gray-200 bg-white"
                >
                    <td
                        v-for="column in columns"
                        :key="column.key"
                        class="px-4 py-3 text-gray-700"
                        :class="column.align === 'right' ? 'text-right' : column.align === 'center' ? 'text-center' : 'text-left'"
                    >
                        {{ row[column.key] }}
                    </td>
                </tr>
                <tr v-if="!rows.length">
                    <td :colspan="columns.length" class="px-4 py-8 text-center text-sm text-gray-500">
                        {{ emptyMessage ?? 'No data available for the selected range.' }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
