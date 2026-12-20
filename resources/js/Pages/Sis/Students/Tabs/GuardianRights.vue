<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// One guardian's rights for one child. Used inside FamilyTab (not a slot itself).
const props = defineProps({ guardian: Object, studentId: Number, canEdit: Boolean });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const form = useForm({
    relationship: props.guardian.relationship ?? 'Parent',
    can_view: props.guardian.can_view,
    can_pickup: props.guardian.can_pickup,
    is_emergency: props.guardian.is_emergency,
    receives_reports: props.guardian.receives_reports,
    restricted: props.guardian.restricted,
    restricted_reason: props.guardian.restricted_reason ?? '',
    priority: props.guardian.priority ?? 1,
});

function save() {
    form.post(`${base.value}/students/${props.studentId}/guardians/${props.guardian.id}/rights`, { preserveScroll: true });
}
</script>

<template>
    <form class="space-y-2 rounded-lg border border-line p-3" @submit.prevent="save">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <div class="font-medium">{{ guardian.name }}</div>
                <div class="text-xs text-muted" dir="ltr">{{ guardian.phone ?? '' }} {{ guardian.email ?? '' }}</div>
            </div>
            <span v-if="!guardian.linked" class="text-xs text-muted">{{ $t('sis_families.not_linked_yet') }}</span>
        </div>
        <div class="grid gap-2 sm:grid-cols-3">
            <label class="flex items-center gap-2 text-sm"><input v-model="form.can_view" type="checkbox" :disabled="!canEdit" /> {{ $t('sis_families.can_view') }}</label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.can_pickup" type="checkbox" :disabled="!canEdit" /> {{ $t('sis_families.can_pickup') }}</label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_emergency" type="checkbox" :disabled="!canEdit" /> {{ $t('sis_families.is_emergency') }}</label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.receives_reports" type="checkbox" :disabled="!canEdit" /> {{ $t('sis_families.receives_reports') }}</label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.restricted" type="checkbox" :disabled="!canEdit" /> {{ $t('sis_families.restricted') }}</label>
            <div>
                <label class="label" :for="'prio-' + guardian.id">{{ $t('sis_families.priority') }}</label>
                <input :id="'prio-' + guardian.id" v-model="form.priority" type="number" min="1" max="9" class="input w-24" :disabled="!canEdit" />
            </div>
        </div>
        <div v-if="canEdit && form.restricted">
            <label class="label" :for="'reason-' + guardian.id">{{ $t('sis_families.restricted_reason') }}</label>
            <input :id="'reason-' + guardian.id" v-model="form.restricted_reason" class="input" maxlength="200" />
            <div v-if="form.errors.restricted_reason" class="text-sm text-brand-danger">{{ form.errors.restricted_reason }}</div>
        </div>
        <div v-if="canEdit" class="flex items-center gap-2">
            <button type="submit" class="btn-primary" :disabled="form.processing">{{ $t('sis_families.save_rights') }}</button>
            <span v-if="form.recentlySuccessful" class="text-sm text-muted">{{ $t('sis_students.saved') }}</span>
        </div>
    </form>
</template>
