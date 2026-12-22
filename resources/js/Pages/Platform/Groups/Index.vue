<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

defineProps({ groups: Array });
const form = useForm({ name: '', is_demo: false });

function create() {
    form.post('/platform/groups');
}
</script>

<template>
    <AppLayout>
        <div>
            <Link href="/platform/schools" class="btn-ghost">{{ $t('platform.backToSchools') }}</Link>
            <h1 class="text-2xl font-bold">{{ $t('platform.groupsTitle') }}</h1>
            <p class="text-sm text-muted">{{ $t('platform.groupsHelp') }}</p>
        </div>

        <form class="card flex flex-wrap items-end gap-3" @submit.prevent="create">
            <div class="min-w-0 flex-1">
                <label class="label" for="gname">{{ $t('platform.groupNew') }}</label>
                <input id="gname" v-model="form.name" class="input" :placeholder="$t('platform.groupName')" required />
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_demo" type="checkbox" /> {{ $t('platform.groupDemo') }}</label>
            <button class="btn-primary" :disabled="form.processing">{{ $t('platform.groupCreate') }}</button>
        </form>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas">
                    <tr>
                        <th class="th text-start">{{ $t('platform.groupName') }}</th>
                        <th class="th text-start">{{ $t('platform.groupSchools') }}</th>
                        <th class="th text-start">{{ $t('platform.groupAdminsCol') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="g in groups" :key="g.id" class="border-t border-line">
                        <td class="td font-medium">
                            <Link :href="`/platform/groups/${g.id}`" class="text-brand-primary">{{ g.name }}</Link>
                            <span v-if="g.is_demo" class="badge ms-1">{{ $t('platform.statusDemo') }}</span>
                        </td>
                        <td class="td">{{ g.schools_count }}</td>
                        <td class="td">{{ g.admins_count }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
