<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

// This file simulates a successful M-Pesa callback for testing

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('POST method required');
}

$reference = $_POST['reference'] ?? '';
$user_id = $_POST['user_id'] ?? 0;

if (empty($reference) || empty($user_id)) {
    die('Missing reference or user_id');
}

// Simulate callback data
$callback_data = [
    'Body' => [
        'stkCallback' => [
            'ResultCode' => 0,
            'ResultDesc' => 'The service request is processed successfully.',
            'CallbackMetadata' => [
                'Item' => [
                    ['Name' => 'Amount', 'Value' => $_POST['amount'] ?? 0],
                    ['Name' => 'MpesaReceiptNumber', 'Value' => 'TEST' . time()],
                    ['Name' => 'PhoneNumber', 'Value' => '254712345678']
                ]
            ]
        ]
    ]
];

// Save to a temp file to simulate callback
$json_data = json_encode($callback_data);
$temp_file = tempnam(sys_get_temp_dir(), 'cb_');
file_put_contents($temp_file, $json_data);

echo "Simulated callback data saved to: $temp_file<br>";
echo "Reference: $reference<br>";
echo "User ID: $user_id<br>";
echo "Amount: " . ($_POST['amount'] ?? 0) . "<br>";
echo "<br>";
echo "<form method='post' action='mpesa_callback.php?reference=$reference&user_id=$user_id'>";
echo "<input type='hidden' name='test' value='1'>";
echo "<textarea name='callback_data' rows='10' cols='50'>$json_data</textarea><br>";
echo "<button type='submit'>Send Test Callback</button>";
echo "</form>";
?>