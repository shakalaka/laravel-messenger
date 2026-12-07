<?php

namespace Ptuzov\Messenger;

use Illuminate\Http\Client\ConnectionException;
use SensitiveParameter;

final class TelegramChannel implements MessengerChannel
{
    public function send(string $chatId, #[SensitiveParameter] string $token, Message $message): DeliveryResult
    {
        $base = ['chat_id' => $chatId];
        if ($message->photoUrl) {
            return $this->apply($token, 'sendPhoto', [...$base, 'photo' => $message->photoUrl, 'caption' => $message->text]);
        }

        return $this->apply($token, 'sendMessage', [...$base, 'text' => $message->text, 'link_preview_options' => ['is_disabled' => false]]);
    }

    public function edit(
        string $chatId,
        string $messageId,
        #[SensitiveParameter] string $token,
        Message $message,
        ?string $previousPhotoUrl = null,
    ): DeliveryResult {
        $base = ['chat_id' => $chatId, 'message_id' => (int) $messageId];
        if ($message->photoUrl && $message->photoUrl !== $previousPhotoUrl) {
            return $this->apply($token, 'editMessageMedia', [...$base, 'media' => [
                'type' => 'photo',
                'media' => $message->photoUrl,
                'caption' => $message->text,
            ]], $messageId);
        }

        if ($message->photoUrl) {
            return $this->apply($token, 'editMessageCaption', [...$base, 'caption' => $message->text], $messageId);
        }

        return $this->apply($token, 'editMessageText', [...$base, 'text' => $message->text, 'link_preview_options' => ['is_disabled' => false]], $messageId);
    }

    public function delete(string $chatId, string $messageId, #[SensitiveParameter] string $token): DeliveryResult
    {
        return $this->apply($token, 'deleteMessage', ['chat_id' => $chatId, 'message_id' => (int) $messageId], $messageId);
    }

    private function apply(#[SensitiveParameter] string $token, string $method, array $payload, ?string $messageId = null): DeliveryResult
    {
        $deleting = $method === 'deleteMessage';
        try {
            // A timeout can occur after the provider has accepted a message.
            $response = TelegramApi::request($token)->post($method, $payload);
        } catch (ConnectionException) {
            return DeliveryResult::uncertain('Нет подтверждения от Telegram. Проверьте канал перед повтором.');
        }

        $ok = $response->json('ok');
        $id = $response->json('result.message_id');
        if ($response->successful() && $ok === true) {
            if ($deleting && $messageId !== null && $response->json('result') === true) {
                return DeliveryResult::succeeded($messageId);
            }
            if (! $deleting && is_int($id) && $id > 0 && ($messageId === null || (string) $id === $messageId)) {
                return DeliveryResult::succeeded($messageId ?? (string) $id);
            }
        }

        if ($ok === false) {
            $code = (int) $response->json('error_code');
            $description = strtolower((string) $response->json('description', ''));
            if ($code === 400 && $messageId !== null
                && (($deleting && str_contains($description, 'message to delete not found'))
                    || (! $deleting && str_contains($description, 'message is not modified')))) {
                return DeliveryResult::succeeded($messageId);
            }
            if ($code === 429) {
                return DeliveryResult::rateLimited(
                    (int) $response->json('parameters.retry_after', 60),
                    'Лимит Telegram. Операция будет повторена автоматически.',
                );
            }
            if (in_array($code, [400, 401, 403, 404], true)) {
                return DeliveryResult::failed(match (true) {
                    str_contains($description, "message can't be deleted") => 'Telegram не разрешил удаление: проверьте права бота и ограничение 48 часов.',
                    str_contains($description, 'message to edit not found') => 'Сообщение не найдено в Telegram. Проверьте канал и ID сообщения.',
                    str_contains($description, "message can't be edited") => 'Telegram не разрешил редактирование этого сообщения. Проверьте права бота.',
                    str_contains($description, 'wrong type of the web page content'), str_contains($description, 'failed to get http url content') => 'Telegram не смог загрузить обложку. Проверьте доступность изображения по публичной ссылке.',
                    default => 'Telegram отклонил запрос. Проверьте токен, канал, ID сообщения и права бота.',
                });
            }
        }

        // Raw provider errors and URLs can include bot tokens.
        return DeliveryResult::uncertain('Telegram не подтвердил результат. Проверьте канал перед повтором.');
    }
}
