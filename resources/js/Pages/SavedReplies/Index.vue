<script setup>
import AppLayout from '../../Components/AppLayout.vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ replies: Array, canShare: Boolean });
const form = useForm({ scope: props.canShare ? 'shared' : 'personal', title: '', shortcut: '', category: '', body_en: '', body_ar: '' });
const tok = (field) => '{{' + field + '}}';

function save() {
    form.post('/saved-replies', { preserveScroll: true, onSuccess: () => form.reset('title', 'shortcut', 'category', 'body_en', 'body_ar') });
}
function remove(r) {
    router.delete(`/saved-replies/${r.id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold">{{ $t('replies.title') }}</h1>
            <p class="text-sm text-muted">{{ $t('replies.intro') }}</p>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="w-full">
                <thead class="bg-canvas"><tr><th class="th">{{ $t('replies.name') }}</th><th class="th">{{ $t('replies.shortcut') }}</th><th class="th">{{ $t('replies.scope') }}</th><th class="th">{{ $t('replies.bodyEn') }}</th><th class="th"></th></tr></thead>
                <tbody>
                    <tr v-for="r in replies" :key="r.id" class="border-t border-line align-top">
                        <td class="td font-semibold">{{ r.title }}</td>
                        <td class="td">{{ r.shortcut ? '/' + r.shortcut : '' }}</td>
                        <td class="td text-sm">{{ r.scope === 'shared' ? $t('replies.shared') : $t('replies.onlyMe') }}</td>
                        <td class="td max-w-md whitespace-pre-line text-sm">{{ r.body_en }}</td>
                        <td class="td">
                            <button v-if="r.mine || (r.scope === 'shared' && canShare)" class="text-sm font-semibold text-brand-danger" @click="remove(r)">{{ $t('replies.remove') }}</button>
                        </td>
                    </tr>
                    <tr v-if="!replies.length"><td class="td text-muted" colspan="5">{{ $t('replies.empty') }}</td></tr>
                </tbody>
            </table>
        </div>

        <form class="card grid gap-2 md:grid-cols-2" @submit.prevent="save">
            <div class="font-semibold md:col-span-2">{{ $t('replies.newReply') }}</div>
            <select v-model="form.scope" class="input">
                <option v-if="canShare" value="shared">{{ $t('replies.shared') }}</option>
                <option value="personal">{{ $t('replies.onlyMe') }}</option>
            </select>
            <input v-model="form.title" class="input" :placeholder="$t('replies.name')" required />
            <input v-model="form.shortcut" class="input" :placeholder="$t('replies.shortcut')" />
            <input v-model="form.category" class="input" :placeholder="$t('replies.category')" />
            <textarea v-model="form.body_en" class="input md:col-span-2" rows="3" :placeholder="$t('replies.bodyEn')" required></textarea>
            <textarea v-model="form.body_ar" class="input md:col-span-2" rows="3" dir="rtl" :placeholder="$t('replies.bodyAr')"></textarea>
            <div class="text-xs text-muted md:col-span-2">{{ $t('replies.mergeHint') }} {{ tok('family.name') }} · {{ tok('school.name') }}</div>
            <div v-if="Object.keys(form.errors).length" class="text-sm text-brand-danger md:col-span-2">{{ Object.values(form.errors)[0] }}</div>
            <button class="btn-primary md:col-span-2" :disabled="form.processing">{{ $t('replies.save') }}</button>
        </form>
    </AppLayout>
</template>
