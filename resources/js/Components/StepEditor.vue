<script setup>
const props = defineProps({ steps: { type: Array, required: true }, actions: { type: Object, required: true } });

const isMessage = (type) => ['send_email', 'send_whatsapp', 'send_sms'].includes(type);
function add() {
    props.steps.push({ type: Object.keys(props.actions)[0] });
}
function move(i, by) {
    const [step] = props.steps.splice(i, 1);
    props.steps.splice(i + by, 0, step);
}
</script>

<template>
    <div class="space-y-2">
        <div v-for="(step, i) in steps" :key="i" class="space-y-2 rounded-lg border border-line bg-white p-3 text-sm">
            <div class="flex flex-wrap items-center gap-2">
                <label class="flex flex-1 items-center gap-2">
                    <span>{{ $t('messaging.automation.stepType') }}</span>
                    <select v-model="step.type" class="input"><option v-for="(label, key) in actions" :key="key" :value="key">{{ label }}</option></select>
                </label>
                <button type="button" class="btn-ghost text-xs" :disabled="i === 0" @click="move(i, -1)">{{ $t('messaging.automation.moveUp') }}</button>
                <button type="button" class="btn-ghost text-xs" :disabled="i === steps.length - 1" @click="move(i, 1)">{{ $t('messaging.automation.moveDown') }}</button>
                <button type="button" class="btn-ghost text-xs" @click="steps.splice(i, 1)">{{ $t('messaging.automation.removeStep') }}</button>
            </div>
            <template v-if="isMessage(step.type)">
                <input v-model="step.subject_en" class="input" dir="ltr" maxlength="200" :placeholder="$t('messaging.automation.subjectEn')" />
                <input v-model="step.subject_ar" class="input" dir="rtl" maxlength="200" :placeholder="$t('messaging.automation.subjectAr')" />
                <textarea v-model="step.body_en" class="input" dir="ltr" rows="2" maxlength="2000" :placeholder="$t('messaging.automation.bodyEn')"></textarea>
                <textarea v-model="step.body_ar" class="input" dir="rtl" rows="2" maxlength="2000" :placeholder="$t('messaging.automation.bodyAr')"></textarea>
                <p class="text-xs text-muted">{{ $t('messaging.automation.mergeHelp') }} <code>{parent}</code> <code>{child}</code> <code>{ref}</code></p>
            </template>
            <template v-else-if="step.type === 'create_task'">
                <input v-model="step.title" class="input" maxlength="120" :placeholder="$t('messaging.automation.taskTitle')" />
                <input v-model.number="step.due_hours" type="number" min="1" max="2160" class="input" :placeholder="$t('messaging.automation.dueHours')" />
            </template>
            <input v-else-if="step.type === 'wait'" v-model.number="step.hours" type="number" min="1" max="2160" class="input" :placeholder="$t('messaging.automation.waitHours')" />
            <textarea v-else-if="step.type === 'notify_manager'" v-model="step.body_en" class="input" rows="2" maxlength="2000" :placeholder="$t('messaging.automation.managerMessage')"></textarea>
        </div>
        <button type="button" class="btn-ghost text-sm" @click="add">{{ $t('messaging.automation.addStep') }}</button>
    </div>
</template>
