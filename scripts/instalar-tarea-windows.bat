@echo off
setlocal

rem Raiz del proyecto (este script esta en <proyecto>\scripts\)
set "PROJECT_DIR=%~dp0.."
for %%I in ("%PROJECT_DIR%") do set "PROJECT_DIR=%%~fI"
set "SCHEDULE_BAT=%PROJECT_DIR%\scripts\schedule.bat"
set "TASK_NAME=Laravel schedule"

if not exist "%SCHEDULE_BAT%" (
    echo [ERROR] No se encuentra "%SCHEDULE_BAT%".
    exit /b 1
)

net session >nul 2>&1
if %errorlevel% neq 0 (
    echo [ERROR] Este script necesita ejecutarse como Administrador.
    echo Abre CMD o PowerShell como Administrador y ejecuta:
    echo   cd /d "%PROJECT_DIR%"
    echo   scripts\instalar-tarea-windows.bat
    exit /b 1
)

echo Registrando tarea programada "%TASK_NAME%" en segundo plano...
schtasks /Create /TN "%TASK_NAME%" /SC MINUTE /MO 1 /RU SYSTEM /RL HIGHEST /TR "\"%SCHEDULE_BAT%\"" /F
if %errorlevel% neq 0 (
    echo [ERROR] No se pudo registrar la tarea programada.
    exit /b %errorlevel%
)

echo [OK] Tarea "%TASK_NAME%" registrada en segundo plano (sin ventana).
echo Script asociado: "%SCHEDULE_BAT%"
exit /b 0