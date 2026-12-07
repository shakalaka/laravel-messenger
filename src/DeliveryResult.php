<?php

namespace Ptuzov\Messenger;

final readonly class DeliveryResult
{
    private function __construct(
        /** @var 'succeeded'|'failed'|'rate_limited'|'uncertain' */
        public string $state,
        public ?string $messageId = null,
        public ?string $remoteUrl = null,
        public ?string $error = null,
        public ?int $retryAfter = null,
    ) {}

    public static function succeeded(string $messageId, ?string $remoteUrl = null): self
    {
        return new self('succeeded', messageId: $messageId, remoteUrl: $remoteUrl);
    }

    public static function failed(string $error): self
    {
        return new self('failed', error: $error);
    }

    public static function rateLimited(int $retryAfter, string $error): self
    {
        return new self('rate_limited', error: $error, retryAfter: max(1, min(86400, $retryAfter)));
    }

    public static function uncertain(string $error): self
    {
        return new self('uncertain', error: $error);
    }
}
