<script setup>
import { computed } from 'vue';
import { isOn, seenWords, tone } from '../../chat';
import { department } from '../../store';
import { t, tr } from '../../i18n';
/** A person in the chat: face with a green dot when online, their part in KDTC, and for leaders when they can be reached. Never a phone number. */
const props = defineProps({ p: Object, hours: Boolean });
const what = computed(() => [props.p.leader ? tr(props.p, 'role') : null, props.p.department_id ? tr(department(props.p.department_id)) : null].filter(Boolean).join(' · ') || t('Member', 'Mwanachama'));
</script>

<template>
    <span class="who"><span class="face"><Avatar :name="p.name" :src="p.photo" :tone="tone(p.name)" :size="46" /><i v-if="isOn(p.id)" :title="t('online', 'yupo mtandaoni')"></i></span>
        <span class="words"><b>{{ p.name }} <span v-if="p.leader" class="badge b-ok">{{ t('Leader', 'Kiongozi') }}</span></b><small>{{ what }}</small><small v-if="hours && p.leader && (p.hours || p.open === false)" :class="{ off: p.open === false }">{{ p.open === false ? t('Not available now', 'Hapatikani kwa sasa') : t('Available: ', 'Anapatikana: ') + p.hours }}</small><small v-else-if="hours && seenWords(p)">{{ seenWords(p) }}</small><slot /></span></span>
</template>

<style scoped>.who { display: flex; align-items: center; gap: .7rem; min-width: 0; flex: 1; } .face { position: relative; flex: none; } .face i { position: absolute; right: 0; bottom: 0; width: 13px; height: 13px; border-radius: 50%; background: #2fa36b; border: 2px solid var(--c-card); } .words { display: grid; min-width: 0; flex: 1; } .words small { color: var(--t-dim); overflow-wrap: anywhere; } .words .off { color: var(--t-bad); } b { font-weight: 800; }</style>
