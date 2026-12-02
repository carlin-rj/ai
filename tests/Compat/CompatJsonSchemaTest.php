<?php

namespace Tests\Compat;

use Illuminate\Contracts\JsonSchema\JsonSchema as JsonSchemaContract;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\AnyOfType;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Promptable;
use Laravel\Ai\Schema\SchemaNormalizer;
use Laravel\Ai\Tools\Request;
use ReflectionClass;

use function Laravel\Ai\agent;
use function Laravel\Ai\generate_fake_data_for_json_schema_type;

class CompatJsonSchemaTest extends CompatTestCase
{
    public function test_json_schema_resolves_from_compat_when_framework_lacks_native_package(): void
    {
        $factory = new JsonSchemaTypeFactory;
        $this->assertInstanceOf(JsonSchemaContract::class, $factory);

        $schema = new ObjectSchema([
            'title' => $factory->string()->description('Article title')->required(),
            'tags' => $factory->array()->items($factory->string())->min(1)->max(3),
            'score' => $factory->integer()->min(0)->max(100),
            'published' => $factory->boolean(),
        ]);

        $array = $schema->toArray();

        $this->assertSame('object', $array['type']);
        $this->assertFalse($array['additionalProperties']);
        $this->assertSame(['title'], $array['required']);
        $this->assertSame('string', $array['properties']['title']['type']);

        if ((int) explode('.', $this->app->version())[0] < 12
            && ! is_file(__DIR__.'/../../vendor/illuminate/json-schema/JsonSchema.php')) {
            $reflection = new ReflectionClass(JsonSchema::class);
            $this->assertStringContainsString('compat'.DIRECTORY_SEPARATOR.'Illuminate'.DIRECTORY_SEPARATOR.'JsonSchema', (string) $reflection->getFileName());
        }
    }

    public function test_schema_normalizer_and_fake_data_generator_work(): void
    {
        $raw = [
            'type' => 'object',
            'properties' => [
                'choice' => [
                    'anyOf' => [
                        ['type' => 'string', 'minLength' => 1],
                        ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'name' => ['type' => 'string', 'format' => 'email'],
            ],
            'required' => ['name'],
        ];

        $normalized = SchemaNormalizer::normalize($raw);
        $type = JsonSchema::fromArray($normalized);

        if (class_exists(AnyOfType::class)) {
            $this->assertArrayHasKey('anyOf', $normalized['properties']['choice']);
        }

        $fake = generate_fake_data_for_json_schema_type($type);

        $this->assertIsArray($fake);
        $this->assertSame('user@example.com', $fake['name']);
    }

    public function test_structured_output_agent_and_tool_schema_work_via_http_fake(): void
    {
        config(['ai.providers.openai.key' => 'test-key']);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'id' => 'resp_struct_1',
                'status' => 'completed',
                'model' => 'gpt-5.4',
                'output' => [[
                    'type' => 'message',
                    'status' => 'completed',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode(['summary' => 'Compat works', 'rating' => 5]),
                    ]],
                ]],
                'usage' => ['input_tokens' => 5, 'output_tokens' => 4],
            ]),
        ]);

        $agent = new class implements Agent, HasStructuredOutput
        {
            use Promptable;

            public function instructions(): string
            {
                return 'Return structured summary.';
            }

            public function schema(JsonSchemaContract $schema): array
            {
                return [
                    'summary' => $schema->string()->required(),
                    'rating' => $schema->integer()->min(1)->max(5)->required(),
                ];
            }
        };

        $response = $agent->prompt('Summarize');

        $this->assertSame('Compat works', $response->structured['summary']);
        $this->assertSame(5, $response->structured['rating']);

        $tool = new class implements Tool
        {
            public function description(): string
            {
                return 'Echo';
            }

            public function handle(Request $request): string
            {
                return $request->string('text')->toString();
            }

            public function schema(JsonSchemaContract $schema): array
            {
                return [
                    'text' => $schema->string()->required(),
                ];
            }
        };

        $adHoc = agent(
            instructions: 'Test',
            tools: [$tool],
            schema: fn (JsonSchemaContract $s): array => ['ok' => $s->boolean()->required()],
        );

        $this->assertInstanceOf(HasStructuredOutput::class, $adHoc);
    }
}
