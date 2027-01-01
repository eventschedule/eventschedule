<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The event form's components run on the page's own Vue (tools/vite-page-vue.mjs). On npm's they
 * mount, look right and lose everything typed into them, with no error anywhere, so the build stops
 * before that: this holds the part that stops it. The plugin itself runs in every `npm run build`.
 */
class PageVuePluginTest extends TestCase
{
    private function node(string $script): string
    {
        $tool = json_encode('file://'.dirname(__DIR__, 2).'/tools/vite-page-vue.mjs', JSON_UNESCAPED_SLASHES);
        $process = new Process(['node', '--input-type=module', '-e', "const tool = await import({$tool});\n".$script]);
        $process->setTimeout(30);
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        return trim($process->getOutput());
    }

    /** @return list<string> */
    private function found(array $chunks): array
    {
        $bundle = [];
        foreach ($chunks as $file => $chunk) {
            $bundle[$file] = $chunk + ['type' => 'chunk', 'fileName' => $file, 'isEntry' => false, 'facadeModuleId' => null, 'modules' => [], 'imports' => [], 'dynamicImports' => []];
        }

        return json_decode($this->node('console.log(JSON.stringify(tool.npmVueIn('.json_encode($bundle).')));'), true);
    }

    private function form(array $chunk = []): array
    {
        return $chunk + ['isEntry' => true, 'facadeModuleId' => '/app/resources/js/pages/event-edit.js', 'modules' => [
            '/app/resources/js/pages/event-edit.js' => ['renderedLength' => 9000],
            '/app/resources/js/pages/event-edit/EventPolls.vue' => ['renderedLength' => 900],
        ]];
    }

    private const VUE = ['/app/node_modules/@vue/runtime-core/dist/runtime-core.esm-bundler.js' => ['renderedLength' => 500]];

    public function test_npms_vue_is_found_wherever_the_form_would_load_it_from(): void
    {
        // Another page's Vue is none of the form's business.
        $other = ['vue.js' => ['modules' => self::VUE], 'app.js' => ['isEntry' => true, 'facadeModuleId' => '/app/resources/js/app.js', 'imports' => ['vue.js']]];
        $this->assertSame([], $this->found(['event-edit.js' => $this->form()] + $other));

        $module = ['@vue/runtime-core/dist/runtime-core.esm-bundler.js'];
        $this->assertSame($module, $this->found(['event-edit.js' => $this->form(['modules' => self::VUE])]), 'in its own file');
        $this->assertSame($module, $this->found(['event-edit.js' => $this->form(['imports' => ['vue.js']])] + $other), 'in a chunk it shares with another page');
        $this->assertSame($module, $this->found(['event-edit.js' => $this->form(['imports' => ['a.js']]), 'a.js' => ['imports' => ['b.js', 'event-edit.js']], 'b.js' => ['imports' => ['vue.js']]] + $other), 'behind two others');
        $this->assertSame($module, $this->found(['event-edit.js' => $this->form(['dynamicImports' => ['later.js']]), 'later.js' => ['imports' => ['vue.js']]] + $other), 'in one loaded later');
        $this->assertSame([], $this->found(['event-edit.js' => $this->form(['modules' => ['/app/node_modules/vue/index.js' => ['renderedLength' => 0]]])]), 'a module the build dropped is not loaded');

        // A path from Windows.
        $this->assertSame(['vue/dist/vue.js'], $this->found(['event-edit.js' => $this->form(['facadeModuleId' => 'C:\\app\\resources\\js\\pages\\event-edit.js', 'modules' => ['C:\\app\\node_modules\\vue\\dist\\vue.js' => ['renderedLength' => 5]]])]));
    }

    public function test_a_build_without_the_form_is_refused_rather_than_passed(): void
    {
        $said = $this->node('try { tool.npmVueIn({}); console.log("passed"); } catch (e) { console.log(e.message); }');

        $this->assertStringContainsString('no entry /resources/js/pages/event-edit.js', $said);
    }

    public function test_the_build_stops_for_each_page_that_is_mounted_by_the_global_build(): void
    {
        $chunk = fn (string $page, array $modules) => ['type' => 'chunk', 'fileName' => $page, 'isEntry' => true, 'facadeModuleId' => "/app/resources/js/pages/{$page}.js", 'modules' => (object) $modules, 'imports' => [], 'dynamicImports' => []];
        $build = fn (array $form, array $graphic) => $this->node('
            try {
                tool.default().generateBundle.call({ error(message) { throw new Error(message); } }, {}, '.json_encode(['event-edit' => $chunk('event-edit', $form), 'graphic' => $chunk('graphic', $graphic)]).');
                console.log("built");
            } catch (e) { console.log(e.message); }');

        $this->assertSame('built', $build([], []));
        $this->assertStringContainsString("the event form's script would load npm's Vue", $build(self::VUE, []));
        $this->assertStringContainsString("the Events graphic page's script would load npm's Vue", $build([], self::VUE));
    }

    public function test_only_the_forms_own_folder_is_given_the_pages_vue(): void
    {
        $answers = json_decode($this->node('
            const plugin = tool.default();
            console.log(JSON.stringify([
                plugin.enforce,
                plugin.resolveId("vue", "/app/resources/js/pages/event-edit/EventPolls.vue?vue&type=script&setup=true"),
                plugin.resolveId("vue", "C:\\\\app\\\\resources\\\\js\\\\pages\\\\event-edit\\\\EventPolls.vue"),
                plugin.resolveId("vue", "/app/resources/js/pages/graphic/GraphicPosters.vue"),
                plugin.resolveId("vue", "/app/resources/js/components/ColorPicker.vue"),
                plugin.resolveId("flatpickr", "/app/resources/js/pages/event-edit/EventPolls.vue"),
                plugin.resolveId("vue", undefined),
            ]));
        '), true);

        $this->assertSame(['pre', "\0page-vue", "\0page-vue", "\0page-vue", null, null, null], $answers);
    }

    public function test_the_stand_in_is_the_pages_vue_and_says_so_when_it_is_missing(): void
    {
        $said = $this->node('
            const load = () => import("data:text/javascript," + encodeURIComponent(tool.pageVueModule(["ref", "computed", "default", "not-a-name"]) + "\n// " + Math.random()));
            globalThis.window = {};
            const without = await load().then(() => "loaded", (e) => e.message);
            globalThis.window = { Vue: { ref: "the page\'s ref", computed: "the page\'s computed" } };
            const vue = await load();
            console.log(JSON.stringify([without, { ...vue }]));
        ');
        [$without, $vue] = json_decode($said, true);

        $this->assertStringContainsString('public/js/vue.global.prod.js', $without);
        $this->assertStringContainsString('window.Vue is not there', $without);
        ksort($vue);
        $this->assertSame(['computed' => "the page's computed", 'ref' => "the page's ref"], $vue);
    }
}
