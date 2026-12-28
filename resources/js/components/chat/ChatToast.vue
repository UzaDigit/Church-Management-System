<script setup>
import Icon from '../Icon.vue';
import { chat } from '../../chat';
import { t } from '../../i18n';
</script>
<!-- A new message while another page or chat is open. -->
<template><div v-if="chat.toast" class="pop" role="status"><RouterLink :to="{ name: 'chat', params: { id: chat.toast.id } }" @click="chat.toast = null"><Icon name="chat" :size="24" /><span><b>{{ chat.toast.name }}</b><span>{{ chat.toast.text }}</span></span></RouterLink><button type="button" :aria-label="t('Close', 'Funga')" @click="chat.toast = null"><Icon name="close" /></button></div></template>
<style scoped>.pop { position: fixed; top: 66px; right: 12px; z-index: 1040; display: flex; width: min(380px, calc(100vw - 24px)); border-radius: .8rem; background: var(--k-deep); color: #f4f1e6; border: 1px solid var(--k-gold); box-shadow: 0 10px 30px #0006; animation: in .2s ease-out; } @keyframes in { from { transform: translateY(-12px); opacity: 0; } } a { flex: 1; min-width: 0; display: flex; align-items: center; gap: .8rem; padding: .7rem 0 .7rem 1rem; color: inherit; text-decoration: none; } a > span:last-child { display: grid; min-width: 0; } a b, a span span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } button { width: 46px; border: 0; background: none; color: inherit; }</style>
