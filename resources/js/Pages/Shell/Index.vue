<script setup>
import AppLayout from '../../Components/AppLayout.vue';

defineProps({ title: String, note: String, rows: Array });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ title }}</h1>
            <div class="mt-2 rounded-lg border border-brand-accent bg-brand-accent/15 px-4 py-3 text-sm">{{ note }}</div>
        </div>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <tbody>
                    <tr v-for="(r, i) in rows" :key="i" class="border-t border-line first:border-t-0">
                        <td v-for="(v, k) in r" :key="k" class="td">{{ v }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
