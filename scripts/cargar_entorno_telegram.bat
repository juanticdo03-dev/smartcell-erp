
@echo off

set "APP_ENV=local"
set "PHP=C:\xampp\php\php.exe"
set "PRIVADO=C:\xampp\smartcell-config\telegram.env"

if not exist "%PHP%" (
    echo ERROR: PHP no encontrado
    exit /b 1
)

if not exist "%PRIVADO%" (
    echo ERROR: Archivo de configuracion no encontrado
    exit /b 1
)

for /f "usebackq tokens=1,* delims==" %%A in ("%PRIVADO%") do (
    if /I "%%A"=="TELEGRAM_BOT_TOKEN" set "TELEGRAM_BOT_TOKEN=%%B"
    if /I "%%A"=="TELEGRAM_CHAT_ID" set "TELEGRAM_CHAT_ID=%%B"
)

if not defined TELEGRAM_BOT_TOKEN (
    echo ERROR: Falta el token
    exit /b 1
)

if not defined TELEGRAM_CHAT_ID (
    echo ERROR: Falta el Chat ID
    exit /b 1
)

exit /b 0
