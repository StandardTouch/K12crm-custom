<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

// Type-ahead picker. Selected items are chips; the server only returns records the user may see.
const props = defineProps({
    endpoint: { type: String, required: true },
    modelValue: { type: [Array, Number, String], default: null },
    multiple: Boolean,
    placeholder: { type: String, default: 'sis_lookup.search' },
});
const emit = defineEmits(['update:modelValue']);
const page = usePage();
const url = computed(() => (page.props.schoolBase ?? '') + '/sis' + props.endpoint);

const q = ref('');
const results = ref([]);
const selected = ref([]);
const open = ref(false);
const loading = ref(false);
const active = ref(0);
let timer = null;

const ids = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : props.modelValue ? [props.modelValue] : []));

async function resolve() {
    const missing = ids.value.filter((id) => !selected.value.some((s) => s.id === Number(id)));
    selected.value = selected.value.filter((s) => ids.value.map(Number).includes(s.id));
    if (!missing.length) return;
    const { data } = await window.axios.get(url.value, { params: { ids: missing } });
    selected.value = [...selected.value, ...data.filter((d) => !selected.value.some((s) => s.id === d.id))];
}
onMounted(resolve);
watch(() => JSON.stringify(ids.value), resolve);
onBeforeUnmount(() => clearTimeout(timer));

function search() {
    clearTimeout(timer);
    open.value = q.value.trim().length >= 2;
    if (!open.value) return;
    loading.value = true;
    timer = setTimeout(async () => {
        try {
            const { data } = await window.axios.get(url.value, { params: { q: q.value.trim() } });
            results.value = data;
            active.value = 0;
        } finally {
            loading.value = false;
        }
    }, 300);
}
function pick(item) {
    if (!item) return;
    if (props.multiple) {
        if (!selected.value.some((s) => s.id === item.id)) selected.value.push(item);
        emit('update:modelValue', selected.value.map((s) => s.id));
    } else {
        selected.value = [item];
        emit('update:modelValue', item.id);
    }
    q.value = '';
    open.value = false;
}
function remove(item) {
    selected.value = selected.value.filter((s) => s.id !== item.id);
    emit('update:modelValue', props.multiple ? selected.value.map((s) => s.id) : '');
}
function move(step) {
    if (!results.value.length) return;
    active.value = (active.value + step + results.value.length) % results.value.length;
}
</script>

<template>
    <div class="relative space-y-1">
        <ul v-if="selected.length" class="flex flex-wrap gap-1">
            <li v-for="s in selected" :key="s.id" class="flex items-center gap-1 rounded-full border border-line px-2 py-1 text-xs">
                {{ s.name }}
                <button type="button" class="ms-1" :aria-label="$t('sis_lookup.remove')" @click="remove(s)">&times;</button>
            </li>
        </ul>
        <input v-model="q" class="input w-full text-start" type="search" :placeholder="$t(placeholder)" :aria-label="$t(placeholder)"
            @input="search" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="open && pick(results[active])" @keydown.esc="open = false" />
        <ul v-if="open" class="absolute start-0 z-10 max-h-56 w-full overflow-y-auto rounded-lg border border-line bg-white text-sm shadow">
            <li v-if="loading" class="px-3 py-2 text-muted">{{ $t('sis_lookup.loading') }}</li>
            <li v-else-if="!results.length" class="px-3 py-2 text-muted">{{ $t('sis_lookup.no_matches') }}</li>
            <template v-else>
                <li v-for="(r, i) in results" :key="r.id">
                    <button type="button" class="block w-full px-3 py-2 text-start" :class="i === active ? 'bg-brand-primary/10' : ''" @click="pick(r)">
                        {{ r.name }} <span v-if="r.studentNo" class="text-xs text-muted" dir="ltr">{{ r.studentNo }}</span>
                    </button>
                </li>
            </template>
        </ul>
    </div>
</template>
