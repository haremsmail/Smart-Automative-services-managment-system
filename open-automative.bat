@echo off
chcp 65001 >nul
setlocal
REM ============================================================
REM  AutoMaster - کردنەوەی ئەپ بە شێوەی خۆکار
REM
REM  لە Terminal:   .\open-automative.bat
REM
REM  خۆی دەپشکنێت:
REM    📱 مۆبایلی Android بە کێبڵ بەستراوە؟ ← ئەپ لەسەر مۆبایل
REM    ❌ مۆبایل نییە؟                      ← ئەپ لە Chrome
REM ============================================================

cd /d "%~dp0"
set "ADB=%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe"
set "PHONE="

if exist "%ADB%" (
    "%ADB%" start-server >nul 2>&1
    for /f "skip=1 tokens=1,2" %%a in ('"%ADB%" devices') do (
        if "%%b"=="device" if not defined PHONE set "PHONE=%%a"
    )
)

if defined PHONE (
    echo.
    echo  📱 Android phone found: %PHONE%  ^(USB cable^)
    call "%~dp0run-app.bat" phone
) else (
    echo.
    echo  ℹ️  No phone connected by cable - opening the app in Chrome.
    echo      To use your phone: connect USB cable + turn on USB debugging, then run again.
    call "%~dp0run-app.bat"
)

endlocal
