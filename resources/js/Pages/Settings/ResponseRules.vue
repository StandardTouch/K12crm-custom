<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ rules: Object, days: Array, canEdit: Boolean });

const form = useForm({
    first_reply_hours: props.rules.first_reply_hours,
    follow_up_days: props.rules.follow_up_days,
    escalate_after_hours: props.rules.escalate_after_hours,
    weekend: [...props.rules.weekend],
});

function toggleDay(d) {
    form.weekend = form.weekend.includes(d) ? form.weekend.filter((x) => x !== d) : [...form.weekend, d];
}
function save() {
    form.post('/settings/response', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('responseRules.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('responseRules.intro') }}</p>
            </div>
            <Link href="/settings" class="btn-ghost">{{ $t('lists.back') }}</Link>
        </div>

        <div class="card space-y-4">
            <div class="grid gap-3 md:grid-cols-3">
                <label class="space-y-1"><span class="label">{{ $t('responseRules.firstReply') }}</span>
                    <input v-model.number="form.first_reply_hours" type="number" min="0.5" max="168" step="0.5" class="input" :disabled="!canEdit" /></label>
                <label class="space-y-1"><span class="label">{{ $t('responseRules.followUp') }}</span>
                    <input v-model.number="form.follow_up_days" type="number" min="1" max="60" class="input" :disabled="!canEdit" /></label>
                <label class="space-y-1"><span class="label">{{ $t('responseRules.escalate') }}</span>
                    <input v-model.number="form.escalate_after_hours" type="number" min="1" max="720" class="input" :disabled="!canEdit" /></label>
            </div>
            <div>
                <div class="label mb-1">{{ $t('responseRules.weekend') }}</div>
                <div class="flex flex-wrap gap-2">
                    <button v-for="d in days" :key="d" type="button" class="badge" :class="form.weekend.includes(d) ? 'bg-brand-primary text-white' : 'bg-canvas'" :disabled="!canEdit" @click="toggleDay(d)">{{ $t('responseRules.days.' + d) }}</button>
                </div>
            </div>
            <p class="text-xs text-muted">{{ $t('responseRules.note') }}</p>
            <p v-if="form.errors.first_reply_hours || form.errors.weekend" class="text-sm text-red-600">{{ form.errors.first_reply_hours || form.errors.weekend }}</p>
            <button v-if="canEdit" type="button" class="btn" :disabled="form.processing" @click="save">{{ $t('responseRules.save') }}</button>
        </div>
    </AppLayout>
</template>
