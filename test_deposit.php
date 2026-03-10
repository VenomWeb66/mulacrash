<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (!Auth::isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$user = Auth::currentUser();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Deposit Callback</title>
</head>
<body>
    <h1>Test Deposit Callback</h1>
    <p>User: <?php echo $user['username']; ?> (ID: <?php echo $user['id']; ?>)</p>
    
    <form method="post" action="api/test_callback.php">
        <input type="hidden" name="reference" value="TEST_<?php echo time(); ?>">
        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
        <label>Amount:</label>
        <input type="number" name="amount" value="100" min="1"><br><br>
        <button type="submit">Simulate Successful Deposit</button>
    </form>
</body>
</html>