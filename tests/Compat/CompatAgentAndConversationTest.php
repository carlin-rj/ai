<?php

namespace Tests\Compat;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Ai;
use Laravel\Ai\AiManager;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Promptable;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Tools\Request;
use Ramsey\Uuid\UuidInterface;

use function Laravel\Ai\agent;

class CompatAgentAndConversationTest extends CompatTestCase
{
    public function test_agent_fake_works(): void
    {
        Ai::fakeAgent(AnonymousAgent::class, ['Fake reply']);
        $fakeResponse = agent('Be concise')->prompt('Hi');
        $this->assertSame('Fake reply', $fakeResponse->text);
    }

    public function test_http_provider_prompt_works(): void
    {
        config(['ai.providers.openai.key' => 'test-key']);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'id' => 'resp_1',
                'status' => 'completed',
                'model' => 'gpt-5.4',
                'output' => [[
                    'type' => 'message',
                    'status' => 'completed',
                    'content' => [['type' => 'output_text', 'text' => 'Live HTTP fake reply']],
                ]],
                'usage' => ['input_tokens' => 3, 'output_tokens' => 4],
            ]),
        ]);

        $response = agent('Be concise')->prompt('Hello');
        $this->assertSame('Live HTTP fake reply', $response->text);
    }

    public function test_tool_request_interacts_with_data_and_validation(): void
    {
        $request = new Request([
            'query' => '  Laravel AI  ',
            'limit' => '15',
            'enabled' => 'true',
            'tags' => ['php', 'laravel'],
            'ratio' => '3.5',
        ], 'call-1', 'inv-1');

        $this->assertTrue($request->has('query'));
        $this->assertTrue($request->filled('limit'));
        $this->assertSame(15, $request->integer('limit'));
        $this->assertTrue($request->boolean('enabled'));
        $this->assertSame(['php', 'laravel'], $request->array('tags'));
        $this->assertSame(3.5, $request->float('ratio'));
        if (method_exists($request, 'clamp')) {
            $this->assertSame(10, $request->clamp('limit', 1, 10));
        }
        $this->assertSame('call-1', $request->toolCallId());
        $this->assertSame('inv-1', $request->toolInvocationId());

        $validated = $request->validate([
            'query' => ['required', 'string'],
            'limit' => ['required', 'integer'],
        ]);
        $this->assertSame('  Laravel AI  ', $validated['query']);
    }

    public function test_database_conversation_store_models_and_cursor_pagination(): void
    {
        /** @var ConversationStore $store */
        $store = $this->app->make(ConversationStore::class);

        $conversationId = $store->storeConversation('App\\Models\\User', 42, 'Compat Chat');

        $this->assertTrue($store->conversationBelongsTo($conversationId, 'App\\Models\\User', 42));
        $this->assertFalse($store->conversationBelongsTo($conversationId, 'App\\Models\\User', 99));

        $store->storeUserMessage(
            $conversationId,
            'App\\Models\\User',
            42,
            AnonymousAgent::class,
            new UserMessage('Hello!'),
        );

        $provider = $this->app->make(AiManager::class)->instance('openai');
        $prompt = new AgentPrompt(agent('Hi'), 'Hello!', [], $provider, 'gpt-5.4');
        $step = new Step('Hi there!', [], [], FinishReason::Stop, new TextUsage(2, 3), new Meta('openai', 'gpt-5.4'), '', []);
        $agentResponse = (new AgentResponse('inv-1', 'Hi there!', new TextUsage(2, 3), new Meta('openai', 'gpt-5.4')))
            ->withSteps(collect([$step]));

        $store->storeAssistantMessage($conversationId, 'App\\Models\\User', 42, $prompt, $agentResponse);

        $conversation = Conversation::query()->findOrFail($conversationId);
        $this->assertSame('Compat Chat', $conversation->title);

        $messages = $conversation->messages()->get();
        $this->assertCount(2, $messages);

        /** @var ConversationMessage $assistantMessage */
        $assistantMessage = $messages->firstWhere('role', MessageRole::Assistant->value);
        $this->assertInstanceOf(ConversationMessage::class, $assistantMessage);
        $this->assertSame(MessageStatus::Completed, $assistantMessage->status);
        $this->assertSame(MessageRole::Assistant->value, $assistantMessage->role);
        $this->assertSame([], $assistantMessage->tool_calls);
        $this->assertSame([], $assistantMessage->tool_results);

        $paginated = $store->paginateConversationMessages($conversationId, perPage: 1);
        $this->assertCount(1, $paginated->items());

        config(['ai.conversations.generate_title' => false, 'ai.providers.openai.key' => 'test-key']);
        Http::fake([
            'api.openai.com/*' => Http::response([
                'id' => 'resp_rem_1',
                'status' => 'completed',
                'model' => 'gpt-5.4',
                'output' => [[
                    'type' => 'message',
                    'status' => 'completed',
                    'content' => [['type' => 'output_text', 'text' => 'Remembered reply']],
                ]],
                'usage' => ['input_tokens' => 4, 'output_tokens' => 3],
            ]),
        ]);

        $remembers = new class implements Agent, Conversational
        {
            use Promptable;
            use RemembersConversations;

            public function instructions(): string
            {
                return 'Helpful assistant.';
            }
        };

        $reply = $remembers->forUser((object) ['id' => 99])
            ->prompt('This is a long conversation prompt that should cleanly truncate on word boundaries');
        $this->assertSame('Remembered reply', $reply->text);
        $created = Conversation::query()->findOrFail($reply->conversationId);
        $this->assertStringEndsWith('...', $created->title);
    }

    public function test_str_and_arr_compat_macros(): void
    {
        $uuid7 = Str::uuid7();
        $this->assertInstanceOf(UuidInterface::class, $uuid7);
        $this->assertSame(7, $uuid7->getFields()->getVersion());

        $prev = (string) $uuid7;
        for ($i = 0; $i < 200; $i++) {
            $next = (string) Str::uuid7();
            $this->assertGreaterThan($prev, $next);
            $prev = $next;
        }

        $ulid = (string) Str::ulid();
        $this->assertSame(26, strlen($ulid));

        $this->assertSame('bar', Str::chopStart('foobar', 'foo'));
        $this->assertSame('foo', Str::chopEnd('foobar', 'bar'));
        $this->assertSame('hello world', Str::squish("  hello   \n  world  "));

        $this->assertSame('a, b and c', Arr::join(['a', 'b', 'c'], ', ', ' and '));
        $this->assertSame(['x' => 2, 'y' => 4], Arr::map(['x' => 1, 'y' => 2], fn (int $v): int => $v * 2));
    }
}
