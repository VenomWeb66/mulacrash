const WebSocket = require('ws');
const mysql = require('mysql2');
const http = require('http');

// Configuration
const PORT = 8080;
const DB_CONFIG = {
    host: 'localhost',
    user: 'root',
    password: '',
    database: 'mulacrash'
};

// Game state
let gameState = {
    status: 'waiting',
    multiplier: 1.00,
    crashPoint: 0,
    roundTimer: 10,
    roundNumber: 1,
    startTime: null,
    endTime: null,
    players: new Map(),
    bets: new Map()
};

// Database connection
const pool = mysql.createPool(DB_CONFIG).promise();

// Create HTTP server
const server = http.createServer((req, res) => {
    res.writeHead(200, { 'Content-Type': 'text/plain' });
    res.end('WebSocket server is running');
});

// Create WebSocket server
const wss = new WebSocket.Server({ server });

// Load settings from database
async function loadSettings() {
    try {
        const [rows] = await pool.query('SELECT * FROM settings WHERE id = 1');
        if (rows.length > 0) {
            return rows[0];
        }
        return {
            multiplier_type: 'random',
            fixed_crash_point: 2.0,
            house_edge: 5,
            game_paused: 0,
            risk_profile: 'normal'
        };
    } catch (error) {
        console.error('Error loading settings:', error);
        return {
            multiplier_type: 'random',
            fixed_crash_point: 2.0,
            house_edge: 5,
            game_paused: 0,
            risk_profile: 'normal'
        };
    }
}

// Generate crash point based on settings
function generateCrashPoint(settings) {
    if (settings.multiplier_type === 'fixed') {
        return parseFloat(settings.fixed_crash_point);
    } else {
        let crashPoint;
        switch(settings.risk_profile) {
            case 'low':
                crashPoint = 1.2 + (Math.random() * 1.8);
                break;
            case 'high':
                crashPoint = 2.0 + (Math.random() * 48);
                break;
            case 'extreme':
                crashPoint = 3.0 + (Math.random() * 97);
                break;
            default: // normal
                crashPoint = 1.5 + (Math.random() * 8.5);
        }
        // Apply house edge
        crashPoint = crashPoint * (1 - (settings.house_edge / 100));
        return crashPoint;
    }
}

// Broadcast to all connected clients
function broadcast(data) {
    const message = JSON.stringify(data);
    wss.clients.forEach(client => {
        if (client.readyState === WebSocket.OPEN) {
            client.send(message);
        }
    });
}

// Game loop
let lastTimerUpdate = Date.now();
async function gameLoop() {
    const settings = await loadSettings();
    const now = Date.now();
    
    if (settings.game_paused) {
        gameState.status = 'paused';
        broadcast({ type: 'game_paused', message: 'Game paused by admin' });
        setTimeout(gameLoop, 1000);
        return;
    }
    
    switch(gameState.status) {
        case 'waiting':
            // Update timer only once per second
            if (now - lastTimerUpdate >= 1000) {
                gameState.roundTimer--;
                lastTimerUpdate = now;
                
                broadcast({ 
                    type: 'timer_update', 
                    timer: gameState.roundTimer,
                    status: 'waiting'
                });
            }
            
            if (gameState.roundTimer <= 0) {
                gameState.status = 'flying';
                gameState.multiplier = 1.00;
                gameState.startTime = new Date();
                gameState.crashPoint = generateCrashPoint(settings);
                gameState.roundNumber++;
                
                console.log(`🚀 Round ${gameState.roundNumber} started. Crash point: ${gameState.crashPoint.toFixed(2)}x`);
                
                broadcast({ 
                    type: 'round_start', 
                    crashPoint: gameState.crashPoint,
                    multiplier: gameState.multiplier,
                    roundNumber: gameState.roundNumber
                });
            }
            break;
            
        case 'flying':
            // SLOWER MULTIPLIER: 0.015 per 100ms = 0.15 per second
            gameState.multiplier += 0.015;
            
            // Check for crash
            if (gameState.multiplier >= gameState.crashPoint) {
                gameState.status = 'crashed';
                gameState.endTime = new Date();
                
                console.log(`💥 Round ${gameState.roundNumber} crashed at ${gameState.multiplier.toFixed(2)}x`);
                
                // Save to database
                try {
                    await pool.query(
                        'INSERT INTO round_history (round_number, crash_point, started_at, ended_at) VALUES (?, ?, ?, ?)',
                        [gameState.roundNumber, gameState.multiplier, gameState.startTime, gameState.endTime]
                    );
                    console.log('✅ Round saved to database');
                } catch (error) {
                    console.error('Error saving round:', error);
                }
                
                // Process all active bets (they lost)
                gameState.bets.clear();
                
                broadcast({ 
                    type: 'round_end', 
                    crashPoint: gameState.multiplier,
                    roundNumber: gameState.roundNumber,
                    message: 'CRASHED!'
                });
                
                // Set waiting state with EXACTLY 10 second countdown
                gameState.status = 'waiting';
                gameState.roundTimer = 10;
                lastTimerUpdate = now; // Reset timer update
                
                // Broadcast countdown start
                broadcast({ 
                    type: 'new_round_countdown', 
                    timer: 10,
                    roundNumber: gameState.roundNumber + 1
                });
            } else {
                broadcast({ 
                    type: 'multiplier_update', 
                    multiplier: gameState.multiplier,
                    crashPoint: gameState.crashPoint,
                    roundNumber: gameState.roundNumber
                });
            }
            break;
    }
    
    // Use 50ms interval for smoother multiplier updates
    setTimeout(gameLoop, 50);
}

// WebSocket connection handler
wss.on('connection', (ws, req) => {
    const clientIp = req.socket.remoteAddress;
    console.log(`🟢 New client connected from ${clientIp}`);
    
    // Send current game state to new client
    ws.send(JSON.stringify({
        type: 'game_state',
        state: {
            status: gameState.status,
            multiplier: gameState.multiplier,
            crashPoint: gameState.crashPoint,
            timer: gameState.roundTimer,
            roundNumber: gameState.roundNumber
        }
    }));
    
    // Handle messages from client
    ws.on('message', async (message) => {
        try {
            const data = JSON.parse(message);
            
            switch(data.type) {
                case 'place_bet':
                    const { userId, amount, autoCashout, sessionId } = data;
                    
                    if (gameState.status === 'flying' && gameState.multiplier > 1.30) {
                        ws.send(JSON.stringify({
                            type: 'bet_error',
                            message: 'Betting window closed'
                        }));
                        return;
                    }
                    
                    gameState.bets.set(sessionId, {
                        userId,
                        amount,
                        autoCashout,
                        placedAt: gameState.multiplier,
                        roundNumber: gameState.roundNumber,
                        cashedOut: false
                    });
                    
                    console.log(`💰 Bet placed: User ${userId} - KES ${amount} at ${gameState.multiplier.toFixed(2)}x`);
                    
                    ws.send(JSON.stringify({
                        type: 'bet_confirmed',
                        amount,
                        multiplier: gameState.multiplier,
                        roundNumber: gameState.roundNumber
                    }));
                    
                    break;
                    
                case 'cashout':
                    const { sessionId: cashoutSessionId, multiplier: cashoutMultiplier } = data;
                    const bet = gameState.bets.get(cashoutSessionId);
                    
                    if (bet && !bet.cashedOut) {
                        bet.cashedOut = true;
                        const winAmount = bet.amount * cashoutMultiplier;
                        
                        console.log(`💰 Cashout: User ${bet.userId} - KES ${winAmount.toFixed(2)} at ${cashoutMultiplier.toFixed(2)}x`);
                        
                        ws.send(JSON.stringify({
                            type: 'cashout_success',
                            winAmount,
                            multiplier: cashoutMultiplier,
                            roundNumber: gameState.roundNumber
                        }));
                        
                        gameState.bets.delete(cashoutSessionId);
                    }
                    break;
                    
                case 'get_history':
                    try {
                        const [rows] = await pool.query(
                            'SELECT crash_point FROM round_history ORDER BY id DESC LIMIT 5'
                        );
                        ws.send(JSON.stringify({
                            type: 'history',
                            history: rows
                        }));
                    } catch (error) {
                        console.error('Error fetching history:', error);
                        ws.send(JSON.stringify({
                            type: 'history',
                            history: []
                        }));
                    }
                    break;
            }
        } catch (error) {
            console.error('Error processing message:', error);
        }
    });
    
    ws.on('close', () => {
        console.log(`🔴 Client disconnected from ${clientIp}`);
    });
});

// Start the server
server.listen(PORT, () => {
    console.log(`📡 WebSocket server starting...`);
    console.log(`🚀 WebSocket server running on port ${PORT}`);
    
    // Start game loop
    gameLoop();
});

console.log(`📡 WebSocket server initializing...`);