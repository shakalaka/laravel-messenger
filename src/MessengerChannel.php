<?php

namespace Ptuzov\Messenger;

use SensitiveParameter;

interface MessengerChannel
{
    public function send(string $chatId, #[SensitiveParameter] string $token, Message $message): DeliveryResult;
}
