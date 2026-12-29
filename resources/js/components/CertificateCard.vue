<script setup>
import { computed } from 'vue';
/** The certificate as it will print. Positions are the same as in app/Documents/CertificatePdf.php. */
const props = defineProps({ item: Object, sample: Boolean });
const size = computed(() => Math.min(80.7, 1380 / (0.6 * Math.max(1, props.item.name.length))));
const parts = computed(() => { const [y, m, d] = props.item.awarded_on.slice(0, 10).split('-').map(Number); return { d, end: d % 100 > 10 && d % 100 < 14 ? 'th' : { 1: 'st', 2: 'nd', 3: 'rd' }[d % 10] ?? 'th', rest: ` ${['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][m - 1]} ${y}` }; });
</script>

<template>
    <svg viewBox="0 0 2290 1624" class="certificate" :style="{ '--main': item.look.main, '--deep': item.look.deep }" role="img" :aria-label="`Certificate ${item.number}, ${item.name}`"><image :href="`/files/certificate-design?d=${item.design}`" width="2290" height="1624" />
        <text x="2104" y="168" text-anchor="end" class="number">{{ item.number }}</text><text x="1116" y="662" text-anchor="middle" class="name" :style="{ fontSize: size + 'px' }">{{ item.name }}</text>
        <template v-if="item.look.lines"><text x="1130" y="864" text-anchor="middle" class="attended">{{ item.look.attended }}</text><text v-for="(l, i) in item.look.lines" :key="i" x="1124" :y="(item.look.lines.length === 1 ? 1005 : 970) + i * 90" text-anchor="middle" class="title" :style="{ fontSize: item.look.size + 'px' }">{{ l }}</text></template>
        <text x="1116" y="1166" text-anchor="middle" class="day">Awarded on {{ parts.d }}<tspan dy="-21" font-size="34">{{ parts.end }}</tspan><tspan dy="21" xml:space="preserve">{{ parts.rest }}</tspan></text>
        <text v-if="sample" x="1145" y="900" text-anchor="middle" class="pale" transform="rotate(-35 1145 812)">MFANO</text></svg>
</template>

<style>
@font-face { font-family: 'KDTC number'; src: url('../../fonts/certificate-number.woff2') format('woff2'); } @font-face { font-family: 'KDTC name'; src: url('../../fonts/certificate-name.woff2') format('woff2'); } @font-face { font-family: 'KDTC title'; src: url('../../fonts/certificate-title.woff2') format('woff2'); } @font-face { font-family: 'KDTC date'; src: url('../../fonts/certificate-date.woff2') format('woff2'); }
.certificate { display: block; width: 100%; height: auto; background: #fff; border: 1px solid var(--bs-border-color); } .certificate .number { font: 48.4px 'KDTC number'; fill: var(--deep); } .certificate .name { font-family: 'KDTC name', monospace; fill: var(--main); stroke: var(--main); stroke-width: 2.2; } .certificate .day { font: 56.5px 'KDTC date'; fill: var(--deep); white-space: pre; } .certificate .attended { font: 76px 'KDTC date'; fill: var(--deep); } .certificate .title { font-family: 'KDTC title'; letter-spacing: 4.5px; fill: var(--deep); } .certificate .pale { font: 330px 'KDTC number'; fill: #c98000; fill-opacity: .28; }
</style>
