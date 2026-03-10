<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: text/html');

echo "<h1>Pesaflux API Debug</h1>";

// Test different endpoints
$endpoints = [
    "https://api.pesaflux.co.ke/v1/stkpush",
    "https://api.pesaflux.co.ke/v1/initiatestk",
    "https://api.pesaflux.co.ke/api/stkpush"
];

$api_key = "PSFXrNnuYpSM";
$test_phone = "254712345678"; // Replace with your test phone
$test_amount = 10;
$test_ref = "TEST_" . time();

echo "<h2>Testing API Endpoints</h2>";

foreach ($endpoints as $endpoint) {
    echo "<h3>Testing: $endpoint</h3>";
    
    $data = [
        'api_key' => $api_key,
        'amount' => $test_amount,
        'phone' => $test_phone,
        'msisdn' => $test_phone,
        'reference' => $test_ref,
        'description' => 'Test Payment',
        'callback_url' => SITE_URL . '/api/mpesa_callback.php?reference=' . $test_ref
    ];
    
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_VERBOSE, true);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    
    echo "<pre>";
    echo "HTTP Code: $http_code\n";
    echo "CURL Error: " . ($curl_error ?: 'None') . "\n";
    echo "Response:\n";
    print_r(json_decode($response, true));
    echo "</pre>";
    
    if ($http_code == 200 || $http_code == 201) {
        echo "<p style='color: green;'>✅ Endpoint working!</p>";
    } else {
        echo "<p style='color: red;'>❌ Endpoint failed</p>";
    }
    echo "<hr>";
}

echo "<h2>Test Callback URL</h2>";
echo "Your callback URL is: " . SITE_URL . "/api/mpesa_callback.php<br>";
echo "Make sure this URL is accessible from the internet (not localhost) for Pesaflux to reach it.<br>";
echo "For local testing, you can use ngrok: https://ngrok.com/<br>";
?>