<?php

namespace Tests\Compat;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Laravel\Ai\Audio;
use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Boolean;
use Laravel\Ai\Classification\Choice;
use Laravel\Ai\Classification\Score;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Image;
use Laravel\Ai\Reranking;
use Laravel\Ai\Responses\AudioResponse;
use Laravel\Ai\Responses\Data\GeneratedImage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Stores;
use Laravel\Ai\Tools\Filesystem\CopyFile;
use Laravel\Ai\Tools\Filesystem\DeleteFile;
use Laravel\Ai\Tools\Filesystem\FileExists;
use Laravel\Ai\Tools\Filesystem\GetFileMetadata;
use Laravel\Ai\Tools\Filesystem\GetFileUrl;
use Laravel\Ai\Tools\Filesystem\ListFiles;
use Laravel\Ai\Tools\Filesystem\MoveFile;
use Laravel\Ai\Tools\Filesystem\ReadFile;
use Laravel\Ai\Tools\Filesystem\WriteFile;
use Laravel\Ai\Tools\Request as ToolRequest;
use Laravel\Ai\Transcription;

use function Illuminate\Support\days;

class CompatMultimodalAndStorageTest extends CompatTestCase
{
    public function test_embeddings_reranking_classification_audio_and_image_fakes_work(): void
    {
        Embeddings::fake();
        $embeddings = Embeddings::for(['hello world'])->generate();
        $this->assertCount(1, $embeddings->embeddings);

        Reranking::fake();
        $reranked = Reranking::of(['doc a', 'doc b'])->rerank('query');
        $this->assertCount(2, $reranked->results);

        Classification::fake();
        $classified = Classification::of('Laravel 8-11 compat')
            ->question('is_php', new Boolean('Is this about PHP?'))
            ->question('category', new Choice('Category?', ['sdk' => 'SDK', 'other' => 'Other']))
            ->question('confidence', new Score('Score?', ['low', 'high']))
            ->classify();
        $this->assertNotNull($classified->answer('is_php'));

        Audio::fake();
        $audio = Audio::of('Hello world')->generate();
        $this->assertNotEmpty($audio->audio);

        Image::fake();
        $image = Image::of('A mountain')->generate();
        $this->assertCount(1, $image->images);
    }

    public function test_storage_transcription_fake_works(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('voice/sample.mp3', 'fake-mp3-bytes');

        Transcription::fake(['Transcribed from storage']);
        $transcription = Transcription::fromStorage('voice/sample.mp3', 'local')->generate();
        $this->assertSame('Transcribed from storage', $transcription->text);
    }

    public function test_multipart_file_uploads_and_stores_work(): void
    {
        config(['ai.providers.gemini.key' => 'test-gemini-key']);
        config(['ai.providers.eleven.key' => 'test-eleven-key']);
        config(['ai.providers.openai-compatible' => [
            'driver' => 'openai-compatible',
            'url' => 'http://localhost:1234/v1',
            'key' => 'test-key',
            'models' => ['transcription' => ['default' => 'whisper-1']],
        ]]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['file' => ['name' => 'files/doc-1']]),
            'api.elevenlabs.io/*' => Http::response(['text' => 'Eleven transcript']),
            'localhost:1234/*' => Http::response(['text' => 'Compat transcript']),
            'api.openai.com/*' => Http::response([
                'id' => 'vs_1',
                'name' => 'Store',
                'status' => 'completed',
                'file_counts' => ['completed' => 1, 'in_progress' => 0, 'failed' => 0, 'cancelled' => 0, 'total' => 1],
            ]),
        ]);

        $stored = Document::fromString('Hello', 'text/plain')
            ->as('hello.txt')
            ->withProviderOptions(['file' => ['mime_type' => 'text/plain']])
            ->put(provider: 'gemini');

        $this->assertSame('files/doc-1', $stored->id);

        $compatTranscription = Transcription::fromBase64(base64_encode('audio'), 'audio/mp3')
            ->withProviderOptions(['timestamp_granularities' => ['segment']])
            ->generate(provider: 'openai-compatible');

        $this->assertSame('Compat transcript', $compatTranscription->text);

        $elevenTranscription = Transcription::fromBase64(base64_encode('audio'), 'audio/mp3')
            ->withProviderOptions(['enable_logging' => false])
            ->generate(provider: 'eleven');

        $this->assertSame('Eleven transcript', $elevenTranscription->text);

        config(['ai.providers.openai.key' => 'test-key']);
        $store = Stores::create('Compat Store', expiresWhenIdleFor: days(7), provider: 'openai');
        $this->assertSame('vs_1', $store->id);
    }

    public function test_sleep_polyfill_and_invalid_api_key_exception_work(): void
    {
        Sleep::fake();
        Sleep::for(5)->seconds();
        Sleep::assertSequence([Sleep::for(5)->seconds()]);

        config(['ai.providers.openai.key' => 'bad-key']);
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key provided']], 401),
        ]);

        $this->expectException(InvalidApiKeyException::class);

        \Laravel\Ai\agent('Test')->prompt('Fail');
    }

    public function test_once_polyfill_and_no_arg_storable_responses_work(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $counter = new \stdClass();
        $counter->calls = 0;

        $objA = new class
        {
            public function value(\stdClass $counter): string
            {
                return once(function () use ($counter): string {
                    $counter->calls++;

                    return 'v-'.$counter->calls;
                });
            }
        };

        $objB = new class
        {
            public function value(\stdClass $counter): string
            {
                return once(function () use ($counter): string {
                    $counter->calls++;

                    return 'v-'.$counter->calls;
                });
            }
        };

        $this->assertSame('v-1', $objA->value($counter));
        $this->assertSame('v-1', $objA->value($counter));
        $this->assertSame('v-2', $objB->value($counter));
        $this->assertSame(2, $counter->calls);

        $audio = new AudioResponse(base64_encode('audio-bytes'), new Usage, new Meta('openai', 'tts-1'), 'audio/mp3');
        $audioPath = $audio->store('audio');
        $this->assertIsString($audioPath);
        $this->assertStringEndsWith('.mp3', $audioPath);
        Storage::disk('local')->assertExists($audioPath);

        $image = new GeneratedImage(base64_encode('png-bytes'), 'image/png');
        $imagePath = $image->store('images');
        $this->assertIsString($imagePath);
        $this->assertStringEndsWith('.png', $imagePath);
        Storage::disk('local')->assertExists($imagePath);
    }

    public function test_rate_limit_retry_after_handles_laravel8_retry_callback(): void
    {
        config(['ai.providers.openai.key' => 'test-key']);

        Http::fakeSequence('api.openai.com/*')
            ->push(['error' => ['message' => 'Slow down']], 429, ['Retry-After' => '0'])
            ->push([
                'id' => 'resp_retry_ok',
                'status' => 'completed',
                'model' => 'gpt-5.4',
                'output' => [[
                    'type' => 'message',
                    'status' => 'completed',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => 'Recovered after 429',
                    ]],
                ]],
                'usage' => ['input_tokens' => 3, 'output_tokens' => 3],
            ]);

        $response = \Laravel\Ai\agent('You recover from rate limits.')->prompt('Say hi');

        $this->assertSame('Recovered after 429', $response->text);
    }

    public function test_filesystem_tools_work_across_flysystem_v1_and_v3(): void
    {
        $disk = Storage::fake('local');

        $write = new WriteFile($disk);
        $this->assertStringContainsString('Wrote 11 bytes', $write->handle(new ToolRequest(['path' => 'docs/note.txt', 'contents' => 'hello world'])));

        $exists = new FileExists($disk);
        $this->assertStringContainsString('exists', $exists->handle(new ToolRequest(['path' => 'docs/note.txt'])));

        $read = new ReadFile($disk);
        $this->assertSame('hello world', $read->handle(new ToolRequest(['path' => 'docs/note.txt'])));
        $this->assertStringContainsString('does not exist', $read->handle(new ToolRequest(['path' => 'docs/missing.txt'])));

        $meta = new GetFileMetadata($disk);
        $metaDecoded = json_decode($meta->handle(new ToolRequest(['path' => 'docs/note.txt'])), true);
        $this->assertSame(11, $metaDecoded['size']);
        $this->assertStringContainsString('does not exist', $meta->handle(new ToolRequest(['path' => 'docs/missing.txt'])));

        $list = new ListFiles($disk);
        $listed = json_decode($list->handle(new ToolRequest(['path' => 'docs', 'recursive' => false])), true);
        $this->assertSame(['docs/note.txt'], $listed['files']);

        $url = new GetFileUrl($disk);
        $this->assertNotSame('', $url->handle(new ToolRequest(['path' => 'docs/note.txt', 'expires_in_minutes' => null])));

        $copy = new CopyFile($disk);
        $this->assertStringContainsString('Copied', $copy->handle(new ToolRequest(['from' => 'docs/note.txt', 'to' => 'docs/copy.txt'])));

        $move = new MoveFile($disk);
        $this->assertStringContainsString('Moved', $move->handle(new ToolRequest(['from' => 'docs/copy.txt', 'to' => 'docs/moved.txt'])));

        $delete = new DeleteFile($disk);
        $this->assertStringContainsString('Deleted', $delete->handle(new ToolRequest(['path' => 'docs/moved.txt'])));
        $this->assertFalse($disk->exists('docs/moved.txt'));
    }

    public function test_untrusted_url_blocks_ipv4_mapped_and_cgnat_addresses_on_php81(): void
    {
        Http::fake();

        foreach ([
            'http://[::ffff:10.0.0.1]/',
            'http://100.64.1.1/',
            'http://169.254.169.254/latest/meta-data/',
        ] as $blockedUrl) {
            try {
                (new RemoteImage($blockedUrl))->content();
                $this->fail("Expected InvalidArgumentException for [{$blockedUrl}]");
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }
}
