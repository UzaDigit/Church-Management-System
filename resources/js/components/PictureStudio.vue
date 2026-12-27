<script setup>
import { computed, reactive, ref, watch } from 'vue';
import Icon from './Icon.vue';
import { locale, t } from '../i18n';
import { SCENES, drawPoster, guess } from '../posters';
import { titleOf } from '../media';
import { shrink } from '../pictures';
import { api } from '../store';
/** The picture of a teaching or a series: look at it in both languages, download it, write another from a title, or put one's own. */
const props = defineProps({ item: Object, series: Object, isSeries: Boolean });
const emit = defineEmits(['close', 'saved']);
const x = props.item; const p = x.poster ?? {};
const making = ref(!x.picture); const lang = ref(locale.lang); const busy = ref(false); const problem = ref('');
const name = props.isSeries ? x.title : props.series ? props.series.title : titleOf(x);
const nice = (s) => (s === s.toUpperCase() ? s.charAt(0) + s.slice(1).toLowerCase() : s);
const d = reactive({ scene: p.scene ?? guess(`${name} ${x.title}`, x.kind), sw: p.sw ?? nice(name), en: p.en ?? '', sub_sw: p.sub_sw ?? (props.series ? `Sehemu ya ${x.part}` : ''), sub_en: p.sub_en ?? (props.series ? `Part ${x.part}` : '') });
const seen = computed(() => (lang.value === 'en' && x.picture_en) || x.picture);
const shown = ref(''); let turn = 0;
watch([d, lang, making], async () => { if (!making.value) return; const mine = ++turn; try { const u = await drawPoster({ scene: d.scene, title: d[lang.value] || d.sw, sub: d[`sub_${lang.value}`] }); if (mine === turn) shown.value = u; } catch { problem.value = t('The picture could not be made. Check your internet.', 'Picha haijatengenezwa. Kagua intaneti.'); } }, { immediate: true, deep: true });
const base = props.isSeries ? `library/series/${x.id}` : `library/${x.id}`;
const send = async (body) => { busy.value = true; problem.value = ''; try { await api('PUT', `${base}/poster`, body); emit('saved'); } catch (e) { problem.value = Object.values(e.errors ?? {})[0]?.[0] ?? e.message; } finally { busy.value = false; } };
const save = async () => send({ sw: await drawPoster({ scene: d.scene, title: d.sw, sub: d.sub_sw }), en: d.en.trim() ? await drawPoster({ scene: d.scene, title: d.en, sub: d.sub_en }) : null, poster: { ...d } });
const own = async (e) => { const f = e.target.files[0]; e.target.value = ''; const y = f && await shrink(f); if (y) send({ sw: y, en: null, poster: null }); };
const file = computed(() => `KDTC ${name} ${lang.value === 'en' ? 'English' : 'Kiswahili'}.jpg`.replace(/[^\p{L}\p{N} .]/gu, ''));
</script>

<template>
    <AppModal wide :title="t('Picture: ', 'Picha: ') + name" @close="$emit('close')"><div class="studio" :class="{ making }"><div class="left">
            <div v-if="making || x.picture_en" class="langs" role="group" :aria-label="t('Language of the picture', 'Lugha ya picha')"><button type="button" :aria-pressed="lang === 'sw'" @click="lang = 'sw'">Kiswahili</button><button type="button" :aria-pressed="lang === 'en'" @click="lang = 'en'">English</button></div>
            <img class="big" :src="making ? shown || undefined : seen" :alt="name" width="1280" height="720">
            <p v-if="making && lang === 'en' && !d.en.trim()" class="small mb-0">{{ t('Write the English words to have an English picture too.', 'Andika maneno ya Kiingereza ili kuwe na picha ya Kiingereza pia.') }}</p>
            <div v-if="!making" class="d-flex flex-wrap gap-2"><a class="btn btn-primary" :href="seen" :download="file"><Icon name="download" class="me-2" />{{ t('Download', 'Pakua') }}</a><button type="button" class="btn btn-outline-primary" @click="making = true">{{ t('Change the words or the scene', 'Badili maneno au mchoro') }}</button><label class="btn btn-outline-primary" :class="{ disabled: busy }">{{ t('Use my own picture', 'Weka picha yangu') }}<input type="file" accept="image/*" class="visually-hidden" @change="own"></label></div></div>
        <form v-if="making" class="d-grid gap-3" @submit.prevent="save">
            <div><label class="form-label" for="ps-t">{{ lang === 'en' ? t('Words in English', 'Maneno kwa Kiingereza') : t('Words in Swahili', 'Maneno kwa Kiswahili') }}</label><input id="ps-t" v-model="d[lang]" class="form-control" maxlength="60" :required="lang === 'sw'"></div>
            <div><label class="form-label" for="ps-s">{{ t('Small golden line (optional)', 'Mstari mdogo wa dhahabu (si lazima)') }}</label><input id="ps-s" v-model="d[`sub_${lang}`]" class="form-control" maxlength="32"></div>
            <div><div class="form-label">{{ t('Scene', 'Mchoro') }}</div><div class="scenes"><button v-for="s in SCENES" :key="s" type="button" :aria-pressed="d.scene === s" :aria-label="s" @click="d.scene = s"><img :src="`/art/scenes/${s}.jpg`" alt="" loading="lazy"></button></div></div>
            <p v-if="problem" class="text-danger mb-0">{{ problem }}</p>
            <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="busy || !d.sw.trim()">{{ t('Save this picture', 'Hifadhi picha hii') }}</button><button v-if="x.picture" type="button" class="btn btn-outline-primary" @click="making = false">{{ t('Cancel', 'Ghairi') }}</button><label v-else class="btn btn-outline-primary">{{ t('Use my own picture', 'Weka picha yangu') }}<input type="file" accept="image/*" class="visually-hidden" @change="own"></label></div></form>
        <p v-else-if="problem" class="text-danger mb-0">{{ problem }}</p></div></AppModal>
</template>

<style scoped>
.studio, .left { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); align-content: start; } .langs { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; border-radius: .7rem; background: var(--c-soft); width: 100%; max-width: 340px; } .langs button { min-height: 44px; border: 0; border-radius: .5rem; background: none; color: inherit; font-weight: 800; } .langs [aria-pressed='true'] { background: var(--k-gold); color: var(--k-ink); }
.big { display: block; width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: contain; border-radius: .8rem; background: var(--k-deep); }
.scenes { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .45rem; } .scenes button { padding: 0; border: 0; border-radius: .45rem; background: none; overflow: hidden; } .scenes img { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover; object-position: 82% 50%; } .scenes [aria-pressed='true'] { box-shadow: 0 0 0 3px var(--c-card), 0 0 0 6px var(--k-gold); }
@media (min-width: 992px) { .making { grid-template-columns: minmax(0, 6fr) minmax(0, 5fr); gap: 1.6rem; } }
</style>
