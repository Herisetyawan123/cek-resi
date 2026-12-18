<?php

declare(strict_types=1);

namespace CekResi;

use JsonSerializable;

final class TrackingEvent implements JsonSerializable
{
    public function __construct(
        public readonly string $time,
        public readonly string $description,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'time' => $this->time,
            'description' => $this->description,
        ];
    }
}
