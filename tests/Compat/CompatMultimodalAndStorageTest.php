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
use Laravel\Ai\Image;
use Laravel\Ai\Reranking;
use Laravel\Ai\Stores;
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
}
