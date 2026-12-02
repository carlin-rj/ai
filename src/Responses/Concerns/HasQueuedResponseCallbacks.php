<?php

namespace Laravel\Ai\Responses\Concerns;

use Closure;
use Illuminate\Foundation\Bus\PendingDispatch;

trait HasQueuedResponseCallbacks
{
    /**
     * Add a callback to be executed after the agent is invoked.
     */
    public function then(Closure $callback): self
    {
        $this->resolveQueuedJob()->then($callback);

        return $this;
    }

    /**
     * Add a callback to be executed if the agent fails.
     */
    public function catch(Closure $callback): self
    {
        $this->resolveQueuedJob()->catch($callback);

        return $this;
    }

    /**
     * Resolve the underlying job instance across Laravel 8-13 PendingDispatch implementations.
     */
    protected function resolveQueuedJob(): mixed
    {
        if (method_exists($this->dispatchable, 'getJob')) {
            return $this->dispatchable->getJob();
        }

        if ($this->dispatchable instanceof PendingDispatch) {
            return Closure::bind(fn (): mixed => $this->job, $this->dispatchable, PendingDispatch::class)();
        }

        return $this->dispatchable;
    }
}
