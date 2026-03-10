<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'mulacrash');
define('DB_USER', 'root');
define('DB_PASS', '');

// Site configuration
define('SITE_NAME', 'MulaCrush');
define('SITE_URL', 'http://localhost/mulacrash');
define('SITE_EMAIL', 'info@mulacrush.co.ke');

// Game configuration
define('MIN_BET', 10);
define('MAX_BET', 10000);
define('DEFAULT_HOUSE_EDGE', 5);
define('REFERRAL_BONUS', 300);
define('MIN_DEPOSIT', 149);
define('DEMO_BALANCE', 500);
define('UPGRADE_AMOUNT', 5000);

// Pesaflux API configuration
define('PESAPORTAL_API_KEY', 'PSFXrNnuYpSM');
define('PESAPORTAL_EMAIL', 'davidgoliath6@gmail.com');
define('PESAPORTAL_DEPOSIT_URL', 'https://api.pesaflux.co.ke/v1/initiatestk');

// Callback URL for M-Pesa responses
define('PESAPORTAL_CALLBACK_URL', SITE_URL . '/api/mpesa_callback.php');

// Timezone
date_default_timezone_set('Africa/Nairobi');
?>