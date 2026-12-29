<script setup>
import { ref } from 'vue';
import { useForm } from '../store';
import { t, tr } from '../i18n';
/** The usual topics, scriptures and short descriptions of every class, one class open at a time. */
defineProps({ plans: Array });
const emit = defineEmits(['saved']);
const seen = ref(null); const editing = ref(null); const form = useForm({ lessons: [] });
const start = (p) => { form.reset({ lessons: p.lessons.map((l) => ({ ...l })) }); editing.value = p; };
const save = async () => { for (const l of form.data.lessons) for (const k of ['verse', 'verse_en', 'about', 'about_en']) l[k] ||= null; if (await form.send('PUT', `settings/lessons/${editing.value.key}`)) { editing.value = null; emit('saved'); } };
const part = (p) => (p.key === 'journey' ? t('Week', 'Wiki') : t('Lesson', 'Somo'));
const F = () => [['title_sw', t('Topic, Swahili', 'Mada, Kiswahili'), true], ['title_en', t('Topic, English', 'Mada, Kiingereza'), true], ['verse', t('Scripture, Swahili', 'Andiko, Kiswahili')], ['verse_en', t('Scripture, English', 'Andiko, Kiingereza')], ['about', t('Short description, Swahili', 'Maelezo mafupi, Kiswahili')], ['about_en', t('Short description, English', 'Maelezo mafupi, Kiingereza')]];
</script>

<template>
    <div class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Classes and their lessons', 'Madarasa na masomo yake') }}</h2><p class="small text-secondary mb-2">{{ t('Press a class to see its lessons. What you change here changes on the site too.', 'Bonyeza darasa uone masomo yake. Ukibadili hapa, inabadilika na kwenye tovuti.') }}</p>
        <div v-for="p in plans" :key="p.key ?? p.id" class="plan">
            <RouterLink v-if="!p.key" class="head" :to="{ name: 'classes', query: { class: p.id } }"><img v-if="p.picture" :src="t(p.picture_en ?? p.picture, p.picture)" alt="" loading="lazy"><span><b>{{ tr(p) }}</b><small>{{ t(`${p.count} lessons, changed inside the class`, `Masomo ${p.count}, yanabadilishwa ndani ya darasa`) }}</small></span></RouterLink>
            <template v-else><button type="button" class="head" :aria-expanded="seen === p.key" @click="seen = seen === p.key ? null : p.key"><img :src="t(p.picture_en, p.picture)" alt="" loading="lazy"><span><b>{{ tr(p) }}</b><small>{{ p.key === 'journey' ? t(`${p.lessons.length} weeks`, `Wiki ${p.lessons.length}`) : t(`${p.lessons.length} lessons`, `Masomo ${p.lessons.length}`) }}</small></span><i aria-hidden="true">{{ seen === p.key ? '−' : '+' }}</i></button>
                <div v-if="seen === p.key" class="pb-3"><button type="button" class="btn btn-sm btn-primary mb-2" @click="start(p)">{{ t('Change the lessons', 'Badili masomo') }}</button><ol class="mb-0 ps-4"><li v-for="l in p.lessons" :key="l.week">{{ tr(l, 'title') }} <span class="small text-secondary">{{ t(l.verse_en || l.verse, l.verse) }}</span></li></ol></div></template></div>
        <AppModal v-if="editing" wide :title="tr(editing)" @close="editing = null"><form class="d-grid gap-3" @submit.prevent="save"><p class="small text-secondary mb-0">{{ t('A lesson that was changed inside a class keeps its own words. The posters have the topic written on them, so a lesson whose topic you change here shows no poster until you add one inside the class.', 'Somo lililobadilishwa ndani ya darasa linabaki na maneno yake. Picha zina mada iliyoandikwa, hivyo somo utakalobadili mada hapa halitakuwa na picha hadi uweke nyingine ndani ya darasa.') }}</p>
            <fieldset v-for="(l, i) in form.data.lessons" :key="l.week" class="week"><legend class="h5 mb-1">{{ part(editing) }} {{ l.week }}</legend><div v-for="[k, label, need] in F()" :key="k"><label class="form-label small mb-1" :for="`l${i}${k}`">{{ label }}</label><textarea v-if="k.startsWith('about')" :id="`l${i}${k}`" v-model="l[k]" class="form-control" :class="{ 'is-invalid': form.errors[`lessons.${i}.${k}`] }" rows="3" maxlength="600"></textarea><input v-else :id="`l${i}${k}`" v-model="l[k]" class="form-control" :class="{ 'is-invalid': form.errors[`lessons.${i}.${k}`] }" maxlength="120" :required="need"></div></fieldset>
            <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0">{{ form.problem || Object.values(form.errors)[0] }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal></div></div>
</template>

<style scoped>
.plan { border-top: 1px solid var(--bs-border-color); } .head { display: flex; align-items: center; gap: .8rem; width: 100%; min-height: 64px; padding: .6rem 0; border: 0; background: none; color: inherit; text-align: left; text-decoration: none; } .head img { flex: none; width: 88px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .4rem; } .head span { flex: 1; min-width: 0; line-height: 1.25; } .head small { display: block; color: var(--t-dim); } .head i { font-style: normal; font-weight: 900; font-size: 1.5rem; color: var(--t-act); }
.week { display: grid; gap: .6rem; padding-bottom: 1rem; border-bottom: 1px solid var(--bs-border-color); } @media (min-width: 576px) { .week { grid-template-columns: 1fr 1fr; } .week legend { grid-column: 1 / -1; } }
</style>
