<script setup>
import { computed, ref, watch } from 'vue';
import Wizard from './Wizard.vue';
import FieldInput from './FieldInput.vue';

// Renders a form schema as a wizard (used by the builder preview). Optional steps can be skipped.
const props = defineProps({ steps: { type: Array, required: true } });
const answers = ref({});
const wizardSteps = computed(() => props.steps.map((s) => ({ id: s.id, title: s.title, optional: !!s.optional })));
</script>

<template>
    <Wizard :steps="wizardSteps" :finish-label="$t('fields.submit')">
        <template #default="{ index }">
            <div class="space-y-4">
                <h3 class="text-lg font-semibold">{{ steps[index]?.title }}</h3>
                <FieldInput v-for="field in steps[index]?.fields ?? []" :key="field.key" :field="field" :answers="answers" />
            </div>
        </template>
    </Wizard>
</template>
