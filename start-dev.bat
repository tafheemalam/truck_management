@echo off
title TruckTracker - Dev Mode (HMR)
chcp 65001 >nul

echo.
echo  =========================================
echo    TruckTracker - Development Mode
echo    Laravel API + Vite (HMR) on port 5173
echo  =========================================
echo.

set "PHP=C:\xampp2.0\php\php.exe"
set "MYSQLD=C:\xampp2.0\mysql\bin\mysqld.exe"
set "MYSQLADMIN=C:\xampp2.0\mysql\bin\mysqladmin.exe"
set "ROOT=%~dp0"
set "NODE_DIR=%ROOT%tools\node"

node --version >nul 2>&1
if not errorlevel 1 (
    set "NPM=npm"
) else if exist "%NODE_DIR%\node.exe" (
    set "PATH=%NODE_DIR%;%PATH%"
    set "NPM=%NODE_DIR%\npm.cmd"
) else (
    echo  [ERROR] Node.js not found. Run setup.bat first.
    pause & exit /b 1
)

if not exist "%ROOT%vendor\autoload.php" (
    echo  [!] Run setup.bat first!
    pause & exit /b 1
)

:: Kill existing servers
for /f "tokens=5" %%a in ('netstat -ano 2^>nul ^| findstr ":8000 " ^| findstr "LISTENING"') do taskkill /PID %%a /F >nul 2>&1
for /f "tokens=5" %%a in ('netstat -ano 2^>nul ^| findstr ":5173 " ^| findstr "LISTENING"') do taskkill /PID %%a /F >nul 2>&1

:: Start MySQL
"%MYSQLADMIN%" -u root status >nul 2>&1
if not errorlevel 1 goto mysqlready
echo  [*] Starting MySQL...
start "" "%MYSQLD%" --defaults-file="C:\xampp2.0\mysql\bin\my.ini" --standalone
:waitmysql
timeout /t 2 /nobreak >nul
"%MYSQLADMIN%" -u root status >nul 2>&1
if errorlevel 1 goto waitmysql
:mysqlready
echo  [OK] MySQL ready

"%PHP%" "%ROOT%artisan" migrate --force >nul 2>&1
echo  [OK] Database ready

echo  [*] Starting Laravel API on :8000 ...
start "Laravel API" /MIN "%PHP%" "%ROOT%artisan" serve --host=0.0.0.0 --port=8000

echo  [*] Starting Vite dev server on :5173 ...
echo.
echo  =========================================
echo   App URL : http://localhost:5173
echo   API URL : http://localhost:8000
echo   HMR     : enabled (changes reload instantly)
echo   Press Ctrl+C to stop Vite
echo  =========================================
echo.

start "" cmd /c "timeout /t 3 /nobreak >nul && start http://localhost:5173"

cd /d "%ROOT%"
"%NPM%" run dev
