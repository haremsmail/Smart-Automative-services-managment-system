@echo off
setlocal EnableExtensions
REM ============================================================
REM  AutoMaster - start Docker DB + Laravel server + Flutter app
REM
REM  Usage (from the automaster-dms folder):
REM    run-app.bat            open the app in Chrome
REM    run-app.bat phone      real Android phone via USB cable
REM    run-app.bat android    Android emulator
REM    run-app.bat auto       phone if connected, otherwise Chrome
REM    run-app.bat check      only check: is a phone connected?
REM
REM  PORT is 8001 because another Docker project
REM  (video-downloader-app) takes port 8000 when Docker starts.
REM
REM  NOTE: keep this file ASCII only (no Kurdish / emoji),
REM        otherwise Windows CMD cannot read it.
REM ============================================================

set "ROOT=%~dp0"
set "APP=%ROOT%mobile_app"
set "ADB=%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe"
set "DOCKER_EXE=C:\Program Files\Docker\Docker\Docker Desktop.exe"
set "PORT=8001"
set "MODE=%~1"
if "%MODE%"=="" set "MODE=chrome"
set "DEVICE="

if not exist "%APP%\pubspec.yaml" (
    echo [ERROR] Flutter app not found in: "%APP%"
    exit /b 1
)

set "PKG=com.automaster.automaster_customer"
set "REBUILD=0"
if /i "%MODE%"=="rebuild" (
    set "REBUILD=1"
    set "MODE=phone"
)
if /i "%MODE%"=="check" goto do_check
if /i "%MODE%"=="auto" goto do_auto
if /i "%MODE%"=="phone" goto do_phone_check
goto start_db

:do_check
call :find_phone
if defined DEVICE (
    echo [OK] Android phone connected: %DEVICE%
) else (
    echo [--] No Android phone connected by USB.
    call :phone_help
)
exit /b 0

:do_auto
call :find_phone
if defined DEVICE (
    echo [OK] Android phone found: %DEVICE%
    set "MODE=phone"
) else (
    echo [i] No phone found by USB - opening the app in Chrome.
    call :phone_help
    set "MODE=chrome"
)
goto start_db

:do_phone_check
call :find_phone
if not defined DEVICE (
    echo.
    echo [ERROR] No Android phone found.
    call :phone_help
    exit /b 1
)
goto start_db

REM ------------------------------------------------------------
:start_db
echo.
echo [1/3] Database (Docker MySQL) ...
docker info >nul 2>&1
if not errorlevel 1 goto docker_ok
echo       Docker is off - starting Docker Desktop, please wait ...
start "" "%DOCKER_EXE%"
set /a N=0
:wait_docker
ping -n 4 127.0.0.1 >nul
docker info >nul 2>&1
if not errorlevel 1 goto docker_ok
set /a N+=1
if %N% lss 60 goto wait_docker
echo [ERROR] Docker did not start. Open Docker Desktop, then run again.
exit /b 1
:docker_ok
docker compose -f "%ROOT%docker-compose.yml" up -d mysql >nul 2>&1
set /a N=0
:wait_db
docker exec automaster-mysql mysqladmin ping -h 127.0.0.1 --silent >nul 2>&1
if not errorlevel 1 goto db_ok
set /a N+=1
if %N% geq 30 (
    echo [ERROR] Database did not start.
    exit /b 1
)
ping -n 3 127.0.0.1 >nul
goto wait_db
:db_ok
echo       OK
echo       Daily backup (only if none in the last 24 hours) ...
php "%ROOT%artisan" backup:run --daily

REM ------------------------------------------------------------
:start_server
echo [2/3] Laravel server on http://localhost:%PORT% ...
netstat -ano | findstr /r /c:":%PORT% .*LISTENING" >nul
if errorlevel 1 (
    start "AutoMaster Server - DO NOT CLOSE" /D "%ROOT%" cmd /k php artisan serve --host=0.0.0.0 --port=%PORT%
    ping -n 5 127.0.0.1 >nul
) else (
    echo       already running
)

pushd "%APP%"
if /i "%MODE%"=="phone" goto run_phone
if /i "%MODE%"=="android" goto run_emulator
goto run_chrome

:run_chrome
echo [3/3] Starting the app in Chrome ...
call flutter run -d chrome --dart-define=API_URL=http://localhost:%PORT%/api/v1
goto finish

:run_emulator
echo [3/3] Starting the app on the Android emulator ...
call flutter run --dart-define=API_URL=http://10.0.2.2:%PORT%/api/v1
goto finish

:run_phone
REM adb reverse: phone 127.0.0.1:PORT goes through the USB cable to this computer
call "%ADB%" -s %DEVICE% reverse tcp:%PORT% tcp:%PORT%
REM older app builds call port 8000 - send those to PORT too
call "%ADB%" -s %DEVICE% reverse tcp:8000 tcp:%PORT%
REM App already installed? Just open it - no rebuild, needs no disk space.
REM Use "run-app.bat rebuild" after changing the Flutter code.
if /i "%REBUILD%"=="1" goto phone_build
call "%ADB%" -s %DEVICE% shell pm list packages %PKG% | findstr /c:"%PKG%" >nul
if errorlevel 1 goto phone_build
echo [3/3] Opening the installed app on phone %DEVICE% - API through the USB cable ...
call "%ADB%" -s %DEVICE% shell am force-stop %PKG%
call "%ADB%" -s %DEVICE% shell monkey -p %PKG% -c android.intent.category.LAUNCHER 1 >nul 2>&1
echo.
echo [OK] App is open on the phone. Website: http://localhost:%PORT%
echo      Keep the "AutoMaster Server" window open.
goto finish

:phone_build
echo [3/3] Building + installing the app on phone %DEVICE% (needs ~3 GB free disk) ...
call flutter run -d %DEVICE% --dart-define=API_URL=http://127.0.0.1:%PORT%/api/v1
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
    if "%%b"=="unauthorized" echo [!] Phone found but NOT allowed - tap ALLOW on the phone screen.
)
exit /b 0

:phone_help
echo    Phone checklist:
echo      1. Settings - Security and privacy - Auto Blocker = OFF
echo      2. Settings - Developer options - USB debugging = ON
echo      3. Unplug and replug the cable, tap ALLOW on the phone
echo      4. Use a data cable (not charge-only)
exit /b 0
