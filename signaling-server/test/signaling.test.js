'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const http = require('node:http');
const crypto = require('node:crypto');
const { once } = require('node:events');
const WebSocket = require('ws');
const { createSignalingServer } = require('../server');

const SECRET = 'test-realtime-secret-key-0123456789abcdef';

function signTicket(claims) {
  const payload = Buffer.from(
    JSON.stringify({ iat: Math.floor(Date.now() / 1000), exp: Math.floor(Date.now() / 1000) + 120, ...claims }),
    'utf8',
  )
    .toString('base64')
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '');
  const sig = crypto
    .createHmac('sha256', SECRET)
    .update(payload, 'utf8')
    .digest('base64')
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '');
  return `${payload}.${sig}`;
}

function signBody(body) {
  return crypto.createHmac('sha256', SECRET).update(body).digest('hex');
}

function waitForMessage(ws, predicate, timeoutMs = 2500) {
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => {
      ws.off('message', onMsg);
      reject(new Error('Timed out waiting for WebSocket message'));
    }, timeoutMs);
    function onMsg(raw) {
      const msg = JSON.parse(raw.toString('utf8'));
      if (predicate(msg)) {
        clearTimeout(timer);
        ws.off('message', onMsg);
        resolve(msg);
      }
    }
    ws.on('message', onMsg);
  });
}

async function connectAndAuth(port, ticket) {
  const ws = new WebSocket(`ws://127.0.0.1:${port}/ws`);
  await once(ws, 'open');
  const authed = waitForMessage(ws, (m) => m.type === 'authed' || m.type === 'auth_error');
  ws.send(JSON.stringify({ type: 'auth', ticket }));
  const msg = await authed;
  assert.equal(msg.type, 'authed');
  return { ws, msg };
}

async function postPublish(port, payload, { badSignature = false } = {}) {
  const body = JSON.stringify(payload);
  const sig = badSignature ? 'deadbeef' : signBody(body);
  const res = await fetch(`http://127.0.0.1:${port}/internal/publish`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-MAS-Signature': sig },
    body,
  });
  return { status: res.status, body: await res.json() };
}

test('rejects startup with missing/weak secret', () => {
  assert.throws(() => createSignalingServer({ secret: 'short' }), /at least 32 characters/);
});

test('authenticates HMAC tickets, enforces room ownership and delivers signed PHP events', async (t) => {
  const app = createSignalingServer({ secret: SECRET, phpBaseUrl: '' });
  app.server.listen(0, '127.0.0.1');
  await once(app.server, 'listening');
  const port = app.server.address().port;
  t.after(() => app.close());

  // Health endpoint
  const health = await (await fetch(`http://127.0.0.1:${port}/healthz`)).json();
  assert.equal(health.ok, true);

  // Tampered ticket is rejected with auth_error
  const badWs = new WebSocket(`ws://127.0.0.1:${port}/ws`);
  await once(badWs, 'open');
  const badAuth = waitForMessage(badWs, (m) => m.type === 'auth_error');
  const goodTicket = signTicket({ typ: 'viewer', room_id: 42 });
  badWs.send(JSON.stringify({ type: 'auth', ticket: goodTicket.slice(0, -2) + 'xx' }));
  assert.equal((await badAuth).code, 'INVALID_TICKET');
  badWs.close();

  // Owner connects
  const owner = await connectAndAuth(port, signTicket({
    typ: 'user', user_id: 7, role: 'user', rooms: [42],
  }));
  t.after(() => owner.ws.close());
  assert.deepEqual(owner.msg.channels, ['user:7']);

  // Owner cannot subscribe to someone else's room
  const denied = waitForMessage(owner.ws, (m) => m.type === 'error' && m.code === 'ROOM_NOT_OWNED');
  owner.ws.send(JSON.stringify({ type: 'subscribe', channel: 'room:99' }));
  await denied;

  // Owner subscribes to own room
  const subOk = waitForMessage(owner.ws, (m) => m.type === 'subscribed');
  owner.ws.send(JSON.stringify({ type: 'subscribe', channel: 'room:42' }));
  assert.equal((await subOk).channel, 'room:42');

  // Viewer connects to room 42
  const viewer = await connectAndAuth(port, goodTicket);
  t.after(() => viewer.ws.close());
  assert.deepEqual(viewer.msg.channels, ['room:42']);

  // Unsigned publish is rejected
  const badPub = await postPublish(port, { channel: 'room:42', event: 'timer.changed', payload: { v: 1 } }, { badSignature: true });
  assert.equal(badPub.status, 401);

  // Signed publish reaches BOTH owner and viewer
  const gotOwner = waitForMessage(owner.ws, (m) => m.type === 'event' && m.event === 'timer.changed');
  const gotViewer = waitForMessage(viewer.ws, (m) => m.type === 'event' && m.event === 'timer.changed');
  const okPub = await postPublish(port, { channel: 'room:42', event: 'timer.changed', payload: { version: 9 } });
  assert.equal(okPub.body.delivered, 2);
  assert.equal((await gotOwner).payload.version, 9);
  assert.equal((await gotViewer).payload.version, 9);

  // Support message routed privately to user:7 and admins (not viewers)
  const admin = await connectAndAuth(port, signTicket({ typ: 'user', user_id: 1, role: 'admin', is_admin: true, rooms: [] }));
  t.after(() => admin.ws.close());
  const gotUserSupport = waitForMessage(owner.ws, (m) => m.type === 'event' && m.channel === 'user:7');
  const gotAdminSupport = waitForMessage(admin.ws, (m) => m.type === 'event' && m.channel === 'admins');
  await postPublish(port, { channel: 'user:7', event: 'support.message', payload: { thread_id: 5 } });
  await postPublish(port, { channel: 'admins', event: 'support.message', payload: { thread_id: 5 } });
  assert.equal((await gotUserSupport).payload.thread_id, 5);
  assert.equal((await gotAdminSupport).payload.thread_id, 5);
});

test('WebRTC publisher verification, peer relay isolation, revocation and disconnect webhook', async (t) => {
  const validShareTicket = signTicket({ typ: 'share', room_id: 42, publisher_role: 'owner', session: 111 });
  const disconnectEvents = [];

  // Mock Laravel internal webhook server
  const phpMock = http.createServer((req, res) => {
    let raw = '';
    req.on('data', (c) => { raw += c; });
    req.on('end', () => {
      const sig = req.headers['x-mas-signature'];
      if (sig !== signBody(raw)) {
        res.writeHead(401);
        res.end();
        return;
      }
      const body = JSON.parse(raw);
      if (req.url === '/api/internal/realtime/verify-share') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({
          ok: true,
          authorized: body.share_ticket === validShareTicket,
          room_id: 42,
          session: 111,
        }));
      } else if (req.url === '/api/internal/realtime/publisher-disconnected') {
        disconnectEvents.push(body);
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: true, stopped: true }));
      } else {
        res.writeHead(404);
        res.end();
      }
    });
  });
  phpMock.listen(0, '127.0.0.1');
  await once(phpMock, 'listening');
  const phpUrl = `http://127.0.0.1:${phpMock.address().port}`;

  const app = createSignalingServer({
    secret: SECRET,
    phpBaseUrl: phpUrl,
    publisherGraceMs: 120,
    maxPeersPerPublisher: 2,
  });
  app.server.listen(0, '127.0.0.1');
  await once(app.server, 'listening');
  const port = app.server.address().port;
  t.after(async () => {
    await app.close();
    phpMock.close();
  });

  const owner = await connectAndAuth(port, signTicket({ typ: 'user', user_id: 7, role: 'user', rooms: [42] }));
  t.after(() => owner.ws.close());

  // Forged share ticket is refused by PHP webhook
  const forged = signTicket({ typ: 'share', room_id: 42, publisher_role: 'owner', session: 999 });
  const rejected = waitForMessage(owner.ws, (m) => m.type === 'share_error');
  owner.ws.send(JSON.stringify({ type: 'share_register', share_ticket: forged }));
  assert.equal((await rejected).code, 'SHARE_NOT_AUTHORIZED');

  // Valid share ticket registers publisher
  const registered = waitForMessage(owner.ws, (m) => m.type === 'share_registered');
  owner.ws.send(JSON.stringify({ type: 'share_register', share_ticket: validShareTicket }));
  assert.equal((await registered).room_id, 42);

  // Two viewers attach; third is capped by maxPeersPerPublisher=2
  const v1 = await connectAndAuth(port, signTicket({ typ: 'viewer', room_id: 42 }));
  const v2 = await connectAndAuth(port, signTicket({ typ: 'viewer', room_id: 42 }));
  const v3 = await connectAndAuth(port, signTicket({ typ: 'viewer', room_id: 42 }));
  const outsider = await connectAndAuth(port, signTicket({ typ: 'viewer', room_id: 999 }));
  t.after(() => { v1.ws.close(); v2.ws.close(); v3.ws.close(); outsider.ws.close(); });

  const join1 = waitForMessage(owner.ws, (m) => m.type === 'viewer_joined');
  v1.ws.send(JSON.stringify({ type: 'viewer_ready' }));
  const j1 = await join1;

  const join2 = waitForMessage(owner.ws, (m) => m.type === 'viewer_joined');
  v2.ws.send(JSON.stringify({ type: 'viewer_ready' }));
  await join2;

  const capped = waitForMessage(v3.ws, (m) => m.type === 'share_error');
  v3.ws.send(JSON.stringify({ type: 'viewer_ready' }));
  assert.equal((await capped).code, 'PUBLISHER_PEER_LIMIT');

  // Viewer -> Publisher SDP answer
  const sdpToPub = waitForMessage(owner.ws, (m) => m.type === 'rtc_signal');
  v1.ws.send(JSON.stringify({
    type: 'rtc_signal',
    room_id: 42,
    data: { kind: 'answer', sdp: 'v=0 answer-from-v1' },
  }));
  const toPub = await sdpToPub;
  assert.equal(toPub.from, j1.peer_id);
  assert.equal(toPub.data.sdp, 'v=0 answer-from-v1');

  // Publisher -> v1 offer/ICE only reaches targeted peer (not v2)
  const sdpToV1 = waitForMessage(v1.ws, (m) => m.type === 'rtc_signal');
  let v2GotSignal = false;
  v2.ws.on('message', (raw) => {
    if (JSON.parse(raw).type === 'rtc_signal') v2GotSignal = true;
  });
  owner.ws.send(JSON.stringify({
    type: 'rtc_signal',
    room_id: 42,
    target: j1.peer_id,
    data: { kind: 'offer', sdp: 'v=0 offer-to-v1' },
  }));
  // Outsider attempts cross-room injection (must be ignored)
  outsider.ws.send(JSON.stringify({
    type: 'rtc_signal',
    room_id: 42,
    data: { kind: 'answer', sdp: 'evil' },
  }));
  const toV1 = await sdpToV1;
  assert.equal(toV1.from, 'publisher');
  assert.equal(toV1.data.sdp, 'v=0 offer-to-v1');
  assert.equal(v2GotSignal, false);

  // PHP revokes share -> publisher_left broadcast immediately, NO disconnect webhook fired
  const left1 = waitForMessage(v1.ws, (m) => m.type === 'publisher_left');
  const left2 = waitForMessage(v2.ws, (m) => m.type === 'publisher_left');
  await postPublish(port, {
    channel: 'room:42',
    event: 'screen_share.state',
    payload: { active: false },
  });
  await Promise.all([left1, left2]);
  assert.equal(disconnectEvents.length, 0);

  // Re-register and abruptly disconnect publisher -> grace period elapses -> PHP notified
  const reReg = waitForMessage(owner.ws, (m) => m.type === 'share_registered');
  owner.ws.send(JSON.stringify({ type: 'share_register', share_ticket: validShareTicket }));
  await reReg;
  const leftAfterDrop = waitForMessage(v1.ws, (m) => m.type === 'publisher_left');
  v1.ws.send(JSON.stringify({ type: 'viewer_ready' }));
  await new Promise((r) => setTimeout(r, 60));
  owner.ws.terminate();
  await leftAfterDrop;
  await new Promise((r) => setTimeout(r, 120));
  assert.deepEqual(disconnectEvents, [{ room_id: 42, session: 111 }]);
});
