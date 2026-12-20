<script setup>
import { router } from '@inertiajs/vue3';

const props = defineProps({ data: Object, student: Object });

function choose(w, courseId) {
    router.post('/parent/sis/progression/choices', { student_id: props.data.studentId, window_id: w.id, course_id: courseId }, { preserveScroll: true });
}
function stateFor(w, courseId) {
    return w.picked.find((p) => p.courseId === courseId)?.status ?? null;
}
</script>

<template>
    <section class="space-y-3 rounded-lg border border-line bg-white p-4">
        <h2 class="font-semibold">{{ $t('sis_progression.tab_choices') }}</h2>
        <div v-for="w in data?.windows ?? []" :key="w.id" class="space-y-2">
            <p class="text-sm">{{ w.name }} · {{ $t('sis_progression.choose_by') }} <span dir="ltr">{{ w.closesOn }}</span></p>
            <ul class="space-y-1 text-sm">
                <li v-for="o in w.options" :key="o.courseId" class="flex flex-wrap items-center gap-2">
                    <span>{{ o.name }}</span>
                    <span v-if="stateFor(w, o.courseId)" class="text-muted">{{ $t('sis_progression.choice_status.' + stateFor(w, o.courseId)) }}</span>
                    <button v-else class="btn-secondary" type="button" @click="choose(w, o.courseId)">{{ o.full ? $t('sis_progression.join_waitlist') : $t('sis_progression.choose') }}</button>
                </li>
            </ul>
        </div>
    </section>
</template>
