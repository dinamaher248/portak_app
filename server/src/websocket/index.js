const WebSocket = require('ws');
const { verifyAccessToken } = require('../utils/jwt');

let wss;
const clients = new Map(); // userId -> Set<ws>

function setupWebSocket(server) {
  wss = new WebSocket.Server({ server, path: '/ws' });

  wss.on('connection', (ws, req) => {
    let userId = null;

    ws.on('message', (data) => {
      try {
        const msg = JSON.parse(data);
        if (msg.type === 'auth') {
          const decoded = verifyAccessToken(msg.token);
          userId = decoded.id;
          if (!clients.has(userId)) clients.set(userId, new Set());
          clients.get(userId).add(ws);
          ws.send(JSON.stringify({ type: 'auth_ok', userId }));
        } else if (msg.type === 'ping') {
          ws.send(JSON.stringify({ type: 'pong' }));
        }
      } catch (_) {}
    });

    ws.on('close', () => {
      if (userId && clients.has(userId)) {
        clients.get(userId).delete(ws);
        if (clients.get(userId).size === 0) clients.delete(userId);
      }
    });

    ws.on('error', (err) => console.error('WS error:', err.message));
  });

  console.log('[WS] WebSocket server ready at /ws');
}

function sendToUser(userId, payload) {
  const userClients = clients.get(userId);
  if (!userClients) return;
  const message = JSON.stringify(payload);
  userClients.forEach((ws) => {
    if (ws.readyState === WebSocket.OPEN) ws.send(message);
  });
}

function broadcast(payload) {
  const message = JSON.stringify(payload);
  wss?.clients.forEach((ws) => {
    if (ws.readyState === WebSocket.OPEN) ws.send(message);
  });
}

module.exports = { setupWebSocket, sendToUser, broadcast };
