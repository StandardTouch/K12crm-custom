<script setup>
import { computed, ref } from 'vue';

// Generic wizard. Each step: { id, title, optional }. Optional steps show a Skip button.
// Use the default slot with the current step. Emits 'finish' on the last step.
const props = defineProps({ steps: { type: Array, required: true }, finishLabel: { type: String, default: '' }, clickable: { type: Boolean, default: false }, startIndex: { type: Number, default: 0 } });
const emit = defineEmits(['finish', 'step', 'skip']);
const index = ref(props.startIndex);
const skipped = ref([]);
const current = computed(() => props.steps[index.value]);
const isLast = computed(() => index.value === props.steps.length - 1);

function next() {
    if (isLast.value) {
        emit('finish', { skipped: skipped.value });
        return;
    }
    index.value++;
    emit('step', index.value);
}
function back() {
    if (index.value > 0) index.value--;
}
function skip() {
    skipped.value.push(current.value.id);
    emit('skip', current.value.id);
    next();
}
function go(i) {
    index.value = i;
    emit('step', i);
}
defineExpose({ index, next, back });
</script>

<template>
    <div class="space-y-4">
        <ol class="flex flex-wrap gap-2 text-xs">
            <li
                v-for="(s, i) in steps"
                :key="s.id"
                class="rounded-full px-3 py-1 font-semibold"
                :class="i === index ? 'bg-brand-primary text-white' : i < index ? 'bg-brand-primary/15 text-brand-primary' : 'bg-canvas text-muted'"
            >
                <component :is="clickable ? 'button' : 'span'" :type="clickable ? 'button' : undefined" @click="clickable && go(i)">
                    {{ i + 1 }}. {{ s.title }}<span v-if="s.optional" class="ms-1 opacity-70">({{ $t('common.optional') }})</span>
                </component>
            </li>
        </ol>

        <div class="card">
            <slot :step="current" :index="index" />
            <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
                <button class="btn-ghost" :disabled="index === 0" @click="back">{{ $t('common.back') }}</button>
                <div class="flex gap-2">
                    <button v-if="current?.optional" class="btn-ghost" @click="skip">{{ $t('common.skip') }}</button>
                    <button class="btn-primary" @click="next">{{ isLast ? (finishLabel || $t('common.finish')) : $t('common.next') }}</button>
                </div>
            </div>
        </div>
    </div>
</template>
