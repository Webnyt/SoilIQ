@echo off
title SOILIQ Local Server
cd /d C:\MAMP\htdocs

REM Find MAMP PHP (adjust version folder if this fails)
set PHP=C:\MAMP\bin\php\php8.2.14\php.exe
if not exist "%PHP%" set PHP=C:\MAMP\bin\php\php8.3.1\php.exe
if not exist "%PHP%" set PHP=C:\MAMP\bin\php\php8.3.0\php.exe
if not exist "%PHP%" set PHP=C:\MAMP\bin\php\php8.1.0\php.exe
if not exist "%PHP%" (
  echo Could not find PHP in C:\MAMP\bin\php\
  echo Run: dir C:\MAMP\bin\php
  pause
  exit /b 1
)

echo.
echo SOILIQ running at:  http://localhost:8080
echo Press Ctrl+C to stop.
echo.
"%PHP%" -c C:\MAMP\conf\php8.2.14\php.ini -S localhost:8080
