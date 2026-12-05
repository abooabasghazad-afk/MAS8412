import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import crypto from 'node:crypto';
import { once } from 'node:events';
import { createRequire } from 'node:module';
import {
  MasRealtimeSocket,
  MasScreenSharePublisher,
  MasScreenShareViewer,
  resolveWsUrl,
} from '../../resources/js/lib/masRealtime.js';

const require = createRequire(import.meta.url);
const { createSignalingServer } = require('../server.js');

const SECRET = 'browser-client-e2e-secret-key-0123456789abcdef';

function signTicket(claims) {
  const payload = Buffer.from(
    JSON.stringify({ iat: Math.floor(Date.now() / 1000), exp: Math.floor(Date.now() / 1000) + 120, ...claims }),
  ).toString('base64url');
  const sig = crypto.createHmac('sha256', SECRET).update(payload).digest('base64url');
  return `${payload}.${sig}`;
}

function signBody(raw) {
  return crypto.createHmac('sha256', SECRET).update(raw).digest('hex');
}

function waitUntil(predicate, ms = 3000) {
  return new Promise((resolve, reject) => {
    const start = Date.now();
    const iv = setInterval(() => {
      if (predicate()) {
        clearInterval(iv);
        resolve();
      } else if (Date.now() - start > ms) {
        clearInterval(iv);
        reject(new Error('waitUntil timeout'));
      }
    }, 15);
  });
}

class MockMediaStream {
  constructor(tracks = []) {
    this.tracks = tracks;
    this.id = 'mock-stream';
  }
  getTracks() { return this.tracks; }
  getAudioTracks() { return this.tracks.filter((t) => t.kind === 'audio'); }
  addTrack(t) { this.tracks.push(t); }
}

// Minimal RTCPeerConnection mock verifying the offer/answer/ICE exchange order.
class MockRTCPeerConnection {
  constructor({ iceServers }) {
    this.iceServers = iceServers;
    this.sentTracks = [];
    this.localDescription = null;
    this.remoteDescription = null;
    this.candidates = [];
    this.connectionState = 'new';
  }
  addTrack(track, stream) { this.sentTracks.push({ track, stream }); }
  async createOffer() { return { type: 'offer', sdp: 'mock-offer-sdp' }; }
  async createAnswer() {
    if (!this.remoteDescription || this.remoteDescription.type !== 'offer') {
      throw new Error('createAnswer called before remote offer!');
    }
    return { type: 'answer', sdp: 'mock-answer-sdp' };
  }
  async setLocalDescription(desc) { this.localDescription = desc; }
  async setRemoteDescription(desc) {
    if (desc.type === 'answer' && this.localDescription?.type !== 'offer') {
      throw new Error('Remote answer set before local offer!');
    }
    this.remoteDescription = desc;
  }
  async addIceCandidate(c) { this.candidates.push(c); }
  close() { this.connectionState = 'closed'; }
}

test('resolveWsUrl handles relative, http(s) and same-origin defaults', () => {
  assert.equal(resolveWsUrl('', { protocol: 'https:', host: 'mastime.ir' }), 'wss://mastime.ir/ws');
  assert.equal(resolveWsUrl('', { protocol: 'http:', host: 'localhost:8080' }), 'ws://localhost:8080/ws');
  assert.equal(resolveWsUrl('https://ws.example.com/base', { protocol: 'https:', host: 'x' }), 'wss://ws.example.com/base/ws');
  assert.equal(resolveWsUrl('wss://ws.example.com/ws'), 'wss://ws.example.com/ws');
});

test('browser publisher & viewer complete full WebRTC signaling against real signaling server', async (t) => {
  globalThis.MediaStream = MockMediaStream;
  const shareTicket = signTicket({ typ: 'share', room_id: 10, publisher_role: 'owner', session: 777 });
  let phpShareActive = false;

  const phpMock = http.createServer((req, res) => {
    let raw = '';
    req.on('data', (c) => (raw += c));
    req.on('end', () => {
      if (req.headers['x-mas-signature'] !== signBody(raw)) { res.writeHead(401); res.end(); return; }
      const body = JSON.parse(raw);
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ ok: true, authorized: phpShareActive && body.share_ticket === shareTicket, room_id: 10, session: 777 }));
    });
  });
  phpMock.listen(0, '127.0.0.1');
  await once(phpMock, 'listening');

  const app = createSignalingServer({
    secret: SECRET,
    phpBaseUrl: `http://127.0.0.1:${phpMock.address().port}`,
  });
  app.server.listen(0, '127.0.0.1');
  await once(app.server, 'listening');
  const port = app.server.address().port;
  const wsEndpoint = `ws://127.0.0.1:${port}/ws`;
  const iceServers = [{ urls: 'stun:stun.test:3478' }, { urls: 'turn:turn.test:3478', username: 'u', credential: 'c' }];

  const ownerTicket = signTicket({ typ: 'user', user_id: 1, role: 'user', rooms: [10] });
  const viewerTicket = signTicket({ typ: 'viewer', room_id: 10 });

  const fakeFetch = async (url, opts = {}) => {
    if (url === '/owner-ticket') return { ticket: ownerTicket, ws_url: wsEndpoint, ice_servers: iceServers };
    if (url === '/viewer-ticket') return { ticket: viewerTicket, ws_url: wsEndpoint, ice_servers: iceServers };
    if (url === '/share/start') {
      phpShareActive = true;
      return { ok: true, share_ticket: shareTicket, ice_servers: iceServers, screen_share: { active: true, owner_type: 'owner' } };
    }
    if (url === '/share/stop') {
      phpShareActive = false;
      await fetch(`http://127.0.0.1:${port}/internal/publish`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-MAS-Signature': signBody(JSON.stringify({ channel: 'room:10', event: 'screen_share.state', payload: { active: false } })) },
        body: JSON.stringify({ channel: 'room:10', event: 'screen_share.state', payload: { active: false } }),
      });
      return { ok: true, screen_share: { active: false } };
    }
    throw new Error('Unexpected URL: ' + url);
  };

  t.after(async () => {
    await app.close();
    phpMock.close();
  });

  const ownerSocket = new MasRealtimeSocket({ ticketUrl: '/owner-ticket', fetchImpl: fakeFetch });
  const viewerSocket = new MasRealtimeSocket({ ticketUrl: '/viewer-ticket', fetchImpl: fakeFetch });
  t.after(() => { ownerSocket.disconnect(); viewerSocket.disconnect(); });

  ownerSocket.connect();
  viewerSocket.connect();
  await waitUntil(() => ownerSocket.ws?.readyState === 1 && viewerSocket.ws?.readyState === 1);
  await new Promise((r) => setTimeout(r, 50));
  assert.deepEqual(ownerSocket.iceServers, iceServers);

  // Track with onended hook simulating browser "Stop sharing" bar
  let trackStopped = false;
  const videoTrack = { kind: 'video', stop: () => { trackStopped = true; }, onended: null };
  const mockStream = new MockMediaStream([videoTrack]);

  let pubPc = null;
  class PubPC extends MockRTCPeerConnection {
    constructor(cfg) { super(cfg); pubPc = this; }
  }
  let viewerPc = null;
  class ViewPC extends MockRTCPeerConnection {
    constructor(cfg) { super(cfg); viewerPc = this; }
  }

  const publisher = new MasScreenSharePublisher({
    socket: ownerSocket,
    roomId: 10,
    startUrl: '/share/start',
    stopUrl: '/share/stop',
    fetchImpl: fakeFetch,
    getDisplayMedia: async () => mockStream,
    RTCPeerConnectionImpl: PubPC,
  });

  const fakeVideo = { srcObject: null, play: async () => {} };
  const viewerStates = [];
  const viewer = new MasScreenShareViewer({
    socket: viewerSocket,
    videoElement: fakeVideo,
    RTCPeerConnectionImpl: ViewPC,
    onStateChange: (s) => viewerStates.push(s.state),
  });

  await publisher.start({ withAudio: false });
  assert.equal(publisher.active, true);
  viewer.start();

  // Publisher sends an ICE candidate after viewer joins, viewer answers and sends ICE back
  await waitUntil(() => pubPc && pubPc.localDescription?.type === 'offer');
  pubPc.onicecandidate?.({ candidate: { candidate: 'candidate:pub-1' } });
  await waitUntil(() => viewerPc && viewerPc.localDescription?.type === 'answer');
  viewerPc.onicecandidate?.({ candidate: { candidate: 'candidate:view-1' } });
  await waitUntil(() => pubPc.candidates.length === 1 && viewerPc.candidates.length === 1);

  // Simulate remote video track arrival on viewer
  viewerPc.ontrack?.({ track: { kind: 'video' }, streams: [mockStream] });
  assert.equal(fakeVideo.srcObject, mockStream);
  assert.equal(viewer.active, true);
  assert.ok(viewerStates.includes('playing'));
  assert.equal(pubPc.sentTracks.length, 1);
  assert.deepEqual(pubPc.iceServers, iceServers);

  // Browser "Stop sharing" button triggers track.onended -> clean stop + viewer idle
  videoTrack.onended();
  await waitUntil(() => !publisher.active && !viewer.active && trackStopped);
  assert.equal(fakeVideo.srcObject, null);
  assert.equal(phpShareActive, false);
  assert.equal(viewerStates.at(-1), 'idle');

  publisher.destroy();
  viewer.destroy();
});
