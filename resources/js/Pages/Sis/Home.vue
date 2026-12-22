<script setup>
import { computed } from 'vue';
import { usePage, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../Components/AppLayout.vue';
import SlotView from '../../Components/Sis/SlotView.vue';

const props = defineProps({ year: Object, userName: String, widgets: { type: Array, default: () => [] } });
const page = usePage();
const { t } = useI18n();

// Tiles come from the nav prop, so they only show what this user can open. Home itself is left out.
const tiles = computed(() => (page.props.sis?.nav ?? []).filter((item) => !item.href.endsWith('/sis')));
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('sis_home.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('sis_home.greeting', { name: userName ?? '' }) }}</p>
        </div>

        <div class="card">
            <div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $t('sis_home.year') }}</div>
            <div v-if="year" class="mt-1 text-lg font-semibold">
                {{ year.name }}
                <span class="text-sm font-normal text-muted">{{ year.starts_on }} {{ $t('ui.common.to') }} {{ year.ends_on }}</span>
            </div>
            <p v-else class="mt-1 text-sm text-muted">{{ $t('sis_home.no_year') }}</p>
        </div>

        <div v-if="widgets.length" class="grid gap-3 md:grid-cols-2">
            <SlotView v-for="w in widgets" :key="w.key" kind="HomeWidgets" :component="w.component" :data="w.data" />
        </div>

        <div>
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">{{ $t('sis_home.pages') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Link v-for="item in tiles" :key="item.href" :href="item.href" class="card flex items-center justify-between hover:shadow-md">
                    <span class="font-semibold">{{ t(item.label) }}</span>
                    <span class="text-sm text-brand-primary">{{ $t('sis_home.open') }}</span>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
