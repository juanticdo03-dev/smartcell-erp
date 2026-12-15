
<?php
/**
 * SmartCell ERP: configuración segura de Telegram.
 * Las credenciales se obtienen del entorno.
 */

if (!defined('TELEGRAM_BOT_TOKEN')) {
    $token = getenv('TELEGRAM_BOT_TOKEN');
    define('TELEGRAM_BOT_TOKEN', is_string($token) ? trim($token) : '');
}

if (!defined('TELEGRAM_CHAT_ID')) {
    $chat = getenv('TELEGRAM_CHAT_ID');
    define('TELEGRAM_CHAT_ID', is_string($chat) ? trim($chat) : '');
}

function telegramConfiguracionValida(): bool
{
    return (bool) preg_match(
        '/^[0-9]+:[A-Za-z0-9_-]{20,}$/D',
        TELEGRAM_BOT_TOKEN
    ) && (bool) preg_match(
        '/^-?[0-9]+$/D',
        TELEGRAM_CHAT_ID
    );
}

function telegramExigirConfiguracion(): void
{
    if (!telegramConfiguracionValida()) {
        throw new RuntimeException(
            'Faltan TELEGRAM_BOT_TOKEN o TELEGRAM_CHAT_ID validos en el entorno del proceso.'
        );
    }
}
