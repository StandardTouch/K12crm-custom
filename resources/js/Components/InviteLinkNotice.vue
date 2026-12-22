<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const link = computed(() => page.props.flash?.inviteLink);
const copied = ref(false);
watch(link, () => (copied.value = false));

async function copy() {
    await navigator.clipboard.writeText(link.value);
    copied.value = true;
}
</script>

<template>
    <div v-if="link" class="card space-y-2">
        <div class="font-semibold">{{ $t('staff.inviteLinkTitle') }}</div>
        <p class="text-sm text-muted">{{ $t('staff.inviteLinkHint') }}</p>
        <div class="flex flex-wrap gap-2">
            <input :value="link" class="input min-w-0 flex-1" dir="ltr" readonly :aria-label="$t('staff.inviteLinkTitle')" @focus="$event.target.select()" />
            <button type="button" class="btn-ghost" @click="copy">{{ copied ? $t('staff.copied') : $t('staff.copy') }}</button>
        </div>
    </div>
</template>
