<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

// Country code picker plus number. "intl" means the parent types + and the full number.
const props = defineProps({ modelValue: String, country: String, countries: Array, id: String });
defineEmits(['update:modelValue', 'update:country']);
const { t } = useI18n();
const placeholder = computed(() => {
    const c = (props.countries ?? []).find((x) => x.code === props.country);
    return c ? t('country_pack.phone.example', { example: c.example }) : '+';
});
</script>

<template>
    <div class="flex gap-2">
        <select class="input w-36" :value="country" :aria-label="t('country_pack.phone.country')" @change="$emit('update:country', $event.target.value)">
            <option v-for="c in countries" :key="c.code" :value="c.code">{{ t('countries.' + c.code) }} +{{ c.dial }}</option>
            <option value="intl">{{ t('country_pack.phone.other') }}</option>
        </select>
        <input :id="id" type="tel" dir="ltr" class="input flex-1" :value="modelValue" :placeholder="placeholder" @input="$emit('update:modelValue', $event.target.value)" />
    </div>
</template>
