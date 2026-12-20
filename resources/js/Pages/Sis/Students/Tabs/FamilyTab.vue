<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import GuardianRights from './GuardianRights.vue';

// Family tab: guardians per child with rights, add or link a guardian, siblings and the family's contact channel.
const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

const addForm = useForm({ mode: 'existing', guardian_id: '', name: '', relationship: 'Parent', phone: '', email: '' });
function addGuardian() {
    addForm.post(`${base.value}/students/${props.student.id}/guardians`, { preserveScroll: true, onSuccess: () => addForm.reset() });
}

const channelForm = useForm({ preferred_channel: props.data.preferredChannel ?? 'whatsapp' });
function saveChannel() {
    channelForm.post(`${base.value}/students/${props.student.id}/family/channel`, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-4">
        <section class="card space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">{{ $t('sis_families.guardians_title') }}</h2>
                <Link :href="`${base}/families/duplicates`" class="text-sm text-brand-primary underline">{{ $t('sis_families.review_link') }}</Link>
            </div>
            <p class="text-sm text-muted">{{ $t('sis_families.rights_hint') }}</p>
            <GuardianRights v-for="g in data.guardians" :key="g.id" :guardian="g" :student-id="student.id" :can-edit="data.canEdit" />
        </section>

        <section v-if="data.canEdit" class="card space-y-3">
            <h2 class="font-semibold">{{ $t('sis_families.add_title') }}</h2>
            <form class="space-y-3" @submit.prevent="addGuardian">
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input v-model="addForm.mode" type="radio" value="existing" /> {{ $t('sis_families.mode_existing') }}</label>
                    <label class="flex items-center gap-2"><input v-model="addForm.mode" type="radio" value="new" /> {{ $t('sis_families.mode_new') }}</label>
                </div>
                <div v-if="addForm.mode === 'existing'">
                    <label class="label" for="add-guardian">{{ $t('sis_families.pick_guardian') }}</label>
                    <select id="add-guardian" v-model="addForm.guardian_id" class="input">
                        <option value="" disabled>{{ $t('sis_students.choose') }}</option>
                        <option v-for="g in data.available" :key="g.id" :value="g.id">{{ g.name }} · {{ g.family }}</option>
                    </select>
                </div>
                <div v-else class="grid gap-2 md:grid-cols-2">
                    <div><label class="label" for="add-name">{{ $t('sis_families.guardian_name') }}</label><input id="add-name" v-model="addForm.name" class="input" /></div>
                    <div><label class="label" for="add-rel">{{ $t('sis_families.relationship') }}</label><input id="add-rel" v-model="addForm.relationship" class="input" /></div>
                    <div><label class="label" for="add-phone">{{ $t('sis_families.phone') }}</label><input id="add-phone" v-model="addForm.phone" class="input" dir="ltr" /></div>
                    <div><label class="label" for="add-email">{{ $t('sis_families.email') }}</label><input id="add-email" v-model="addForm.email" class="input" dir="ltr" type="email" /></div>
                </div>
                <div v-if="addForm.errors.mode" class="text-sm text-brand-danger">{{ addForm.errors.mode }}</div>
                <button type="submit" class="btn-primary" :disabled="addForm.processing">{{ $t('sis_families.add_button') }}</button>
            </form>
        </section>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_families.contact_title') }}</h2>
            <p class="text-sm">{{ $t('sis_families.family') }}: {{ data.family ?? '-' }}</p>
            <form v-if="data.canEdit" class="flex flex-wrap items-end gap-2" @submit.prevent="saveChannel">
                <div>
                    <label class="label" for="channel">{{ $t('sis_families.preferred_channel') }}</label>
                    <select id="channel" v-model="channelForm.preferred_channel" class="input">
                        <option value="whatsapp">WhatsApp</option>
                        <option value="sms">SMS</option>
                        <option value="email">Email</option>
                    </select>
                </div>
                <button type="submit" class="btn-primary" :disabled="channelForm.processing">{{ $t('sis_families.save_channel') }}</button>
                <div v-if="channelForm.errors.preferred_channel" class="w-full text-sm text-brand-danger">{{ channelForm.errors.preferred_channel }}</div>
            </form>
        </section>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_families.siblings_title') }}</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="s in data.siblings" :key="s.id" class="py-2">
                    <Link :href="`${base}/students/${s.id}`" class="text-brand-primary underline">{{ s.name }}</Link>
                    <span class="font-mono text-xs text-muted"> · {{ s.studentNo ?? '' }}</span>
                </li>
                <li v-if="!data.siblings.length" class="py-2 text-muted">{{ $t('sis_families.no_siblings') }}</li>
            </ul>
        </section>
    </div>
</template>
