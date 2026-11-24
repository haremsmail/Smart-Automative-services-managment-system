@echo off
chcp 65001 >nul
setlocal
REM ============================================================
REM  AutoMaster - ڕاکردنی هەموو شتێک بە یەک فەرمان
REM
REM    run-app.bat           ← ئەپ لە Chrome
REM    run-app.bat android   ← ئەپ لە Android Emulator
REM    run-app.bat phone     ← ئەپ لەسەر مۆبایلی Android بە کێبڵی USB
REM
REM  هەموو جارێک سێرڤەری Laravel لە پەنجەرەیەکی جیا دەکرێتەوە.
REM ============================================================

cd /d "%~dp0"
set "ADB=%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe"

echo.
echo  [1/2] Starting Laravel server on http://localhost:8000 ...
start "AutoMaster Server" cmd /k "php artisan serve --host=0.0.0.0 --port=8000"
timeout /t 4 /nobreak >nul

cd mobile_app

if /i "%1"=="phone" goto phone
if /i "%1"=="android" goto emulator
goto chrome

:chrome
echo  [2/2] Starting app in Chrome ...
flutter run -d chrome --dart-define=API_URL=http://localhost:8000/api/v1
goto end

:emulator
echo  [2/2] Starting app on Android emulator ...
flutter run --dart-define=API_URL=http://10.0.2.2:8000/api/v1
goto end

:phone
REM ---- مۆبایلی ڕاستەقینە بە کێبڵ ----
if not exist "%ADB%" (
    echo  adb not found: %ADB%
    goto end
)

set "DEVICE="
for /f "skip=1 tokens=1,2" %%a in ('"%ADB%" devices') do (
    if "%%b"=="device" if not defined DEVICE set "DEVICE=%%a"
)

if not defined DEVICE (
    echo.
    echo  No phone found. Check:
    echo   1. USB cable connected
    echo   2. Developer options + USB debugging ON
    echo   3. On the phone: tap "Allow USB debugging"
    "%ADB%" devices
    goto end
)

REM 🔌 adb reverse: localhost:8000 لەسەر مۆبایل = localhost:8000 لەسەر کۆمپیوتەر (لە ڕێگەی کێبڵ، بەبێ Wi-Fi)
"%ADB%" -s %DEVICE% reverse tcp:8000 tcp:8000
echo  [2/2] Starting app on phone %DEVICE% (API via USB cable) ...
flutter run -d %DEVICE% --dart-define=API_URL=http://127.0.0.1:8000/api/v1
goto end

:end
endlocal
