import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
import { locale } from './i18n';
import { load } from './store';
import FormField from './components/FormField.vue';
import AppModal from './components/AppModal.vue';
import Avatar from './components/Avatar.vue';
import DateRange from './components/DateRange.vue';
import StatusBadge from './components/StatusBadge.vue';

document.documentElement.lang = locale.lang;

window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); window.kdtcInstall = e; window.dispatchEvent(new Event('kdtc-install')); });
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

const app = createApp(App).component('FormField', FormField).component('AppModal', AppModal).component('Avatar', Avatar).component('StatusBadge', StatusBadge).component('DateRange', DateRange);

load().catch(() => {}).finally(() => app.use(router).mount('#app'));
