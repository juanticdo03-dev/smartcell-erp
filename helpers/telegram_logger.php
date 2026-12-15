<?php
/**
 * SmartCell Telegram - Registro de errores.
 * No guardar tokens, contraseñas ni mensajes completos.
 */

function telegramDirectorioLogs(): string
{
    $carpeta = dirname(__DIR__) .
        DIRECTORY_SEPARATOR . 'logs';

    if (
        !is_dir($carpeta) &&
        !@mkdir($carpeta, 0750, true) &&
        !is_dir($carpeta)
    ) {
        throw new RuntimeException(
            'No se pudo crear el directorio de logs.'
        );
    }

    return $carpeta;
}

function telegramRutaLog(): string
{
    $ruta = getenv('SMARTCELL_TELEGRAM_LOG');

    if (is_string($ruta) && trim($ruta) !== '') {
        return trim($ruta);
    }

    return telegramDirectorioLogs() .
        DIRECTORY_SEPARATOR . 'telegram_errors.log';
}

function telegramValorSeguro(
    $valor,
    int $longitud = 100
): string {
    $valor = (string) $valor;

    if (!preg_match('/^[a-zA-Z0-9_:\.\- ]*$/D', $valor)) {
        return '[VALOR_OMITIDO]';
    }

    return substr($valor, 0, $longitud);
}

function telegramRegistrarError(
    string $etapa,
    array $contexto = []
): void {
    $permitidos = [
        'event_type',
        'operation_id',
        'notification_id',
        'reason',
        'error_class',
        'error_code',
        'http_code',
        'attempt',
        'state',
    ];

    $entrada = [
        'fecha' => date('c'),
        'etapa' => telegramValorSeguro($etapa, 50),
    ];

    foreach ($permitidos as $campo) {
        if (
            array_key_exists($campo, $contexto) &&
            is_scalar($contexto[$campo])
        ) {
            $entrada[$campo] = telegramValorSeguro(
                $contexto[$campo],
                120
            );
        }
    }

    $linea = json_encode(
        $entrada,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    try {
        $ruta = telegramRutaLog();

        $escrito = @file_put_contents(
            $ruta,
            $linea . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );

        if ($escrito === false) {
            error_log(
                'SmartCell Telegram: no se pudo escribir el registro JSON.'
            );
        } else {
            @chmod($ruta, 0640);
        }
    } catch (Throwable $e) {
        error_log(
            'SmartCell Telegram: fallo el registro de incidencias.'
        );
    }
}

function telegramRazonExcepcion(Throwable $e): string
{
    if ($e instanceof PDOException) {
        $codigo = (string) $e->getCode();

        if (str_starts_with($codigo, '08')) {
            return 'FALLO_CONEXION_BD';
        }

        if ($codigo === '42S02') {
            return 'TABLA_NO_EXISTE';
        }

        if ($codigo === '23000') {
            return 'RESTRICCION_BD';
        }

        return 'ERROR_BD';
    }

    if ($e instanceof InvalidArgumentException) {
        return 'DATOS_INVALIDOS';
    }

    return 'EXCEPCION_INTERNA';
}