<script setup>
import { ref } from 'vue';
import { act, ask, can, department, me, store, useForm } from '../store';
import { date, t, tr } from '../i18n';
defineProps({ canPost: Boolean });
const open = ref(false);
const form = useForm({ title: '', body: '', department_id: null });
const start = () => { form.reset({ title: '', body: '', department_id: can.value.announce ? null : me.value.department_id }); open.value = true; };
defineExpose({ start });
const send = async () => { if (await form.send('POST', 'announcements')) open.value = false; };
const remove = async (n) => { if (await ask(t('Remove this announcement?', 'Uondoe tangazo hili?'))) act('DELETE', `announcements/${n.id}`); };
</script>

<template>
    <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3 gap-2"><h2 class="card-title mb-0">{{ t('Announcements', 'Matangazo') }}</h2><button v-if="canPost" class="btn btn-sm btn-outline-primary" @click="start">{{ t('Post', 'Weka tangazo') }}</button></div>
        <div v-for="n in store.state.announcements" :key="n.id" class="list-row">
            <div><b>{{ n.title }}</b> <span class="small text-secondary">{{ date(n.date) }}<template v-if="n.department_id"> · {{ tr(department(n.department_id)) }}</template></span><p class="words mb-0">{{ n.body }}</p></div>
            <button v-if="n.can_delete" class="btn btn-sm btn-outline-danger" @click="remove(n)">{{ t('Remove', 'Ondoa') }}</button>
        </div>
        <p v-if="!store.state.announcements.length" class="text-secondary mb-0">{{ t('No announcements.', 'Hakuna matangazo.') }}</p>
        <AppModal v-if="open" :title="t('Post announcement', 'Weka tangazo')" @close="open = false">
            <form class="d-grid gap-3" @submit.prevent="send">
                <FormField name="title" :form="form" :label="t('Title', 'Kichwa')" required maxlength="120" />
                <FormField name="body" type="textarea" :form="form" :label="t('Message', 'Ujumbe')" required />
                <FormField v-if="can.announce" name="department_id" :form="form" :label="t('For', 'Kwa')" :empty="t('All members', 'Wanachama wote')" :options="store.state.departments.filter((d) => can.admin || (can.staff && d.id === me.department_id)).map((d) => ({ value: d.id, label: tr(d) }))" />
                <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
                <button class="btn btn-primary" :disabled="form.sending">{{ t('Post', 'Weka') }}</button>
            </form>
        </AppModal>
    </div></div>
</template>
