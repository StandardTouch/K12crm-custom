<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import StageBadge from '../../Components/StageBadge.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({ applications: Array });
const search = ref('');
const stage = ref('');
const rows = computed(() => props.applications.filter((a) =>
    (!stage.value || a.stage === stage.value) &&
    (!search.value || (a.student + a.ref + a.family).toLowerCase().includes(search.value.toLowerCase()))));
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Applications</h1>
        <div class="card grid gap-3 md:grid-cols-3">
            <input v-model="search" class="input" placeholder="Search student, family or reference" />
            <select v-model="stage" class="input"><option value="">All stages</option><option v-for="s in [...new Set(applications.map(a => a.stage))]" :key="s">{{ s }}</option></select>
            <div class="text-sm text-muted self-center">{{ rows.length }} applications</div>
        </div>
        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">Ref</th><th class="th">Student</th><th class="th">Family</th><th class="th">Grade</th><th class="th">Campus</th><th class="th">Officer</th><th class="th">Stage</th></tr></thead>
                <tbody>
                    <tr v-for="a in rows" :key="a.id" class="cursor-pointer border-t border-line hover:bg-canvas" @click="router.visit(`/applications/${a.id}`)">
                        <td class="td font-mono text-xs">{{ a.ref }}</td><td class="td">{{ a.student }}</td><td class="td">{{ a.family }}</td>
                        <td class="td">{{ a.grade }}</td><td class="td">{{ a.campus }}</td><td class="td">{{ a.assignee ?? '—' }}</td>
                        <td class="td"><StageBadge :stage="a.stage" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Link href="/pipeline" class="text-sm font-semibold text-brand-primary">Back to the board</Link>
    </AppLayout>
</template>
