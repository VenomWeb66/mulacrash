<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in using Auth class
$isLoggedIn = Auth::isLoggedIn();
$user = $isLoggedIn ? Auth::currentUser() : null;

// Handle contact form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_query'])) {
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $subject = $_POST['subject'] ?? '';
    $message = $_POST['message'] ?? '';
    
    // Basic validation
    $errors = [];
    if (empty($name)) $errors[] = "Name is required";
    if (empty($email)) $errors[] = "Email is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required";
    if (empty($subject)) $errors[] = "Subject is required";
    if (empty($message)) $errors[] = "Message is required";
    
    if (empty($errors)) {
        // Here you would typically send an email or save to database
        // For now, we'll just show a success message
        $success = "Your message has been sent. We'll get back to you soon!";
        
        // You could also save to database
        if ($isLoggedIn && $user) {
            $db = Database::getInstance();
            $conn = $db->getConnection();
            
            $stmt = $conn->prepare("INSERT INTO support_queries (user_id, name, email, subject, message) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("issss", $user['id'], $name, $email, $subject, $message);
            $stmt->execute();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Help & Support - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #0a0c0f;
            color: white;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 10px;
            padding-bottom: 70px;
        }

        .mobile-container {
            max-width: 400px;
            width: 100%;
            background: #0a0c0f;
            border-radius: 30px;
            padding: 15px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .header h1 {
            color: #ffd700;
            font-size: 24px;
        }

        .back-btn {
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
        }

        .back-btn:hover {
            color: #ffd700;
        }

        /* Search Bar */
        .search-box {
            background: #1a1e24;
            border-radius: 40px;
            padding: 5px;
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .search-icon {
            padding: 0 15px;
            color: #8e9aaf;
            font-size: 18px;
        }

        .search-input {
            flex: 1;
            background: transparent;
            border: none;
            padding: 15px 0;
            color: white;
            font-size: 14px;
            outline: none;
        }

        .search-input::placeholder {
            color: #8e9aaf;
        }

        /* FAQ Categories */
        .categories {
            display: flex;
            gap: 10px;
            overflow-x: auto;
            padding: 5px 0 15px;
            margin-bottom: 10px;
            scrollbar-width: none;
        }

        .categories::-webkit-scrollbar {
            display: none;
        }

        .category-btn {
            background: #1a1e24;
            border: 1px solid rgba(255,215,0,0.2);
            padding: 10px 20px;
            border-radius: 40px;
            color: #8e9aaf;
            font-weight: 600;
            font-size: 13px;
            white-space: nowrap;
            cursor: pointer;
            transition: all 0.2s;
        }

        .category-btn:hover {
            background: #ffd700;
            color: #000;
        }

        .category-btn.active {
            background: #ffd700;
            color: #000;
        }

        /* FAQ Accordion */
        .faq-section {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .faq-title {
            color: #ffd700;
            font-size: 18px;
            margin-bottom: 15px;
        }

        .faq-item {
            border-bottom: 1px solid #2a2f3a;
        }

        .faq-item:last-child {
            border-bottom: none;
        }

        .faq-question {
            padding: 15px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
        }

        .faq-question-text {
            font-weight: 600;
            font-size: 14px;
            color: white;
            flex: 1;
        }

        .faq-icon {
            color: #ffd700;
            font-size: 20px;
            transition: transform 0.3s;
        }

        .faq-question.active .faq-icon {
            transform: rotate(45deg);
        }

        .faq-answer {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease;
            color: #8e9aaf;
            font-size: 13px;
            line-height: 1.6;
        }

        .faq-answer.show {
            max-height: 200px;
            padding-bottom: 15px;
        }

        /* Contact Form */
        .contact-section {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .contact-title {
            color: #ffd700;
            font-size: 18px;
            margin-bottom: 15px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            color: #8e9aaf;
            margin-bottom: 5px;
            font-size: 13px;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 14px;
            outline: none;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #ffd700;
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .submit-btn {
            width: 100%;
            background: #ffd700;
            color: #000;
            border: none;
            padding: 15px;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .submit-btn:hover {
            transform: scale(0.98);
        }

        /* Success/Error Messages */
        .success-message {
            background: rgba(68, 255, 68, 0.2);
            border: 1px solid #44ff44;
            color: #44ff44;
            padding: 15px;
            border-radius: 30px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-message {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 15px;
            border-radius: 30px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-list {
            color: #ff4444;
            padding-left: 20px;
            margin-bottom: 15px;
        }

        /* Contact Info */
        .contact-info {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .info-item {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .info-icon {
            width: 40px;
            height: 40px;
            background: #2a2f3a;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .info-text {
            flex: 1;
        }

        .info-label {
            color: #8e9aaf;
            font-size: 11px;
        }

        .info-value {
            color: white;
            font-weight: 600;
            font-size: 14px;
        }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #1a1e24;
            display: flex;
            justify-content: space-around;
            padding: 8px 0 12px;
            border-top: 1px solid #2a2f3a;
            max-width: 400px;
            margin: 0 auto;
            border-radius: 40px 40px 0 0;
        }

        .nav-item {
            color: #8e9aaf;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            font-size: 11px;
        }

        .nav-item.active {
            color: #ffd700;
        }

        .nav-icon {
            font-size: 20px;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #4a4a5a;
            font-size: 11px;
        }
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>❓ HELP & SUPPORT</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <!-- Search Bar -->
        <div class="search-box">
            <span class="search-icon">🔍</span>
            <input type="text" class="search-input" placeholder="Search for help..." id="searchInput">
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($success)): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
        <div class="error-message">
            ❌ Please fix the following errors:
            <ul class="error-list">
                <?php foreach ($errors as $error): ?>
                <li><?php echo $error; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <!-- FAQ Categories -->
        <div class="categories">
            <button class="category-btn active" onclick="filterFaq('all')">All</button>
            <button class="category-btn" onclick="filterFaq('account')">Account</button>
            <button class="category-btn" onclick="filterFaq('deposit')">Deposits</button>
            <button class="category-btn" onclick="filterFaq('withdrawal')">Withdrawals</button>
            <button class="category-btn" onclick="filterFaq('game')">Game</button>
            <button class="category-btn" onclick="filterFaq('referral')">Referrals</button>
        </div>

        <!-- FAQ Section -->
        <div class="faq-section">
            <h2 class="faq-title">📋 FREQUENTLY ASKED QUESTIONS</h2>
            
            <!-- Account FAQs -->
            <div class="faq-item" data-category="account">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">How do I create an account?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Click on "Sign Up" button and fill in your username, phone number, and password. You'll receive a welcome bonus of KES 500 demo balance to start playing!
                </div>
            </div>

            <div class="faq-item" data-category="account">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">I forgot my password. What should I do?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Click on "Forgot Password" on the login page. Enter your phone number and you'll receive an OTP to reset your password.
                </div>
            </div>

            <!-- Deposit FAQs -->
            <div class="faq-item" data-category="deposit">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">How do I deposit money?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Go to Wallet section and click "Deposit". Enter the amount (minimum KES 149) and you'll receive an STK push on your phone to complete the payment via M-Pesa.
                </div>
            </div>

            <div class="faq-item" data-category="deposit">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">What is the minimum deposit?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    The minimum deposit amount is KES 149. This qualifies you for referral bonuses as well.
                </div>
            </div>

            <div class="faq-item" data-category="deposit">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">How long do deposits take?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Deposits are instant via M-Pesa. Once you complete the payment, your balance is updated immediately.
                </div>
            </div>

            <!-- Withdrawal FAQs -->
            <div class="faq-item" data-category="withdrawal">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">How do I withdraw my winnings?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Go to Wallet and click "Withdraw". Enter the amount and your M-Pesa number. Withdrawals are processed within 5 minutes.
                </div>
            </div>

            <div class="faq-item" data-category="withdrawal">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">Is there a withdrawal fee?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Yes, there is a KES 500 admin fee on withdrawals. You'll receive the remaining amount in your M-Pesa.
                </div>
            </div>

            <div class="faq-item" data-category="withdrawal">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">What is the minimum withdrawal?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    The minimum withdrawal amount is KES 100. However, after the KES 500 admin fee, you should withdraw at least KES 600 to receive KES 100.
                </div>
            </div>

            <!-- Game FAQs -->
            <div class="faq-item" data-category="game">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">How does the game work?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    The multiplier starts at 1.00x and increases. Place your bet and cashout before the plane crashes to win your bet amount × multiplier.
                </div>
            </div>

            <div class="faq-item" data-category="game">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">What is the betting window?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    You can only place bets when the multiplier is between 1.00x and 1.30x. If you try to bet after that, your bet will be queued for the next round.
                </div>
            </div>

            <div class="faq-item" data-category="game">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">What's the difference between AUTO and CASH mode?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    In AUTO mode, you set a target multiplier and the game automatically cashes out for you. In CASH mode, you manually click the cashout button.
                </div>
            </div>

            <!-- Referral FAQs -->
            <div class="faq-item" data-category="referral">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">How do referrals work?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Share your unique referral link with friends. When they sign up and make a minimum deposit of KES 149, you earn KES 300!
                </div>
            </div>

            <div class="faq-item" data-category="referral">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">Where can I find my referral link?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Go to Menu → Referrals. You'll find your unique referral link and code there. You can copy and share it with friends.
                </div>
            </div>

            <div class="faq-item" data-category="referral">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span class="faq-question-text">When do I get my referral bonus?</span>
                    <span class="faq-icon">➕</span>
                </div>
                <div class="faq-answer">
                    Once your referred friend makes their first deposit of KES 149 or more, you'll automatically receive KES 300 in your account.
                </div>
            </div>
        </div>

        <!-- Contact Form -->
        <div class="contact-section">
            <h2 class="contact-title">📧 CONTACT US</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Your Name *</label>
                    <input type="text" name="name" value="<?php echo $user ? htmlspecialchars($user['username']) : ''; ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Email Address *</label>
                    <input type="email" name="email" value="<?php echo $user ? htmlspecialchars($user['phone'] . '@example.com') : ''; ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Subject *</label>
                    <select name="subject" required>
                        <option value="">Select a subject</option>
                        <option value="account">Account Issue</option>
                        <option value="deposit">Deposit Problem</option>
                        <option value="withdrawal">Withdrawal Issue</option>
                        <option value="game">Game Question</option>
                        <option value="referral">Referral Query</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Message *</label>
                    <textarea name="message" placeholder="Describe your issue or question..." required></textarea>
                </div>
                
                <button type="submit" name="submit_query" class="submit-btn">SEND MESSAGE</button>
            </form>
        </div>

        <!-- Contact Information -->
        <div class="contact-info">
            <div class="info-item">
                <div class="info-icon">📧</div>
                <div class="info-text">
                    <div class="info-label">Email</div>
                    <div class="info-value">support@mulacrush.co.ke</div>
                </div>
            </div>
            
            <div class="info-item">
                <div class="info-icon">📞</div>
                <div class="info-text">
                    <div class="info-label">Phone</div>
                    <div class="info-value">+254 700 000 000</div>
                </div>
            </div>
            
            <div class="info-item">
                <div class="info-icon">⏰</div>
                <div class="info-text">
                    <div class="info-label">Support Hours</div>
                    <div class="info-value">24/7 - Always available</div>
                </div>
            </div>
            
            <div class="info-item">
                <div class="info-icon">📍</div>
                <div class="info-text">
                    <div class="info-label">Address</div>
                    <div class="info-value">Nairobi, Kenya</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Navigation -->
    <nav class="bottom-nav">
        <a href="index.php" class="nav-item">
            <span class="nav-icon">🎮</span>
            <span>Game</span>
        </a>
        <a href="bets.php" class="nav-item">
            <span class="nav-icon">📊</span>
            <span>Bets</span>
        </a>
        <a href="wallet.php" class="nav-item">
            <span class="nav-icon">👛</span>
            <span>Wallet</span>
        </a>
        <a href="menu.php" class="nav-item active">
            <span class="nav-icon">☰</span>
            <span>Menu</span>
        </a>
    </nav>

    <script>
        // Toggle FAQ accordion
        function toggleFaq(element) {
            const answer = element.nextElementSibling;
            const icon = element.querySelector('.faq-icon');
            
            // Close all other FAQs
            document.querySelectorAll('.faq-answer.show').forEach(item => {
                if (item !== answer) {
                    item.classList.remove('show');
                    item.previousElementSibling.querySelector('.faq-icon').textContent = '➕';
                }
            });
            
            // Toggle current FAQ
            answer.classList.toggle('show');
            icon.textContent = answer.classList.contains('show') ? '✖' : '➕';
        }

        // Filter FAQs by category
        function filterFaq(category) {
            // Update active button
            document.querySelectorAll('.category-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Filter FAQ items
            const faqItems = document.querySelectorAll('.faq-item');
            faqItems.forEach(item => {
                if (category === 'all' || item.dataset.category === category) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
            
            // Close all open FAQs
            document.querySelectorAll('.faq-answer.show').forEach(item => {
                item.classList.remove('show');
                item.previousElementSibling.querySelector('.faq-icon').textContent = '➕';
            });
        }

        // Search functionality
        document.getElementById('searchInput').addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const faqItems = document.querySelectorAll('.faq-item');
            
            faqItems.forEach(item => {
                const question = item.querySelector('.faq-question-text').textContent.toLowerCase();
                const answer = item.querySelector('.faq-answer').textContent.toLowerCase();
                
                if (question.includes(searchTerm) || answer.includes(searchTerm)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
            
            // Close all open FAQs
            document.querySelectorAll('.faq-answer.show').forEach(item => {
                item.classList.remove('show');
                item.previousElementSibling.querySelector('.faq-icon').textContent = '➕';
            });
        });

        // Open first FAQ by default
        window.onload = function() {
            const firstFaq = document.querySelector('.faq-item');
            if (firstFaq) {
                const answer = firstFaq.querySelector('.faq-answer');
                const icon = firstFaq.querySelector('.faq-icon');
                answer.classList.add('show');
                icon.textContent = '✖';
            }
        };
    </script>
</body>
</html>