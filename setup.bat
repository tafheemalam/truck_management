@echo off
title TruckTracker - Setup
chcp 65001 >nul
setlocal enabledelayedexpansion

echo.
echo  =========================================
echo    TruckTracker - First Time Setup
echo  =========================================
echo.

set "PHP=C:\xampp2.0\php\php.exe"
set "MYSQL=C:\xampp2.0\mysql\bin\mysql.exe"
set "MYSQLD=C:\xampp2.0\mysql\bin\mysqld.exe"
set "MYSQLADMIN=C:\xampp2.0\mysql\bin\mysqladmin.exe"
set "ROOT=%~dp0"
set "TOOLS=%ROOT%tools"
set "COMPOSER=%TOOLS%\composer.phar"
set "NODE_DIR=%TOOLS%\node"

:: ── Check for Node.js (system first, then portable fallback) ───
node --version >nul 2>&1
if not errorlevel 1 (
    echo  [OK] System Node.js found
    set "NPM=npm"
    goto nodeready
)
if exist "%NODE_DIR%\node.exe" (
    echo  [OK] Portable Node.js found
    set "PATH=%NODE_DIR%;%PATH%"
    set "NPM=%NODE_DIR%\npm.cmd"
    goto nodeready
)
echo  [*] Downloading Node.js 20 LTS portable...
set "NODE_ZIP=%TOOLS%\node.zip"
set "NODE_VER=node-v20.18.2-win-x64"
if not exist "%TOOLS%" mkdir "%TOOLS%"
curl -sL "https://nodejs.org/dist/v20.18.2/node-v20.18.2-win-x64.zip" -o "%NODE_ZIP%"
if errorlevel 1 (
    echo  [ERROR] Failed to download Node.js. Check internet connection.
    pause & exit /b 1
)
echo  [*] Extracting Node.js...
powershell -Command "Expand-Archive -Path '%NODE_ZIP%' -DestinationPath '%TOOLS%' -Force"
rename "%TOOLS%\%NODE_VER%" node
del "%NODE_ZIP%"
set "PATH=%NODE_DIR%;%PATH%"
set "NPM=%NODE_DIR%\npm.cmd"
echo  [OK] Node.js ready
:nodeready

:: ── Create tools directory ─────────────────────────────────────
if not exist "%TOOLS%" mkdir "%TOOLS%"

:: ── Download Composer ──────────────────────────────────────────
if not exist "%COMPOSER%" (
    echo  [*] Downloading Composer...
    curl -sL "https://getcomposer.org/composer.phar" -o "%COMPOSER%"
    if errorlevel 1 (
        echo  [ERROR] Failed to download Composer. Check internet connection.
        pause & exit /b 1
    )
    echo  [OK] Composer downloaded
) else (
    echo  [OK] Composer already present
)

:: ── Start MySQL ────────────────────────────────────────────────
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

:: ── Install PHP dependencies ───────────────────────────────────
if not exist "%ROOT%vendor\autoload.php" (
    echo  [*] Installing PHP dependencies (this takes a few minutes)...
    cd /d "%ROOT%"
    set COMPOSER_CAINFO=C:\xampp2.0\php\extras\ssl\cacert.pem
    "%PHP%" "%COMPOSER%" install --no-interaction --prefer-dist --optimize-autoloader
    if errorlevel 1 (
        echo  [ERROR] Composer install failed.
        pause & exit /b 1
    )
    echo  [OK] PHP dependencies installed
) else (
    echo  [OK] PHP dependencies already installed
)

:: ── Set up .env ────────────────────────────────────────────────
if not exist "%ROOT%.env" (
    copy "%ROOT%.env.example" "%ROOT%.env" >nul
    echo  [OK] .env created from .env.example
    "%PHP%" "%ROOT%artisan" key:generate --ansi
    echo  [OK] App key generated
) else (
    echo  [OK] .env already exists
)

:: ── Run database migrations & seeding ─────────────────────────
echo  [*] Running database migrations...
"%PHP%" "%ROOT%artisan" migrate --seed --force
if errorlevel 1 (
    echo  [ERROR] Migration failed. Check DB_* settings in .env
    pause & exit /b 1
)
echo  [OK] Database ready

:: ── Install JS dependencies ────────────────────────────────────
if not exist "%ROOT%node_modules" (
    echo  [*] Installing JS dependencies (this takes a few minutes)...
    cd /d "%ROOT%"
    "%NPM%" install
    if errorlevel 1 (
        echo  [ERROR] npm install failed.
        pause & exit /b 1
    )
    echo  [OK] JS dependencies installed
) else (
    echo  [OK] JS dependencies already installed
)

:: ── Build React frontend ───────────────────────────────────────
echo  [*] Building React frontend...
cd /d "%ROOT%"
"%NPM%" run build
if errorlevel 1 (
    echo  [ERROR] Build failed.
    pause & exit /b 1
)
echo  [OK] Frontend built

echo.
echo  =========================================
echo    Setup complete!
echo    Run start.bat to launch the application.
echo  =========================================
echo.
pause
