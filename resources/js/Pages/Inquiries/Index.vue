<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ inquiries: Array, filters: Object, statuses: Array, sources: Array });
const f = ref({ ...props.filters });

function apply() {
    router.get('/inquiries', f.value, { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Inquiries</h1>
            <Link href="/inquiries/new" class="btn-primary">New inquiry</Link>
        </div>

        <form class="card grid gap-3 md:grid-cols-5" @submit.prevent="apply">
            <input v-model="f.search" class="input md:col-span-2" placeholder="Search name or reference" />
            <select v-model="f.status" class="input"><option value="">All statuses</option><option v-for="s in statuses" :key="s">{{ s }}</option></select>
            <select v-model="f.source" class="input"><option value="">All sources</option><option v-for="s in sources" :key="s">{{ s }}</option></select>
            <div class="flex gap-2">
                <button class="btn-primary flex-1">Filter</button>
                <label class="flex items-center gap-1 text-sm"><input v-model="f.mine" type="checkbox" :true-value="true" :false-value="false" /> Mine</label>
            </div>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Ref</th><th class="th">Parent</th><th class="th">Child</th><th class="th">Campus</th><th class="th">Source</th><th class="th">Score</th><th class="th">Officer</th><th class="th">Status</th></tr></thead>
                <tbody>
                    <tr v-for="i in inquiries" :key="i.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit('/inquiries/' + i.id)">
                        <td class="td font-mono text-xs">{{ i.ref }}</td>
                        <td class="td">{{ i.parent }}</td>
                        <td class="td">{{ i.child }}</td>
                        <td class="td">{{ i.campus }}</td>
                        <td class="td capitalize">{{ i.source }}</td>
                        <td class="td"><span class="badge bg-brand-primary/10 text-brand-primary">{{ i.score }}</span></td>
                        <td class="td">{{ i.assignee ?? '—' }}</td>
                        <td class="td">{{ i.status }}</td>
                    </tr>
                    <tr v-if="!inquiries.length"><td class="td text-muted" colspan="8">No inquiries match. Try clearing the filters.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
