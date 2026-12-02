@echo off
cd /d "%~dp0"
set "TITULO=Capturas de la auditoria %RANDOM%"
title %TITULO%
chcp 65001 >nul
mode con: cols=118 lines=40
docker info >nul 2>&1 && goto docker_listo
echo Abriendo Docker Desktop...
start "" "C:\Program Files\Docker\Docker\Docker Desktop.exe"
:esperar_docker
timeout /t 5 /nobreak >nul
docker info >nul 2>&1 || goto esperar_docker
:docker_listo
docker compose up -d >nul 2>&1
set "BASH=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%BASH%" set "BASH=%LocalAppData%\Programs\Git\bin\bash.exe"
"%BASH%" evidencias.sh %*
echo.
pause
