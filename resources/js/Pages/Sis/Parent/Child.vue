<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import SlotView from '../../../Components/Sis/SlotView.vue';

// One child on the parent portal. Sections come from the ParentSections slots (each shows only what it may).
const props = defineProps({ schoolName: String, student: Object, siblings: Array, sections: Array });
const page = usePage();
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <main class="mx-auto max-w-2xl space-y-4 p-4" :dir="page.props.dir">
            <Link href="/parent" class="text-sm text-brand-primary">← {{ $t('parentPages.back') }}</Link>
            <div>
                <div class="text-xs text-muted">{{ schoolName }}</div>
                <h1 class="text-xl font-bold">{{ student.name }}</h1>
                <div class="text-sm text-muted">
                    {{ student.grade ?? '-' }} · {{ student.section ?? '-' }} · <span dir="ltr">{{ student.dob ?? '' }}</span>
                </div>
            </div>

            <nav v-if="siblings.length" class="flex flex-wrap gap-2" :aria-label="$t('sis_parent.siblings')">
                <span class="text-sm text-muted">{{ $t('sis_parent.siblings') }}:</span>
                <Link v-for="s in siblings" :key="s.id" :href="`/parent/sis/children/${s.id}`" class="rounded-full bg-white px-3 py-1 text-sm text-brand-primary shadow-sm">
                    {{ s.name }}
                </Link>
            </nav>

            <template v-for="s in sections" :key="s.key">
                <SlotView kind="ParentSections" :component="s.component" :data="s.data" :student="student" />
            </template>
        </main>
    </div>
</template>
