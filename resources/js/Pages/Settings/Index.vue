<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import Wizard from '../../Components/Wizard.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';

const page = usePage();
const { t } = useI18n();

const props = defineProps({
    school: Object, themes: Array, campuses: Array, grades: Array, staff: Array, roles: Array, integrations: Array,
    driverMap: Object, knowledge: Array, documentTypes: Array, customFields: Array, featureFlags: Object, setup: Array, canEdit: Boolean,
});

const profile = useForm({ name: props.school.name, city: props.school.city, tagline: props.school.tagline ?? '', theme: props.school.theme });
const campusNames = ref('');
const kb = useForm({ language: 'en', topic: 'fees', question: '', answer: '' });
const driverKeys = ref({ ...props.driverMap });

const steps = [
    { id: 'profile', title: 'School profile', optional: false },
    { id: 'campuses', title: 'Campuses', optional: true },
    { id: 'grades', title: 'Grades and capacity', optional: true },
    { id: 'staff', title: 'Invite staff', optional: true },
    { id: 'integrations', title: 'Integrations', optional: true },
    { id: 'forms', title: 'Application form', optional: true },
];

const setupFor = (key) => props.setup.find((s) => s.key === key) ?? {};
const statusLabel = (key) => (setupFor(key).done ? 'Done' : setupFor(key).skipped ? 'Skipped for now' : 'To do');

function saveStep(step, index) {
    return { step, index };
}
function submitStep(step, skip = false) {
    const payload = step === 'profile' ? profile.data() : step === 'campuses' ? { campus_names: campusNames.value } : {};
    router.post(`/settings/setup/${step}`, { ...payload, skip }, { preserveScroll: true });
}
function setDriver(service, driver) {
    router.post('/settings/integration', { service, driver }, { preserveScroll: true });
}
function addKnowledge() {
    kb.post('/settings/knowledge', { preserveScroll: true, onSuccess: () => kb.reset('question', 'answer') });
}
function theme(key) {
    router.post('/settings/theme', { theme: key }, { preserveScroll: true });
}
const driverTone = { fake: 'bg-brand-info/30', real: 'bg-brand-primary text-white', null: 'bg-brand-accent/40' };

const demo = computed(() => page.props.demo);
function removeDemo() {
    if (!window.confirm(t('settings.removeDemoConfirm'))) return;
    router.post('/settings/demo/remove', {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">Settings</h1>
            <p class="text-sm text-muted">Set up the school in a few short steps. Every step can be skipped and finished later.</p>
        </div>

        <Wizard :steps="steps" finish-label="Done for now" class="max-w-4xl" @finish="router.visit('/')">
            <template #default="{ step }">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">{{ step.title }}</h2>
                    <span class="badge bg-canvas text-xs">{{ statusLabel(step.id) }}</span>
                </div>

                <form v-if="step.id === 'profile'" class="grid gap-3 md:grid-cols-2" @submit.prevent="submitStep('profile')">
                    <div><label class="label" for="sn">School name</label><input id="sn" v-model="profile.name" class="input" :disabled="!canEdit" /></div>
                    <div><label class="label" for="sc">City</label><input id="sc" v-model="profile.city" class="input" :disabled="!canEdit" /></div>
                    <div class="md:col-span-2"><label class="label" for="st">Tagline</label><input id="st" v-model="profile.tagline" class="input" :disabled="!canEdit" /></div>
                    <div class="md:col-span-2">
                        <div class="label">Colour theme</div>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="t in themes" :key="t.key" type="button" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm" :class="profile.theme === t.key ? 'ring-2 ring-brand-primary' : ''" @click="profile.theme = t.key; theme(t.key)">
                                <span class="h-4 w-4 rounded-full" :style="{ background: t['brand-primary'] }" /> {{ t.name }}
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-muted">Themes are colour sets only. The school logo is shown as uploaded.</p>
                    </div>
                    <div class="md:col-span-2 flex gap-2">
                        <button type="button" class="btn-primary" :disabled="!canEdit" @click="submitStep('profile')">Save profile</button>
                        <button type="button" class="btn-ghost" @click="submitStep('profile', true)">Skip</button>
                    </div>
                </form>

                <div v-else-if="step.id === 'campuses'" class="space-y-3">
                    <div class="text-sm text-muted">Current: {{ campuses.map((c) => c.name).join(', ') || 'none' }}</div>
                    <label class="label" for="cn">Add campuses (comma separated)</label>
                    <input id="cn" v-model="campusNames" class="input" placeholder="e.g. Downtown, Marina" :disabled="!canEdit" />
                    <div class="flex gap-2"><button class="btn-primary" :disabled="!canEdit" @click="submitStep('campuses')">Save campuses</button><button class="btn-ghost" @click="submitStep('campuses', true)">Skip</button></div>
                </div>

                <div v-else-if="step.id === 'grades'" class="space-y-3 text-sm">
                    <p>Grades: {{ grades.map((g) => g.name).join(', ') }}. Seat capacity is set per grade and campus on the Seats screen.</p>
                    <div class="flex gap-2"><Link href="/seats" class="btn-ghost">Open seats</Link><button class="btn-ghost" @click="submitStep('grades', true)">Skip</button></div>
                </div>

                <div v-else-if="step.id === 'staff'" class="space-y-3">
                    <table class="w-full text-sm">
                        <thead><tr><th class="th">Name</th><th class="th">Email</th><th class="th">Role</th></tr></thead>
                        <tbody><tr v-for="s in staff" :key="s.id" class="border-t border-line"><td class="td">{{ s.name }}</td><td class="td">{{ s.email }}</td><td class="td">{{ s.roles.join(', ') }}</td></tr></tbody>
                    </table>
                    <div class="text-xs text-muted">Roles: {{ roles.join(' · ') }}. Invites by email are a Phase 2 feature in the mock, so this list is read-only.</div>
                    <button class="btn-ghost" @click="submitStep('staff', true)">Skip</button>
                </div>

                <div v-else-if="step.id === 'integrations'" class="space-y-3">
                    <p class="text-sm text-muted">Fake drivers behave like the real service. "Null" shows the yellow <span class="badge bg-brand-accent/40">Configuration pending</span> badge.</p>
                    <div v-for="svc in integrations" :key="svc" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-2 text-sm">
                        <span class="capitalize">{{ svc.replace('_', ' ') }}</span>
                        <div class="flex items-center gap-2">
                            <span class="badge" :class="driverTone[driverKeys[svc] ?? 'fake']">{{ (driverKeys[svc] ?? 'fake') === 'null' ? 'Configuration pending' : driverKeys[svc] ?? 'fake' }}</span>
                            <select v-model="driverKeys[svc]" class="input w-auto text-xs" :disabled="!canEdit" @change="setDriver(svc, driverKeys[svc])">
                                <option value="fake">Fake (demo)</option><option value="real">Real</option><option value="null">Not set up</option>
                            </select>
                        </div>
                    </div>
                    <button class="btn-ghost" @click="submitStep('integrations', true)">Skip</button>
                </div>

                <div v-else class="space-y-3 text-sm">
                    <p>Build the parent application, and forms for each role, in the form builder.</p>
                    <div class="flex gap-2"><Link href="/forms" class="btn-primary">Open form builder</Link><button class="btn-ghost" @click="submitStep('forms', true)">Skip</button></div>
                </div>
            </template>
        </Wizard>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card space-y-3">
                <h2 class="font-semibold">Knowledge base (AI answers)</h2>
                <p class="text-xs text-muted">The assistant answers only from these approved answers. Add English or Arabic entries.</p>
                <div class="max-h-64 space-y-2 overflow-y-auto text-sm">
                    <div v-for="k in knowledge" :key="k.id" class="rounded-lg bg-canvas p-2"><div class="font-semibold">{{ k.question }}</div><div class="text-xs text-muted">{{ k.answer }}</div></div>
                </div>
                <form v-if="canEdit" class="space-y-2" @submit.prevent="addKnowledge">
                    <div class="grid grid-cols-2 gap-2">
                        <select v-model="kb.language" class="input"><option value="en">English</option><option value="ar">Arabic</option></select>
                        <select v-model="kb.topic" class="input"><option>fees</option><option>seats</option><option>admissions</option><option>campuses</option><option>documents</option><option>general</option></select>
                    </div>
                    <input v-model="kb.question" class="input" placeholder="Question" required />
                    <textarea v-model="kb.answer" class="input" rows="2" placeholder="Approved answer" required />
                    <button class="btn-primary">Add answer</button>
                </form>
            </div>

            <div class="space-y-4">
                <div class="card space-y-2">
                    <h2 class="font-semibold">Feature flags</h2>
                    <div v-for="(on, key) in featureFlags" :key="key" class="flex justify-between text-sm"><span>{{ key.replace(/_/g, ' ') }}</span><span class="badge" :class="on ? 'bg-brand-primary text-white' : 'bg-canvas'">{{ on ? 'On' : 'Off' }}</span></div>
                </div>
                <div class="card space-y-2">
                    <h2 class="font-semibold">Document types</h2>
                    <div v-for="d in documentTypes" :key="d.id" class="flex justify-between text-sm"><span>{{ d.name }}</span><span v-if="d.is_confidential" class="badge bg-canvas">Confidential</span></div>
                </div>
                <div v-if="demo" class="card space-y-2">
                    <h2 class="font-semibold">{{ $t('settings.demoTitle') }}</h2>
                    <p class="text-xs text-muted">{{ $t('settings.demoHelp') }}</p>
                    <button type="button" class="btn-ghost text-brand-danger" @click="removeDemo">{{ $t('settings.removeDemo') }}</button>
                </div>
                <div class="card space-y-2">
                    <h2 class="font-semibold">Custom fields</h2>
                    <div v-for="c in customFields" :key="c.name" class="flex justify-between text-sm"><span>{{ c.name }}</span><span class="text-muted">{{ c.entity }} · {{ c.type }}</span></div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
