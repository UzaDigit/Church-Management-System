<script setup>
/** A document with the logo at the head of every printed page: browsers repeat the head of a table on each page, so the whole document stands in one. screen: the logo is also seen before printing. */
defineProps({ screen: Boolean });
</script>

<template><table class="pages" role="presentation" :class="{ screen }"><thead><tr><td><img src="/logo.png" alt="KDTC" width="58" height="58"></td></tr></thead><tbody><tr><td><slot /></td></tr></tbody></table></template>

<style scoped>
.pages, .pages > tbody, .pages > tbody > tr, .pages > tbody > tr > td { display: block; width: 100%; padding: 0; } .pages > thead { display: none; } .screen > thead, .screen > thead > tr, .screen > thead > tr > td { display: block; } .pages > thead > tr > td { padding: 0 0 .5rem; text-align: center; border-bottom: 1px solid var(--c-line); } .pages > tbody > tr > td { padding-top: .7rem; }
@media print { .pages { display: table; border-collapse: collapse; } .pages > thead { display: table-header-group; } .pages > tbody { display: table-row-group; } .pages > thead > tr, .pages > tbody > tr { display: table-row; break-inside: auto; } .pages > thead > tr > td, .pages > tbody > tr > td { display: table-cell; } .pages > thead > tr > td { padding-bottom: 3mm; } .pages > tbody > tr > td { padding-top: 4mm; } .pages img { width: 14mm; height: 14mm; } }
</style>
