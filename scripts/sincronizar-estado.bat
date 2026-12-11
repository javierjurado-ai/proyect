@echo off
setlocal

rem Raiz del proyecto (este script esta en <proyecto>\scripts\)
set "PROJECT_DIR=%~dp0.."
for %%I in ("%PROJECT_DIR%") do set "PROJECT_DIR=%%~fI"

rem Buscar php.exe en PATH o en rutas comunes de Windows
set "PHP_EXE="
where php >nul 2>&1 && set "PHP_EXE=php"
if not defined PHP_EXE if exist "C:\php\php.exe" set "PHP_EXE=C:\php\php.exe"
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE for /d %%D in ("C:\laragon\bin\php\php*") do (
    if exist "%%~fD\php.exe" set "PHP_EXE=%%~fD\php.exe"
)

if not defined PHP_EXE (
    echo [ERROR] No se encontro php.exe. Instala PHP o indica la ruta completa de php.exe en scripts\sincronizar-estado.bat.
    exit /b 1
)

cd /d "%PROJECT_DIR%"
if not exist "storage\logs" mkdir "storage\logs"

"%PHP_EXE%" artisan cursos:sincronizar-estado >> "storage\logs\sincronizar-estado.log" 2>&1
exit /b %ERRORLEVEL%