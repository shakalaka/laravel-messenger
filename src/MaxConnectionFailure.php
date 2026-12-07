<?php

namespace Ptuzov\Messenger;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Client\ConnectionException;

class MaxConnectionFailure
{
    public static function message(ConnectionException $exception): string
    {
        $errno = null;
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof ConnectException || $cause instanceof RequestException) {
                $code = $cause->getHandlerContext()['errno'] ?? null;
                if (is_numeric($code) && (int) $code > 0) {
                    $errno = (int) $code;
                    break;
                }
            }
        }
        // Some HTTP handlers retain only the cURL code in the wrapped exception.
        if ($errno === null && preg_match('/cURL error ([0-9]{1,3}):/', $exception->getMessage(), $match)) {
            $errno = (int) $match[1];
        }
        $message = match ($errno) {
            60, 51 => 'Сервер не подтвердил TLS-сертификат MAX. Проверьте доверенную цепочку CA и MAX_CA_BUNDLE.',
            77 => 'Не удалось прочитать CA-файл MAX. Проверьте MAX_CA_BUNDLE, PEM-формат и права чтения у PHP.',
            6 => 'DNS сервера не разрешает имя platform-api2.max.ru. Проверьте DNS и доступ к сети.',
            5 => 'Не удалось разрешить имя прокси для MAX. Проверьте настройки прокси сервера.',
            7 => 'Не удалось подключиться к platform-api2.max.ru:443. Проверьте исходящий HTTPS и сетевой доступ.',
            28 => 'Превышено время ожидания MAX. Проверьте сетевой доступ сервера и доступность API.',
            35, 58, 59 => 'Не удалось установить TLS-соединение с MAX. Проверьте TLS, сертификаты и настройки PHP/cURL.',
            default => 'Ошибка соединения с MAX. Проверьте DNS, исходящий HTTPS и доверенные TLS-сертификаты сервера.',
        };

        // Never return raw exception text: it may contain request headers or credentials.
        return $message.($errno !== null ? ' (cURL '.$errno.')' : '');
    }
}
