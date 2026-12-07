<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Blade;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every class of the app that the code names is there, at the address it is named by.
 *
 * PHP looks a class up the moment it runs the line that names it, so a class moved to another
 * folder leaves a 500 wherever its old name was missed, and the places missed are the ones no test
 * runs: a Blade view nothing renders, a config file, an old migration, or a neighbour that called
 * it by its bare name because the two once shared a namespace. So the names are read rather than
 * run: every PHP file is parsed, every view compiled and parsed, each name resolved the way PHP
 * would (its namespace, its imports), and any `App\...` that is no file of app/ fails.
 *
 * The case of a name counts: a Mac finds app/Services/mail/X.php for Mail\X and Linux does not.
 * Comments are not read. A class name written as a string counts when the string is the whole name.
 */
class ClassReferencesExistTest extends TestCase
{
    private const DIRECTORIES = ['app', 'bootstrap', 'config', 'database', 'routes', 'tests'];

    /**
     * Classes a test puts in the app's own namespace, with the reason: they are no file of app/.
     */
    private const DECLARED_BY_A_TEST = [
        // Stands in for rename() as the setup wizard calls it, which only a neighbour can.
        'App\Http\Controllers\Auth\SetupWizardRename',
    ];

    /**
     * Past migrations that name a class where it used to be, which App\Support\OldClassNames finds.
     * A migration is never edited, and a new one names a class where it is. And the two aliases.
     */
    private const MIGRATIONS = [
        '2026_11_26_000000_widen_spam_watch_and_drop_edge_blocks' => ['App\\Services\\SpamWatch', 'App\\Utils\\EdgeAddress'],
        '2026_11_27_000000_name_schedules_that_have_no_name' => ['App\\Utils\\CalendarPrivacy', 'App\\Utils\\ScheduleTypeLabel'],
        'EdgeAddress' => ['App\\Utils\\EdgeAddress'],
        'ScheduleTypeLabel' => ['App\\Utils\\ScheduleTypeLabel'],
    ];

    /**
     * Old names that are a file of app/ all the same, an alias for those migrations (OldClassNamesTest).
     * Nothing else may say one.
     */
    private const ALIASES = ['App\\Utils\\EdgeAddress', 'App\\Utils\\ScheduleTypeLabel'];

    /** @var array<string, true> the names there are: every class file of app/, and every folder */
    private array $known = [];

    private Parser $parser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = (new ParserFactory)->createForHostVersion();
        $this->known = array_fill_keys(self::DECLARED_BY_A_TEST, true);

        foreach ($this->filesIn(app_path()) as $file) {
            $name = 'App\\'.str_replace('/', '\\', substr($file, strlen(app_path()) + 1, -strlen('.php')));

            while ($name !== 'App') {
                $this->known[$name] = true;
                $name = substr($name, 0, (int) strrpos($name, '\\'));
            }
        }

        $this->known = array_diff_key($this->known, array_flip(self::ALIASES));
    }

    public function test_every_class_of_the_app_that_the_code_names_exists(): void
    {
        $missing = [];
        $read = 0;

        foreach (self::DIRECTORIES as $directory) {
            foreach ($this->filesIn(base_path($directory)) as $file) {
                $read++;
                $named = $this->missingIn(file_get_contents($file), $this->relative($file), strings: $directory !== 'tests');
                array_push($missing, ...array_filter($named, fn (string $line) => ! $this->isOldName($line)));
            }
        }

        $this->assertGreaterThan(1500, $read, 'The sweep found almost nothing: have the folders moved?');
        $this->assertSame([], $missing, "Classes that are named and are not there:\n".implode("\n", $missing));
    }

    public function test_every_class_of_the_app_that_a_view_names_exists(): void
    {
        $missing = [];
        $read = 0;

        foreach ($this->filesIn(resource_path('views')) as $file) {
            $read++;
            // The line is the compiled view's, which is close to the view's own.
            array_push($missing, ...$this->missingIn(Blade::compileString(file_get_contents($file)), $this->relative($file), strings: true));
        }

        $this->assertGreaterThan(500, $read, 'The sweep found almost nothing: have the views moved?');
        $this->assertSame([], $missing, "Classes that a view names and that are not there:\n".implode("\n", $missing));
    }

    /** The sweep sees each way a name is written, so a green run means something. */
    public function test_a_name_that_is_not_there_is_found(): void
    {
        $found = fn (string $code) => array_map(
            fn (string $line) => substr($line, strrpos($line, ' ') + 1),
            $this->missingIn($code, 'x', strings: true),
        );

        $this->assertSame(['App\Utils\NoSuch'], $found('<?php \App\Utils\NoSuch::go();'));
        $this->assertSame(['App\Utils\NoSuch'], $found('<?php namespace App\Http; use App\Utils\NoSuch; class A {}'));
        $this->assertSame(['App\Utils\NoSuch'], $found('<?php use App\Utils\{UrlUtils, NoSuch};'));
        $this->assertSame(['App\Utils\NoSuch'], $found('<?php use App\Utils\NoSuch as Other; Other::go();'));
        // A neighbour called by its bare name, which is what a move leaves behind.
        $this->assertSame(['App\Utils\NoSuch'], $found('<?php namespace App\Utils; class A { function b(NoSuch $c) {} }'));
        $this->assertSame(['App\Utils\NoSuch'], $found('<?php return ["x" => "\\\\App\\\\Utils\\\\NoSuch"];'));
        $this->assertSame(['App\Utils\NoSuch'], $found('<?php return ["App\\\\Utils\\\\NoSuch::go"];'));
        // The case a Mac forgives.
        $this->assertSame(['App\utils\UrlUtils'], $found('<?php \App\utils\UrlUtils::encodeId(1);'));
        // In a view: an echo, a component's bound attribute, a @php block.
        $this->assertSame(['App\Utils\NoSuch'], $found(Blade::compileString('{{ \App\Utils\NoSuch::go() }}')));
        $this->assertSame(['App\Utils\NoSuch'], $found(Blade::compileString('<x-link :href="\App\Utils\NoSuch::go()">x</x-link>')));
        $this->assertSame(['App\Utils\NoSuch'], $found(Blade::compileString("@php\nuse App\\Utils\\NoSuch;\n@endphp")));

        $this->assertSame([], $found('<?php namespace App\Utils; use App\Services\{Mail}; UrlUtils::encodeId(1); strlen("App"); \App\Models\Role::find(1); // \App\Utils\NoSuch'));
    }

    /** Whether a "file:line name" is a past migration's, listed above, for a class that is found by it. */
    private function isOldName(string $line): bool
    {
        [$place, $name] = explode(' ', $line);

        return in_array($name, self::MIGRATIONS[basename(explode(':', $place)[0], '.php')] ?? [], true) && class_exists($name);
    }

    /** @return list<string> "file:line name" for each name of app/ in $code that is not there */
    private function missingIn(string $code, string $file, bool $strings): array
    {
        // Parsing is the cost, and most views name no class of the app. A file of app/ (or a test)
        // may name a neighbour with no "App\" in sight, but not without a namespace line that has it.
        if (! str_contains($code, 'App\\')) {
            return [];
        }

        $names = new class($strings) extends NodeVisitorAbstract
        {
            /** @var array<string, int> name => line */
            public array $found = [];

            /** @var array<int, true> names that are not a class: a function's, a constant's, the namespace's own */
            private array $other = [];

            public function __construct(private bool $strings) {}

            public function enterNode(Node $node): ?int
            {
                if ($node instanceof Node\Stmt\Use_ || $node instanceof Node\Stmt\GroupUse) {
                    $prefix = $node instanceof Node\Stmt\GroupUse ? $node->prefix.'\\' : '';

                    foreach ($node->uses as $use) {
                        if (($node->type ?: $use->type) !== Node\Stmt\Use_::TYPE_FUNCTION && ($node->type ?: $use->type) !== Node\Stmt\Use_::TYPE_CONSTANT) {
                            $this->found += [$prefix.$use->name => $use->getStartLine()];
                        }
                    }

                    return NodeVisitorAbstract::DONT_TRAVERSE_CHILDREN;
                }

                if (($node instanceof Node\Expr\FuncCall || $node instanceof Node\Expr\ConstFetch || $node instanceof Node\Stmt\Namespace_) && $node->name instanceof Node) {
                    $this->other[spl_object_id($node->name)] = true;
                }

                if ($node instanceof Node\Name && ! isset($this->other[spl_object_id($node)])) {
                    $this->found += [$node->toString() => $node->getStartLine()];
                }

                // Where a string is a class name it is the whole of it, or the class of a callable.
                if ($this->strings && $node instanceof Node\Scalar\String_ && preg_match('/^\\\\?(App(?:\\\\[A-Z]\w*)+)(?:(?:::|@)\w+)?$/', $node->value, $match)) {
                    $this->found += [$match[1] => $node->getStartLine()];
                }

                return null;
            }
        };

        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver);
        $traverser->addVisitor($names);
        $traverser->traverse($this->parser->parse($code));

        $missing = [];

        foreach ($names->found as $name => $line) {
            if (str_starts_with($name, 'App\\') && ! isset($this->known[$name])) {
                $missing[] = $file.':'.$line.' '.$name;
            }
        }

        return $missing;
    }

    /** @return iterable<string> */
    private function filesIn(string $directory): iterable
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php' && ! str_starts_with($file->getPathname(), base_path('bootstrap/cache'))) {
                yield $file->getPathname();
            }
        }
    }

    private function relative(string $path): string
    {
        return substr($path, strlen(base_path()) + 1);
    }
}
