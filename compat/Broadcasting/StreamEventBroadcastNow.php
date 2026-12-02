<?php

namespace Laravel\Ai\Compat\Broadcasting;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StreamEventBroadcastNow implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new immediate stream broadcast event.
     *
     * @param  Channel|array<int, Channel>  $channels
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public Channel|array $channels,
        public string $eventName,
        public array $payload,
    ) {
        //
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return Channel|array<int, Channel>
     */
    public function broadcastOn(): Channel|array
    {
        return $this->channels;
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return $this->eventName;
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
