<script setup>
import { Link } from '@inertiajs/vue3';

// A Laravel paginator object. Hidden when there is only one page.
defineProps({ page: Object });
</script>

<template>
    <nav v-if="page && page.last_page > 1" class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <span class="text-muted">{{ $t('common.pager', { page: page.current_page, pages: page.last_page, total: page.total }) }}</span>
        <div class="flex gap-2">
            <Link v-if="page.prev_page_url" :href="page.prev_page_url" preserve-state preserve-scroll class="btn-ghost inline-flex items-center gap-1">
                <span class="inline-block rtl:rotate-180" aria-hidden="true">&larr;</span>{{ $t('common.prev') }}
            </Link>
            <Link v-if="page.next_page_url" :href="page.next_page_url" preserve-state preserve-scroll class="btn-ghost inline-flex items-center gap-1">
                {{ $t('common.next') }}<span class="inline-block rtl:rotate-180" aria-hidden="true">&rarr;</span>
            </Link>
        </div>
    </nav>
</template>
