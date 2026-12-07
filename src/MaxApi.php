<?php

namespace Ptuzov\Messenger;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

final class MaxApi
{
    public const BASE = 'https://platform-api2.max.ru';

    public function __construct(private readonly mixed $caBundle = null) {}

    public function request(#[SensitiveParameter] string $token): PendingRequest
    {
        $verify = true;
        if (filled($this->caBundle)) {
            if (! is_string($this->caBundle) || ! is_file($this->caBundle) || ! is_readable($this->caBundle)) {
                throw new ConnectionException('cURL error 77: Invalid MAX CA bundle');
            }
            $verify = $this->caBundle;
        }

        return Http::baseUrl(self::BASE)->withHeaders(['Authorization' => $token])
            ->acceptJson()->asJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()
            ->withOptions(['verify' => $verify]);
    }
}
