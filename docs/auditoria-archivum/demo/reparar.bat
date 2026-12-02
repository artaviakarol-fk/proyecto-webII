@echo off
cd /d "%~dp0"
title Reparar copia
set "BASH=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%BASH%" set "BASH=%LocalAppData%\Programs\Git\bin\bash.exe"
"%BASH%" reparar.sh
echo Listo.
pause
