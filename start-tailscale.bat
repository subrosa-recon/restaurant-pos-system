@echo off
setlocal
cd /d "%~dp0" || goto :failed

set "TAILSCALE_EXE=tailscale.exe"
where tailscale.exe >nul 2>&1
if errorlevel 1 set "TAILSCALE_EXE=%ProgramFiles%\Tailscale\tailscale.exe"
set "TAILSCALE_IP="
for /f "delims=" %%I in ('"%TAILSCALE_EXE%" ip -4 2^>nul') do if not defined TAILSCALE_IP set "TAILSCALE_IP=%%I"
if not defined TAILSCALE_IP (
    echo No Tailscale IPv4 address found. Install or connect Tailscale and try again.
    goto :failed
)

where php.exe >nul 2>&1
if errorlevel 1 (
    echo PHP is not on PATH. Add php.exe to PATH and try again.
    goto :failed
)

if exist "public\hot" (
    echo Vite is in dev mode. Stop the Vite dev server and remove public\hot if it remains.
    goto :failed
)
if not exist "public\build\manifest.json" (
    echo Built assets are missing. Run npm run build and try again.
    goto :failed
)

echo Staff login for devices on your tailnet:
echo   http://%TAILSCALE_IP%:8000/staff/login
echo Use the same hostname throughout your session. Press Ctrl+C to stop.
echo Restrict inbound TCP 8000 to trusted devices in Windows Firewall.
echo This HTTP development server is for trusted testing, not production.
echo.

rem The PHP development server does not support multiple workers on Windows.
set "PHP_CLI_SERVER_WORKERS=1"
set "APP_DEBUG=false"
php artisan serve --host="%TAILSCALE_IP%" --port=8000 --tries=1 --no-reload
if errorlevel 1 goto :failed
exit /b 0

:failed
pause
exit /b 1
