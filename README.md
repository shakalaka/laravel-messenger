# ptuzov/laravel-messenger

Composer-пакет для отправки сообщений через Telegram Bot API и MAX Bot API из Laravel 12 и 13. Поддерживает текст и одно изображение по публичному URL. Оба канала реализуют `Ptuzov\Messenger\MessengerChannel`.

```php
use Ptuzov\Messenger\MaxApi;
use Ptuzov\Messenger\MaxChannel;
use Ptuzov\Messenger\Message;
use Ptuzov\Messenger\TelegramChannel;

$message = new Message('Опубликована новая статья', photoUrl: $coverUrl);

$telegram = app(TelegramChannel::class)->send($telegramChatId, $telegramToken, $message);
$max = (new MaxChannel(new MaxApi($caBundle)))->send($maxChatId, $maxToken, $message);
```

Идентификаторы чатов и сообщений передаются строками. Telegram принимает числовой ID чата или `@username` публичного канала. MAX принимает числовой `chat_id` с исходным знаком. Для MAX можно передать путь к доверенному CA bundle. По умолчанию используется системная проверка TLS.

`DeliveryResult` возвращает состояние операции и безопасное диагностическое сообщение при ошибке.

| Состояние | Действие приложения |
| --- | --- |
| `succeeded` | Сохранить `messageId` и `remoteUrl`, если он предоставлен API. |
| `failed` | Устранить указанную причину отказа. |
| `rate_limited` | Отложить повтор на `retryAfter` секунд. |
| `uncertain` | Сверить канал перед повтором. API мог принять запрос до обрыва связи. |

У обоих драйверов есть методы `edit()` и `delete()`. Для редактирования Telegram передайте URL предыдущего фото через `previousPhotoUrl`, чтобы драйвер различил изменение подписи и замену изображения. Перед изменением или удалением в MAX используйте `verify()`, если действие должно относиться к конкретному чату.

Приложение передаёт готовый текст и URL изображения, хранит токены, управляет расписанием, лимитами и журналом попыток. Для добавления канала реализуйте `MessengerChannel` и подключите его через контейнер приложения.
