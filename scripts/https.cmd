@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0https.ps1" %*
exit /b %errorlevel%
