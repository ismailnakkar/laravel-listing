<?php

declare(strict_types=1);

namespace Listing;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use InvalidArgumentException;
use ReflectionEnum;

/** @internal One filter: how its input narrows to a type, and the condition it adds. */
final readonly class Filter
{
    private function __construct(
        public string $key,
        private Closure $read,
        private Closure $apply,
    ) {}

    public static function int(string $key, string|Closure $column, int $max): self
    {
        return new self($key, fn (mixed $input): ?int => Input::naturalInt($input, $max), self::where($column));
    }

    public static function text(string $key, string|Closure $column, int $max): self
    {
        return new self($key, fn (mixed $input): ?string => Input::string($input, $max), self::where($column));
    }

    /** '0' is false, not absent: "No" is an answer. */
    public static function flag(string $key, string|Closure $column): self
    {
        return new self($key, fn (mixed $input): ?bool => match (Input::string($input)) {
            '1'     => true,
            '0'     => false,
            default => null,
        }, self::where($column));
    }

    /** @param  class-string<BackedEnum>  $enum */
    public static function enum(string $key, string $enum, string|Closure $column): self
    {
        return new self($key, self::caseOf($enum), self::where($column));
    }

    /**
     * PostgreSQL casts each column to text, so a number, date or uuid can be searched.
     *
     * @param  string|Expression|non-empty-list<string|Expression>  $columns
     */
    public static function search(string $key, string|Expression|array $columns, int $max): self
    {
        return new self($key, fn (mixed $input): ?string => Input::string($input, $max), function (Builder $query, string $term) use ($columns): void {
            $pattern = self::likePattern($term);
            $grammar = $query->getQuery()->getGrammar();
            $like = $grammar instanceof PostgresGrammar ? "(%s)::text ilike ? escape '!'" : "%s like ? escape '!'";

            $query->where(function (Builder $query) use ($columns, $grammar, $like, $pattern): void {
                foreach (is_array($columns) ? $columns : [$columns] as $column) {
                    $query->orWhereRaw(sprintf($like, $grammar->wrap($column)), [$pattern]);
                }
            });
        });
    }

    public function read(mixed $input): mixed
    {
        return ($this->read)($input);
    }

    /** @param  Builder<*>  $query */
    public function apply(Builder $query, mixed $value): void
    {
        if ($value !== null) {
            ($this->apply)($query, $value);
        }
    }

    private static function where(string|Closure $column): Closure
    {
        return $column instanceof Closure ? $column : fn (Builder $query, mixed $value) => $query->where($column, $value);
    }

    /**
     * An int-backed enum reads digits only, as (int) 'nope' is 0 and 0 can be a case. A pure enum throws here, at
     * declaration, not on the first value.
     *
     * @param  class-string<BackedEnum>  $enum
     */
    private static function caseOf(string $enum): Closure
    {
        $reflection = new ReflectionEnum($enum);

        if (! $reflection->isBacked()) {
            throw new InvalidArgumentException("[{$enum}] is not a backed enum.");
        }

        $int = $reflection->getBackingType()->getName() === 'int';

        return function (mixed $input) use ($enum, $int): ?BackedEnum {
            $value = Input::string($input);

            if ($value === null || ($int && ! ctype_digit($value))) {
                return null;
            }

            return $enum::tryFrom($int ? (int)$value : $value);
        };
    }

    /** `!` is the escape, as it is plain text in every database. */
    private static function likePattern(string $term): string
    {
        return '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
