<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';

// Student home: only this student's own items. Each block shows only when there is something to show.
const props = defineProps({ schoolName: String, data: Object });
const page = usePage();
function signOut() {
    router.post('/student/logout');
}
// My portfolio (SIS-34): add a work sample with a reflection. A teacher approves it later.
const portfolioForm = useForm({ title: '', reflection: '' });
function addPortfolio() {
    portfolioForm.post('/student/portfolio', { preserveScroll: true, onSuccess: () => portfolioForm.reset() });
}
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-xl space-y-4 p-4" :dir="page.props.dir">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="text-xs text-muted">{{ schoolName }}</div>
                    <h1 class="text-xl font-bold">{{ $t('sis_portal.hello', { name: data.student.preferredName || data.student.name }) }}</h1>
                    <div class="text-sm text-muted">{{ data.student.grade ?? '-' }} · {{ data.student.section ?? $t('sis_portal.class_info') }}</div>
                </div>
                <div class="flex flex-col items-end gap-1">
                    <Link href="/student/password" class="text-sm font-semibold text-brand-primary">{{ $t('accountSecurity.link') }}</Link>
                    <button type="button" class="btn-ghost text-sm" @click="signOut">{{ $t('sis_portal.sign_out') }}</button>
                </div>
            </div>

            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('sis_portal.today_classes') }} <span class="text-xs text-muted" dir="ltr">{{ data.today }}</span></h2>
                <ul v-if="data.timetable.length" class="divide-y divide-line text-sm">
                    <li v-for="(t, i) in data.timetable" :key="i" class="py-2">{{ t.title ?? t.name }} <span class="text-muted">{{ t.time ?? '' }}</span></li>
                </ul>
                <p v-else class="text-sm text-muted">{{ $t('sis_portal.no_timetable') }}</p>
            </section>

            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('sis_portal.grades') }}</h2>
                <ul v-if="data.grades.length" class="divide-y divide-line text-sm">
                    <li v-for="(g, i) in data.grades" :key="i" class="py-2">{{ g.subject }} <span class="font-medium">{{ g.result }}</span></li>
                </ul>
                <p v-else class="text-sm text-muted">{{ $t('sis_portal.no_grades') }}</p>
            </section>

            <section class="card space-y-3">
                <h2 class="font-semibold">{{ $t('sis_engagement.portfolio.title') }}</h2>
                <ul v-if="data.portfolio?.length" class="divide-y divide-line text-sm">
                    <li v-for="p in data.portfolio" :key="p.id" class="flex justify-between py-2">
                        <span>{{ p.title }}</span>
                        <span class="text-xs text-muted">{{ $t('sis_engagement.portfolio.status.' + p.status) }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted">{{ $t('sis_engagement.portfolio.empty') }}</p>
                <form class="space-y-2" @submit.prevent="addPortfolio">
                    <input v-model="portfolioForm.title" class="input w-full" required maxlength="160" :placeholder="$t('sis_engagement.portfolio.title_field')">
                    <textarea v-model="portfolioForm.reflection" class="input w-full" rows="2" maxlength="2000" :placeholder="$t('sis_engagement.portfolio.reflection')"></textarea>
                    <button class="btn-primary text-sm" type="submit" :disabled="portfolioForm.processing">{{ $t('sis_engagement.portfolio.add') }}</button>
                </form>
            </section>

            <section class="card space-y-2">
                <h2 class="font-semibold">{{ $t('sis_portal.attendance') }}</h2>
                <div v-if="data.attendance.total" class="flex gap-4 text-sm">
                    <div><span class="font-mono text-lg">{{ data.attendance.present }}</span> {{ $t('sis_portal.present') }}</div>
                    <div><span class="font-mono text-lg">{{ data.attendance.absent }}</span> {{ $t('sis_portal.absent') }}</div>
                </div>
                <p v-else class="text-sm text-muted">{{ $t('sis_portal.no_attendance') }}</p>
            </section>
        </main>
    </div>
</template>
