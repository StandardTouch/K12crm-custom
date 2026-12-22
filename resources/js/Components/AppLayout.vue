<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import DevPanel from './DevPanel.vue';
import AiAssistant from './AiAssistant.vue';

const page = usePage();
const { t, locale } = useI18n();
const can = computed(() => page.props.auth?.can ?? {});
const school = computed(() => page.props.school);
const pageTitle = computed(() => (school.value && !platformMode.value ? (school.value.isDemo ? `${school.value.name} · ${t('common.demo')}` : school.value.name) : ''));
const dir = computed(() => page.props.dir);
const showAi = ref(false);
const showThemes = ref(false);
const showMenu = ref(false);
const logoUrl = computed(() => (school.value?.logo ? school.value.logo : null));
const crmOn = computed(() => school.value?.crmEnabled !== false);
const sisNav = computed(() => (page.props.sis?.enabled ? page.props.sis?.nav ?? [] : []));
const sisGroups = computed(() => ['daily', 'students', 'care', 'reports', 'setup']
    .map((g) => ({ key: g, items: sisNav.value.filter((i) => (i.group ?? 'daily') === g) }))
    .filter((g) => g.items.length));
const isSuperAdmin = computed(() => !!page.props.auth?.user?.is_super_admin);
// Only one SIS entry is highlighted: the longest href that the current page sits under (so /sis is not lit on /sis/setup).
const activeSisHref = computed(() => {
    const hits = sisNav.value.map((i) => i.href).filter((h) => page.url === h || page.url.startsWith(h + '/') || page.url.startsWith(h + '?'));
    return hits.sort((a, b) => b.length - a.length)[0] ?? null;
});

const themeVars = computed(() => {
    const c = school.value?.themeColors ?? {};
    return {
        '--brand-primary': c['brand-primary'] ?? '#8E3A9D',
        '--brand-accent': c['brand-accent'] ?? '#FDB913',
        '--brand-danger': c['brand-danger'] ?? '#E0287D',
        '--brand-info': c['brand-info'] ?? '#5BC5E8',
    };
});

const base = computed(() => page.props.schoolBase ?? '');
// The super admin sees the platform menu until they enter a school, and on every platform page.
const platformMode = computed(() => isSuperAdmin.value && (!page.props.support || /^\/platform(\/|\?|$)/.test(page.url)));
const platformNav = computed(() => [
    { href: '/platform', label: t('platformHome.nav'), exact: true },
    { href: '/platform/groups', label: t('platformHome.groups') },
    { href: '/platform/schools', label: t('platformHome.schools') },
    { href: '/platform/integrations', label: t('platformHome.integrations') },
    { href: '/platform/email', label: t('platformHome.email') },
    { href: '/platform/audit', label: t('platformHome.audit') },
    { href: '/security', label: t('platformHome.security') },
]);
const schoolNav = computed(() => [
    { href: base.value + '/', label: t('nav.home'), show: true },
    { href: base.value + '/group', label: t('nav.group'), show: can.value['group.view'] },
    { href: base.value + '/inquiries', label: t('nav.inquiries'), show: can.value['inquiries.view'] },
    { href: base.value + '/pipeline', label: t('nav.pipeline'), show: can.value['applications.view'] },
    { href: base.value + '/applications', label: t('nav.applications'), show: can.value['applications.view'] },
    { href: base.value + '/reviews/mine', label: t('nav.myReviews'), show: can.value['reviews.create'] },
    { href: base.value + '/approvals', label: t('nav.approvals'), show: can.value['offers.approve'] || can.value['applications.approve'] },
    { href: base.value + '/forms', label: t('nav.forms'), show: can.value['forms.view'] },
    { href: base.value + '/seats', label: t('nav.seats'), show: can.value['seats.view'] },
    { href: base.value + '/calendar', label: t('nav.calendar'), show: can.value['calendar.view'] },
    { href: base.value + '/inbox', label: t('nav.inbox'), show: can.value['inbox.view'] },
    { href: base.value + '/finance', label: t('nav.finance'), show: can.value['invoices.view'] },
    { href: base.value + '/reports', label: t('nav.reports'), show: can.value['reports.view'] },
    { href: base.value + '/marketing', label: t('nav.marketing'), show: can.value['marketing.view'] },
    { href: base.value + '/automation', label: t('nav.automation'), show: can.value['automation.view'] },
    { href: base.value + '/reenrolment', label: t('nav.reenrolment'), show: can.value['reenrolment.view'] },
    { href: base.value + '/support', label: t('nav.support'), show: can.value['tickets.view'] },
    { href: base.value + '/alumni', label: t('nav.alumni'), show: can.value['alumni.view'] },
    { href: base.value + '/settings', label: t('nav.settings'), show: can.value['settings.view'], always: true },
].filter((i) => i.show && (crmOn.value || i.always)));
const nav = computed(() => (platformMode.value ? platformNav.value : schoolNav.value));

function switchSchool(e) {
    // The super admin picks any school, which enters it in support mode. Everyone else switches between their own schools.
    if (!e.target.value) return;
    if (isSuperAdmin.value) {
        const reason = window.prompt(t('platform.supportReasonPrompt'));
        if (!reason || reason.trim().length < 5) {
            e.target.value = school.value?.id ?? '';
            return;
        }
        router.post(`/platform/schools/${e.target.value}/enter`, { reason: reason.trim() });
        return;
    }
    router.post(`/switch-school/${e.target.value}`);
}
function setLocale() {
    // Reload so the document direction and the translations both switch.
    router.post(`/locale/${locale.value === 'en' ? 'ar' : 'en'}`, {}, { onSuccess: () => window.location.reload() });
}
function logout() {
    router.post('/logout');
}
function exitSupport() {
    router.post('/platform/exit');
}
const isActive = (href) => (href.endsWith('/') || href === '/platform' ? page.url === href : page.url.startsWith(href));
</script>

<template>
    <div :dir="dir" :style="themeVars" class="min-h-screen lg:flex">
        <Head :title="pageTitle" />
        <aside class="w-full bg-sidebar text-white lg:sticky lg:top-0 lg:h-screen lg:w-60 lg:shrink-0 lg:overflow-y-auto">
            <div class="flex items-center gap-3 px-5 py-4">
                <img v-if="logoUrl && !platformMode" :src="logoUrl" alt="" class="h-10 w-auto rounded bg-white/90 p-0.5" />
                <div class="min-w-0">
                    <div class="truncate text-sm font-bold">{{ platformMode ? t('platformHome.brand') : school?.name }}</div>
                    <div class="truncate text-xs text-white/60">{{ platformMode ? t('platformHome.brandLine') : school?.tagline }}</div>
                </div>
            </div>
            <nav class="flex gap-1 overflow-x-auto px-3 pb-3 lg:flex-col lg:overflow-visible">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="whitespace-nowrap rounded-lg px-3 py-2 text-sm"
                    :class="isActive(item.href) ? 'bg-white/15 font-semibold text-white shadow-inner' : 'text-white/75 hover:bg-white/10'"
                >
                    {{ item.label }}
                </Link>
                <template v-if="sisNav.length && !platformMode">
                    <div class="whitespace-nowrap px-3 pt-3 text-xs font-semibold uppercase tracking-wide text-white/50 lg:pt-4">{{ t('sis_nav.section') }}</div>
                    <template v-for="g in sisGroups" :key="g.key">
                        <div class="whitespace-nowrap px-3 pt-2 text-[11px] font-medium text-white/40">{{ t('sis_nav.groups.' + g.key) }}</div>
                        <Link
                            v-for="item in g.items"
                            :key="item.href"
                            :href="item.href"
                            class="whitespace-nowrap rounded-lg px-3 py-2 text-sm"
                            :class="item.href === activeSisHref ? 'bg-white/15 font-semibold text-white shadow-inner' : 'text-white/75 hover:bg-white/10'"
                        >
                            {{ t(item.label) }}
                        </Link>
                    </template>
                </template>
            </nav>
            <div class="mt-auto hidden px-5 py-4 text-xs text-white/50 lg:block">{{ $t('common.poweredBy') }}</div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 border-b border-line bg-white/95 px-4 py-3 backdrop-blur">
                <div class="flex min-w-0 items-center gap-2">
                    <select v-if="!platformMode && (page.props.schools?.length > 1 || isSuperAdmin)" class="input w-auto min-w-0 max-w-[12rem] lg:max-w-none" :value="school?.id ?? ''" @change="switchSchool">
                        <option v-if="!school" value="">{{ t('platform.chooseSchool') }}</option>
                        <option v-for="s in page.props.schools" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                    <span v-if="school?.isDemo && !platformMode" class="badge bg-brand-accent/30 text-ink">{{ $t('common.demo') }}</span>
                </div>
                <div class="ms-auto flex flex-wrap items-center gap-2">
                    <Link v-if="!platformMode" href="/notifications" class="btn-ghost">{{ t('alerts.bell') }}<span v-if="page.props.alerts?.unread" class="ms-1 badge bg-brand-accent/30 text-ink">{{ page.props.alerts.unread }}</span></Link>
                    <Link v-if="isSuperAdmin && !platformMode" href="/platform" class="btn-ghost">{{ t('sis_platform.link') }}</Link>
                    <button class="btn-ghost" :aria-expanded="showMenu" @click="showMenu = !showMenu">{{ t('platform.menu') }}</button>
                </div>
                <div v-if="showMenu" class="card absolute end-4 top-16 z-30 w-72 space-y-2 p-3">
                    <button v-if="school && !platformMode" class="btn-ghost w-full justify-start" @click="showMenu = false; showThemes = true">{{ $t('common.themes') }}</button>
                    <button v-if="school && !platformMode" class="btn-accent w-full" @click="showMenu = false; showAi = true">{{ $t('common.aiAssistant') }}</button>
                    <button class="btn-ghost w-full justify-start" @click="showMenu = false; setLocale()">{{ $t('common.language') }}</button>
                    <span v-if="page.props.auth?.user || page.props.auth?.guardian" class="block px-1 text-sm text-muted">{{ page.props.auth?.user?.name ?? page.props.auth?.guardian?.name }}</span>
                    <Link v-if="page.props.auth?.user" :href="(platformMode ? '' : base || '') + '/security'" class="btn-ghost block w-full">{{ $t('accountSecurity.link') }}</Link>
                    <button v-if="page.props.auth?.user" class="btn-ghost w-full justify-start" @click="logout">{{ $t('common.logout') }}</button>
                </div>
                <div v-if="showThemes && school" class="card absolute end-4 top-16 z-30 w-72">
                    <ThemePicker />
                </div>
            </header>

            <div v-if="page.props.support" class="flex flex-wrap items-center justify-between gap-2 bg-brand-accent/40 px-4 py-2 text-sm">
                <span>{{ $t('platform.supportBanner', { school: page.props.support.school }) }}</span>
                <button class="btn-ghost" @click="exitSupport">{{ $t('platform.exit') }}</button>
            </div>

            <main class="mx-auto max-w-7xl space-y-4 p-4 lg:p-6">
                <div v-if="page.props.flash?.success" class="rounded-lg border border-brand-primary/30 bg-white px-4 py-3 text-sm font-medium text-brand-primary">
                    {{ page.props.flash.success }}
                </div>
                <div v-if="page.props.flash?.warning" class="rounded-lg border border-brand-accent bg-brand-accent/20 px-4 py-3 text-sm text-ink" role="alert">
                    {{ page.props.flash.warning }}
                </div>
                <div v-if="page.props.flash?.error" class="rounded-lg bg-brand-danger/10 px-4 py-3 text-sm text-brand-danger">
                    {{ page.props.flash.error }}
                </div>
                <slot />
            </main>

            <footer class="border-t border-line px-4 py-3 text-center text-xs text-muted">{{ $t('common.poweredBy') }}</footer>
        </div>

        <DevPanel v-if="page.props.school?.isDemo && page.props.auth?.user && !platformMode" />
        <AiAssistant v-if="showAi" :open="showAi" @close="showAi = false" />
    </div>
</template>
