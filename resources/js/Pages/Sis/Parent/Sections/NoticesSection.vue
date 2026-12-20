<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ data: Object, student: Object });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/parent/sis');
const open = ref(null);

function expand(n) {
    open.value = open.value === n.id ? null : n.id;
    if (!n.isRead) router.post(`${base.value}${n.readPath}`, {}, { preserveScroll: true });
}
</script>

<template>
    <section class="card space-y-2">
        <h2 class="font-semibold">
            {{ $t('sis_notices.section_title') }}
            <span v-if="data.unread" class="ms-2 rounded-full bg-brand-accent px-2 py-0.5 text-xs text-white">{{ $t('sis_notices.new_count', { count: data.unread }) }}</span>
        </h2>
        <ul class="divide-y divide-line">
            <li v-for="n in data.notices" :key="n.id" class="py-2">
                <button type="button" class="flex w-full items-start justify-between gap-2 text-start" :aria-expanded="open === n.id" @click="expand(n)">
                    <span class="font-medium">
                        <span v-if="!n.isRead" class="me-1 inline-block h-2 w-2 rounded-full bg-brand-accent align-middle" :aria-label="$t('sis_notices.unread')"></span>
                        {{ n.title }}
                    </span>
                    <span class="text-xs text-muted" dir="ltr">{{ n.postedAt }}</span>
                </button>
                <div v-if="open === n.id" class="mt-2 space-y-2 text-sm">
                    <p class="whitespace-pre-line">{{ n.body }}</p>
                    <p v-if="n.bodyAr" dir="rtl" lang="ar" class="whitespace-pre-line">{{ n.bodyAr }}</p>
                </div>
            </li>
            <li v-if="!data.notices.length" class="py-2 text-sm text-muted">{{ $t('sis_notices.parent_none') }}</li>
        </ul>
    </section>
</template>
