@echo off
if /I "%~1"=="update" goto update
if /I "%~1"=="upgrade" goto update
if /I "%~1"=="--version" goto version
if /I "%~1"=="--nsh-api" goto catalog
if /I "%~1"=="--nsh-components" goto catalog
if /I "%~1"=="go" goto go
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0surface.ps1" %*
exit /b %ERRORLEVEL%

:catalog
"%~dp0surface-native.exe" %*
exit /b %ERRORLEVEL%

:update
python "%~dp0update-sdk.py" --sdk "%~dp0." %2 %3 %4 %5 %6 %7 %8 %9
exit /b %ERRORLEVEL%

:version
if not exist "%~dp0sdk-version" (
    echo SurfacePHP 0.1.0
) else (
    for /f "usebackq delims=" %%V in ("%~dp0sdk-version") do echo SurfacePHP %%V
)
exit /b 0

:go
python "%~dp0preview-server.py" %2 %3 %4 %5 %6 %7 %8 %9
exit /b %ERRORLEVEL%
