<script setup>
import { ref, watch } from 'vue';
import { can, department, useForm, usePage } from '../store';
import { money, t, today, tr } from '../i18n';
import { OUT } from '../charts';
import { src } from '../source';
import KpiBox from '../components/KpiBox.vue';
import SeeNumber from '../components/SeeNumber.vue';
const now = +today().slice(0, 4);
const year = ref(now);
const page = usePage(() => `budgets?year=${year.value}`, []);
watch(year, () => page.reload());
const editing = ref(null);
const form = useForm({ year: now, department_id: null, amount: 0 });
const edit = (r) => { form.reset({ year: year.value, department_id: r.department_id, amount: r.budget }); editing.value = r; };
const save = async () => { if (await form.send('PUT', 'budgets')) { editing.value = null; page.reload(); } };
const spent = (id) => src('spent', id ? { department: id } : { departments: 'all' }, `${year.value}-01-01`, `${year.value}-12-31`);
const sum = (k) => page.data.reduce((s, r) => s + r[k], 0);
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1>{{ t('Department budget', 'Bajeti ya idara') }}</h1><select v-model="year" class="form-select w-auto" :aria-label="t('Year', 'Mwaka')"><option v-for="y in [now - 1, now, now + 1]" :key="y" :value="y">{{ y }}</option></select></div>
        <div class="kpis"><div><b class="num">{{ money(sum('budget')) }}</b><span>{{ t('Budget', 'Bajeti') }} {{ year }}</span></div><KpiBox :value="money(sum('spent'))" :label="t('Spent', 'Imetumika')" :src="spent()" /><div><b class="num">{{ money(sum('budget') - sum('spent')) }}</b><span>{{ t('Left', 'Imebaki') }}</span></div></div>
        <div class="card"><div class="card-body"><div v-for="r in page.data" :key="r.department_id" class="list-row"><div><b>{{ tr(department(r.department_id)) }}</b><div class="progress my-1"><div class="progress-bar" :style="{ width: (r.budget ? Math.min(100, (r.spent / r.budget) * 100) : 0) + '%', background: OUT }"></div></div><div class="small" :class="r.budget && r.spent > r.budget ? 'text-danger fw-bold' : 'text-secondary'">{{ !r.budget ? t('No budget set', 'Bajeti haijawekwa') : r.spent > r.budget ? t('Over budget by ', 'Imezidi bajeti kwa ') + money(r.spent - r.budget) : t('Left ', 'Imebaki ') + money(r.budget - r.spent) }}</div></div><span class="num"><SeeNumber :value="money(r.spent)" :src="r.spent ? spent(r.department_id) : null" :title="tr(department(r.department_id))" /> / {{ r.budget.toLocaleString('en-US') }}</span><button v-if="can.seeFinance" class="btn btn-sm btn-outline-primary" @click="edit(r)">{{ t('Set', 'Weka') }}</button></div></div></div>
        <AppModal v-if="editing" :title="tr(department(editing.department_id)) + ' ' + year" @close="editing = null"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="amount" type="number" min="0" :form="form" :label="t('Budget for the year (TZS)', 'Bajeti ya mwaka (TZS)')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>
