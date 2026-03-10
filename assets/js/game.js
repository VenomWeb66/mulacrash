// Game variables
let canvas = document.getElementById('crashCanvas');
let ctx = canvas.getContext('2d');
let multiplier = 1.00;
let gameActive = false;
let crashed = false;
let currentBet = null;
let animationFrame;
let ws;

// WebSocket connection
function connectWebSocket() {
    ws = new WebSocket('wss://mulacrash.co.ke:8080');
    
    ws.onopen = function() {
        console.log('Connected to game server');
    };
    
    ws.onmessage = function(event) {
        let data = JSON.parse(event.data);
        
        switch(data.type) {
            case 'round_start':
                startNewRound();
                break;
            case 'multiplier_update':
                updateMultiplier(data.multiplier);
                break;
            case 'round_end':
                endRound(data.crash_point);
                break;
            case 'bet_result':
                handleBetResult(data);
                break;
        }
    };
    
    ws.onclose = function() {
        console.log('Disconnected from game server');
        setTimeout(connectWebSocket, 3000);
    };
}

// Start new round
function startNewRound() {
    gameActive = true;
    crashed = false;
    multiplier = 1.00;
    updateDisplay();
    startAnimation();
}

// Update multiplier
function updateMultiplier(newMultiplier) {
    multiplier = newMultiplier;
    updateDisplay();
    
    // Check auto cashout
    if (currentBet && currentBet.auto_cashout && multiplier >= currentBet.auto_cashout) {
        cashout();
    }
}

// End round
function endRound(crashPoint) {
    gameActive = false;
    crashed = true;
    
    if (currentBet && !currentBet.cashed_out) {
        // Bet lost
        showMessage('💥 Crashed at ' + crashPoint.toFixed(2) + 'x');
        currentBet = null;
    }
}

// Place bet
function placeBet() {
    if (!isLoggedIn()) {
        window.location.href = 'login.php';
        return;
    }
    
    let amount = parseFloat(document.getElementById('betAmount').value);
    let autoCashout = document.querySelector('.mode-btn.active').textContent === 'AUTO' ? 
                     parseFloat(prompt('Enter auto cashout multiplier:')) : null;
    
    fetch('/api/game.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            action: 'place_bet',
            amount: amount,
            auto_cashout: autoCashout
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            currentBet = {
                amount: amount,
                auto_cashout: autoCashout,
                cashed_out: false
            };
            updateBalance(data.new_balance);
        } else {
            alert(data.message);
        }
    });
}

// Cashout
function cashout() {
    if (!currentBet || currentBet.cashed_out || !gameActive) return;
    
    fetch('/api/game.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            action: 'cashout',
            multiplier: multiplier
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            currentBet.cashed_out = true;
            updateBalance(data.new_balance);
            showMessage('💰 Cashed out at ' + multiplier.toFixed(2) + 'x');
        }
    });
}

// Animation
function startAnimation() {
    function draw() {
        if (!gameActive && !crashed) return;
        
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        
        // Draw grid
        ctx.strokeStyle = '#2a2f3a';
        ctx.lineWidth = 1;
        
        for (let i = 0; i < canvas.width; i += 50) {
            ctx.beginPath();
            ctx.moveTo(i, 0);
            ctx.lineTo(i, canvas.height);
            ctx.strokeStyle = '#2a2f3a';
            ctx.stroke();
        }
        
        for (let i = 0; i < canvas.height; i += 50) {
            ctx.beginPath();
            ctx.moveTo(0, i);
            ctx.lineTo(canvas.width, i);
            ctx.strokeStyle = '#2a2f3a';
            ctx.stroke();
        }
        
        // Draw crash curve
        ctx.beginPath();
        ctx.strokeStyle = crashed ? '#ff4444' : '#44ff44';
        ctx.lineWidth = 3;
        
        let points = [];
        for (let x = 0; x < canvas.width; x += 5) {
            let progress = x / canvas.width;
            let y = canvas.height - (canvas.height * Math.min(multiplier / 10, 1) * Math.pow(progress, 2));
            if (x === 0) {
                ctx.moveTo(x, y);
            } else {
                ctx.lineTo(x, y);
            }
        }
        ctx.stroke();
        
        // Draw current multiplier
        ctx.fillStyle = 'white';
        ctx.font = 'bold 24px Poppins';
        ctx.textAlign = 'center';
        ctx.fillText(multiplier.toFixed(2) + 'x', canvas.width / 2, 50);
        
        if (crashed) {
            ctx.fillStyle = '#ff4444';
            ctx.font = 'bold 48px Poppins';
            ctx.fillText('CRASHED!', canvas.width / 2, canvas.height / 2);
        }
        
        animationFrame = requestAnimationFrame(draw);
    }
    
    draw();
}

// Update display
function updateDisplay() {
    document.querySelector('.current-multiplier .multiplier').textContent = multiplier.toFixed(2) + 'x';
}

// Adjust bet amount
function adjustBet(amount) {
    let input = document.getElementById('betAmount');
    let newValue = parseFloat(input.value) + amount;
    if (newValue >= 10 && newValue <= 10000) {
        input.value = newValue;
    }
}

// Set quick bet
function setBet(amount) {
    document.getElementById('betAmount').value = amount;
}

// Show message
function showMessage(text) {
    // Implement toast notification
    alert(text);
}

// Update balance
function updateBalance(newBalance) {
    document.querySelector('.balance-box .value').textContent = 'KES ' + newBalance.toFixed(2);
}

// Check login status
function isLoggedIn() {
    return document.cookie.includes('PHPSESSID');
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    connectWebSocket();
    startAnimation();
});

// Cleanup
window.addEventListener('beforeunload', function() {
    if (animationFrame) {
        cancelAnimationFrame(animationFrame);
    }
    if (ws) {
        ws.close();
    }
});