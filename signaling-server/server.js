'use strict';

/**
 * MAS Dedicated Realtime & WebRTC Signaling Server
 * ---------------------------------------------------------------------------
 * - WebSocket /ws: authenticated channel subscriptions (owner rooms, viewers,
 *   speaker devices, user support inbox, admin inbox).
 * - WebRTC screen-share signaling: verifies publisher share tickets against the
 *   Laravel backend over HMAC-signed internal webhooks, enforces one publisher
 *   per room, relays SDP/ICE only between the room's publisher and its viewers,
 *   caps concurrent peers per publisher, and releases stale shares after a
 *   short mobile-friendly reconnect grace period.
 * - HTTP POST /internal/publish: HMAC-SHA256 signed fire-and-forget events from PHP.
 * - HTTP GET /healthz: liveness/readiness probe.
 */

const http = require('node:http');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const { WebSocketServer, WebSocket } = require('ws');

// Load local .env (zero-dependency, Node 18+ compatible) without overriding real env vars.
(function loadDotEnv() {
  if (process.env.MAS_DISABLE_DOTENV === '1') return;
  try {
    const file = path.join(__dirname, '.env');
    const content = fs.readFileSync(file, 'utf8');
    for (const rawLine of content.split(/\r?\n/)) {
      const line = rawLine.trim();
      if (!line || line.startsWith('#')) continue;
      const eq = line.indexOf('=');
      if (eq <= 0) continue;
      const key = line.slice(0, eq).trim().replace(/^export\s+/, '');
      let val = line.slice(eq + 1).trim();
      if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
        val = val.slice(1, -1);
      }
      if (/^[A-Za-z_][A-Za-z0-9_]*$/.test(key) && process.env[key] === undefined) {
        process.env[key] = val;
      }
    }
  } catch {
    // .env is optional (Docker/systemd inject environment directly).
  }
})();

const DEFAULTS = {
  host: '0.0.0.0',
  port: 8787,
  maxPayloadBytes: 64 * 1024,
  authTimeoutMs: 5000,
  heartbeatIntervalMs: 25000,
  maxConnectionsPerIp: 200,
  maxPeersPerPublisher: 150,
  publisherGraceMs: 8000,
  maxMessagesPerSecond: 120,
  maxSubscribedRooms: 250,
};

function base64UrlDecode(str) {
  const pad = (4 - (str.length % 4)) % 4;
  return Buffer.from(str.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat(pad), 'base64');
}

function hmacHex(secret, body) {
  return crypto.createHmac('sha256', secret).update(body).digest('hex');
}

function timingSafeEqualStr(a, b) {
  if (typeof a !== 'string' || typeof b !== 'string') return false;
  const ba = Buffer.from(a, 'utf8');
  const bb = Buffer.from(b, 'utf8');
  if (ba.length !== bb.length) return false;
  return crypto.timingSafeEqual(ba, bb);
}

function envPositiveInt(name, fallback) {
  const n = Number.parseInt(process.env[name] ?? '', 10);
  return Number.isFinite(n) && n > 0 ? n : fallback;
}

function createSignalingServer(userOptions = {}) {
  const secret = String(
    userOptions.secret || process.env.MAS_REALTIME_SECRET || process.env.MAS_SECRET_KEY || '',
  );
  const config = {
    ...DEFAULTS,
    authTimeoutMs: envPositiveInt('MAS_WS_AUTH_TIMEOUT_MS', DEFAULTS.authTimeoutMs),
    heartbeatIntervalMs: envPositiveInt('MAS_WS_PING_INTERVAL_MS', DEFAULTS.heartbeatIntervalMs),
    publisherGraceMs: envPositiveInt('MAS_PUBLISHER_GRACE_MS', DEFAULTS.publisherGraceMs),
    maxPeersPerPublisher: envPositiveInt('MAS_MAX_PEERS_PER_PUBLISHER', DEFAULTS.maxPeersPerPublisher),
    maxConnectionsPerIp: envPositiveInt('MAS_MAX_CONNECTIONS_PER_IP', DEFAULTS.maxConnectionsPerIp),
    ...userOptions,
    phpBaseUrl: String(
      userOptions.phpBaseUrl ?? process.env.MAS_PHP_INTERNAL_URL ?? 'http://127.0.0.1:8000',
    ).replace(/\/+$/, ''),
    allowedOrigins: String(process.env.MAS_WS_ALLOWED_ORIGINS || userOptions.allowedOrigins || '')
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean),
  };

  if (secret.length < 32 && !userOptions.allowWeakSecret) {
    throw new Error(
      'MAS_REALTIME_SECRET (or MAS_SECRET_KEY) must be set to at least 32 characters.',
    );
  }

  /** @type {Map<string, Set<object>>} */
  const channels = new Map();
  /** @type {Map<number, object>} roomId -> { client, session, peers: Set<client>, disconnectTimer } */
  const publishers = new Map();
  /** @type {Map<string, number>} */
  const connectionsByIp = new Map();

  let nextClientSeq = 1;
  const startedAt = Date.now();

  function log(level, msg, extra = '') {
    const line = `[${new Date().toISOString()}] [${level}] ${msg}${extra ? ' ' + extra : ''}`;
    if (level === 'error') console.error(line);
    else console.log(line);
  }

  function verifyTicket(ticket) {
    if (typeof ticket !== 'string' || ticket.length > 4096) return null;
    const parts = ticket.split('.');
    if (parts.length !== 2) return null;
    const [payload, signature] = parts;
    const expected = crypto
      .createHmac('sha256', secret)
      .update(payload, 'utf8')
      .digest('base64')
      .replace(/\+/g, '-')
      .replace(/\//g, '_')
      .replace(/=+$/, '');
    if (!timingSafeEqualStr(signature, expected)) return null;
    let claims;
    try {
      claims = JSON.parse(base64UrlDecode(payload).toString('utf8'));
    } catch {
      return null;
    }
    if (!claims || typeof claims !== 'object' || typeof claims.exp !== 'number') return null;
    if (claims.exp <= Math.floor(Date.now() / 1000)) return null;
    return claims;
  }

  async function callPhpWebhook(path, payload) {
    if (!config.phpBaseUrl) return null;
    const body = JSON.stringify(payload);
    const signature = hmacHex(secret, body);
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 3000);
    try {
      const res = await fetch(`${config.phpBaseUrl}${path}`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-MAS-Signature': signature,
          Accept: 'application/json',
        },
        body,
        signal: controller.signal,
      });
      if (!res.ok) return null;
      return await res.json();
    } catch (err) {
      log('warn', `PHP webhook ${path} failed: ${err.message}`);
      return null;
    } finally {
      clearTimeout(timer);
    }
  }

  function subscribe(client, channel) {
    if (!channels.has(channel)) channels.set(channel, new Set());
    const set = channels.get(channel);
    if (!set.has(client)) {
      set.add(client);
      client.channels.add(channel);
    }
  }

  function unsubscribeAll(client) {
    for (const ch of client.channels) {
      const set = channels.get(ch);
      if (set) {
        set.delete(client);
        if (set.size === 0) channels.delete(ch);
      }
    }
    client.channels.clear();
  }

  function send(client, obj) {
    if (client.ws.readyState === WebSocket.OPEN) {
      client.ws.send(JSON.stringify(obj));
    }
  }

  function broadcast(channel, event, payload) {
    const set = channels.get(channel);
    if (!set || set.size === 0) return 0;
    const frame = JSON.stringify({ type: 'event', channel, event, payload, ts: Date.now() });
    let delivered = 0;
    for (const client of set) {
      if (client.ws.readyState === WebSocket.OPEN) {
        client.ws.send(frame);
        delivered++;
      }
    }
    return delivered;
  }

  function releasePublisher(roomId, expectedSession, notifyPhp) {
    const pub = publishers.get(roomId);
    if (!pub) return;
    if (expectedSession !== undefined && pub.session !== expectedSession) return;
    if (pub.disconnectTimer) clearTimeout(pub.disconnectTimer);
    publishers.delete(roomId);

    for (const peer of pub.peers) {
      peer.publishingTo = null;
      send(peer, { type: 'publisher_left', room_id: roomId });
    }
    pub.peers.clear();
    if (pub.client) {
      pub.client.isPublisherFor = null;
      if (pub.client.ws.readyState === WebSocket.OPEN) {
        send(pub.client, { type: 'publisher_ended', room_id: roomId });
      }
    }
    if (notifyPhp && pub.session > 0) {
      callPhpWebhook('/api/internal/realtime/publisher-disconnected', {
        room_id: roomId,
        session: pub.session,
      }).catch(() => {});
    }
  }

  function detachViewer(client) {
    if (!client.publishingTo) return;
    const pub = publishers.get(client.publishingTo);
    if (pub) {
      pub.peers.delete(client);
      if (pub.client && pub.client.ws.readyState === WebSocket.OPEN) {
        send(pub.client, { type: 'viewer_left', peer_id: client.id, room_id: client.publishingTo });
      }
    }
    client.publishingTo = null;
  }

  function handleSignalMessage(client, msg) {
    switch (msg.type) {
      case 'pong':
        client.isAlive = true;
        return;

      case 'ping':
        send(client, { type: 'pong', ts: Date.now() });
        return;

      case 'subscribe': {
        const channel = typeof msg.channel === 'string' ? msg.channel : '';
        const match = /^room:(\d+)$/.exec(channel);
        if (!match) {
          send(client, { type: 'error', code: 'CHANNEL_NOT_ALLOWED' });
          return;
        }
        const roomId = Number(match[1]);
        if (client.claims.typ === 'user') {
          const owned = Array.isArray(client.claims.rooms) ? client.claims.rooms.map(Number) : [];
          if (!owned.includes(roomId)) {
            send(client, { type: 'error', code: 'ROOM_NOT_OWNED', room_id: roomId });
            return;
          }
          if (client.channels.size >= config.maxSubscribedRooms) {
            send(client, { type: 'error', code: 'TOO_MANY_SUBSCRIPTIONS' });
            return;
          }
          subscribe(client, channel);
        } else if (Number(client.claims.room_id) !== roomId) {
          send(client, { type: 'error', code: 'ROOM_FORBIDDEN' });
          return;
        }
        const pub = publishers.get(roomId);
        send(client, {
          type: 'subscribed',
          channel,
          publisher_active: Boolean(pub),
          max_peers: config.maxPeersPerPublisher,
        });
        return;
      }

      case 'unsubscribe': {
        if (typeof msg.channel === 'string' && /^room:\d+$/.test(msg.channel)) {
          if (client.claims.typ !== 'user' && `room:${Number(client.claims.room_id)}` === msg.channel) {
            return; // viewer/speaker base room subscription stays for connection lifetime
          }
          const set = channels.get(msg.channel);
          if (set) {
            set.delete(client);
            if (set.size === 0) channels.delete(msg.channel);
          }
          client.channels.delete(msg.channel);
        }
        return;
      }

      case 'share_register': {
        const ticket = typeof msg.share_ticket === 'string' ? msg.share_ticket : '';
        const shareClaims = verifyTicket(ticket);
        if (!shareClaims || shareClaims.typ !== 'share') {
          send(client, { type: 'share_error', code: 'INVALID_SHARE_TICKET' });
          return;
        }
        const roomId = Number(shareClaims.room_id);
        // A share ticket is only accepted on a socket already authenticated for the same room.
        const authedRooms = client.claims.typ === 'user'
          ? (client.claims.rooms || []).map(Number)
          : [Number(client.claims.room_id)];
        if (!roomId || !authedRooms.includes(roomId)) {
          send(client, { type: 'share_error', code: 'SHARE_ROOM_MISMATCH' });
          return;
        }
        if (client.claims.typ === 'speaker' && Number(client.claims.speaker_id) !== Number(shareClaims.speaker_id)) {
          send(client, { type: 'share_error', code: 'SHARE_SPEAKER_MISMATCH' });
          return;
        }

        callPhpWebhook('/api/internal/realtime/verify-share', { share_ticket: ticket })
          .then((res) => {
            if (client.ws.readyState !== WebSocket.OPEN) return;
            if (!res || !res.authorized) {
              send(client, { type: 'share_error', code: 'SHARE_NOT_AUTHORIZED' });
              return;
            }
            const existing = publishers.get(roomId);
            if (existing && existing.session !== shareClaims.session) {
              releasePublisher(roomId, existing.session, false);
            }
            if (client.isPublisherFor && client.isPublisherFor !== roomId) {
              releasePublisher(client.isPublisherFor, undefined, false);
            }
            if (existing && existing.client === client) {
              if (existing.disconnectTimer) {
                clearTimeout(existing.disconnectTimer);
                existing.disconnectTimer = null;
              }
              send(client, {
                type: 'share_registered',
                room_id: roomId,
                session: shareClaims.session,
                reconnected: true,
              });
              for (const peer of existing.peers) {
                send(client, { type: 'viewer_joined', peer_id: peer.id, room_id: roomId, resumed: true });
              }
              return;
            }

            subscribe(client, `room:${roomId}`);
            client.isPublisherFor = roomId;
            detachViewer(client);
            publishers.set(roomId, {
              client,
              session: Number(shareClaims.session) || 0,
              peers: new Set(),
              disconnectTimer: null,
            });
            send(client, {
              type: 'share_registered',
              room_id: roomId,
              session: shareClaims.session,
              max_peers: config.maxPeersPerPublisher,
            });
          })
          .catch(() => send(client, { type: 'share_error', code: 'VERIFY_FAILED' }));
        return;
      }

      case 'share_stop': {
        if (client.isPublisherFor) {
          releasePublisher(client.isPublisherFor, undefined, false);
        }
        return;
      }

      case 'viewer_ready': {
        const roomId = Number(client.claims.room_id);
        if (client.claims.typ === 'user') return; // owners watch via a viewer ticket/page if needed
        detachViewer(client);
        const pub = publishers.get(roomId);
        if (!pub || pub.client.ws.readyState !== WebSocket.OPEN) {
          send(client, { type: 'share_status', active: false, room_id: roomId });
          return;
        }
        if (pub.peers.size >= config.maxPeersPerPublisher) {
          send(client, {
            type: 'share_error',
            code: 'PUBLISHER_PEER_LIMIT',
            max_peers: config.maxPeersPerPublisher,
          });
          return;
        }
        pub.peers.add(client);
        client.publishingTo = roomId;
        send(client, { type: 'share_status', active: true, room_id: roomId });
        send(pub.client, { type: 'viewer_joined', peer_id: client.id, room_id: roomId });
        return;
      }

      case 'viewer_leave': {
        detachViewer(client);
        return;
      }

      case 'rtc_signal': {
        const roomId = Number(msg.room_id);
        const data = msg.data;
        if (!roomId || !data || typeof data !== 'object') return;
        const pub = publishers.get(roomId);
        if (!pub) return;
        if (client.isPublisherFor === roomId && pub.client === client) {
          // publisher -> specific viewer in same room
          const targetId = String(msg.target || '');
          for (const peer of pub.peers) {
            if (peer.id === targetId) {
              send(peer, {
                type: 'rtc_signal',
                room_id: roomId,
                from: 'publisher',
                data,
              });
              break;
            }
          }
        } else if (client.publishingTo === roomId && pub.peers.has(client)) {
          // viewer -> publisher of same room
          send(pub.client, {
            type: 'rtc_signal',
            room_id: roomId,
            from: client.id,
            data,
          });
        }
        return;
      }

      default:
        send(client, { type: 'error', code: 'UNKNOWN_MESSAGE_TYPE' });
    }
  }

  function authenticate(client, ticket) {
    const claims = verifyTicket(ticket);
    if (!claims || !['user', 'viewer', 'speaker'].includes(claims.typ)) {
      send(client, { type: 'auth_error', code: 'INVALID_TICKET' });
      client.ws.close(4401, 'Unauthorized');
      return false;
    }
    clearTimeout(client.authTimer);
    client.authed = true;
    client.claims = claims;

    if (claims.typ === 'user') {
      subscribe(client, `user:${Number(claims.user_id)}`);
      if (claims.is_admin === true || claims.role === 'admin') {
        subscribe(client, 'admins');
      }
    } else {
      subscribe(client, `room:${Number(claims.room_id)}`);
    }
    const roomId = claims.typ === 'user' ? null : Number(claims.room_id);
    const pub = roomId ? publishers.get(roomId) : null;
    send(client, {
      type: 'authed',
      role: claims.typ,
      client_id: client.id,
      channels: Array.from(client.channels),
      publisher_active: Boolean(pub),
      heartbeat_ms: config.heartbeatIntervalMs,
    });
    return true;
  }

  const server = http.createServer((req, res) => {
    const url = new URL(req.url || '/', 'http://localhost');
    if (req.method === 'GET' && url.pathname === '/healthz') {
      const body = JSON.stringify({
        ok: true,
        uptime_seconds: Math.floor((Date.now() - startedAt) / 1000),
        connections: wss.clients.size,
        channels: channels.size,
        active_publishers: publishers.size,
      });
      res.writeHead(200, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
      res.end(body);
      return;
    }

    if (req.method === 'POST' && url.pathname === '/internal/publish') {
      const signature = String(req.headers['x-mas-signature'] || '');
      const chunks = [];
      let size = 0;
      let aborted = false;
      req.on('data', (chunk) => {
        size += chunk.length;
        if (size > 256 * 1024) {
          aborted = true;
          res.writeHead(413);
          res.end();
          req.destroy();
          return;
        }
        chunks.push(chunk);
      });
      req.on('end', () => {
        if (aborted) return;
        const raw = Buffer.concat(chunks);
        const expected = hmacHex(secret, raw);
        if (!timingSafeEqualStr(signature, expected)) {
          res.writeHead(401, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ ok: false, error: 'INVALID_SIGNATURE' }));
          return;
        }
        let parsed;
        try {
          parsed = JSON.parse(raw.toString('utf8'));
        } catch {
          res.writeHead(400, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ ok: false, error: 'INVALID_JSON' }));
          return;
        }
        const channel = String(parsed.channel || '');
        const event = String(parsed.event || '');
        if (!/^(room:\d+|user:\d+|support_thread:\d+|admins)$/.test(channel) || !event) {
          res.writeHead(400, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ ok: false, error: 'INVALID_CHANNEL' }));
          return;
        }

        // Immediate screen-share revocation tears down the active publisher stream.
        if (event === 'screen_share.state' && parsed.payload && parsed.payload.active === false) {
          const m = /^room:(\d+)$/.exec(channel);
          if (m) releasePublisher(Number(m[1]), undefined, false);
        } else if (event === 'room.deleted') {
          const m = /^room:(\d+)$/.exec(channel);
          if (m) releasePublisher(Number(m[1]), undefined, false);
        }

        const delivered = broadcast(channel, event, parsed.payload ?? {});
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: true, delivered }));
      });
      return;
    }

    res.writeHead(404, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({ ok: false, error: 'NOT_FOUND' }));
  });

  const wss = new WebSocketServer({
    noServer: true,
    maxPayload: config.maxPayloadBytes,
    perMessageDeflate: false,
  });

  server.on('upgrade', (req, socket, head) => {
    let pathname = '/';
    try {
      const url = new URL(req.url || '/', 'http://localhost');
      pathname = url.pathname;
      const origin = req.headers.origin;
      if (config.allowedOrigins.length > 0 && origin && !config.allowedOrigins.includes(origin)) {
        socket.write('HTTP/1.1 403 Forbidden\r\n\r\n');
        socket.destroy();
        return;
      }
    } catch {
      socket.destroy();
      return;
    }
    if (pathname !== '/ws' && pathname !== '/ws/' && pathname !== '/') {
      socket.write('HTTP/1.1 404 Not Found\r\n\r\n');
      socket.destroy();
      return;
    }
    const ip = String(req.headers['x-real-ip'] || req.socket.remoteAddress || 'unknown');
    if ((connectionsByIp.get(ip) || 0) >= config.maxConnectionsPerIp) {
      socket.write('HTTP/1.1 429 Too Many Requests\r\n\r\n');
      socket.destroy();
      return;
    }
    req._masIp = ip;
    wss.handleUpgrade(req, socket, head, (ws) => {
      wss.emit('connection', ws, req);
    });
  });

  wss.on('connection', (ws, req) => {
    const ip = req._masIp || String(req.socket.remoteAddress || 'unknown');
    connectionsByIp.set(ip, (connectionsByIp.get(ip) || 0) + 1);

    const client = {
      id: `c${nextClientSeq++}_${crypto.randomBytes(4).toString('hex')}`,
      ws,
      ip,
      authed: false,
      claims: null,
      channels: new Set(),
      isPublisherFor: null,
      publishingTo: null,
      isAlive: true,
      msgWindowStart: Date.now(),
      msgCount: 0,
      authTimer: setTimeout(() => {
        if (!client.authed) ws.close(4408, 'Auth timeout');
      }, config.authTimeoutMs),
    };

    ws.on('pong', () => {
      client.isAlive = true;
    });

    ws.on('message', (raw, isBinary) => {
      if (isBinary) return;
      const now = Date.now();
      if (now - client.msgWindowStart >= 1000) {
        client.msgWindowStart = now;
        client.msgCount = 0;
      }
      client.msgCount++;
      if (client.msgCount > config.maxMessagesPerSecond) {
        ws.close(4429, 'Rate limit exceeded');
        return;
      }

      let msg;
      try {
        msg = JSON.parse(raw.toString('utf8'));
      } catch {
        return;
      }
      if (!msg || typeof msg !== 'object') return;

      if (!client.authed) {
        if (msg.type === 'auth') {
          authenticate(client, msg.ticket);
        } else {
          ws.close(4401, 'Auth required');
        }
        return;
      }
      try {
        handleSignalMessage(client, msg);
      } catch (err) {
        log('error', `message handler error: ${err.message}`);
      }
    });

    const cleanup = () => {
      clearTimeout(client.authTimer);
      connectionsByIp.set(ip, Math.max(0, (connectionsByIp.get(ip) || 1) - 1));
      detachViewer(client);
      if (client.isPublisherFor) {
        const pub = publishers.get(client.isPublisherFor);
        if (pub && pub.client === client) {
          // مهلت کوتاه برای بازگشت اتصال موبایل پیش از آزادسازی وضعیت پخش در دیتابیس
          pub.disconnectTimer = setTimeout(() => {
            releasePublisher(client.isPublisherFor, pub.session, true);
          }, config.publisherGraceMs);
        }
      }
      unsubscribeAll(client);
    };
    ws.on('close', cleanup);
    ws.on('error', () => {});
  });

  const heartbeat = setInterval(() => {
    for (const ws of wss.clients) {
      if (ws._masAlive === false) {
        ws.terminate();
        continue;
      }
      ws._masAlive = false;
      ws.ping();
    }
  }, config.heartbeatIntervalMs);
  wss.on('connection', (ws) => {
    ws._masAlive = true;
    ws.on('pong', () => {
      ws._masAlive = true;
    });
  });

  function close() {
    return new Promise((resolve) => {
      clearInterval(heartbeat);
      for (const [roomId] of publishers) releasePublisher(roomId, undefined, false);
      for (const ws of wss.clients) ws.terminate();
      wss.close(() => {
        if (server.listening) server.close(() => resolve());
        else resolve();
      });
    });
  }

  return { server, wss, config, close, verifyTicket, broadcast };
}

if (require.main === module) {
  let app;
  try {
    app = createSignalingServer();
  } catch (err) {
    console.error(`[FATAL] ${err.message}`);
    process.exit(1);
  }
  const host = process.env.HOST || process.env.WS_HOST || '0.0.0.0';
  const port = Number(process.env.PORT || process.env.WS_PORT || 8787);
  app.server.listen(port, host, () => {
    console.log(`[MAS Realtime] WebSocket signaling listening on ${host}:${port} (path /ws)`);
  });
  const shutdown = async (signal) => {
    console.log(`[MAS Realtime] ${signal} received, shutting down...`);
    await app.close();
    process.exit(0);
  };
  process.on('SIGINT', () => shutdown('SIGINT'));
  process.on('SIGTERM', () => shutdown('SIGTERM'));
}

module.exports = { createSignalingServer };
