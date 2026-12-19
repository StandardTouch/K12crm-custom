<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { useForm, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps({ lists: Array, canEdit: Boolean });

// One form per list, so saving one list does not touch the others.
const forms = reactive(Object.fromEntries(props.lists.map((l) => [l.key, useForm({ items: l.items.map((it) => ({ ...it, existing: true })) })])));

function addRow(list) {
    forms[list.key].items.push({ key: '', label_en: '', label_ar: '', is_active: true });
}
function removeRow(list, i) {
    forms[list.key].items.splice(i, 1);
}
function save(list) {
    const form = forms[list.key];
    form.transform((data) => ({
        items: data.items.map(({ existing, ...it }) => ({ ...it, key: (it.key || '').trim().toLowerCase().replace(/\s+/g, '_') })),
    })).post(`/settings/lists/${list.key}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-2xl font-bold">{{ $t('lists.title') }}</h1>
                <p class="text-sm text-muted">{{ $t('lists.intro') }}</p>
            </div>
            <Link href="/settings" class="btn-ghost">{{ $t('lists.back') }}</Link>
        </div>

        <div v-for="list in lists" :key="list.key" class="card space-y-3">
            <h2 class="font-semibold">{{ list.title }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-canvas">
                        <tr>
                            <th class="th">{{ $t('lists.colKey') }}</th>
                            <th class="th">{{ $t('lists.colEn') }}</th>
                            <th class="th">{{ $t('lists.colAr') }}</th>
                            <th class="th">{{ $t('lists.colActive') }}</th>
                            <th class="th"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, i) in forms[list.key].items" :key="i" class="border-t border-line">
                            <td class="td"><input v-model="item.key" class="input" :disabled="!canEdit || item.existing" placeholder="fees" /></td>
                            <td class="td"><input v-model="item.label_en" class="input" :disabled="!canEdit" required /></td>
                            <td class="td"><input v-model="item.label_ar" class="input" dir="rtl" :disabled="!canEdit" /></td>
                            <td class="td"><input v-model="item.is_active" type="checkbox" :disabled="!canEdit" /></td>
                            <td class="td"><button v-if="canEdit" type="button" class="btn-ghost" @click="removeRow(list, i)">{{ $t('lists.remove') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="forms[list.key].errors.items" class="text-sm text-red-600">{{ forms[list.key].errors.items }}</p>
            <div v-if="canEdit" class="flex flex-wrap gap-2">
                <button type="button" class="btn-ghost" @click="addRow(list)">{{ $t('lists.add') }}</button>
                <button type="button" class="btn" :disabled="forms[list.key].processing" @click="save(list)">{{ $t('lists.save') }}</button>
            </div>
        </div>
    </AppLayout>
</template>
