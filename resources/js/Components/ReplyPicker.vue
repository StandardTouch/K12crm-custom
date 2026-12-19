<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';

// A composer box. Typing "/" then letters opens saved replies that match. Picking one fills in its text.
const props = defineProps({
    modelValue: { type: String, default: '' },
    familyId: { type: Number, default: null },
    rows: { type: Number, default: 2 },
    required: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const text = computed({ get: () => props.modelValue ?? '', set: (v) => emit('update:modelValue', v) });
const lang = ref('en');
const items = ref([]);
const open = ref(false);
const slashAt = ref(-1);
const cursor = ref(0);
const field = ref(null);
let timer = null;
let lastQuery = '';

function onInput(event) {
    text.value = event.target.value;
    cursor.value = event.target.selectionStart;
    const match = text.value.slice(0, cursor.value).match(/(^|\s)\/([a-z0-9-]*)$/i);
    if (!match) {
        open.value = false;
        return;
    }
    slashAt.value = cursor.value - match[2].length - 1;
    search(match[2]);
}

function search(q) {
    lastQuery = q;
    clearTimeout(timer);
    timer = setTimeout(async () => {
        const { data } = await axios.get('/saved-replies/search', {
            params: { q, lang: lang.value, family_id: props.familyId ?? undefined },
        });
        if (q !== lastQuery) return;
        items.value = data.items;
        open.value = data.items.length > 0;
    }, 150);
}

function pick(item) {
    const before = text.value.slice(0, slashAt.value);
    const after = text.value.slice(cursor.value);
    text.value = before + item.body + after;
    open.value = false;
    field.value?.focus();
}

function changeLang(value) {
    lang.value = value;
    if (open.value) search(lastQuery);
}
</script>

<template>
    <div class="relative">
        <div class="mb-1 flex items-center justify-end gap-2 text-xs text-muted">
            <span>{{ $t('replies.language') }}</span>
            <select :value="lang" class="rounded border border-line bg-white px-1 py-0.5" @change="changeLang($event.target.value)">
                <option value="en">EN</option>
                <option value="ar">AR</option>
            </select>
        </div>
        <textarea
            ref="field"
            :value="text"
            :rows="rows"
            :required="required"
            class="input"
            :placeholder="$t('replies.hint')"
            @input="onInput"
            @keydown.esc="open = false"
            @click="cursor = $event.target.selectionStart"
        ></textarea>
        <ul v-if="open" class="absolute bottom-full z-10 mb-1 max-h-64 w-full overflow-y-auto rounded-xl border border-line bg-white shadow-lg">
            <li v-for="item in items" :key="item.id">
                <button type="button" class="block w-full px-3 py-2 text-start text-sm hover:bg-canvas" @mousedown.prevent="pick(item)">
                    <div class="font-semibold">
                        <span v-if="item.shortcut" class="text-brand-primary">/{{ item.shortcut }}</span> {{ item.title }}
                        <span v-if="item.scope === 'personal'" class="ms-1 text-xs text-muted">{{ $t('replies.personal') }}</span>
                    </div>
                    <div class="line-clamp-2 whitespace-pre-line text-xs text-muted">{{ item.body }}</div>
                </button>
            </li>
        </ul>
    </div>
</template>
