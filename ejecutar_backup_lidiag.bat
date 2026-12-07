@echo off
setlocal EnableExtensions
cd /d "%~dp0"

set "PHP_EXE=php"
where php >nul 2>&1
if %errorLevel% neq 0 (
    for /d %%D in ("C:\laragon\bin\php\php-*") do (
        if exist "%%~fD\php.exe" set "PHP_EXE=%%~fD\php.exe"
    )
)

where mysqldump >nul 2>&1
if %errorLevel% neq 0 (
    for /d %%M in ("C:\laragon\bin\mysql\mysql-*") do (
        if exist "%%~fM\bin\mysqldump.exe" set "PATH=%%~fM\bin;%PATH%"
    )
)

if not exist "storage\logs" mkdir "storage\logs"

echo [%date% %time%] Iniciando backup central LIDiag... >> "storage\logs\backup_central_task.log"
"%PHP_EXE%" artisan lidiag:backup >> "storage\logs\backup_central_task.log" 2>&1
set "EXIT_CODE=%errorLevel%"
echo [%date% %time%] Finalizado con codigo: %EXIT_CODE% >> "storage\logs\backup_central_task.log"

exit /b %EXIT_CODE%