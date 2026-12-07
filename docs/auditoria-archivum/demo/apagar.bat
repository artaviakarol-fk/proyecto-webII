@echo off
cd /d "%~dp0"
title Auditoria ArchivumParfums - apagar
echo == Apagar los contenedores de la demo ==
echo.
docker info >nul 2>&1 && goto docker_listo
echo Abriendo Docker Desktop...
start "" "C:\Program Files\Docker\Docker\Docker Desktop.exe"
:esperar_docker
timeout /t 5 /nobreak >nul
docker info >nul 2>&1 || goto esperar_docker
:docker_listo
set "BASH=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%BASH%" set "BASH=%LocalAppData%\Programs\Git\bin\bash.exe"
"%BASH%" demo.sh apagar
echo.
pause
