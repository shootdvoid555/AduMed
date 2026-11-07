<script setup lang="ts">
import type { HelpBlock } from './types';

defineProps<{ blocks: HelpBlock[] }>();

// A `see` block points at another User Manual section by id.
defineEmits<{ navigate: [section: string] }>();
</script>

<template>
    <div class="space-y-3 text-sm leading-6 text-slate-700">
        <template v-for="(block, index) in blocks" :key="index">
            <p v-if="block.type === 'p'">{{ block.text }}</p>

            <h4 v-else-if="block.type === 'h'" class="pt-1 text-sm font-bold text-slate-900">
                {{ block.text }}
            </h4>

            <ol v-else-if="block.type === 'steps'" class="list-decimal space-y-1.5 pl-5 marker:font-semibold marker:text-brand-700">
                <li v-for="(item, i) in block.items" :key="i">{{ item }}</li>
            </ol>

            <ul v-else-if="block.type === 'list'" class="list-disc space-y-1.5 pl-5 marker:text-slate-400">
                <li v-for="(item, i) in block.items" :key="i">{{ item }}</li>
            </ul>

            <p
                v-else-if="block.type === 'note'"
                class="rounded-md bg-amber-50 px-3 py-2 text-amber-900 ring-1 ring-amber-200"
            >
                <span class="font-semibold">Note:</span> {{ block.text }}
            </p>

            <div v-else-if="block.type === 'table'" class="overflow-x-auto rounded-md ring-1 ring-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left">
                    <thead class="bg-slate-50">
                        <tr>
                            <th
                                v-for="heading in block.head"
                                :key="heading"
                                scope="col"
                                class="px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-600"
                            >
                                {{ heading }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr v-for="(row, r) in block.rows" :key="r">
                            <td
                                v-for="(cell, c) in row"
                                :key="c"
                                class="px-3 py-2 align-top"
                                :class="{ 'whitespace-nowrap font-medium text-slate-900': c === 0 }"
                            >
                                {{ cell }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-else-if="block.type === 'see'">
                See
                <button
                    type="button"
                    class="font-semibold text-brand-700 underline underline-offset-2 hover:text-brand-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    @click="$emit('navigate', block.section)"
                >
                    {{ block.text }}</button
                >.
            </p>
        </template>
    </div>
</template>
