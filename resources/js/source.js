import { ref } from 'vue';
import { can } from './store';
/**
 * Where a figure comes from. src(...) describes the records behind it, or gives null when this person may not open them;
 * the charts, cards and tables take it and open the window in components/SourceView.vue. The kinds are in App\Services\Sources.
 */
export const opened = ref([]);
export const src = (kind, by, from, to) => (from && to && can.value.sources?.includes(kind) && Object.values(by ?? {}).every((v) => v !== undefined) ? { kind, by: by ?? {}, from, to } : null);
export const openSource = (s, title) => { if (s) opened.value = [{ ...s, title }]; };
export const NOW = ['status', 'group', 'step', 'week', 'team', 'pledges', 'unpaid', 'standing', 'lesson', 'came'];
export const UNTIL = ['members', 'balance', 'partners', 'drifting'];
