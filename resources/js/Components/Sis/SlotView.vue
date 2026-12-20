<script setup>
// Renders a slot component found by name. kind: 'StudentTabs' | 'HomeWidgets' | 'ParentSections'.
import { computed } from 'vue';

const tabs = import.meta.glob('../../Pages/Sis/Students/Tabs/*.vue', { eager: true });
const widgets = import.meta.glob('../../Pages/Sis/Home/Widgets/*.vue', { eager: true });
const sections = import.meta.glob('../../Pages/Sis/Parent/Sections/*.vue', { eager: true });
const folders = {
    StudentTabs: [tabs, '../../Pages/Sis/Students/Tabs/'],
    HomeWidgets: [widgets, '../../Pages/Sis/Home/Widgets/'],
    ParentSections: [sections, '../../Pages/Sis/Parent/Sections/'],
};

const props = defineProps({ kind: String, component: String, data: Object, student: Object });
const resolved = computed(() => {
    const [mods, prefix] = folders[props.kind] ?? [{}, ''];
    return mods[`${prefix}${props.component}.vue`]?.default ?? null;
});
</script>

<template>
    <component :is="resolved" v-if="resolved" :data="data" :student="student" />
</template>
