@echo off
title TruckTracker - Laravel + React
chcp 65001 >nul

echo.
echo  ==========================================
echo    TruckTracker  v2.0  (Laravel + React)
echo  ==========================================
echo.

set "PHP=C:\xampp2.0\php\php.exe"
set "MYSQLD=C:\xampp2.0\mysql\bin\mysqld.exe"
set "MYSQLADMIN=C:\xampp2.0\mysql\bin\mysqladmin.exe"
set "ROOT=%~dp0"

if not exist "%ROOT%vendor\autoload.php" (
    echo  [!] Setup not complete. Run setup.bat first!
    pause
    exit /b 1
)

echo  [*] Checking PHP...
if not exist "%PHP%" (
    echo  [ERROR] PHP not found at %PHP%
    pause
    exit /b 1
)
echo  [OK] PHP found

for /f "tokens=5" %%a in ('netstat -ano 2^>nul ^| findstr ":8000 " ^| findstr "LISTENING"') do taskkill /PID %%a /F >nul 2>&1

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

echo  [*] Checking database...
"%PHP%" "%ROOT%artisan" migrate --force >nul 2>&1
echo  [OK] Database ready

echo.
echo  ==========================================
echo   URL     : http://localhost:8000
echo   Login   : superadmin@trucktracker.com
echo   Password: Admin@123
echo   Press Ctrl+C to stop
echo  ==========================================
echo.

start "" cmd /c "timeout /t 2 /nobreak >nul && start http://localhost:8000"

"%PHP%" "%ROOT%artisan" serve --host=0.0.0.0 --port=8000
echo.
echo  [!] Server stopped. Press any key to close.
pause
