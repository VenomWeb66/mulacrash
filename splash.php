<?php
// splash.php - Beautiful loading/splash page for Mula Crush
session_start();

// Check if user is coming from internal navigation (referrer is our own site)
$internalReferrer = false;
if (isset($_SERVER['HTTP_REFERER'])) {
    $referrerHost = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
    $currentHost = $_SERVER['HTTP_HOST'];
    $internalReferrer = ($referrerHost === $currentHost);
}

// If this is an internal navigation (coming from within the site) AND not a direct visit, redirect to game
if ($internalReferrer && isset($_SESSION['splash_shown']) && $_SESSION['splash_shown'] === true) {
    header("Location: game.php");
    exit();
}

// Set flag that splash has been shown for this session
$_SESSION['splash_shown'] = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Mula Crush - Welcome</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: linear-gradient(135deg, #0b0b1a 0%, #1a1a2e 100%);
            color: white;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 10px;
            position: relative;
            overflow: hidden;
        }

        /* Animated Background with Particles */
        .animated-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1;
        }

        .gradient-sphere {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: 0.4;
            animation: sphereFloat 20s infinite alternate;
        }

        .sphere1 {
            width: 500px;
            height: 500px;
            background: radial-gradient(circle at 30% 30%, #ffd700, #ff6b6b);
            top: -200px;
            right: -200px;
            animation: sphereFloat1 25s infinite alternate;
        }

        .sphere2 {
            width: 600px;
            height: 600px;
            background: radial-gradient(circle at 70% 70%, #4a90e2, #9b59b6);
            bottom: -300px;
            left: -200px;
            animation: sphereFloat2 30s infinite alternate;
        }

        .sphere3 {
            width: 400px;
            height: 400px;
            background: radial-gradient(circle at 50% 50%, #00d2ff, #3a7bd5);
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            animation: spherePulse 8s infinite ease-in-out;
        }

        @keyframes sphereFloat1 {
            0% { transform: translate(0, 0) scale(1); }
            100% { transform: translate(-100px, 100px) scale(1.2); }
        }

        @keyframes sphereFloat2 {
            0% { transform: translate(0, 0) scale(1); }
            100% { transform: translate(150px, -150px) scale(1.3); }
        }

        @keyframes spherePulse {
            0% { transform: translate(-50%, -50%) scale(1); opacity: 0.3; }
            50% { transform: translate(-50%, -50%) scale(1.5); opacity: 0.5; }
            100% { transform: translate(-50%, -50%) scale(1); opacity: 0.3; }
        }

        /* Floating Particles */
        .particles {
            position: absolute;
            width: 100%;
            height: 100%;
            z-index: 2;
        }

        .particle {
            position: absolute;
            width: 4px;
            height: 4px;
            background: #ffd700;
            border-radius: 50%;
            opacity: 0.6;
            animation: particleFloat 15s infinite linear;
        }

        @keyframes particleFloat {
            0% { transform: translateY(0) translateX(0); opacity: 0; }
            10% { opacity: 0.8; }
            90% { opacity: 0.8; }
            100% { transform: translateY(-100vh) translateX(100px); opacity: 0; }
        }

        /* Stars - More dynamic */
        .stars {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: 
                radial-gradient(2px 2px at 15px 60px, #fff, rgba(0,0,0,0)),
                radial-gradient(3px 3px at 72px 130px, #ffd700, rgba(0,0,0,0)),
                radial-gradient(2px 2px at 220px 80px, #aaf, rgba(0,0,0,0)),
                radial-gradient(4px 4px at 300px 200px, #fff, rgba(0,0,0,0)),
                radial-gradient(2px 2px at 150px 180px, #ffa, rgba(0,0,0,0)),
                radial-gradient(3px 3px at 50px 220px, #faf, rgba(0,0,0,0)),
                radial-gradient(2px 2px at 280px 40px, #ffd700, rgba(0,0,0,0)),
                radial-gradient(3px 3px at 120px 250px, #fff, rgba(0,0,0,0)),
                radial-gradient(2px 2px at 350px 150px, #aaf, rgba(0,0,0,0)),
                radial-gradient(4px 4px at 200px 90px, #ffa, rgba(0,0,0,0));
            background-repeat: repeat;
            opacity: 0.8;
            z-index: 3;
            animation: twinkle 4s infinite alternate;
        }

        @keyframes twinkle {
            0% { opacity: 0.6; transform: scale(1); }
            100% { opacity: 1; transform: scale(1.02); }
        }

        /* Main Container - Mobile Optimized like game.php */
        .splash-container {
            position: relative;
            z-index: 10;
            max-width: 400px;
            width: 100%;
            background: rgba(15, 15, 31, 0.7);
            backdrop-filter: blur(20px);
            border-radius: 40px;
            padding: 30px 20px;
            border: 1px solid rgba(255, 215, 0, 0.3);
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 215, 0, 0.2);
            animation: containerFloat 6s infinite ease-in-out;
            text-align: center;
        }

        @keyframes containerFloat {
            0% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
            100% { transform: translateY(0); }
        }

        /* Logo Container - More Attractive */
        .logo-container {
            margin-bottom: 30px;
            position: relative;
        }

        .logo-glow {
            position: absolute;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(255,215,0,0.3) 0%, transparent 70%);
            filter: blur(30px);
            animation: glowPulse 3s infinite alternate;
        }

        @keyframes glowPulse {
            0% { opacity: 0.3; transform: scale(0.8); }
            100% { opacity: 0.8; transform: scale(1.2); }
        }

        .main-logo {
            font-size: 52px;
            font-weight: 800;
            background: linear-gradient(135deg, #fff, #c0c0ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 0 30px rgba(255,255,255,0.5);
            letter-spacing: 2px;
            position: relative;
            z-index: 2;
            animation: logoShine 3s infinite;
        }

        .main-logo span {
            background: linear-gradient(135deg, #ffd700, #ffaa00, #ff6b6b);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 0 40px rgba(255,215,0,0.8);
        }

        @keyframes logoShine {
            0% { filter: brightness(1); }
            50% { filter: brightness(1.3); }
            100% { filter: brightness(1); }
        }

        /* Tagline with Glitch Effect */
        .tagline {
            font-size: 14px;
            color: #8e9aaf;
            margin-bottom: 30px;
            letter-spacing: 3px;
            text-transform: uppercase;
            position: relative;
            animation: glitch 3s infinite;
        }

        @keyframes glitch {
            0%, 100% { transform: skew(0deg); opacity: 1; }
            95% { transform: skew(2deg); opacity: 0.8; }
            96% { transform: skew(-2deg); opacity: 0.9; }
            97% { transform: skew(1deg); opacity: 1; }
        }

        /* Animated Airplane - More Dynamic */
        .airplane-loader {
            position: relative;
            height: 100px;
            margin: 20px 0 30px;
        }

        .flight-path {
            position: absolute;
            top: 50%;
            left: 10%;
            right: 10%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #ffd700, #ffaa00, #ffd700, transparent);
            opacity: 0.5;
            animation: pathGlow 2s infinite;
            border-radius: 2px;
        }

        @keyframes pathGlow {
            0% { opacity: 0.3; filter: blur(1px); }
            50% { opacity: 0.8; filter: blur(2px); }
            100% { opacity: 0.3; filter: blur(1px); }
        }

        .mini-airplane {
            position: absolute;
            font-size: 40px;
            filter: drop-shadow(0 0 20px #ffd700) drop-shadow(0 0 40px #ffaa00);
            animation: flyAcross 4s ease-in-out infinite;
            left: 0;
            transform: rotate(10deg);
            z-index: 5;
        }

        .mini-airplane::after {
            content: '';
            position: absolute;
            width: 60px;
            height: 20px;
            background: linear-gradient(90deg, rgba(255,215,0,0.6), transparent);
            filter: blur(8px);
            top: 50%;
            right: -30px;
            transform: translateY(-50%);
        }

        @keyframes flyAcross {
            0% { left: 0%; transform: rotate(5deg) scale(1); }
            25% { transform: rotate(15deg) scale(1.1); }
            50% { left: 75%; transform: rotate(20deg) scale(1.2); filter: drop-shadow(0 0 30px #ffd700); }
            75% { transform: rotate(15deg) scale(1.1); }
            100% { left: 0%; transform: rotate(5deg) scale(1); }
        }

        /* Loading Animation - Enhanced */
        .loading-container {
            margin: 30px 0;
        }

        .loader {
            display: inline-block;
            position: relative;
            width: 80px;
            height: 80px;
        }

        .loader div {
            position: absolute;
            border: 4px solid transparent;
            border-top-color: #ffd700;
            border-right-color: #ffaa00;
            border-radius: 50%;
            animation: loader 1.5s cubic-bezier(0.5, 0, 0.5, 1) infinite;
        }

        .loader div:nth-child(1) {
            width: 60px;
            height: 60px;
            top: 10px;
            left: 10px;
            animation-delay: -0.45s;
        }

        .loader div:nth-child(2) {
            width: 40px;
            height: 40px;
            top: 20px;
            left: 20px;
            animation-delay: -0.3s;
        }

        .loader div:nth-child(3) {
            width: 20px;
            height: 20px;
            top: 30px;
            left: 30px;
            animation-delay: -0.15s;
        }

        @keyframes loader {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Progress Bar - More Stylish */
        .progress-container {
            width: 100%;
            height: 6px;
            background: rgba(255,215,0,0.1);
            border-radius: 6px;
            margin: 30px 0 20px;
            overflow: hidden;
            position: relative;
        }

        .progress-bar {
            width: 0%;
            height: 100%;
            background: linear-gradient(90deg, #ffd700, #ffaa00, #ff6b6b, #ffd700);
            background-size: 300% 100%;
            animation: progressMove 2s linear infinite, progressFill 5s ease-out forwards;
            border-radius: 6px;
            position: relative;
        }

        .progress-bar::after {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 20px;
            height: 100%;
            background: white;
            filter: blur(10px);
            animation: progressGlow 1s infinite;
        }

        @keyframes progressFill {
            0% { width: 0%; }
            20% { width: 20%; }
            40% { width: 40%; }
            60% { width: 60%; }
            80% { width: 80%; }
            100% { width: 100%; }
        }

        @keyframes progressMove {
            0% { background-position: 0% 0; }
            100% { background-position: 300% 0; }
        }

        @keyframes progressGlow {
            0% { opacity: 0.5; }
            50% { opacity: 1; }
            100% { opacity: 0.5; }
        }

        /* Loading Text with Neon Effect */
        .loading-text {
            color: #ffd700;
            font-size: 16px;
            font-weight: 600;
            letter-spacing: 3px;
            margin-top: 20px;
            text-shadow: 0 0 10px #ffd700, 0 0 20px #ffaa00;
            animation: textPulse 1.5s infinite;
        }

        @keyframes textPulse {
            0% { opacity: 0.7; text-shadow: 0 0 10px #ffd700; }
            50% { opacity: 1; text-shadow: 0 0 20px #ffd700, 0 0 30px #ffaa00; }
            100% { opacity: 0.7; text-shadow: 0 0 10px #ffd700; }
        }

        /* Version Badge */
        .version-badge {
            display: inline-block;
            background: rgba(255,215,0,0.1);
            border: 1px solid #ffd700;
            color: #ffd700;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 20px;
            backdrop-filter: blur(5px);
        }

        /* Warning Message */
        .warning {
            color: #8e9aaf;
            font-size: 11px;
            margin-top: 20px;
            opacity: 0.7;
        }

        /* Loading indicator - shows progress */
        .loading-percentage {
            color: #ffd700;
            font-size: 14px;
            margin-top: 10px;
            opacity: 0.8;
        }

        /* Responsive Adjustments */
        @media (max-width: 480px) {
            .splash-container {
                padding: 25px 15px;
            }
            
            .main-logo {
                font-size: 42px;
            }
            
            .tagline {
                font-size: 12px;
                letter-spacing: 2px;
            }
            
            .mini-airplane {
                font-size: 35px;
            }
        }
    </style>
</head>
<body>
    <!-- Animated Background with Spheres -->
    <div class="animated-bg">
        <div class="gradient-sphere sphere1"></div>
        <div class="gradient-sphere sphere2"></div>
        <div class="gradient-sphere sphere3"></div>
        <div class="stars"></div>
    </div>

    <!-- Floating Particles -->
    <div class="particles" id="particles"></div>

    <!-- Main Splash Container - Mobile Optimized -->
    <div class="splash-container">
        <!-- Logo with Glow -->
        <div class="logo-container">
            <div class="logo-glow"></div>
            <div class="main-logo">MULA<span>CRUSH</span></div>
        </div>

        <!-- Tagline -->
        <div class="tagline">Crash the game, multiply your money!</div>

        <!-- Animated Airplane -->
        <div class="airplane-loader">
            <div class="flight-path"></div>
            <div class="mini-airplane">✈️</div>
        </div>

        <!-- Enhanced Loading Animation -->
        <div class="loading-container">
            <div class="loader">
                <div></div>
                <div></div>
                <div></div>
            </div>
        </div>

        <!-- Stylish Progress Bar -->
        <div class="progress-container">
            <div class="progress-bar" id="progressBar"></div>
        </div>

        <!-- Dynamic Loading Text -->
        <div class="loading-text" id="loadingText">PREPARING GAME...</div>

        <!-- Loading Percentage -->
        <div class="loading-percentage" id="loadingPercentage">0%</div>

        <!-- Version Badge -->
        <div class="version-badge">v2.0.0 • BETA</div>

        <!-- Warning -->
        <div class="warning">Play responsibly • 18+ only</div>
    </div>

    <script>
        // Array of dynamic loading messages
        const messages = [
            "PREPARING GAME...",
            "LOADING ASSETS...",
            "CALIBRATING AIRPLANE...",
            "WARMING UP ENGINES...",
            "CHECKING MULTIPLIERS...",
            "FUELING UP...",
            "ALMOST THERE...",
            "READY TO FLY!"
        ];

        let messageIndex = 0;
        let percentage = 0;
        const loadingText = document.getElementById('loadingText');
        const progressBar = document.getElementById('progressBar');
        const loadingPercentage = document.getElementById('loadingPercentage');

        // Create floating particles
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            for (let i = 0; i < 30; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                particle.style.left = Math.random() * 100 + '%';
                particle.style.animationDelay = Math.random() * 10 + 's';
                particle.style.animationDuration = (10 + Math.random() * 10) + 's';
                particle.style.width = (2 + Math.random() * 4) + 'px';
                particle.style.height = particle.style.width;
                particle.style.background = `rgba(255, 215, 0, ${0.3 + Math.random() * 0.5})`;
                particlesContainer.appendChild(particle);
            }
        }

        // Change loading message every 800ms (slower)
        const messageInterval = setInterval(() => {
            messageIndex = (messageIndex + 1) % messages.length;
            loadingText.style.opacity = '0';
            loadingText.style.transform = 'scale(0.9)';
            
            setTimeout(() => {
                loadingText.textContent = messages[messageIndex];
                loadingText.style.opacity = '1';
                loadingText.style.transform = 'scale(1)';
            }, 200);
        }, 800);

        // Update percentage counter
        const percentageInterval = setInterval(() => {
            if (percentage < 100) {
                percentage += 2;
                loadingPercentage.textContent = percentage + '%';
            }
        }, 100);

        // Redirect to game.php after 5 seconds (slower)
        setTimeout(() => {
            clearInterval(messageInterval);
            clearInterval(percentageInterval);
            loadingText.textContent = "LAUNCHING GAME!";
            loadingText.style.color = '#44ff44';
            loadingPercentage.textContent = '100%';
            
            // Fade out and redirect
            setTimeout(() => {
                document.body.style.transition = 'opacity 0.5s';
                document.body.style.opacity = '0';
                
                setTimeout(() => {
                    window.location.href = 'game.php';
                }, 500);
            }, 500);
        }, 5000); // Increased from 4000 to 5000 (5 seconds)

        // Initialize particles
        window.addEventListener('load', createParticles);

        // Preload game.php in background
        window.addEventListener('load', () => {
            const preloadLink = document.createElement('link');
            preloadLink.rel = 'prefetch';
            preloadLink.href = 'game.php';
            document.head.appendChild(preloadLink);
        });
    </script>
</body>
</html>