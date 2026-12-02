<?php

namespace Tests\Compat;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\DB;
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
                $table->vectorIndex('embedding');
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
        $this->assertStringContainsString('using hnsw', $statements[1]);
        $this->assertStringContainsString('vector_cosine_ops', $statements[1]);

        if ((int) explode('.', $this->app->version())[0] < 12) {
            $mysqlConnection = new MySqlConnection($pdo, 'forge', '', ['driver' => 'mariadb']);
            $mysqlConnection->useDefaultSchemaGrammar();
            $mysqlBuilder = $mysqlConnection->getSchemaBuilder();

            $mysqlBlueprint = Closure::bind(
                fn (): Blueprint => $this->createBlueprint('documents', function (Blueprint $table): void {
                    $table->vector('embedding', dimensions: 1536);
                    $table->vectorIndex('embedding');
                }),
                $mysqlBuilder,
                $mysqlBuilder,
            )();

            $mysqlToSql = new ReflectionMethod($mysqlBlueprint, 'toSql');
            $mysqlStatements = $mysqlToSql->getNumberOfParameters() === 0
                ? $mysqlBlueprint->toSql()
                : $mysqlBlueprint->toSql($mysqlConnection, $mysqlConnection->getSchemaGrammar());

            $this->assertStringContainsString('vector(1536)', $mysqlStatements[0]);
            $this->assertStringContainsString('vector index', $mysqlStatements[1]);
        }
    }

    public function test_where_vector_similar_to_builds_pgvector_and_mariadb_queries_and_embeds_strings(): void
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
        $this->assertEqualsWithDelta(0.3, $bindings[1], 1e-9);
        $this->assertSame('[0.1,0.2,0.3]', $bindings[2]);

        if ((int) explode('.', $this->app->version())[0] < 12) {
            $mariaConnection = new MySqlConnection($pdo, 'forge', '', ['driver' => 'mariadb']);
            $mariaConnection->useDefaultQueryGrammar();
            $mariaQuery = $mariaConnection->query()->from('documents')->whereVectorSimilarTo('embedding', [0.4, 0.5, 0.6], minSimilarity: 0.8);

            $this->assertStringContainsString('VEC_DISTANCE_COSINE', $mariaQuery->toSql());
            $this->assertStringContainsString('VEC_FromText', $mariaQuery->toSql());
        }

        $tool = SimilaritySearch::usingModel($model::class, 'embedding', minSimilarity: 0.5);
        $this->assertInstanceOf(SimilaritySearch::class, $tool);
    }

    public function test_schema_ensure_vector_extension_exists_works_natively_across_versions(): void
    {
        if ((int) explode('.', $this->app->version())[0] >= 12) {
            $this->markTestSkipped('Native Laravel 12+ handles vector extension natively.');
        }

        $executed = [];
        $pdo = new class($executed) extends \PDO
        {
            public function __construct(public array &$executed) {}

            public function prepare($statement, $options = []): \PDOStatement|false
            {
                $this->executed[] = $statement;

                return new class extends \PDOStatement
                {
                    public function execute($params = null): bool
                    {
                        return true;
                    }
                };
            }
        };

        config(['database.connections.compat_pgsql_test' => [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'database' => 'forge',
            'username' => 'forge',
            'password' => '',
        ]]);

        $connection = DB::connection('compat_pgsql_test');
        $connection->setPdo($pdo);

        Schema::connection('compat_pgsql_test')->ensureVectorExtensionExists();

        $this->assertContains('CREATE EXTENSION IF NOT EXISTS vector', $executed);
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
