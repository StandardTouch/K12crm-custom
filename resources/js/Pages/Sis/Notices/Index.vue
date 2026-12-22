<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import LookupPicker from '../../../Components/Sis/LookupPicker.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    notices: Array, waiting: Array, draft: Object, audiences: Object, settings: Object,
    canSend: Boolean, canEditSettings: Boolean, audienceTypes: Array, recipientTypes: Array, channelTypes: Array,
});
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

const seed = props.draft ?? {};
const form = useForm({
    title: seed.title ?? '',
    body_en: seed.body_en ?? '',
    body_ar: seed.body_ar ?? '',
    audience_type: seed.audience_type ?? 'school',
    audience_ids: seed.audience_ids ?? [],
    recipients: seed.recipients ?? ['guardians'],
    channels: seed.channels ?? ['portal'],
    scheduled_for: '',
    save_as: 'draft',
});

const idsFor = computed(() => {
    const a = props.audiences;
    switch (form.audience_type) {
        case 'campus': return a.campuses;
        case 'grade': return a.grades;
        case 'section': return a.sections;
        case 'class_group': return a.classGroups;
        default: return [];
    }
});
watch(() => form.audience_type, () => { form.audience_ids = []; });

function toggle(list, value) {
    const i = list.indexOf(value);
    if (i >= 0) list.splice(i, 1); else list.push(value);
}
function submit(saveAs) {
    form.save_as = saveAs;
    form.post(`${base.value}/notices`, { preserveScroll: true, onSuccess: () => { if (saveAs === 'send') form.reset('body_en', 'body_ar', 'title'); } });
}
function approve(n) {
    router.post(`${base.value}/notices/${n.id}/approve`, {}, { preserveScroll: true });
}
const settingsForm = useForm({
    requireApproval: props.settings.requireApproval, absenceOn: props.settings.absenceOn,
    absenceTime: props.settings.absenceTime, lateOn: props.settings.lateOn,
});
function saveSettings() {
    settingsForm.put(`${base.value}/notices/settings`, { preserveScroll: true });
}
const statusTone = { draft: 'quiet', pending_approval: 'warn', scheduled: 'info', sending: 'info', sent: 'ok', rejected: 'bad' };
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('sis_notices.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('sis_notices.subtitle') }}</p>
            </div>
            <Link :href="`${base}/family-workflows`" class="btn-ghost">{{ $t('sis_notices.family_workflows') }}</Link>
        </div>

        <section v-if="waiting.length" class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_notices.waiting_title') }}</h2>
            <ul class="divide-y divide-line">
                <li v-for="n in waiting" :key="n.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ n.title }} <span class="text-xs text-muted">· {{ n.createdBy }}</span></span>
                    <button v-if="canSend" type="button" class="btn-primary min-h-11" @click="approve(n)">{{ $t('sis_notices.approve') }}</button>
                </li>
            </ul>
        </section>

        <section v-if="canSend" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_notices.compose') }}</h2>
            <form class="space-y-3" @submit.prevent="submit('send')">
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm">{{ $t('sis_notices.title_label') }}<input v-model="form.title" class="input mt-1" maxlength="120" required /></label>
                    <label class="text-sm">{{ $t('sis_notices.when') }}<input v-model="form.scheduled_for" class="input mt-1" type="datetime-local" dir="ltr" /></label>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm">{{ $t('sis_notices.body_en') }}<textarea v-model="form.body_en" class="input mt-1" rows="4" maxlength="5000" required></textarea></label>
                    <label class="text-sm">{{ $t('sis_notices.body_ar') }}<textarea v-model="form.body_ar" class="input mt-1" rows="4" maxlength="5000" dir="rtl" lang="ar"></textarea></label>
                </div>

                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium">{{ $t('sis_notices.audience') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="t in audienceTypes" :key="t" class="flex min-h-11 items-center gap-2 rounded-full border border-line px-3 text-sm">
                            <input v-model="form.audience_type" type="radio" :value="t" /> {{ $t('sis_notices.audience_types.' + t) }}
                        </label>
                    </div>
                    <LookupPicker v-if="form.audience_type === 'students'" v-model="form.audience_ids" endpoint="/lookup/students" multiple />
                    <div v-else-if="form.audience_type !== 'school'" class="max-h-48 overflow-y-auto rounded-lg border border-line p-2">
                        <label v-for="o in idsFor" :key="o.id" class="flex min-h-9 items-center gap-2 text-sm">
                            <input type="checkbox" :checked="form.audience_ids.includes(o.id)" @change="toggle(form.audience_ids, o.id)" /> {{ o.name }}
                        </label>
                        <p v-if="!idsFor.length" class="text-sm text-muted">{{ $t('sis_notices.no_options') }}</p>
                    </div>
                    <p v-if="form.errors.audience_ids" class="text-xs text-brand-danger">{{ form.errors.audience_ids }}</p>
                </fieldset>

                <div class="grid gap-3 md:grid-cols-2">
                    <fieldset class="space-y-1">
                        <legend class="text-sm font-medium">{{ $t('sis_notices.recipients') }}</legend>
                        <label v-for="r in recipientTypes" :key="r" class="flex min-h-9 items-center gap-2 text-sm">
                            <input type="checkbox" :checked="form.recipients.includes(r)" @change="toggle(form.recipients, r)" /> {{ $t('sis_notices.recipient_types.' + r) }}
                        </label>
                    </fieldset>
                    <fieldset class="space-y-1">
                        <legend class="text-sm font-medium">{{ $t('sis_notices.channels') }}</legend>
                        <label v-for="c in channelTypes" :key="c" class="flex min-h-9 items-center gap-2 text-sm">
                            <input type="checkbox" :checked="form.channels.includes(c)" @change="toggle(form.channels, c)" /> {{ $t('sis_notices.channel_types.' + c) }}
                        </label>
                    </fieldset>
                </div>

                <p v-if="settings.requireApproval" class="text-sm text-muted">{{ $t('sis_notices.approval_on') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn-primary min-h-11" :disabled="form.processing">{{ form.scheduled_for ? $t('sis_notices.schedule') : $t('sis_notices.send') }}</button>
                    <button type="button" class="btn-ghost min-h-11" :disabled="form.processing" @click="submit('draft')">{{ $t('sis_notices.save_draft') }}</button>
                </div>
            </form>
        </section>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_notices.history') }}</h2>
            <ul class="divide-y divide-line">
                <li v-for="n in notices" :key="n.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div class="min-w-0">
                        <Link :href="`${base}/notices/${n.id}`" class="font-medium text-brand-primary underline">{{ n.title }}</Link>
                        <div class="text-xs text-muted">
                            {{ $t('sis_notices.audience_types.' + n.audienceType) }} · {{ n.createdBy }}
                            <span v-if="n.sentAt">· <span dir="ltr">{{ n.sentAt }}</span></span>
                            <span v-else-if="n.scheduledFor">· <span dir="ltr">{{ n.scheduledFor }}</span></span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-muted">{{ $t('sis_notices.deliveries', { count: n.deliveries }) }}</span>
                        <StatusChip :tone="statusTone[n.status] ?? 'info'" :label="$t('sis_notices.status.' + n.status)" />
                    </div>
                </li>
                <li v-if="!notices.length" class="py-2 text-sm text-muted">{{ $t('sis_notices.none') }}</li>
            </ul>
        </section>

        <section v-if="canEditSettings" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_notices.settings_title') }}</h2>
            <p class="text-sm text-muted">{{ $t('sis_notices.settings_text') }}</p>
            <form class="grid gap-3 md:grid-cols-2" @submit.prevent="saveSettings">
                <label class="flex items-center gap-2 text-sm"><input v-model="settingsForm.requireApproval" type="checkbox" /> {{ $t('sis_notices.require_approval') }}</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="settingsForm.absenceOn" type="checkbox" /> {{ $t('sis_notices.absence_on') }}</label>
                <label class="text-sm">{{ $t('sis_notices.absence_time') }}<input v-model="settingsForm.absenceTime" class="input mt-1" type="time" dir="ltr" /></label>
                <label class="flex items-center gap-2 text-sm"><input v-model="settingsForm.lateOn" type="checkbox" /> {{ $t('sis_notices.late_on') }}</label>
                <div class="md:col-span-2"><button type="submit" class="btn-primary min-h-11" :disabled="settingsForm.processing">{{ $t('sis_notices.save') }}</button></div>
            </form>
        </section>
    </AppLayout>
</template>
