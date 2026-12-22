<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

defineOptions({ inheritAttrs: false });

const props = defineProps({ modelValue: [String, Number], positive: Boolean });
const emit = defineEmits(['update:modelValue']);

const page = usePage();
const code = computed(() => String(page.props.school?.currency || '').toUpperCase());
const decimals = computed(() => Number(page.props.school?.decimals ?? 2));
const step = computed(() => (1 / 10 ** decimals.value).toFixed(decimals.value));
const min = computed(() => (props.positive ? step.value : '0'));
</script>

<template>
    <div class="relative">
        <input
            v-bind="$attrs"
            :value="modelValue"
            type="number"
            inputmode="decimal"
            :step="step"
            :min="min"
            class="input pe-12"
            @input="emit('update:modelValue', $event.target.value)"
        />
        <span class="pointer-events-none absolute inset-y-0 end-3 flex items-center text-xs text-muted">{{ code }}</span>
    </div>
</template>
