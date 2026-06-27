@echo off
title SOILIQ — Setup MySQL Database
cd /d C:\MAMP\htdocs

set MYSQL=C:\MAMP\bin\mysql\bin\mysql.exe
set SCHEMA=api\db\schema.sql

echo.
echo SOILIQ Database Setup
echo =====================
echo.

if not exist "%MYSQL%" (
  echo ERROR: MySQL not found at %MYSQL%
  echo Make sure MAMP is installed.
  pause
  exit /b 1
)

if not exist "%SCHEMA%" (
  echo ERROR: Schema file not found: %SCHEMA%
  pause
  exit /b 1
)

echo Importing schema into MySQL (user: root, database: soiliq)...
"%MYSQL%" -u root -proot < "%SCHEMA%"
if errorlevel 1 (
  echo.
  echo FAILED. Common fixes:
  echo   1. Start MySQL in MAMP (click Start)
  echo   2. If password is not "root", edit .env and this script
  pause
  exit /b 1
)

echo.
echo Running auth migration (roles + admin user)...
C:\MAMP\bin\php\php8.2.14\php.exe api\db\migrate.php
echo.
echo SUCCESS! Database "soiliq" is ready.
echo.
echo Verify:
echo   http://localhost/api/health.php
echo   http://localhost:8080/api/health.php  (if using start-soiliq.bat)
echo.
pause
