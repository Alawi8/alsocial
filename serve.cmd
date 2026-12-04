@echo off
rem Starts only the web server: http://127.0.0.1:8000
setlocal
cd /d "%~dp0"

if exist "C:\php\php.exe" set "PATH=C:\php;%PATH%"

where php >nul 2>nul
if errorlevel 1 (
    echo PHP was not found on PATH.
    echo Install PHP or edit this file so that PATH points to your php.exe folder.
    pause
    exit /b 1
)

php artisan serve --host=127.0.0.1 --port=8000
endlocal
