<?php

namespace Tests\Compat;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Compat\Database\VectorMacros;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Tools\SimilaritySearch;
use ReflectionMethod;
use RuntimeException;

class CompatVectorMacrosTest extends CompatTestCase
{
    public function test_blueprint_vector_macro_compiles_pgvector_column(): void
    {
        $pdo = new class extends \PDO
        {
            public function __construct() {}
        };

        $pgConnection = new PostgresConnection($pdo, 'forge', '', ['driver' => 'pgsql']);
        $pgConnection->useDefaultSchemaGrammar();
        $builder = $pgConnection->getSchemaBuilder();

        $blueprint = Closure::bind(
            fn (): Blueprint => $this->createBlueprint('documents', function (Blueprint $table): void {
                $table->vector('embedding', dimensions: 1536);
            }),
            $builder,
            $builder,
        )();

        $toSql = new ReflectionMethod($blueprint, 'toSql');
        $statements = $toSql->getNumberOfParameters() === 0
            ? $blueprint->toSql()
            : $blueprint->toSql($pgConnection, $pgConnection->getSchemaGrammar());

        $this->assertNotEmpty($statements);
        $this->assertStringContainsString('vector(1536)', $statements[0]);
    }

    public function test_where_vector_similar_to_builds_pgvector_query_and_embeds_strings(): void
    {
        Embeddings::fake([[[0.1, 0.2, 0.3]]]);

        $pdo = new class extends \PDO
        {
            public function __construct() {}
        };

        $pgConnection = new PostgresConnection($pdo, 'forge', '', ['driver' => 'pgsql']);
        $pgConnection->useDefaultQueryGrammar();

        $model = new class extends Model
        {
            protected $table = 'documents';
        };

        $query = $pgConnection->query()->from('documents')->whereVectorSimilarTo('embedding', 'search text', minSimilarity: 0.7);
        $sql = $query->toSql();
        $bindings = $query->getBindings();

        $this->assertStringContainsString('<=>', $sql);
        $this->assertSame('[0.1,0.2,0.3]', $bindings[0]);
        $this->assertSame(0.7, $bindings[1]);
        $this->assertSame('[0.1,0.2,0.3]', $bindings[2]);

        $tool = SimilaritySearch::usingModel($model::class, 'embedding', minSimilarity: 0.5);
        $this->assertInstanceOf(SimilaritySearch::class, $tool);
    }

    public function test_non_pgsql_connection_throws_clear_exception_for_vector_extension(): void
    {
        if ((int) explode('.', $this->app->version())[0] >= 12) {
            $this->markTestSkipped('Native Laravel 12+ handles vector extension natively.');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PostgreSQL');

        if (method_exists(SchemaBuilder::class, 'macro')) {
            Schema::ensureVectorExtensionExists();
        } else {
            VectorMacros::ensureVectorExtensionExists();
        }
    }
}
