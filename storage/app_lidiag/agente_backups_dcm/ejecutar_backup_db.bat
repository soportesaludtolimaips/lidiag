@echo off
setlocal EnableExtensions
title LIDiag - Respaldo de Base de Datos PACS DCM

cd /d "%~dp0"

echo =========================================================================
echo    LIDiag - Agente de Respaldo de Base de Datos MySQL via MPLS 10.35.47.4
echo =========================================================================

if not exist "config.json" (
    if not exist "logs" mkdir "logs"
    echo [%date% %time%] [ERROR] No se encontro config.json en %~dp0 >> "logs\backup_db.log"
    echo [ERROR] No se encontro config.json. Copia config.json.example a config.json.
    exit /b 1
)

set "PY_BIN=python"
if exist "%~dp0venv\Scripts\python.exe" (
    set "PY_BIN=%~dp0venv\Scripts\python.exe"
)

echo [%date% %time%] Ejecutando respaldo de base de datos y envio por MPLS 10.35.47.4...
"%PY_BIN%" "%~dp0backup_dcm_agent.py" %*
set "EXIT_CODE=%errorLevel%"

if %EXIT_CODE% neq 0 (
    if not exist "logs" mkdir "logs"
    echo [%date% %time%] [ERROR] El agente de backup finalizo con codigo %EXIT_CODE% >> "logs\backup_db.log"
    exit /b %EXIT_CODE%
)

exit /b 0