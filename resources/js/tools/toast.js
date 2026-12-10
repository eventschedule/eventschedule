/**
 * The free tools' one message line (ToastMessage.vue): what just happened, with one action when
 * there is one (Undo after something was replaced or removed, or the next step). It is the page's
 * one live region, so everything the tool says to everyone goes through `say`.
 */
import { nextTick, ref } from 'vue';

export function useToast() {
    const toast = ref(null);
    let timer = null;

    function say(message, action = null, actionLabel = 'Undo') {
        clearTimeout(timer);
        toast.value = null;
        // A fresh write each time, so a screen reader announces the same message twice in a row.
        nextTick(() => {
            toast.value = { message, action: action ? { label: actionLabel, run: action } : null, undo: actionLabel === 'Undo' };
            timer = setTimeout(() => { toast.value = null; }, action ? 10000 : 6000);
        });
    }

    function runToastAction() {
        const current = toast.value;
        toast.value = null;
        if (current?.action) {
            current.action.run();
            if (current.undo) {
                say('Undone.');
            }
        }
    }

    function dismiss() {
        clearTimeout(timer);
        toast.value = null;
    }

    return { toast, say, runToastAction, dismiss };
}
