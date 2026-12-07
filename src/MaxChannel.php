<?php

namespace Ptuzov\Messenger;

use Illuminate\Http\Client\ConnectionException;
use SensitiveParameter;

final class MaxChannel implements MessengerChannel
{
    public const TOKEN_PATTERN = '/^[\x21-\x7E]{1,2048}$/D';

    public const MESSAGE_PATTERN = '/^(?:mid\.)?[A-Za-z0-9_-]{1,250}$/D';

    public function __construct(private readonly MaxApi $api) {}

    public function send(string $chatId, #[SensitiveParameter] string $token, Message $message): DeliveryResult
    {
        return $this->apply('POST', 'messages?chat_id='.rawurlencode($chatId), $token, $this->payload($message), chatId: $chatId);
    }

    public function edit(string $messageId, #[SensitiveParameter] string $token, Message $message): DeliveryResult
    {
        return $this->apply('PUT', 'messages?message_id='.rawurlencode($messageId), $token, $this->payload($message), messageId: $messageId);
    }

    public function delete(string $messageId, #[SensitiveParameter] string $token): DeliveryResult
    {
        return $this->apply('DELETE', 'messages?message_id='.rawurlencode($messageId), $token, [], messageId: $messageId);
    }

    /** @return array{ok: bool, message?: array, error?: string} */
    public function verify(string $chatId, string $messageId, #[SensitiveParameter] string $token): array
    {
        if (! preg_match(self::MESSAGE_PATTERN, $messageId) || ! preg_match(self::TOKEN_PATTERN, $token)) {
            return ['ok' => false];
        }

        try {
            $response = $this->api->request($token)->get('messages/'.rawurlencode($messageId));
            $message = $response->json();
            if (! $response->successful() || ! is_array($message)
                || (string) ($message['recipient']['chat_id'] ?? '') !== $chatId
                || ($message['body']['mid'] ?? null) !== $messageId) {
                return ['ok' => false];
            }

            return ['ok' => true, 'message' => $message];
        } catch (ConnectionException $exception) {
            return ['ok' => false, 'error' => MaxConnectionFailure::message($exception)];
        }
    }

    private function payload(Message $message): array
    {
        return [
            'text' => $message->text,
            'notify' => true,
            'attachments' => $message->photoUrl ? [
                ['type' => 'image', 'payload' => ['url' => $message->photoUrl]],
            ] : [],
        ];
    }

    private function apply(
        string $method,
        string $path,
        #[SensitiveParameter] string $token,
        array $payload,
        ?string $chatId = null,
        ?string $messageId = null,
    ): DeliveryResult {
        try {
            $api = $this->api->request($token);
            $response = match ($method) {
                'PUT' => $api->put($path, $payload),
                'DELETE' => $api->delete($path),
                default => $api->post($path, $payload),
            };
        } catch (ConnectionException $exception) {
            return DeliveryResult::uncertain(MaxConnectionFailure::message($exception).' Результат операции не подтверждён. Проверьте канал перед повтором.');
        }

        if ($response->successful()) {
            if ($messageId !== null && $response->json('success') === true) {
                return DeliveryResult::succeeded($messageId);
            }
            $id = $response->json('message.body.mid');
            if ($chatId !== null && is_string($id) && preg_match(self::MESSAGE_PATTERN, $id) && (string) $response->json('message.recipient.chat_id') === $chatId) {
                $url = $response->json('message.url');
                $remoteUrl = is_string($url) && strlen($url) <= 2048 && preg_match('~^https://(?:[a-z0-9-]+\.)?max\.ru/[^\s]*$~i', $url) ? $url : null;

                return DeliveryResult::succeeded($id, $remoteUrl);
            }
            if ($response->json('success') === false) {
                return DeliveryResult::failed('MAX отклонил операцию. Проверьте права бота, текст, обложку и ID сообщения.');
            }
        }
        if ($response->status() === 429) {
            return DeliveryResult::rateLimited(
                (int) ($response->header('Retry-After') ?? $response->json('retry_after', 60)),
                'Лимит MAX. Операция будет повторена автоматически.',
            );
        }
        if (in_array($response->status(), [400, 401, 403, 404, 405, 413, 422], true)) {
            return DeliveryResult::failed('MAX отклонил запрос. Проверьте токен, канал, права бота, ID сообщения и доступность обложки.');
        }

        return DeliveryResult::uncertain('MAX не подтвердил результат. Проверьте канал перед повтором.');
    }
}
