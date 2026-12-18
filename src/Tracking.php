<?php

declare(strict_types=1);

namespace CekResi;

use JsonSerializable;

final class Tracking implements JsonSerializable
{
    /**
     * @param list<TrackingEvent> $history
     */
    public function __construct(
        public readonly string $courier,
        public readonly string $trackingNumber,
        public readonly string $status,
        public readonly string $shippedAt,
        public readonly string $sender,
        public readonly string $destination,
        public readonly string $lastUpdate,
        public readonly array $history,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'courier' => $this->courier,
            'trackingNumber' => $this->trackingNumber,
            'status' => $this->status,
            'shippedAt' => $this->shippedAt,
            'sender' => $this->sender,
            'destination' => $this->destination,
            'lastUpdate' => $this->lastUpdate,
            'history' => $this->history,
        ];
    }
}
