@echo off
chcp 65001 >nul
REM ============================================================
REM  AutoMaster - ڕاکردنی هەموو شتێک بە یەک کلیک
REM  1) سێرڤەری Laravel (API + ماڵپەڕ) لە پەنجەرەیەکی جیا
REM  2) ئەپی کڕیار (Flutter) لە Chrome
REM
REM  بەکارهێنان:  دوو کلیک لەسەر ئەم فایلە، یان لە Terminal:  run-app.bat
REM  بۆ Android Emulator:  run-app.bat android
REM ============================================================

cd /d "%~dp0"

echo.
echo  [1/2] Starting Laravel server on http://localhost:8000 ...
start "AutoMaster Server" cmd /k "php artisan serve --host=0.0.0.0 --port=8000"

REM چاوەڕێ بکە تا سێرڤەر ئامادە دەبێت
timeout /t 4 /nobreak >nul

cd mobile_app

if /i "%1"=="android" (
    echo  [2/2] Starting app on Android emulator ...
    flutter run
) else (
    echo  [2/2] Starting app in Chrome ...
    flutter run -d chrome --dart-define=API_URL=http://localhost:8000/api/v1
)
