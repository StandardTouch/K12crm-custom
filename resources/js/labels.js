import { useI18n } from 'vue-i18n';

/** Arabic text stored next to the English one in form schemas and rubrics. Display only. */
export function useLocalized() {
    const { locale } = useI18n();
    const pick = (ar, en) => (locale.value === 'ar' && typeof ar === 'string' && ar.trim() !== '' ? ar : en);

    return {
        text: (obj, field) => pick(obj?.[field + '_ar'], obj?.[field]),
        option: (def, i) => pick(def?.options_ar?.[i], def?.options?.[i]),
    };
}

/**
 * Shows a stored value (status, source, stage) in the current language.
 * Stored values stay in English in the database; the label comes from the data.json file of each language.
 * Unknown values fall back to the stored text, so a school's own value still shows.
 */
export function useDataLabel() {
    const { t, te } = useI18n();
    return (group, value) => {
        const key = `data.${group}.${value}`;
        return te(key) ? t(key) : value;
    };
}
