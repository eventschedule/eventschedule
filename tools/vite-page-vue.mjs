/**
 * The Vue of the event form's components (resources/js/pages/event-edit/*.vue), and of the Events
 * graphic page's (resources/js/pages/graphic/*.vue), which is mounted the same way.
 *
 * The form is one Vue app mounted by the GLOBAL build (public/js/vue.global.prod.js, a classic script
 * in the page's head), because its template is the page's own markup and the photo gallery and other
 * scripts on the page share that Vue. A component bundled with npm's Vue is a component of another
 * Vue, and it does not fail: it mounts and looks right, v-model and v-show do nothing, and what is
 * typed reaches neither the form's data nor what it posts.
 *
 * So for a file in that folder, `vue` is the page's own (window.Vue). And nothing the form's script
 * loads, its shared chunks included, may hold npm's Vue: the build stops if it does
 * (npmVueIn(), tests/Unit/PageVuePluginTest.php). Do not answer that by taking the check out. The day
 * the form is mounted by npm's Vue this whole file goes, and the components stay as they are.
 *
 * `npm run dev` serves the form the same way. A change to one of these components needs a reload
 * there: hot replacement is npm's Vue's, and it does not know the page's.
 */

const PAGE_VUE = '\0page-vue';
const ENTRY = '/resources/js/pages/event-edit.js';
/** Each page that is mounted by the global build: its script, whose components are in the folder of the same name. */
const PAGES = { [ENTRY]: 'the event form', '/resources/js/pages/graphic.js': 'the Events graphic page' };
const FOLDERS = Object.keys(PAGES).map((entry) => entry.replace(/\.js$/, '/'));

const slashed = (id) => String(id).replaceAll('\\', '/');

/**
 * The modules of npm's Vue that `entry` would load, out of the chunks of a finished build.
 * Follows what each chunk imports, at once or later.
 */
export function npmVueIn(bundle, entry = ENTRY) {
    const first = Object.values(bundle).find((chunk) => chunk.isEntry && chunk.facadeModuleId && slashed(chunk.facadeModuleId).endsWith(entry));
    if (! first) {
        throw new Error(`tools/vite-page-vue.mjs: the build has no entry ${entry}, so what it loads cannot be checked.`);
    }

    const seen = new Set();
    const found = new Set();
    const look = (fileName) => {
        const chunk = bundle[fileName];
        if (seen.has(fileName) || ! chunk || chunk.type !== 'chunk') {
            return;
        }
        seen.add(fileName);
        for (const [id, module] of Object.entries(chunk.modules || {})) {
            // A module the build dropped whole is still listed, with nothing rendered.
            if (module.renderedLength > 0 && /\/node_modules\/(vue|@vue)\//.test(slashed(id))) {
                found.add(slashed(id).replace(/^.*\/node_modules\//, ''));
            }
        }
        [...(chunk.imports || []), ...(chunk.dynamicImports || [])].forEach(look);
    };
    look(first.fileName);

    return [...found];
}

/** The module that stands in for `vue`: the page's own, under the same names. */
export function pageVueModule(names) {
    return [
        'const PageVue = window.Vue;',
        'if (! PageVue) {',
        '    throw new Error("This page\'s components run on the page\'s own Vue (public/js/vue.global.prod.js), and window.Vue is not there: that script did not load, or no longer loads before the page\'s own in resources/js/pages.");',
        '}',
        // Each read behind a call marked pure, so the names nobody imports leave the build.
        ...names.filter((name) => /^[A-Za-z_$][\w$]*$/.test(name) && name !== 'default')
            .map((name) => `export const ${name} = /*#__PURE__*/ (() => PageVue.${name})();`),
    ].join('\n');
}

export default function pageVue() {
    return {
        name: 'page-vue',
        enforce: 'pre',
        resolveId(id, importer) {
            return id === 'vue' && importer && FOLDERS.some((folder) => slashed(importer).includes(folder)) ? PAGE_VUE : null;
        },
        async load(id) {
            return id === PAGE_VUE ? pageVueModule(Object.keys(await import('vue'))) : null;
        },
        generateBundle(options, bundle) {
            for (const [entry, page] of Object.entries(PAGES)) {
                const found = npmVueIn(bundle, entry);
                if (found.length) {
                    this.error(
                        `${page}'s script would load npm's Vue (${found.join(', ')}) beside the page's own. `
                        + 'A component of it would mount and look right, and lose everything typed into it. '
                        + `Its components belong in ${entry.slice(1).replace(/\.js$/, '/')}, where vue is the page's: see tools/vite-page-vue.mjs.`
                    );
                }
            }
        },
    };
}
