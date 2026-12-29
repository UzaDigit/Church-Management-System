<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { t } from '../i18n';
/** A list to choose from that opens with a search box on top. options: [{ value, label, note }] */
const props = defineProps({ modelValue: [String, Number], options: Array, id: String, find: String });
const emit = defineEmits(['update:modelValue']);
const open = ref(false); const q = ref(''); const at = ref(0); const box = ref(null); const input = ref(null);
const now = computed(() => props.options.find((o) => o.value === props.modelValue));
const rows = computed(() => { const w = q.value.trim().toLowerCase(); return props.options.filter((o) => o.label.toLowerCase().includes(w)); });
watch(q, () => { at.value = 0; });
const out = (e) => { if (!box.value?.contains(e.target)) shut(); };
const shut = (back = false) => { open.value = false; document.removeEventListener('pointerdown', out); if (back === true) box.value?.querySelector('.form-select')?.focus(); };
const show = async () => { if (open.value) return shut(); q.value = ''; open.value = true; at.value = Math.max(0, props.options.indexOf(now.value)); document.addEventListener('pointerdown', out); await nextTick(); input.value?.focus(); near(); };
const near = () => nextTick(() => box.value?.querySelector('.at')?.scrollIntoView({ block: 'nearest' }));
const move = (d) => { at.value = Math.min(rows.value.length - 1, Math.max(0, at.value + d)); near(); };
const take = (o) => { if (!o) return; emit('update:modelValue', o.value); shut(true); };
onBeforeUnmount(shut);
</script>

<template>
    <div ref="box" class="pick" @keydown.esc.stop="shut(true)"><button :id="id" type="button" class="form-select text-start" aria-haspopup="listbox" :aria-expanded="open" @click="show">{{ now?.label }}<span v-if="now?.note != null" class="note"> ({{ now.note }})</span></button>
        <div v-if="open" class="panel"><input ref="input" v-model="q" type="search" class="form-control" role="combobox" aria-expanded="true" :aria-controls="`${id}-list`" :aria-activedescendant="rows[at] ? `${id}-${at}` : undefined" :aria-label="find" :placeholder="find" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="take(rows[at])">
            <ul :id="`${id}-list`" role="listbox"><li v-for="(o, i) in rows" :id="`${id}-${i}`" :key="o.value" role="option" :aria-selected="o.value === modelValue" :class="{ at: i === at }" @click="take(o)" @pointermove="at = i"><span>{{ o.label }}</span><span v-if="o.note != null" class="note">{{ o.note }}</span></li><li v-if="!rows.length" class="none">{{ t('Nothing matches.', 'Hakuna kinacholingana.') }}</li></ul></div></div>
</template>

<style scoped>
.pick { position: relative; } .panel { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 6px); padding: .6rem; border-radius: .7rem; background: var(--c-card); border: 1px solid var(--c-line); box-shadow: 0 14px 40px #0004; } ul { list-style: none; margin: .5rem 0 0; padding: 0; max-height: min(330px, 48vh); overflow-y: auto; overscroll-behavior: contain; }
li { display: flex; justify-content: space-between; gap: 1rem; min-height: 44px; align-items: center; padding: .3rem .75rem; border-radius: .45rem; cursor: pointer; } .note { color: var(--t-dim); } li.at { background: var(--c-soft); } li[aria-selected='true'] { font-weight: 800; color: var(--t-act); } .none { cursor: default; color: var(--t-dim); }
/* A window would cut off what hangs out of it, so there the list opens in the window itself. */
.modal .panel { position: static; margin-top: 6px; box-shadow: none; }
</style>
