<?php

namespace Tests\Compat;

use Illuminate\Broadcasting\AnonymousEvent;
use Illuminate\Broadcasting\Channel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Audio;
use Laravel\Ai\Compat\Broadcasting\StreamEventBroadcast;
use Laravel\Ai\Compat\Broadcasting\StreamEventBroadcastNow;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Image;
use Laravel\Ai\Jobs\BroadcastAgent;
use Laravel\Ai\Jobs\GenerateAudio;
use Laravel\Ai\Jobs\GenerateEmbeddings;
use Laravel\Ai\Jobs\GenerateImage;
use Laravel\Ai\Jobs\GenerateTranscription;
use Laravel\Ai\Jobs\InvokeAgent;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Transcription;

use function Laravel\Ai\agent;

class CompatStreamingAndBroadcastingTest extends CompatTestCase
{
    public function test_streamable_response_and_protocols_output_chunks(): void
    {
        $makeResponse = fn (): StreamableAgentResponse => new StreamableAgentResponse(
            'inv-stream-1',
            function () {
                yield (new StreamStart('evt-1', 'openai', 'gpt-5.4', 1700000000))->withInvocationId('inv-stream-1');
                yield (new TextDelta('evt-2', 'msg-1', 'Hello ', 1700000001))->withInvocationId('inv-stream-1');
                yield (new TextDelta('evt-3', 'msg-1', 'world', 1700000002))->withInvocationId('inv-stream-1');
                yield (new StreamEnd('evt-4', 'stop', new TextUsage(1, 2), 1700000003))->withInvocationId('inv-stream-1');
            },
            new Meta('openai', 'gpt-5.4'),
        );

        $capture = static function ($response): string {
            $output = '';
            ob_start(function (string $buffer) use (&$output): string {
                $output .= $buffer;

                return '';
            });
            $response->sendContent();
            ob_end_clean();

            return $output;
        };

        $sse = $makeResponse()->toResponse(Request::create('/stream'));
        $sseBody = $capture($sse);

        $this->assertStringContainsString('text/event-stream', (string) $sse->headers->get('Content-Type'));
        $this->assertStringContainsString('"type":"text_delta"', $sseBody);
        $this->assertStringContainsString('data: [DONE]', $sseBody);

        $vercel = $makeResponse()->usingVercelDataProtocol()->toResponse(Request::create('/vercel'));
        $vercelBody = $capture($vercel);

        $this->assertStringContainsString('"type":"text-delta"', $vercelBody);
        $this->assertStringContainsString('data: [DONE]', $vercelBody);

        $agui = $makeResponse()->usingAgentUserInteractionProtocol('thread-1', 'run-1')->toResponse(Request::create('/agui'));
        $aguiBody = $capture($agui);

        $this->assertStringContainsString('RUN_STARTED', $aguiBody);
        $this->assertStringContainsString('TEXT_MESSAGE_CONTENT', $aguiBody);
    }

    public function test_stream_event_broadcast_dispatches_anonymous_event_across_all_versions(): void
    {
        Event::fake();

        $event = (new TextDelta('evt-1', 'msg-1', 'Hi', 1700000000))->withInvocationId('inv-1');
        $channel = new Channel('compat-chat');

        $event->broadcast($channel);
        $event->broadcastNow($channel);

        Event::assertDispatched(AnonymousEvent::class, function (AnonymousEvent $dispatched): bool {
            return $dispatched->broadcastAs() === 'text_delta'
                && ($dispatched->broadcastWith()['delta'] ?? null) === 'Hi'
                && ! $dispatched->shouldBroadcastNow();
        });

        Event::assertDispatched(AnonymousEvent::class, function (AnonymousEvent $dispatched): bool {
            return $dispatched->broadcastAs() === 'text_delta'
                && ($dispatched->broadcastWith()['delta'] ?? null) === 'Hi'
                && $dispatched->shouldBroadcastNow();
        });

        $privateEvent = \Illuminate\Support\Facades\Broadcast::private('orders.1')
            ->as('order.updated')
            ->with(['id' => 1]);
        $this->assertInstanceOf(AnonymousEvent::class, $privateEvent);
        $this->assertSame('order.updated', $privateEvent->broadcastAs());
    }

    public function test_queued_jobs_and_queueable_trait_alias_dispatch(): void
    {
        Queue::fake();

        dispatch(new InvokeAgent(agent('Hi'), 'Prompt'));
        dispatch(new BroadcastAgent(agent('Hi'), 'Prompt', new Channel('room-1')));
        dispatch(new GenerateEmbeddings(Embeddings::for(['hello'])));
        dispatch(new GenerateImage(Image::of('a cat')));
        dispatch(new GenerateAudio(Audio::of('hello')));
        dispatch(new GenerateTranscription(Transcription::fromBase64(base64_encode('audio'), 'audio/mp3')));

        Queue::assertPushed(InvokeAgent::class);
        Queue::assertPushed(BroadcastAgent::class);
        Queue::assertPushed(GenerateEmbeddings::class);
        Queue::assertPushed(GenerateImage::class);
        Queue::assertPushed(GenerateAudio::class);
        Queue::assertPushed(GenerateTranscription::class);

        $called = false;
        $queued = agent('Queued')->queue('Hello')->then(function () use (&$called): void {
            $called = true;
        })->catch(function (): void {});

        $this->assertInstanceOf(\Laravel\Ai\Responses\QueuedAgentResponse::class, $queued);
        $this->assertFalse($called);
        Queue::assertPushed(InvokeAgent::class);
    }
}
