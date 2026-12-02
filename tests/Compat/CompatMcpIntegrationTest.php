<?php

namespace Tests\Compat;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Client\Primitives\Tool as McpClientTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class CompatMcpIntegrationTest extends CompatTestCase
{
    public function test_agent_can_use_mcp_server_tool_and_mcp_client_tool_across_versions(): void
    {
        if (! class_exists(Tool::class) || ! class_exists(McpClientTool::class)) {
            $this->markTestSkipped('laravel/mcp is not installed in this harness.');
        }

        config(['ai.providers.openai.key' => 'test-key']);

        $serverTool = new class extends Tool
        {
            protected string $name = 'lookup_order';

            protected string $description = 'Look up an order status by order ID.';

            public function handle(Request $request): Response
            {
                return Response::text('Order '.$request->string('order_id')->toString().' is shipped.');
            }

            public function schema(JsonSchema $schema): array
            {
                return [
                    'order_id' => $schema->string()->required(),
                ];
            }
        };

        $fakeClient = new class extends \Laravel\Mcp\Client
        {
            public function __construct() {}

            public function connected(): bool
            {
                return false;
            }

            public function disconnect(): void {}

            public function callTool(McpClientTool|string $tool, array $arguments = []): \Laravel\Mcp\Client\Schema\ToolResult
            {
                return new \Laravel\Mcp\Client\Schema\ToolResult(
                    content: [['type' => 'text', 'text' => 'Client tool result for '.($arguments['query'] ?? '')]],
                    isError: false,
                );
            }
        };

        $clientTool = McpClientTool::from($fakeClient, [
            'name' => 'search_kb',
            'description' => 'Search knowledge base',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string'],
                ],
                'required' => ['query'],
            ],
        ]);

        Http::fakeSequence('api.openai.com/*')
            ->push([
                'id' => 'resp_mcp_1',
                'status' => 'completed',
                'model' => 'gpt-5.4',
                'output' => [
                    [
                        'type' => 'function_call',
                        'id' => 'fc_1',
                        'call_id' => 'call_1',
                        'name' => 'lookup_order',
                        'arguments' => json_encode(['order_id' => 'ORD-42']),
                    ],
                    [
                        'type' => 'function_call',
                        'id' => 'fc_2',
                        'call_id' => 'call_2',
                        'name' => 'mcp_tools_search_kb',
                        'arguments' => json_encode(['query' => 'refunds']),
                    ],
                ],
                'usage' => ['input_tokens' => 5, 'output_tokens' => 3],
            ])
            ->push([
                'id' => 'resp_mcp_2',
                'status' => 'completed',
                'model' => 'gpt-5.4',
                'output' => [[
                    'type' => 'message',
                    'status' => 'completed',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => 'Order ORD-42 is shipped.',
                    ]],
                ]],
                'usage' => ['input_tokens' => 8, 'output_tokens' => 4],
            ]);

        $response = \Laravel\Ai\agent(
            instructions: 'Use tools when needed.',
            tools: [$serverTool, $clientTool],
        )->prompt('Check order ORD-42');

        $this->assertSame('Order ORD-42 is shipped.', $response->text);
        $this->assertCount(2, $response->toolCalls);
        $this->assertSame('lookup_order', $response->toolCalls[0]->name);
        $this->assertSame('Order ORD-42 is shipped.', $response->toolResults[0]->result);
        $this->assertSame('mcp_tools_search_kb', $response->toolCalls[1]->name);
        $this->assertSame('Client tool result for refunds', $response->toolResults[1]->result);
    }
}
