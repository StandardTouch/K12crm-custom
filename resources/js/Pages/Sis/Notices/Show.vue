<script setup>
import AppLayout from '../../../Components/AppLayout.vue';
import StatusChip from '../../../Components/Sis/StatusChip.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ notice: Object, byChannel: Array, recent: Array });
const page = usePage();
const base = computed(() => (page.props.schoolBase ?? '') + '/sis');
const tone = { sent: 'ok', portal: 'info', failed: 'bad', skipped_opt_out: 'quiet', skipped_no_contact: 'warn' };
</script>

<template>
    <AppLayout>
        <div>
            <Link :href="`${base}/notices`" class="text-sm text-brand-primary underline">{{ $t('sis_notices.back') }}</Link>
            <h1 class="text-2xl font-bold">{{ notice.title }}</h1>
            <p class="text-sm text-muted">
                {{ $t('sis_notices.audience_types.' + notice.audienceType) }} · {{ notice.createdBy }}
                <span v-if="notice.sentAt">· <span dir="ltr">{{ notice.sentAt }}</span></span>
                <span v-if="notice.approvedBy">· {{ $t('sis_notices.approved_by', { name: notice.approvedBy }) }}</span>
            </p>
        </div>

        <section class="card space-y-2">
            <p class="whitespace-pre-line text-sm">{{ notice.bodyEn }}</p>
            <p v-if="notice.bodyAr" dir="rtl" lang="ar" class="whitespace-pre-line text-sm">{{ notice.bodyAr }}</p>
        </section>

        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $t('sis_notices.delivery_history') }}</h2>
            <div class="flex flex-wrap gap-2">
                <StatusChip v-for="row in byChannel" :key="row.channel + row.status" :tone="tone[row.status] ?? 'info'"
                    :label="`${$t('sis_notices.channel_types.' + row.channel)} · ${$t('sis_notices.delivery_status.' + row.status)} · ${row.count}`" />
                <p v-if="!byChannel.length" class="text-sm text-muted">{{ $t('sis_notices.none_sent') }}</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-start text-muted">
                            <th class="th">{{ $t('sis_notices.to') }}</th>
                            <th class="th">{{ $t('sis_notices.for_student') }}</th>
                            <th class="th">{{ $t('sis_notices.channel') }}</th>
                            <th class="th">{{ $t('sis_notices.status_label') }}</th>
                            <th class="th">{{ $t('sis_notices.read') }}</th>
                            <th class="th">{{ $t('sis_notices.at') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in recent" :key="d.id" class="border-t border-line">
                            <td class="td">{{ d.to ?? '—' }}</td>
                            <td class="td">{{ d.student ?? '—' }}</td>
                            <td class="td">{{ $t('sis_notices.channel_types.' + d.channel) }}</td>
                            <td class="td">
                                <StatusChip :tone="tone[d.status] ?? 'info'" :label="$t('sis_notices.delivery_status.' + d.status)" :title="d.error ? ($te('ui.notice_errors.' + d.error) ? $t('ui.notice_errors.' + d.error) : d.error) : ''" />
                            </td>
                            <td class="td">{{ d.readAt ?? '—' }}</td>
                            <td class="td"><span dir="ltr">{{ d.at }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
