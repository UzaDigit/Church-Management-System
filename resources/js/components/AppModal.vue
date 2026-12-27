<script setup>
import { onBeforeUnmount, onMounted, onUnmounted, ref } from 'vue';
import Modal from 'bootstrap/js/dist/modal';
import { t } from '../i18n';
// Shown while it is in the page: <AppModal v-if="open" @close="open = false">
/** wide = much to read or fill in: the window uses the width of a computer. */
defineProps({ title: String, wide: Boolean });
const emit = defineEmits(['close']);
const el = ref(null);
let modal;
onMounted(() => { modal = new Modal(el.value); el.value.addEventListener('hidden.bs.modal', () => emit('close')); modal.show(); });
onBeforeUnmount(() => modal.dispose());
// After the window has left the page: unlock scrolling, unless another window is still open.
onUnmounted(() => {
    if (document.querySelector('.modal')) return;
    document.querySelectorAll('.modal-backdrop').forEach((b) => b.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');
});
</script>

<template>
    <Teleport to="body">
        <div ref="el" class="modal" tabindex="-1" role="dialog" aria-modal="true" :aria-label="title">
            <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered" :class="{ 'modal-lg modal-xl-wide': wide }">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h4">{{ title }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" :aria-label="t('Close', 'Funga')"></button>
                    </div>
                    <div class="modal-body"><slot /></div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
