/*
 * The film (marketing/partials/home-film): a silent cut that plays while it is on screen, and the
 * three-minute tour behind it.
 *
 * The cut is 13 MB, so it is asked for only when it is on screen and the visitor has scrolled, and
 * never with motion off or on Save-Data, where the still stands until somebody presses play. A
 * visitor's own pause outranks scrolling back to it. Nothing is asked of YouTube before the press.
 */
export function initFilm(page, src, still) {
    const one = (selector) => page.querySelector(selector);
    const reel = one('[data-hm-reel]');
    const video = reel.querySelector('video');
    const hold = one('[data-hm-hold]');
    const cinema = one('[data-hm-cinema]');
    const screen = one('[data-hm-screen]');
    let paused = still || !!navigator.connection?.saveData;
    let near = false;
    let moved = window.scrollY > 0;

    function play() {
        const on = near && moved && !paused && !document.hidden && !cinema.open;
        if (on) {
            if (!video.src) {
                video.src = window.innerWidth < 768 ? video.dataset.small : video.dataset.wide;
            }
            // A browser may refuse (a phone saving its battery): the still stays.
            video.play().catch(() => {});
        } else {
            video.pause();
        }
        hold.classList.toggle('is-held', paused);
        hold.setAttribute('aria-label', paused ? hold.dataset.go : hold.dataset.hold);
    }

    video.addEventListener('playing', () => reel.classList.add('is-playing'));
    hold.hidden = false;
    hold.addEventListener('click', () => {
        paused = !paused;
        moved = true;
        play();
    });
    window.addEventListener('scroll', () => {
        moved = true;
        play();
    }, { once: true, passive: true });
    document.addEventListener('visibilitychange', play);
    new IntersectionObserver(([entry]) => {
        near = entry.isIntersecting;
        play();
    }, { threshold: 0.3 }).observe(reel);

    if (typeof cinema.showModal !== 'function') {
        return;
    }
    one('[data-hm-film]').addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) {
            return;
        }
        event.preventDefault();
        const film = document.createElement('iframe');
        film.src = src;
        film.title = 'Event Schedule in three minutes';
        film.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
        film.allowFullscreen = true;
        screen.replaceChildren(film);
        cinema.showModal();
        play();
    });
    cinema.addEventListener('close', () => {
        screen.replaceChildren();
        play();
    });
    cinema.addEventListener('click', (event) => {
        if (event.target === cinema) {
            cinema.close();
        }
    });
}
