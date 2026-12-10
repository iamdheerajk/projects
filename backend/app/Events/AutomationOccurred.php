<?php

namespace App\Events;

final readonly class AutomationOccurred
{
    public function __construct(
        public string $name,
        public string $key,
        public ?int $recipient = null,
        public array $references = [],
    ) {}
}
