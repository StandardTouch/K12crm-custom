<script setup>
import { useI18n } from 'vue-i18n';
import { COUNTRY_CODES, countryName } from '../countryCodes';
import { useLocalized } from '../labels';

const { locale } = useI18n();
const { text, option } = useLocalized();
// One form field. Used by the parent wizard and the builder preview, so both render the same way.
const props = defineProps({ field: Object, answers: Object });

function visible() {
    const c = props.field.condition;
    if (!c) return true;
    return String(props.answers[c.key] ?? '') === String(c.equals);
}
</script>

<template>
    <div v-if="visible()">
        <label class="label" :for="field.key">
            {{ text(field, 'label') }}<span v-if="field.required" class="text-brand-danger"> *</span>
            <span v-if="field.sensitive" class="ms-1 normal-case text-muted">({{ $t('fields.private') }})</span>
        </label>
        <textarea v-if="field.type === 'textarea'" :id="field.key" v-model="answers[field.key]" class="input" rows="3" />
        <select v-else-if="field.type === 'select'" :id="field.key" v-model="answers[field.key]" class="input">
            <option value="">—</option>
            <option v-for="(o, i) in field.options ?? []" :key="o" :value="o">{{ option(field, i) }}</option>
        </select>
        <div v-else-if="field.type === 'radio'" class="flex flex-wrap gap-4">
            <label v-for="(o, i) in field.options ?? []" :key="o" class="flex items-center gap-2 text-sm">
                <input v-model="answers[field.key]" type="radio" :name="field.key" :value="o" /> {{ option(field, i) }}
            </label>
        </div>
        <label v-else-if="field.type === 'checkbox'" class="flex items-center gap-2 text-sm">
            <input v-model="answers[field.key]" type="checkbox" /> {{ text(field, 'label') }}
        </label>
        <select v-else-if="field.type === 'country'" :id="field.key" v-model="answers[field.key]" class="input">
            <option value="">—</option>
            <option v-for="c in COUNTRY_CODES" :key="c" :value="c">{{ countryName(c, locale) }}</option>
        </select>
        <input
            v-else
            :id="field.key"
            v-model="answers[field.key]"
            :type="field.type === 'phone' ? 'tel' : field.type === 'file' ? 'file' : field.type"
            class="input"
        />
    </div>
</template>
