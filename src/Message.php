<?php

namespace Ptuzov\Messenger;

final readonly class Message
{
    public function __construct(
        public string $text,
        public ?string $photoUrl = null,
    ) {}
}
