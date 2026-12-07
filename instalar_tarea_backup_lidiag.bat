@echo off
setlocal EnableExtensions
title LIDiag - Instalador de Tarea Backup Central
cd /d "%~dp0"

echo =========================================================================
echo    LIDiag - Instalador de Tarea Programada Backup Central
echo =========================================================================
echo.

net session >nul 2>&1
if %errorLevel% neq 0 (
    echo [ADVERTENCIA] Este instalador requiere ejecutarse como Administrador.
    echo Intentando solicitar permisos elevados...
    powershell -Command "Start-Process cmd -ArgumentList '/k \"\"%~f0\"\"' -Verb RunAs" >nul 2>&1
    if %errorLevel% neq 0 (
        echo.
        echo Haz clic derecho en instalar_tarea_backup_lidiag.bat y selecciona:
        echo "Ejecutar como administrador"
        echo.
        pause
    )
    exit /b
)

set "TASK_NAME=LIDiag_Backup_Central"
set "BAT_PATH=%~dp0ejecutar_backup_lidiag.bat"

if not exist "%BAT_PATH%" (
    echo [ERROR] No se encontro el archivo: %BAT_PATH%
    pause
    exit /b 1
)

echo Registrando tarea %TASK_NAME% diariamente a las 02:00 AM...
schtasks /create /tn "%TASK_NAME%" /tr "\"%BAT_PATH%\"" /sc DAILY /st 02:00 /ru "SYSTEM" /rl HIGHEST /f >nul 2>&1
if %errorLevel% neq 0 (
    schtasks /create /tn "%TASK_NAME%" /tr "%BAT_PATH%" /sc DAILY /st 02:00 /ru "SYSTEM" /rl HIGHEST /f >nul 2>&1
)

if %errorLevel% equ 0 (
    echo [OK] Tarea %TASK_NAME% registrada con exito bajo SYSTEM.
) else (
    echo [ERROR] No se pudo registrar la tarea %TASK_NAME%.
    pause
    exit /b 1
)

echo.
echo =========================================================================
echo                  ESTADO DE LA TAREA EN WINDOWS
echo =========================================================================
schtasks /query /tn "%TASK_NAME%" /fo TABLE /nh 2>nul
echo =========================================================================
echo.
echo Presiona cualquier tecla para salir.
pause >nul