<?php

namespace App\Services;

readonly class SmartLinkResolution
{
    private function __construct(public ?string $destination, public string $status) {}

    public static function available(string $destination): self
    {
        return new self($destination, 'available');
    }

    public static function inactive(): self
    {
        return new self(null, 'inactive');
    }

    public static function temporarilyUnavailable(): self
    {
        return new self(null, 'temporarily_unavailable');
    }
}
