// WebSocket Client for MulaCrash
class GameClient {
    constructor() {
        this.ws = null;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 10;
        this.reconnectDelay = 3000;
        this.callbacks = {};
        this.connected = false;
        this.sessionId = this.generateSessionId();
    }

    generateSessionId() {
        return 'user_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    connect() {
        // Use ws:// for local, wss:// for production with SSL
        const protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        const wsUrl = `${protocol}//${window.location.hostname}:8080`;
        
        console.log('🔌 Connecting to game server at', wsUrl);
        
        try {
            this.ws = new WebSocket(wsUrl);
            
            this.ws.onopen = () => {
                console.log('✅ Connected to game server');
                this.connected = true;
                this.reconnectAttempts = 0;
                this.trigger('connect');
            };
            
            this.ws.onmessage = (event) => {
                try {
                    const data = JSON.parse(event.data);
                    console.log('📩 Received:', data.type, data);
                    this.handleMessage(data);
                } catch (error) {
                    console.error('Error parsing message:', error);
                }
            };
            
            this.ws.onclose = () => {
                console.log('❌ Disconnected from game server');
                this.connected = false;
                this.trigger('disconnect');
                this.reconnect();
            };
            
            this.ws.onerror = (error) => {
                console.error('WebSocket error:', error);
                this.trigger('error', error);
            };
            
        } catch (error) {
            console.error('Connection error:', error);
            this.reconnect();
        }
    }

    reconnect() {
        if (this.reconnectAttempts < this.maxReconnectAttempts) {
            this.reconnectAttempts++;
            console.log(`🔄 Reconnecting... Attempt ${this.reconnectAttempts}/${this.maxReconnectAttempts}`);
            setTimeout(() => this.connect(), this.reconnectDelay);
        } else {
            console.log('❌ Max reconnection attempts reached');
            this.trigger('maxReconnect');
        }
    }

    handleMessage(data) {
        switch(data.type) {
            case 'game_state':
                this.trigger('gameState', data.state);
                break;
                
            case 'timer_update':
                this.trigger('timerUpdate', data.timer, data.status);
                break;
                
            case 'round_start':
                this.trigger('roundStart', data.crashPoint, data.multiplier, data.roundNumber);
                break;
                
            case 'multiplier_update':
                this.trigger('multiplierUpdate', data.multiplier, data.crashPoint, data.roundNumber);
                break;
                
            case 'round_end':
                this.trigger('roundEnd', data.crashPoint, data.roundNumber, data.message);
                break;
                
            case 'new_round_countdown':
                this.trigger('newRoundCountdown', data.timer, data.roundNumber);
                break;
                
            case 'game_paused':
                this.trigger('gamePaused', data.message);
                break;
                
            case 'bet_confirmed':
                this.trigger('betConfirmed', data.amount, data.multiplier, data.roundNumber);
                break;
                
            case 'bet_error':
                this.trigger('betError', data.message);
                break;
                
            case 'cashout_success':
                this.trigger('cashoutSuccess', data.winAmount, data.multiplier, data.roundNumber);
                break;
                
            case 'history':
                this.trigger('history', data.history);
                break;
        }
    }

    // Send methods
    placeBet(userId, amount, autoCashout) {
        if (!this.connected) {
            this.trigger('betError', 'Not connected to server');
            return false;
        }
        
        const betData = {
            type: 'place_bet',
            userId: userId,
            amount: amount,
            autoCashout: autoCashout,
            sessionId: this.sessionId,
            timestamp: Date.now()
        };
        
        console.log('📤 Sending bet:', betData);
        this.ws.send(JSON.stringify(betData));
        return true;
    }

    cashout(multiplier) {
        if (!this.connected) {
            this.trigger('cashoutError', 'Not connected to server');
            return false;
        }
        
        const cashoutData = {
            type: 'cashout',
            sessionId: this.sessionId,
            multiplier: multiplier,
            timestamp: Date.now()
        };
        
        console.log('📤 Sending cashout:', cashoutData);
        this.ws.send(JSON.stringify(cashoutData));
        return true;
    }

    getHistory() {
        if (this.connected) {
            this.ws.send(JSON.stringify({
                type: 'get_history'
            }));
        }
    }

    // Event handling
    on(event, callback) {
        if (!this.callbacks[event]) {
            this.callbacks[event] = [];
        }
        this.callbacks[event].push(callback);
    }

    trigger(event, ...args) {
        if (this.callbacks[event]) {
            this.callbacks[event].forEach(callback => callback(...args));
        }
    }

    disconnect() {
        if (this.ws) {
            this.ws.close();
        }
    }

    isConnected() {
        return this.connected;
    }
}

// Create global instance
const gameClient = new GameClient();