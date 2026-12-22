import { usePage } from '@inertiajs/vue3';

// Intake years are stored as the starting year. A school may show them as "2027-2028".
// The isolate marks keep the two years in order inside Arabic text.
export function useYearLabel() {
    const page = usePage();

    return (year) => {
        if (!year || page.props.school?.yearFormat !== 'span') return year;

        return `\u2066${year}-${Number(year) + 1}\u2069`;
    };
}
