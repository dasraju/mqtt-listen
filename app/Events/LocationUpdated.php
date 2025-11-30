<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LocationUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $locationInfo;

    /**
     * Create a new event instance.
     */
    public function __construct(array $locationInfo)
    {
        $this->locationInfo = $locationInfo;
    }
}
