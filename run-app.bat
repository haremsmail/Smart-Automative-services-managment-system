@echo off
setlocal EnableExtensions
REM ============================================================
REM  AutoMaster - start Laravel server + Flutter customer app
REM
REM  Usage (from the automaster-dms folder):
REM    run-app.bat            open the app in Chrome
REM    run-app.bat phone      real Android phone via USB cable
REM    run-app.bat android    Android emulator
REM    run-app.bat auto       phone if connected, otherwise Chrome
REM    run-app.bat check      only check: is a phone connected?
REM
REM  NOTE: keep this file ASCII only (no Kurdish / emoji),
REM        otherwise Windows CMD cannot read it.
REM ============================================================

set "ROOT=%~dp0"
set "APP=%ROOT%mobile_app"
set "ADB=%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe"
set "MODE=%~1"
if "%MODE%"=="" set "MODE=chrome"
set "DEVICE="

if not exist "%APP%\pubspec.yaml" (
    echo [ERROR] Flutter app not found in: "%APP%"
    exit /b 1
)

if /i "%MODE%"=="check" goto do_check
if /i "%MODE%"=="auto" goto do_auto
if /i "%MODE%"=="phone" goto do_phone_check
goto start_server

:do_check
call :find_phone
if defined DEVICE (
    echo [OK] Android phone connected: %DEVICE%
) else (
    echo [--] No Android phone connected by USB.
)
exit /b 0

:do_auto
call :find_phone
if defined DEVICE (
    echo [OK] Android phone found: %DEVICE%
    set "MODE=phone"
) else (
    echo [i] No phone connected by USB - opening the app in Chrome.
    set "MODE=chrome"
)
goto start_server

:do_phone_check
call :find_phone
if not defined DEVICE (
    echo.
    echo [ERROR] No Android phone found. Please check:
    echo    1. The USB cable is connected - use a data cable, not charge-only
    echo    2. Phone: Settings - Developer options - USB debugging is ON
    echo    3. Phone: tap "Allow USB debugging" when it asks
    echo.
    if exist "%ADB%" call "%ADB%" devices
    exit /b 1
)
goto start_server

:start_server
echo.
echo [1/2] Starting Laravel server on http://localhost:8000 ...
start "AutoMaster Server" /D "%ROOT%" cmd /k php artisan serve --host=0.0.0.0 --port=8000
REM wait ~4 seconds for the server (ping works in every terminal, timeout does not)
ping -n 5 127.0.0.1 >nul

pushd "%APP%"
if /i "%MODE%"=="phone" goto run_phone
if /i "%MODE%"=="android" goto run_emulator
goto run_chrome

:run_chrome
echo [2/2] Starting the app in Chrome ...
call flutter run -d chrome --dart-define=API_URL=http://localhost:8000/api/v1
goto finish

:run_emulator
echo [2/2] Starting the app on the Android emulator ...
call flutter run --dart-define=API_URL=http://10.0.2.2:8000/api/v1
goto finish

:run_phone
REM adb reverse: phone localhost:8000 goes through the USB cable to this computer
call "%ADB%" -s %DEVICE% reverse tcp:8000 tcp:8000
echo [2/2] Starting the app on phone %DEVICE% - API through the USB cable ...
call flutter run -d %DEVICE% --dart-define=API_URL=http://127.0.0.1:8000/api/v1
goto finish

:finish
popd
endlocal
exit /b 0

REM ------------------------------------------------------------
REM  find_phone: sets DEVICE to the first connected Android phone
REM ------------------------------------------------------------
:find_phone
set "DEVICE="
if not exist "%ADB%" (
    echo [!] adb not found: "%ADB%"
    exit /b 0
)
call "%ADB%" start-server >nul 2>&1
for /f "skip=1 tokens=1,2" %%a in ('call "%ADB%" devices') do (
    if "%%b"=="device" if not defined DEVICE set "DEVICE=%%a"
)
exit /b 0
