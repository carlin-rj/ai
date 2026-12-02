<?php

namespace Tests\Compat;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Ai\Agents\SummarizeAgent;
use Laravel\Ai\Audio;
use Laravel\Ai\Classification;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Reranking;

class CompatConsoleAndMacrosTest extends CompatTestCase
{
    public function test_make_commands_register_descriptions_and_generate_files_without_prompts(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        $this->assertArrayHasKey('make:agent', $commands);
        $this->assertArrayHasKey('make:tool', $commands);
        $this->assertArrayHasKey('make:agent-middleware', $commands);
        $this->assertSame('Create a new agent', $commands['make:agent']->getDescription());
        $this->assertSame('Create a new agent tool', $commands['make:tool']->getDescription());
        $this->assertSame('Create a new agent middleware', $commands['make:agent-middleware']->getDescription());

        $aiDir = app_path('Ai');
        File::deleteDirectory($aiDir);

        try {
            $this->artisan('make:agent', ['name' => 'CompatSupportAgent', '--no-interaction' => true])
                ->assertExitCode(0);
            $this->artisan('make:tool', ['name' => 'CompatLookupTool', '--no-interaction' => true])
                ->assertExitCode(0);
            $this->artisan('make:agent-middleware', ['name' => 'CompatAuditMiddleware', '--no-interaction' => true])
                ->assertExitCode(0);

            $this->assertFileExists(app_path('Ai/Agents/CompatSupportAgent.php'));
            $this->assertFileExists(app_path('Ai/Tools/CompatLookupTool.php'));
            $this->assertFileExists(app_path('Ai/Middleware/CompatAuditMiddleware.php'));
        } finally {
            File::deleteDirectory($aiDir);
        }
    }

    public function test_stringable_str_and_collection_ai_macros_work(): void
    {
        Embeddings::fake();
        $vector = Str::of('hello')->toEmbeddings();
        $this->assertIsArray($vector);

        Audio::fake();
        $audio = Str::of('speak')->toAudio();
        $this->assertNotEmpty($audio->audio);

        SummarizeAgent::fake(['Short summary.', 'Short summary.']);
        $this->assertSame('Short summary.', Str::summarize('Long text here.'));
        $this->assertSame('Short summary.', (string) Str::of('Long text here.')->summarize());

        Classification::fake();
        $decision = Str::decide('Is PHP great?', 'Positive?');
        $this->assertIsBool($decision);

        Reranking::fake();
        $items = new Collection([['title' => 'First'], ['title' => 'Second']]);
        $reranked = $items->rerank('title', 'Second');
        $this->assertCount(2, $reranked);
    }
}
