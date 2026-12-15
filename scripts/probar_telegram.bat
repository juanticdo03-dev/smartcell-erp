@echo off
setlocal

cd /d "%~dp0.."

call "scripts\cargar_entorno_telegram.bat"

if errorlevel 1 (
    pause
    exit /b 1
)

echo.
echo ======================================
echo 1. COMPROBAR CONEXION DE TELEGRAM
echo ======================================

"%PHP%" "api\jobs\probar_conexion_telegram.php"

if errorlevel 1 (
    pause
    exit /b 1
)

echo.
echo ======================================
echo 2. COMPROBAR REINTENTOS
echo ======================================

"%PHP%" "api\jobs\probar_reintentos_telegram.php"

if errorlevel 1 (
    pause
    exit /b 1
)

echo.
echo ======================================
echo 3. DIAGNOSTICO
echo ======================================

"%PHP%" "api\jobs\diagnostico_telegram.php"

echo.
echo Pruebas terminadas.
pause