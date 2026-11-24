@echo off
REM ============================================================
REM  AutoMaster - open everything with one command:
REM      .\open-automative.bat
REM
REM  Android phone connected by USB cable  -> app runs on the phone
REM  No phone connected                    -> app opens in Chrome
REM  The Laravel server always starts in its own window.
REM
REM  NOTE: keep this file ASCII only (no Kurdish / emoji).
REM ============================================================
call "%~dp0run-app.bat" auto
