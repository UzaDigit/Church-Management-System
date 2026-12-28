<script setup>
/** The chat, as a moving bubble with the logo. The place on the page is given by whoever uses it, with position absolute or fixed. */
defineProps({ label: String, badge: [String, Number] });
</script>

<template><button type="button" class="logo-chat" :aria-label="label" :title="label"><img src="/logo.png" alt="" width="50" height="50"><i v-if="badge" aria-hidden="true" :class="{ n: badge !== '+' }">{{ badge }}</i></button></template>

<style scoped>
.logo-chat { width: 66px; height: 66px; display: grid; place-items: center; padding: 0; border: 0; border-radius: 50%; background: var(--k-act); filter: drop-shadow(0 5px 8px #0b1c2259); animation: bob 3.2s ease-in-out infinite; } .logo-chat::before { content: ''; position: absolute; right: 1px; bottom: -5px; width: 26px; height: 24px; background: inherit; clip-path: polygon(0 30%, 78% 0, 100% 100%); } .logo-chat img { position: relative; border-radius: 50%; background: #fff; } .logo-chat i { position: absolute; top: -3px; right: -3px; min-width: 24px; height: 24px; padding: 0 4px; border-radius: 99px; border: 2px solid var(--c-card); background: var(--k-gold); color: var(--k-ink); font-style: normal; font-weight: 900; font-size: 1.1rem; line-height: 18px; text-align: center; } .logo-chat:active { animation-play-state: paused; }
@keyframes bob { 0%, 60%, 100% { transform: none; } 15%, 45% { transform: translateY(-9px); } 30% { transform: translateY(-1px); } } @media (prefers-reduced-motion: reduce) { .logo-chat { animation: none; } }
.logo-chat .n { font-size: .85rem; line-height: 20px; }
</style>
