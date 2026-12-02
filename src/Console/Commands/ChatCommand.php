<?php

namespace Laravel\Ai\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;

use function Laravel\Ai\agent;

#[Description('Chat with one of your agents')]
#[Signature('agent:chat')]
class ChatCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'agent:chat';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Chat with one of your agents';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $agent = agent(
            instructions: 'You are a helpful assistant.',
        );

        while (true) {
            $prompt = function_exists('Laravel\\Prompts\\textarea')
                ? \Laravel\Prompts\textarea('Prompt...')
                : (string) $this->ask('Prompt...');

            $response = function_exists('Laravel\\Prompts\\spin')
                ? \Laravel\Prompts\spin(
                    fn (): AgentResponse => $agent->prompt($prompt),
                    message: 'Thinking...',
                )
                : $agent->prompt($prompt);

            if ($response instanceof StructuredAgentResponse) {
                $response = json_encode($response->structured, JSON_PRETTY_PRINT);
            }

            if (function_exists('Laravel\\Prompts\\note')) {
                \Laravel\Prompts\note($response.PHP_EOL);
            } else {
                $this->line($response.PHP_EOL);
            }
        }

        return Command::SUCCESS;
    }
}
