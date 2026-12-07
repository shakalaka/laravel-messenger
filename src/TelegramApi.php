<?php

namespace Ptuzov\Messenger;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

final class TelegramApi
{
    public static function request(#[SensitiveParameter] string $token): PendingRequest
    {
        return Http::baseUrl('https://api.telegram.org/bot'.$token)
            ->connectTimeout(5)->timeout(20)->withoutRedirecting();
    }
}
