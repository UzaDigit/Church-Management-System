<script setup>
import { locale, setLang } from '../i18n';
</script>

<template>
    <div class="btn-group" role="group" aria-label="Lugha / Language">
        <button v-for="l in ['sw', 'en']" :key="l" type="button" class="btn btn-sm px-2" :class="locale.lang === l ? 'btn-gold' : 'btn-outline-light'" :aria-pressed="locale.lang === l" @click="setLang(l)">{{ l.toUpperCase() }}</button>
    </div>
</template>
