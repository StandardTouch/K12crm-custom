import { useI18n } from 'vue-i18n';

/**
 * Shows a stored value (status, source, stage) in the current language.
 * Stored values stay in English in the database; the label comes from lang/*/data.json.
 * Unknown values fall back to the stored text, so a school's own value still shows.
 */
export function useDataLabel() {
    const { t, te } = useI18n();
    return (group, value) => {
        const key = `data.${group}.${value}`;
        return te(key) ? t(key) : value;
    };
}
