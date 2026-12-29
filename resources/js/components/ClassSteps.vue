<script setup>
import { computed } from 'vue';
import { date, t } from '../i18n';
/** How far one student is in one class: a box for each lesson, and how many are needed to graduate. The rule is the same for every class. */
const props = defineProps({ total: Number, taken: Array, needed: Number, graduated: String, passed: Boolean, dark: Boolean });
const n = computed(() => props.taken.length);
</script>

<template>
    <div class="prog" :class="{ dark }"><p v-if="$slots.default || dark" class="mb-2"><slot />{{ graduated ? t(`You graduated on ${date(graduated)}.`, `Ulihitimu ${date(graduated)}.`) : needed < total ? t(`${total} lessons. To graduate, take at least ${needed} and pass the test.`, `Masomo ${total}. Ili uhitimu, hudhuria angalau ${needed} na ufaulu jaribio.`) : t(`${total} lessons. To graduate, take all of them and pass the test.`, `Masomo ${total}. Ili uhitimu, hudhuria yote na ufaulu jaribio.`) }}</p>
        <div class="steps" role="img" :aria-label="t(`${n} lessons confirmed`, `Masomo ${n} yamethibitishwa`)"><i v-for="x in total" :key="x" :class="{ on: taken.includes(x) }">{{ x }}</i></div>
        <b class="d-block mt-2">{{ graduated && !dark ? t('You have graduated', 'Umehitimu') : t(`${n} of ${needed} needed`, `${n} kati ya ${needed} yanayohitajika`) }}<template v-if="!graduated"> · {{ passed ? t('test passed ✓', 'jaribio umefaulu ✓') : t('test not passed yet', 'jaribio bado') }}</template></b></div>
</template>

<style scoped>.steps { display: grid; grid-template-columns: repeat(10, minmax(0, 1fr)); gap: 4px; } .steps i { text-align: center; padding: .3rem 0; border-radius: 4px; background: var(--c-soft); font-style: normal; font-weight: 800; } .steps .on { background: var(--k-gold); color: var(--k-ink); } .dark { background: var(--k-teal); color: var(--k-cream); border-radius: .75rem; padding: 1.25rem; } .dark .steps i:not(.on) { background: #3F5A62; }</style>
