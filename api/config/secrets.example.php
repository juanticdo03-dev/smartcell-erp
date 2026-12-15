<?php
// api/config/secrets.example.php
// Plantilla de configuración de credenciales privadas.
// Copiar este archivo como secrets.php y completar con los valores reales correspondientes.

return [
    // Token para servicio RENIEC / Decolecta
    'decolecta_token' => 'YOUR_DECOLECTA_TOKEN_HERE',

    // Credenciales de Base de Datos para Entorno de Producción / Hosting
    'db_prod' => [
        'host'     => 'sqlXXX.infinityfree.com',
        'db'       => 'if0_xxxxxxxx_smartcell',
        'user'     => 'if0_xxxxxxxx',
        'password' => 'YOUR_DB_PASSWORD_HERE',
        'port'     => '3306'
    ],

    // Credenciales de Base de Datos para Entorno Local (opcional, fallback por defecto en db.php)
    'db_local' => [
        'host'     => '127.0.0.1',
        'db'       => 'bd_smartcell',
        'user'     => 'root',
        'password' => '',
        'port'     => '3306'
    ],

    // URL pública base para enlaces QR y WhatsApp en producción (obligatoria con HTTPS en InfinityFree)
    'public_base_url' => 'https://tu-dominio.infinityfreeapp.com',

// Configuración del bot de Telegram
    'telegram' => [
        'bot_token' => 'YOUR_TELEGRAM_BOT_TOKEN_HERE',
        'chat_id'   => 'YOUR_TELEGRAM_CHAT_ID_HERE'
    ]
];