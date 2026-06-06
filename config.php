<?php
// ============================================================
// TruckTracker – Application Configuration
// ============================================================

// ----- Database -----
define('DB_HOST',    'localhost');
define('DB_PORT',    '3306');
define('DB_NAME',    'trucktracker');
define('DB_USER',    'root');
define('DB_PASS',    '');

// ----- Application -----
define('APP_NAME',    'TruckTracker');
define('APP_VERSION', '1.0.0');

// Base URL – no trailing slash.
// Change to '/truck-management' if not served from web root.
define('BASE_PATH', '');

// ----- Session -----
define('SESSION_TIMEOUT', 7200); // seconds (2 h)

// ----- Business -----
define('TRIAL_DAYS',  30);
define('DEFAULT_TIMEZONE', 'America/New_York');

// App URL used in emails (no trailing slash)
define('APP_URL', 'http://localhost:8080');

// ----- Stripe (https://dashboard.stripe.com/apikeys) -----
define('STRIPE_PUBLIC_KEY', 'pk_test_YOUR_STRIPE_PUBLISHABLE_KEY');
define('STRIPE_SECRET_KEY', 'sk_test_YOUR_STRIPE_SECRET_KEY');
define('STRIPE_CURRENCY',   'usd');

// ----- Email -----
// MAIL_DRIVER: 'log' = save to storage/emails.log (dev default)
//              'mail' = PHP mail() function
//              'smtp' = SMTP (fill settings below)
define('MAIL_DRIVER',     'log');
define('MAIL_FROM_EMAIL', 'noreply@trucktracker.com');
define('MAIL_FROM_NAME',  APP_NAME);
define('MAIL_SMTP_HOST',  '');          // e.g. smtp.gmail.com
define('MAIL_SMTP_PORT',  587);         // 587=STARTTLS, 465=SSL, 25=plain
define('MAIL_SMTP_ENC',   'tls');       // 'tls', 'ssl', or ''
define('MAIL_SMTP_USER',  '');
define('MAIL_SMTP_PASS',  '');

date_default_timezone_set(DEFAULT_TIMEZONE);
