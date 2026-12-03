@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0surface.ps1" %*
exit /b %ERRORLEVEL%
