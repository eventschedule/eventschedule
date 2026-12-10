/**
 * The phone half of a free tool's layout (the agenda maker, the flyer maker): under 1024px the
 * preview is pinned small under the header (a strip while the keyboard is open), a tap opens it
 * full screen, and a bar fixed to the foot of the screen switches the tabs and downloads.
 *
 *   const { narrow, keyboard, fullPreview, barShown } = useToolPhone({ maker, bar, fullClass, closeId })
 *
 * `maker` is the tool's element (the bar shows while it is on screen), `bar` the bar's element,
 * `fullClass` the class put on <html> while the full-screen preview is open (the page's own
 * stylesheet stops the page under it from scrolling), `closeId` the button that takes focus when it
 * opens, and `blocked` anything else that hides the bar.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const FIELD = /^(INPUT|TEXTAREA|SELECT)$/;

export function useToolPhone({ maker, bar, fullClass, closeId, blocked = ref(false) }) {
    const narrow = ref(false);
    const keyboard = ref(false);
    const fullPreview = ref(false);
    const makerInView = ref(false);
    // Not while the keyboard is open: the bar would stand on it, over the field being typed in.
    const barShown = computed(() => Boolean(narrow.value && makerInView.value && !blocked.value && !keyboard.value));
    let observer = null;
    let query = null;

    // The accessibility button stands on a bar fixed to the foot of the screen when <html> says so
    // (the event page's buy bar and the homepage's phone dock do the same). The support chat's
    // launcher is hidden on phones on these pages (each page's own stylesheet), so the bar is clear.
    function liftLaunchers(height) {
        const root = document.documentElement;
        if (height) {
            root.style.setProperty('--es-a11y-cta-clearance', `${height}px`);
            root.classList.add('es-a11y-cta-offset');
        } else {
            root.classList.remove('es-a11y-cta-offset');
        }
    }

    watch(barShown, (shown) => {
        nextTick(() => liftLaunchers(shown ? (bar.value?.offsetHeight || 72) : 0));
    });

    watch(fullPreview, (open) => {
        document.documentElement.classList.toggle(fullClass, open);
        if (open) {
            nextTick(() => document.getElementById(closeId)?.focus());
        }
    });

    function onViewport() {
        keyboard.value = Boolean(narrow.value && window.visualViewport && window.visualViewport.height < 600
            && document.activeElement && FIELD.test(document.activeElement.tagName));
    }

    function onKey(event) {
        if (event.key === 'Escape' && fullPreview.value) {
            fullPreview.value = false;
        }
    }

    function update() {
        narrow.value = query.matches;
        onViewport();
    }

    onMounted(() => {
        query = window.matchMedia('(max-width: 1023.98px)');
        if (typeof IntersectionObserver !== 'undefined') {
            observer = new IntersectionObserver((entries) => {
                makerInView.value = entries[0].isIntersecting;
            }, { rootMargin: '0px 0px -15% 0px' });
            if (maker.value) {
                observer.observe(maker.value);
            }
        }
        query.addEventListener?.('change', update);
        update();
        window.visualViewport?.addEventListener('resize', onViewport);
        document.addEventListener('focusin', onViewport);
        document.addEventListener('focusout', onViewport);
        document.addEventListener('keydown', onKey);
    });

    onBeforeUnmount(() => {
        observer?.disconnect();
        query?.removeEventListener?.('change', update);
        window.visualViewport?.removeEventListener('resize', onViewport);
        document.removeEventListener('focusin', onViewport);
        document.removeEventListener('focusout', onViewport);
        document.removeEventListener('keydown', onKey);
        document.documentElement.classList.remove(fullClass);
        liftLaunchers(0);
    });

    return { narrow, keyboard, fullPreview, makerInView, barShown };
}
