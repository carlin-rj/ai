<?php

namespace Laravel\Ai\Compat\Database;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Database\Schema\Grammars\Grammar as SchemaGrammar;
use Illuminate\Database\Schema\Grammars\MySqlGrammar as SchemaMySqlGrammar;
use Illuminate\Database\Schema\Grammars\PostgresGrammar as SchemaPostgresGrammar;
use Illuminate\Support\Facades\DB;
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
        if (method_exists(SchemaBuilder::class, 'macro')) {
            if (! method_exists(SchemaBuilder::class, 'ensureVectorExtensionExists')
                && ! SchemaBuilder::hasMacro('ensureVectorExtensionExists')) {
                SchemaBuilder::macro('ensureVectorExtensionExists', function (?string $connection = null): void {
                    /** @var SchemaBuilder $this */
                    $conn = $connection ? DB::connection($connection) : $this->getConnection();

                    if ($conn->getDriverName() !== 'pgsql') {
                        throw new RuntimeException('Vector extension setup in compat mode is only supported on PostgreSQL (pgvector).');
                    }

                    $conn->statement('CREATE EXTENSION IF NOT EXISTS vector');
                });
            }

            return;
        }

        // On Laravel 8-9, Schema\Builder is not Macroable; use CompatPostgresConnection
        // so Schema::ensureVectorExtensionExists() works natively when no custom resolver exists.
        if (Connection::getResolver('pgsql') === null) {
            Connection::resolverFor('pgsql', static function ($connection, $database, $prefix, $config): CompatPostgresConnection {
                return new CompatPostgresConnection($connection, $database, $prefix, $config);
            });
        }
    }

    protected static function registerBlueprintMacros(): void
    {
        if (! method_exists(Blueprint::class, 'vector') && ! Blueprint::hasMacro('vector')) {
            Blueprint::macro('vector', function (string $column, ?int $dimensions = null): Fluent {
                /** @var Blueprint $this */
                return $this->addColumn('vector', $column, compact('dimensions'));
            });
        }

        if (! method_exists(Blueprint::class, 'vectorIndex') && ! Blueprint::hasMacro('vectorIndex')) {
            Blueprint::macro('vectorIndex', function (
                string|array $columns,
                ?string $name = null,
                string $algorithm = 'hnsw',
                string $operatorClass = 'vector_cosine_ops',
            ): Fluent {
                /** @var Blueprint $this */
                $columns = (array) $columns;
                $indexName = $name ?: $this->createIndexName('vector', $columns);
                $command = $this->indexCommand('vectorIndex', $columns, $indexName, $algorithm);
                $command->operatorClass = $operatorClass;

                return $command;
            });
        }

        // Grammar::$macros is static-shared across SchemaPostgresGrammar and SchemaMySqlGrammar
        // on Laravel 8-11, so dispatch by $this instance inside a single shared macro.
        if (! method_exists(SchemaPostgresGrammar::class, 'typeVector')
            && ! SchemaGrammar::hasMacro('typeVector')) {
            SchemaGrammar::macro('typeVector', function (Fluent $column): string {
                /** @var SchemaGrammar $this */
                $dimensions = $column->get('dimensions');

                if ($this instanceof SchemaPostgresGrammar || $this instanceof SchemaMySqlGrammar) {
                    return is_int($dimensions) && $dimensions > 0
                        ? "vector({$dimensions})"
                        : 'vector';
                }

                throw new RuntimeException(sprintf('The vector column type is not supported by grammar [%s].', static::class));
            });
        }

        if (! method_exists(SchemaPostgresGrammar::class, 'compileVectorIndex')
            && ! SchemaGrammar::hasMacro('compileVectorIndex')) {
            SchemaGrammar::macro('compileVectorIndex', function (Blueprint $blueprint, Fluent $command): string {
                /** @var SchemaGrammar $this */
                if ($this instanceof SchemaPostgresGrammar) {
                    $algorithm = $command->algorithm ?: 'hnsw';
                    $operatorClass = $command->operatorClass ?: 'vector_cosine_ops';
                    $columns = implode(', ', array_map(
                        fn (string $column): string => $this->wrap($column).' '.$operatorClass,
                        (array) $command->columns,
                    ));

                    return sprintf(
                        'create index %s on %s using %s (%s)',
                        $this->wrap($command->index),
                        $this->wrapTable($blueprint),
                        $algorithm,
                        $columns,
                    );
                }

                if ($this instanceof SchemaMySqlGrammar) {
                    return sprintf(
                        'alter table %s add vector index %s(%s)',
                        $this->wrapTable($blueprint),
                        $this->wrap($command->index),
                        $this->columnize((array) $command->columns),
                    );
                }

                throw new RuntimeException(sprintf('Vector indexes are not supported by grammar [%s].', static::class));
            });
        }
    }

    protected static function registerBuilderMacros(): void
    {
        $applyVectorSearch = static function (QueryBuilder $query, string $column, array|string $value, float $minSimilarity = 0.0, bool $index = true): QueryBuilder {
            $driver = $query->getConnection()->getDriverName();

            if (! in_array($driver, ['pgsql', 'mariadb'], true)) {
                throw new RuntimeException('whereVectorSimilarTo in compat mode requires PostgreSQL (pgvector) or MariaDB 11.7+.');
            }

            if (is_string($value)) {
                $value = Embeddings::for([$value])->generate()->embeddings[0];
            }

            if (! is_array($value) || $value === []) {
                throw new InvalidArgumentException('Vector similarity search requires a non-empty embedding array or query string.');
            }

            $vectorLiteral = '['.implode(',', array_map('floatval', $value)).']';
            $wrapped = $query->getGrammar()->wrap($column);
            $maxDistance = 1 - $minSimilarity;

            if ($driver === 'mariadb') {
                if ($minSimilarity > 0.0) {
                    $query->whereRaw("VEC_DISTANCE_COSINE({$wrapped}, VEC_FromText(?)) <= ?", [$vectorLiteral, $maxDistance]);
                }

                return $query->orderByRaw("VEC_DISTANCE_COSINE({$wrapped}, VEC_FromText(?))", [$vectorLiteral]);
            }

            if ($minSimilarity > 0.0) {
                $query->whereRaw("{$wrapped} <=> ?::vector <= ?", [$vectorLiteral, $maxDistance]);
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
