@echo off

cd /d "%~dp0.."

"%PHP%" "api\jobs\responder_telegram.php"

echo.
echo El chatbot termino.
echo Revisa los logs si hubo un error.

pause