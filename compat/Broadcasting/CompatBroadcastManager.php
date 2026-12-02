<?php

namespace Laravel\Ai\Compat\Broadcasting;

use Illuminate\Broadcasting\AnonymousEvent;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;

class CompatBroadcastManager extends BroadcastManager
{
    /**
     * Begin broadcasting an anonymous event on the given channels.
     *
     * @param  Channel|array<int, Channel|string>|string  $channels
     */
    public function on(Channel|array|string $channels): AnonymousEvent
    {
        return new AnonymousEvent($channels);
    }

    /**
     * Begin broadcasting an anonymous event on a private channel.
     */
    public function private(string $channel): AnonymousEvent
    {
        return $this->on(new PrivateChannel($channel));
    }

    /**
     * Begin broadcasting an anonymous event on a presence channel.
     */
    public function presence(string $channel): AnonymousEvent
    {
        return $this->on(new PresenceChannel($channel));
    }
}
