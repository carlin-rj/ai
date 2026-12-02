<?php

namespace Laravel\Ai\Compat\Database;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\PostgresGrammar as SchemaPostgresGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;
use InvalidArgumentException;
use Laravel\Ai\Embeddings;
use RuntimeException;

class VectorMacros
{
    /**
     * Conditionally register vector database macros when missing on Laravel 8-11.
     */
    public static function register(): void
    {
        static::registerSchemaMacros();
        static::registerBlueprintMacros();
        static::registerBuilderMacros();
    }

    public static function ensureVectorExtensionExists(?string $connection = null): void
    {
        $conn = DB::connection($connection);

        if ($conn->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Vector extension setup in compat mode is only supported on PostgreSQL (pgvector).');
        }

        $conn->statement('CREATE EXTENSION IF NOT EXISTS vector');
    }

    protected static function registerSchemaMacros(): void
    {
        $builderClass = \Illuminate\Database\Schema\Builder::class;

        if (! method_exists($builderClass, 'macro')) {
            return;
        }

        if (! method_exists($builderClass, 'ensureVectorExtensionExists')
            && ! $builderClass::hasMacro('ensureVectorExtensionExists')) {
            $builderClass::macro('ensureVectorExtensionExists', function (?string $connection = null): void {
                /** @var \Illuminate\Database\Schema\Builder $this */
                $conn = $connection ? DB::connection($connection) : $this->getConnection();

                if ($conn->getDriverName() !== 'pgsql') {
                    throw new RuntimeException('Vector extension setup in compat mode is only supported on PostgreSQL (pgvector).');
                }

                $conn->statement('CREATE EXTENSION IF NOT EXISTS vector');
            });
        }
    }

    protected static function registerBlueprintMacros(): void
    {
        if (! method_exists(Blueprint::class, 'vector') && ! Blueprint::hasMacro('vector')) {
            Blueprint::macro('vector', function (string $column, ?int $dimensions = null): Fluent {
                /** @var Blueprint $this */
                $definition = $this->addColumn('vector', $column, compact('dimensions'));

                return $definition;
            });
        }

        if (! method_exists(SchemaPostgresGrammar::class, 'typeVector')
            && ! SchemaPostgresGrammar::hasMacro('typeVector')) {
            SchemaPostgresGrammar::macro('typeVector', function (Fluent $column): string {
                $dimensions = $column->get('dimensions');

                return is_int($dimensions) && $dimensions > 0
                    ? "vector({$dimensions})"
                    : 'vector';
            });
        }
    }

    protected static function registerBuilderMacros(): void
    {
        $applyVectorSearch = static function (QueryBuilder $query, string $column, array|string $value, float $minSimilarity = 0.0, bool $index = true): QueryBuilder {
            $connection = $query->getConnection();

            if ($connection->getDriverName() !== 'pgsql') {
                throw new RuntimeException('whereVectorSimilarTo in compat mode requires PostgreSQL with pgvector.');
            }

            if (is_string($value)) {
                $value = Embeddings::for([$value])->generate()->embeddings[0];
            }

            if (! is_array($value) || $value === []) {
                throw new InvalidArgumentException('Vector similarity search requires a non-empty embedding array or query string.');
            }

            $vectorLiteral = '['.implode(',', array_map('floatval', $value)).']';
            $wrapped = $query->getGrammar()->wrap($column);

            if ($minSimilarity > 0.0) {
                $query->whereRaw("(1 - ({$wrapped} <=> ?::vector)) >= ?", [$vectorLiteral, $minSimilarity]);
            }

            return $query->orderByRaw("{$wrapped} <=> ?::vector", [$vectorLiteral]);
        };

        if (! method_exists(QueryBuilder::class, 'whereVectorSimilarTo')
            && ! QueryBuilder::hasMacro('whereVectorSimilarTo')) {
            QueryBuilder::macro('whereVectorSimilarTo', function (string $column, array|string $value, float $minSimilarity = 0.0, bool $index = true) use ($applyVectorSearch): QueryBuilder {
                /** @var QueryBuilder $this */
                return $applyVectorSearch($this, $column, $value, $minSimilarity, $index);
            });
        }

        if (! method_exists(EloquentBuilder::class, 'whereVectorSimilarTo')
            && ! EloquentBuilder::hasGlobalMacro('whereVectorSimilarTo')) {
            EloquentBuilder::macro('whereVectorSimilarTo', function (string $column, array|string $value, float $minSimilarity = 0.0, bool $index = true) use ($applyVectorSearch): EloquentBuilder {
                /** @var EloquentBuilder $this */
                $applyVectorSearch($this->getQuery(), $column, $value, $minSimilarity, $index);

                return $this;
            });
        }
    }
}
