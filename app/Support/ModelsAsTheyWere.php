<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;

/**
 * The models a transaction is handed, as they were before its first try.
 *
 * A deadlock undoes the rows and not the objects: a model the first try saved believes that it is
 * stored and has nothing to write, so the second try would skip its row and commit without it.
 * restore() gives the same instances back what they held, because the caller goes on to read them.
 * What they had loaded is dropped and read again: a related model may have been saved as well.
 */
final class ModelsAsTheyWere
{
    /** @var list<array{0: Model, 1: array<string, mixed>}> */
    private array $kept = [];

    public function __construct(?Model ...$models)
    {
        foreach (array_filter($models) as $model) {
            $this->kept[] = [$model, self::inside($model, fn () => get_object_vars($this))];
        }
    }

    public function restore(): void
    {
        foreach ($this->kept as [$model, $held]) {
            self::inside($model, function () use ($held) {
                foreach ($held as $property => $value) {
                    $this->{$property} = $value;
                }
            });
            $model->unsetRelations();
        }

        // What a model remembers of its own queries (User::editor()).
        Once::flush();
    }

    private static function inside(Model $model, Closure $work): mixed
    {
        return Closure::bind($work, $model, $model::class)();
    }
}
