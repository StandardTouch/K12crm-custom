<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import InviteLinkNotice from '../../Components/InviteLinkNotice.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({ school: Object, groups: Array, plans: Array, health: Object, usage: Object, admins: Array, audit: Array });
const { t } = useI18n();
const page = usePage();

const url = `/platform/schools/${props.school.id}`;
const form = useForm({ name: props.school.name, city: props.school.city ?? '', education_group_id: props.school.education_group_id });
const reason = ref('');
const usageRows = [['seats', 'platform.usageSeats'], ['messages', 'platform.usageMessages'], ['ai_calls', 'platform.usageAi']];
const healthLabel = { ok: 'platform.healthOk', watch: 'platform.healthWatch', attention: 'platform.healthAttention' };

function save() {
    form.patch(url, { preserveScroll: true });
}
function enter() {
    const why = window.prompt(t('platform.supportReasonPrompt'));
    if (!why || why.trim().length < 5) return;
    router.post(`${url}/enter`, { reason: why.trim() });
}
function setPlan(e) {
    router.post(`${url}/plan`, { plan_id: e.target.value || null }, { preserveScroll: true });
}
function demoMark() {
    const typed = window.prompt(t('platform.demoPrompt', { name: props.school.name }));
    if (typed === null) return;
    router.post(`${url}/demo-flag`, { is_demo: true, confirm_name: typed.trim() }, { preserveScroll: true });
}
function demoUnmark() {
    router.post(`${url}/demo-flag`, { is_demo: false }, { preserveScroll: true });
}
function suspend() {
    if (window.confirm(t('platform.suspendConfirm', { name: props.school.name }))) {
        router.post(`${url}/suspend`, { reason: reason.value }, { preserveScroll: true });
    }
}
function reactivate() {
    router.post(`${url}/reactivate`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <InviteLinkNotice />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link href="/platform/schools" class="btn-ghost">{{ $t('platform.backToSchools') }}</Link>
                <h1 class="text-2xl font-bold">
                    {{ school.name }}
                    <span v-if="school.is_demo" class="badge ms-1">{{ $t('platform.statusDemo') }}</span>
                    <span v-if="school.suspended_at" class="badge ms-1">{{ $t('platform.statusSuspended') }}</span>
                </h1>
            </div>
            <button type="button" class="btn-primary" @click="enter">{{ $t('platform.enterSchool') }}</button>
        </div>

        <div v-if="school.suspended_at" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-brand-danger/10 px-4 py-3 text-sm text-brand-danger">
            <span>{{ $t('platform.suspendedSince', { at: school.suspended_at, reason: school.suspended_reason }) }}</span>
            <button type="button" class="btn-ghost" @click="reactivate">{{ $t('platform.reactivate') }}</button>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <form class="card space-y-3" @submit.prevent="save">
                <h2 class="font-semibold">{{ $t('platform.schoolEdit') }}</h2>
                <div>
                    <label class="label" for="pname">{{ $t('platform.schoolName') }}</label>
                    <input id="pname" v-model="form.name" class="input" required />
                    <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
                </div>
                <div>
                    <label class="label" for="pcity">{{ $t('platform.schoolCity') }}</label>
                    <input id="pcity" v-model="form.city" class="input" required />
                    <div v-if="form.errors.city" class="err">{{ form.errors.city }}</div>
                </div>
                <div>
                    <label class="label" for="pgroup">{{ $t('platform.schoolGroup') }}</label>
                    <select id="pgroup" v-model="form.education_group_id" class="input">
                        <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}{{ g.is_demo ? ' · ' + $t('platform.statusDemo') : '' }}</option>
                    </select>
                    <div v-if="form.errors.education_group_id" class="err">{{ form.errors.education_group_id }}</div>
                </div>
                <button class="btn-primary" :disabled="form.processing">{{ $t('platform.saveSchool') }}</button>
            </form>

            <div class="card space-y-3">
                <h2 class="font-semibold">{{ $t('platform.usageTitle') }}</h2>
                <select class="input" :value="school.plan_id ?? ''" :aria-label="$t('platform.colPlan')" @change="setPlan">
                    <option value="">{{ $t('platform.noPlanOption') }}</option>
                    <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <div v-for="[key, label] in usageRows" :key="key" class="flex justify-between text-sm">
                    <span>{{ $t(label) }}</span>
                    <span>{{ usage[key].cap === null ? $t('platform.usageNoCap', { used: usage[key].used }) : $t('platform.usageOf', { used: usage[key].used, cap: usage[key].cap }) }}</span>
                </div>
            </div>

            <div class="card space-y-2">
                <h2 class="font-semibold">{{ $t('platform.healthCard') }}</h2>
                <span class="badge">{{ $t(healthLabel[health.status]) }}</span>
                <ul class="text-sm">
                    <li v-for="r in health.reasons" :key="r">{{ r }}</li>
                </ul>
            </div>

            <div class="card space-y-2">
                <h2 class="font-semibold">{{ $t('platform.adminsTitle') }}</h2>
                <ul class="text-sm">
                    <li v-for="a in admins" :key="a.id">{{ a.name }} · <span dir="ltr">{{ a.email }}</span></li>
                </ul>
            </div>

            <div class="card space-y-2">
                <h2 class="font-semibold">{{ $t('platform.demoCard') }}</h2>
                <p class="text-sm">{{ school.is_demo ? $t('platform.demoIsOn') : $t('platform.demoIsOff') }}</p>
                <button v-if="school.is_demo" type="button" class="btn-ghost" @click="demoUnmark">{{ $t('platform.demoUnmark') }}</button>
                <button v-else type="button" class="btn-ghost" @click="demoMark">{{ $t('platform.demoMark') }}</button>
                <div v-if="page.props.errors.confirm_name" class="err">{{ page.props.errors.confirm_name }}</div>
                <div v-if="page.props.errors.is_demo" class="err">{{ page.props.errors.is_demo }}</div>
            </div>

            <div v-if="!school.suspended_at" class="card space-y-2">
                <h2 class="font-semibold">{{ $t('platform.suspendCard') }}</h2>
                <label class="label" for="why">{{ $t('platform.suspendReason') }}</label>
                <textarea id="why" v-model="reason" class="input" maxlength="255"></textarea>
                <div v-if="page.props.errors.reason" class="err">{{ page.props.errors.reason }}</div>
                <button type="button" class="btn-ghost text-red-700" :disabled="!reason.trim()" @click="suspend">{{ $t('platform.suspend') }}</button>
            </div>
        </div>

        <div class="card overflow-x-auto">
            <h2 class="font-semibold">{{ $t('platform.recentActivity') }}</h2>
            <p v-if="!audit.length" class="text-sm text-muted">{{ $t('platform.auditEmpty') }}</p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr>
                        <th class="th text-start">{{ $t('platform.auditAt') }}</th>
                        <th class="th text-start">{{ $t('platform.auditWho') }}</th>
                        <th class="th text-start">{{ $t('platform.auditAction') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(a, i) in audit" :key="i" class="border-t border-line">
                        <td class="td" dir="ltr">{{ a.at }}</td>
                        <td class="td">{{ a.actor }}</td>
                        <td class="td">{{ a.action }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
