<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({ subjectType: String, subjectId: Number, phone: String, canDial: Boolean });
const message = ref('');
const busy = ref(false);

function call() {
    busy.value = true;
    message.value = '';
    router.post('/calls/dial', { subject_type: props.subjectType, subject_id: props.subjectId }, {
        preserveScroll: true,
        onSuccess: () => { message.value = 'Calling. Your phone rings first.'; },
        onError: (errors) => { message.value = Object.values(errors)[0] ?? 'The call did not start.'; },
        onFinish: () => { busy.value = false; },
    });
}
</script>

<template>
    <div v-if="canDial && phone" class="flex flex-wrap items-center gap-2 text-sm">
        <button class="btn-primary text-sm" :disabled="busy" @click="call">Call {{ phone }}</button>
        <span v-if="message" class="text-xs text-muted">{{ message }}</span>
    </div>
</template>
