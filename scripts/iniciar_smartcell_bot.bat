
@echo off
setlocal

title SmartCell ERP - Telegram

cd /d "%~dp0.."

call "scripts\cargar_entorno_telegram.bat"

if errorlevel 1 (
    echo ERROR: No se pudo cargar la configuracion.
    pause
    exit /b 1
)

if not exist "api\jobs\responder_telegram.php" (
    echo ERROR: Falta responder_telegram.php
    pause
    exit /b 1
)

if not exist "api\jobs\procesar_telegram.php" (
    echo ERROR: Falta procesar_telegram.php
    pause
    exit /b 1
)

echo =====================================
echo SMARTCELL ERP - TELEGRAM
echo =====================================
echo.

echo Iniciando chatbot...
start "SmartCell Chatbot" cmd /k "call scripts\telegram_chatbot.bat"

echo Iniciando notificaciones automaticas...
echo.

:worker

"%PHP%" "api\jobs\procesar_telegram.php"

if errorlevel 1 (
    echo.
    echo =====================================
    echo ERROR: Procesador detenido.
    echo =====================================
    echo.
    echo Revisa la conexion MySQL.
    echo Revisa logs\telegram_errors.log
    echo.
    echo El procesador NO se reiniciara
    echo mientras exista este error.
    echo.
    pause
    exit /b 1
)

timeout /t 20 /nobreak >nul

goto worker
