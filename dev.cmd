@echo off
rem Starts the three processes AlSocial needs for local development.
rem Usage: double-click this file, or run `dev.cmd` from a terminal.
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

start "AlSocial - web server (http://127.0.0.1:8000)" cmd /k "php artisan serve --host=127.0.0.1 --port=8000"
start "AlSocial - queue worker" cmd /k "php artisan queue:work --tries=3 --sleep=1"
start "AlSocial - scheduler" cmd /k "php artisan schedule:work"

echo.
echo AlSocial is starting:
echo   http://127.0.0.1:8000
echo.
echo Login: demo@alsocial.test / password
echo Close the three opened windows to stop the app.
endlocal
