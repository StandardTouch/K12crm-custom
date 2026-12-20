<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Shared-contact review. Two guardians share a phone or email across families. "Same person" adds one link to a child
// of the other family. "Different people" is remembered. No student or family is ever merged.
const props = defineProps({ pairs: Array, canEdit: Boolean });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');

function decide(pair) {
    return useForm({ guardian_id: pair.a.id, other_guardian_id: pair.b.id, student_id: '', direction: 'a_to_b' });
}

function link(pair, form) {
    // a_to_b: guardian a gets a link to a child of b's family. b_to_a: the reverse.
    const [guardian, other] = form.direction === 'a_to_b' ? [pair.a, pair.b] : [pair.b, pair.a];
    form.guardian_id = guardian.id;
    form.other_guardian_id = other.id;
    form.post(`${base.value}/families/duplicates/same`, { preserveScroll: true });
}

function different(pair) {
    const form = useForm({ guardian_id: pair.a.id, other_guardian_id: pair.b.id });
    form.post(`${base.value}/families/duplicates/different`, { preserveScroll: true });
}

const forms = computed(() => props.pairs.map((p) => decide(p)));
</script>

<template>
    <AppLayout>
        <Link :href="`${base}/students`" class="text-sm text-brand-primary underline">{{ $t('sis_students.back_to_list') }}</Link>
        <h1 class="text-2xl font-bold">{{ $t('sis_families.review_title') }}</h1>
        <p class="text-sm text-muted">{{ $t('sis_families.review_text') }}</p>

        <section v-for="(pair, i) in pairs" :key="pair.a.id + '-' + pair.b.id" class="card space-y-3">
            <div class="text-sm">
                <span class="badge">{{ pair.match === 'phone' ? $t('sis_families.match_phone') : $t('sis_families.match_email') }}</span>
            </div>
            <div class="grid gap-3 md:grid-cols-2">
                <div v-for="side in [pair.a, pair.b]" :key="side.id" class="rounded-lg border border-line p-3 text-sm">
                    <div class="font-medium">{{ side.name }} <span class="text-muted">· {{ side.family }}</span></div>
                    <div class="text-xs text-muted" dir="ltr">{{ side.phone ?? '' }} {{ side.email ?? '' }}</div>
                    <div class="mt-1 text-xs text-muted">{{ $t('sis_families.children') }}: {{ side.children.map((c) => c.name).join(', ') || '-' }}</div>
                </div>
            </div>
            <form v-if="canEdit" class="flex flex-wrap items-end gap-2" @submit.prevent="link(pair, forms[i])">
                <div>
                    <label class="label" :for="'dir-' + i">{{ $t('sis_families.link_direction') }}</label>
                    <select :id="'dir-' + i" v-model="forms[i].direction" class="input">
                        <option value="a_to_b">{{ pair.a.name }} → {{ pair.b.family }}</option>
                        <option value="b_to_a">{{ pair.b.name }} → {{ pair.a.family }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" :for="'child-' + i">{{ $t('sis_families.child_to_link') }}</label>
                    <select :id="'child-' + i" v-model="forms[i].student_id" class="input">
                        <option value="" disabled>{{ $t('sis_students.choose') }}</option>
                        <option v-for="c in (forms[i].direction === 'a_to_b' ? pair.b.children : pair.a.children)" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <button type="submit" class="btn-primary" :disabled="!forms[i].student_id">{{ $t('sis_families.same_person') }}</button>
                <button type="button" class="btn-ghost" @click="different(pair)">{{ $t('sis_families.different_people') }}</button>
            </form>
        </section>

        <p v-if="!pairs.length" class="card text-muted">{{ $t('sis_families.review_empty') }}</p>
    </AppLayout>
</template>
