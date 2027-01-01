<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Where the header's editor puts things (resources/js/pages/graphic/header-design.js): a logo added
 * never lands over a text or past an edge, however many there are and whatever their shape.
 */
class HeaderDesignScriptTest extends TestCase
{
    /** Runs a script with the module's functions in `d`, and a few of its own to build and to measure with. */
    private function node(string $script): mixed
    {
        $module = json_encode('data:text/javascript;base64,'.base64_encode((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/pages/graphic/header-design.js')), JSON_UNESCAPED_SLASHES);
        $process = new Process(['node', '--input-type=module', '-e', "const d = await import({$module});\n".<<<'JS'
            const text = (x, y) => ({ kind: 'text', text: 'Town *Board*', x, y, size: 0.22 });
            const logo = (ratio, round) => ({ kind: 'picture', row: true, ratio, round, x: 0.5, y: 0.5, size: 0.3 });
            const start = (...items) => ({ height: 0.14, color: '#eeeeee', picture: null, items });
            const box = (design) => (item) => {
                if (item.kind !== 'picture') { return d.boxOf(item, null, design.height); }
                const wide = item.size * design.height * (item.round ? 1 : item.ratio);
                return { x: item.x - wide / 2, y: item.y - item.size / 2, w: wide, h: item.size, ratio: item.ratio };
            };
            // What is wrong with a header: a thing past an edge, or two over each other.
            const wrong = (design) => {
                const at = box(design);
                const all = design.items.filter((item) => item.kind !== 'strip').map((item) => [item, at(item)]);
                const found = [];
                all.forEach(([item, a], i) => {
                    if (a.x < -0.001 || a.y < -0.001 || a.x + a.w > 1.001 || a.y + a.h > 1.001) { found.push(['edge', i]); }
                    all.slice(i + 1).forEach(([, b], j) => { if (a.x < b.x + b.w - 0.0005 && b.x < a.x + a.w - 0.0005 && a.y < b.y + b.h - 0.0005 && b.y < a.y + a.h - 0.0005) { found.push(['over', i, i + 1 + j]); } });
                });
                return found;
            };
            const shapes = [1, 2.5, 0.6, 1, 4, 1.3, 1, 0.8, 3, 1, 1, 1.8, 0.5, 1, 2, 1, 6, 1, 0.9];
            const say = (value) => console.log(JSON.stringify(value));
        JS."\n".$script]);
        $process->setTimeout(30);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        return json_decode(trim($process->getOutput()), true);
    }

    public function test_all_the_venues_at_once_stand_in_even_rows_under_the_text(): void
    {
        foreach (['true', 'false'] as $round) {
            foreach (['true', 'false'] as $rtl) {
                [$wrong, $height, $sizes, $lines, $textTop] = $this->node(<<<JS
                    const design = start(text(0.5, 0.5));
                    const logos = shapes.map((ratio) => logo(ratio, {$round}));
                    design.items.push(...logos);
                    d.addToRow(design, logos, box(design), {$rtl});
                    say([wrong(design), design.height, [...new Set(logos.map((item) => item.size))], [...new Set(logos.map((item) => item.y))], design.items[0].y * design.height]);
                JS);
                $this->assertSame([], $wrong, "round {$round}, rtl {$rtl}");
                $this->assertGreaterThan(0.14, $height, 'nineteen logos need a taller header');
                $this->assertCount(2, $lines);
                $this->assertEqualsWithDelta(0.07, $textTop, 0.001, 'the text stays where it was');
                if ($round === 'true') {
                    $this->assertCount(1, $sizes, 'all as large');
                }
            }
        }
    }

    public function test_logos_added_one_after_another_never_cover_a_text_nor_each_other(): void
    {
        foreach (['true', 'false'] as $round) {
            $found = $this->node(<<<JS
                const design = start(text(0.3, 0.3), { kind: 'strip', x: 0.5, y: 0.3, width: 0.9, size: 0.5 }, text(0.7, 0.3));
                const found = [];
                shapes.concat(shapes).forEach((ratio, i) => {
                    const added = logo(ratio, {$round});
                    design.items.push(added);
                    d.addToRow(design, [added], box(design), false);
                    const bad = wrong(design);
                    if (bad.length) { found.push([i, bad]); }
                });
                say(found);
            JS);
            $this->assertSame([], $found, "round {$round}");
        }
    }

    public function test_a_row_its_owner_moved_is_left_as_it_is(): void
    {
        $this->assertSame([true, true, []], $this->node(<<<'JS'
            const design = start(text(0.5, 0.25));
            design.height = 0.3;
            const logos = [1, 1, 1].map((ratio) => logo(ratio, true));
            design.items.push(...logos);
            d.addToRow(design, logos, box(design), false);
            logos.forEach((item, i) => d.moved(item, 0.1 + i * 0.1, item.y));
            const before = JSON.stringify(logos);
            const one = logo(2, true);
            design.items.push(one);
            d.addToRow(design, [one], box(design), false);
            say([before === JSON.stringify(logos), one.size === logos[0].size, wrong(design)]);
        JS));
    }

    public function test_a_picture_and_a_text_take_the_free_place_nearest_to_the_middle(): void
    {
        $this->assertSame([[], [], []], $this->node(<<<'JS'
            const design = start(text(0.5, 0.5));
            const results = [];
            [(item) => d.place(design, item, box(design), false), (item) => d.placeText(design, item, box(design), false)].forEach((put, i) => {
                const item = i ? text(0.5, 0.5) : { ...logo(3, false), row: false };
                design.items.push(item);
                put(item);
                results.push(wrong(design));
            });
            // A header with no room at all: it grows, and nothing lands on anything.
            const full = start({ ...logo(7, false), size: 0.98 });
            const line = text(0.5, 0.5);
            full.items.push(line);
            d.placeText(full, line, box(full), false);
            say([...results, wrong(full)]);
        JS));
    }

    public function test_the_selected_words_are_put_between_stars(): void
    {
        $cases = [
            ['Board 01/01', 0, 5, '*Board* 01/01'],
            ['Board 01/01', 2, 2, '*Board* 01/01'],
            ['*Board* 01/01', 1, 6, 'Board 01/01'],
            ['*Board* 01/01', 0, 13, '*Board 01/01*'],
            ['on {day_pad}/{month_pad} now', 5, 8, 'on *{day_pad}*/{month_pad} now'],
            ['לוח 01/01', 0, 4, '*לוח* 01/01'],
            ['', 0, 0, ''],
            ['a b', 1, 2, 'a b'],
        ];
        $done = $this->node('say('.json_encode($cases).'.map(([line, from, to]) => d.marked(line, from, to)));');
        $this->assertSame(array_column($cases, 3), $done);
    }

    public function test_a_text_is_read_against_the_strip_it_stands_on(): void
    {
        $this->assertSame(['#5a9a88', '#eeeeee', '#111111', '', true, true], $this->node(<<<'JS'
            const design = start({ kind: 'strip', x: 0.5, y: 0.5, width: 0.5, size: 0.4, color: '#5a9a88' }, text(0.5, 0.5), text(0.9, 0.5), { ...text(0.5, 0.5), band: '#111111' });
            const pictured = { ...design, picture: 'x.png' };
            say([d.groundOf(design.items[1], design), d.groundOf(design.items[2], design), d.groundOf(design.items[3], design), d.groundOf(pictured.items[2], pictured),
                d.contrast('#d6a326', '#5a9a88') < 3, d.contrast(d.secondColor('#5a9a88', '#423022'), '#5a9a88') > 4]);
        JS));
    }

    public function test_a_line_typed_longer_gets_out_of_the_way_of_what_is_beside_it(): void
    {
        $this->assertSame([true, [], false, true], $this->node(<<<'JS'
            const design = start(text(0.5, 0.5), { ...logo(1, true), x: 0.66, size: 0.6 });
            // As drawn: half the header wide, and into the logo.
            const long = (item) => item.kind === 'text' ? { x: item.x - item.size * 1.2, y: item.y - item.size * 0.65, w: item.size * 2.4, h: item.size * 1.3 } : box(design)(item);
            const went = d.refit(design, design.items[0], long, false);
            const [a, b] = design.items.map(long);
            say([went, a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h ? 'over' : [], d.refit(design, design.items[0], long, false), a.x >= 0]);
        JS));
    }

    public function test_a_strip_reaches_behind_all_of_its_line_and_is_warned_of_for_its_letters(): void
    {
        $this->assertSame([true, true, false, true, false], $this->node(<<<'JS'
            const design = start({ ...text(0.3, 0.5), mark: '', color: '#222222' }, { ...text(0.6, 0.5), color: '#222222', mark: '#d6a326' }, { ...logo(1, true), y: 0.9 });
            const place = d.underLine(design, design.items[0], box(design));
            const [a, b] = design.items.slice(0, 2).map(box(design));
            const strip = { kind: 'strip', color: '#5a9a88', ...place };
            design.items.unshift(strip);
            const said = design.items.slice(1, 3).map((line) => d.isFaint(line, design));
            strip.color = '#103b30';
            say([place.x - place.width / 2 < a.x, place.x + place.width / 2 > b.x + b.w, ...said, d.stripUnder(design.items[3], design) === strip]);
        JS));
    }

    public function test_a_line_is_named_by_what_it_reads_today(): void
    {
        $this->assertSame(['Out Friday 01/01', 'Name {year}'], $this->node(<<<'JS'
            const tokens = [{ token: '{day_pad}/{month_pad}', label: 'Today', value: '01/01' }, { token: '{day_name}', label: 'Day', value: '' }, { token: '{schedule_name}', label: 'Name', value: '' }];
            say([d.spoken('*Out* {day_name} {day_pad}/{month_pad}', tokens, { '{day_name}': 'Friday' }), d.spoken('{schedule_name} {year}', tokens, {})]);
        JS));
    }

    public function test_the_first_logo_is_the_right_one_where_people_read_from_the_right(): void
    {
        $this->assertSame([true, false], $this->node(<<<'JS'
            const first = (rtl) => { const design = start(logo(1, true), logo(2, true)); d.arrange(design, design.items, box(design), rtl); return design.items[0].x > design.items[1].x; };
            say([first(true), first(false)]);
        JS));
    }
}
