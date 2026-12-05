/**
 * MAS Realtime & WebRTC Screen-Share Client (zero-dependency ES module).
 *
 * React integration:
 *   const rt = new MasRealtimeSocket({ ticketUrl: '/api/realtime/ticket', fetchImpl: apiFetch });
 *   rt.on('*', (event, payload) => { ... });
 *   rt.connect();
 *
 * Security:
 * - All tickets are short-lived HMAC tokens issued by Laravel (no secrets in JS).
 * - ICE servers (including time-limited TURN credentials) come from Laravel.
 * - SDP/ICE signaling only flows through authenticated server-validated channels.
 */

export function resolveWsUrl(configuredUrl = '', loc = globalThis.location) {
  const raw = String(configuredUrl || '').trim();
  if (raw) {
    if (/^wss?:\/\//i.test(raw)) return raw;
    if (/^https?:\/\//i.test(raw)) return raw.replace(/^http/i, 'ws') + (raw.endsWith('/ws') ? '' : '/ws');
    if (raw.startsWith('/')) {
      const proto = loc && loc.protocol === 'https:' ? 'wss:' : 'ws:';
      return `${proto}//${loc ? loc.host : ''}${raw}`;
    }
  }
  if (!loc || !loc.host) return '';
  const proto = loc.protocol === 'https:' ? 'wss:' : 'ws:';
  return `${proto}//${loc.host}/ws`;
}

function readCookie(name) {
  if (typeof document === 'undefined') return '';
  const m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
  return m ? decodeURIComponent(m[1]) : '';
}

/** درخواست JSON هم‌خانواده با کوکی نشست و هدر CSRF (مثل کلاینت فعلی MAS). */
export async function defaultApiFetch(url, options = {}) {
  const method = String(options.method || 'GET').toUpperCase();
  const headers = { Accept: 'application/json', ...(options.headers || {}) };
  if (method !== 'GET' && method !== 'HEAD') {
    headers['Content-Type'] = headers['Content-Type'] || 'application/json';
    const csrf = options.csrfToken || readCookie('mas_csrf');
    if (csrf && !headers['X-CSRF-Token']) headers['X-CSRF-Token'] = csrf;
  }
  const res = await fetch(url, {
    credentials: 'same-origin',
    ...options,
    method,
    headers,
    body: options.json !== undefined ? JSON.stringify(options.json) : options.body,
  });
  const data = res.status === 204 ? {} : await res.json().catch(() => ({}));
  if (!res.ok) {
    const err = new Error(data?.error?.message || `HTTP ${res.status}`);
    err.code = data?.error?.code || `HTTP_${res.status}`;
    err.status = res.status;
    err.details = data?.error?.details;
    throw err;
  }
  return data;
}

export class MasRealtimeSocket {
  constructor({
    ticketUrl,
    fetchImpl = defaultApiFetch,
    wsUrl = '',
    WebSocketImpl = globalThis.WebSocket,
    location: loc = globalThis.location,
    reconnectMinMs = 1000,
    reconnectMaxMs = 15000,
    onEvent = null,
    onStatus = null,
  }) {
    this.ticketUrl = ticketUrl;
    this.fetchImpl = fetchImpl;
    this.wsUrl = resolveWsUrl(wsUrl, loc);
    this.WebSocketImpl = WebSocketImpl;
    this.reconnectMinMs = reconnectMinMs;
    this.reconnectMaxMs = reconnectMaxMs;
    this.onEvent = onEvent;
    this.onStatus = onStatus;

    this.ws = null;
    this.iceServers = [];
    this.clientId = null;
    this.closedByUser = false;
    this.reconnectAttempt = 0;
    this.reconnectTimer = null;
    this.pendingQueue = [];
    this.subscribedRooms = new Set();
    this.listeners = new Map();
    this.internalHandlers = new Set();
    this.shareRegistrar = null; // set by publisher for seamless re-registration on reconnect
    this.onAuthedHooks = new Set();
  }

  on(typeOrEvent, handler) {
    if (!this.listeners.has(typeOrEvent)) this.listeners.set(typeOrEvent, new Set());
    this.listeners.get(typeOrEvent).add(handler);
    return () => this.listeners.get(typeOrEvent)?.delete(handler);
  }

  onAuthed(hook) {
    this.onAuthedHooks.add(hook);
    return () => this.onAuthedHooks.delete(hook);
  }

  emitEvent(type, msg) {
    for (const h of this.internalHandlers) h(msg);
    const specific = this.listeners.get(type);
    if (specific) for (const h of specific) h(msg);
    if (type === 'event') {
      const named = this.listeners.get(msg.event);
      if (named) for (const h of named) h(msg.payload, msg);
      const all = this.listeners.get('*');
      if (all) for (const h of all) h(msg.event, msg.payload, msg);
    }
    if (this.onEvent) this.onEvent(type, msg);
  }

  setStatus(status, detail = null) {
    if (this.onStatus) this.onStatus(status, detail);
  }

  async connect() {
    this.closedByUser = false;
    if (!this.WebSocketImpl) {
      this.setStatus('unsupported');
      return;
    }
    clearTimeout(this.reconnectTimer);
    try {
      const info = await this.fetchImpl(this.ticketUrl);
      this.iceServers = info.ice_servers || this.iceServers;
      const endpoint = info.ws_url ? resolveWsUrl(info.ws_url, globalThis.location) : this.wsUrl;
      if (!endpoint) return;
      this.openSocket(endpoint, info.ticket);
    } catch (err) {
      this.setStatus('ticket_error', err);
      this.scheduleReconnect();
    }
  }

  openSocket(endpoint, ticket) {
    this.setStatus('connecting');
    const ws = new this.WebSocketImpl(endpoint);
    this.ws = ws;

    ws.onopen = () => {
      ws.send(JSON.stringify({ type: 'auth', ticket }));
    };

    ws.onmessage = (ev) => {
      let msg;
      try {
        msg = JSON.parse(ev.data);
      } catch {
        return;
      }
      if (msg.type === 'authed') {
        this.reconnectAttempt = 0;
        this.clientId = msg.client_id;
        this.setStatus('connected', msg);
        for (const roomId of this.subscribedRooms) {
          ws.send(JSON.stringify({ type: 'subscribe', channel: `room:${roomId}` }));
        }
        while (this.pendingQueue.length > 0) {
          ws.send(JSON.stringify(this.pendingQueue.shift()));
        }
        if (this.shareRegistrar) this.shareRegistrar();
        for (const hook of this.onAuthedHooks) hook(msg);
      } else if (msg.type === 'auth_error') {
        this.setStatus('auth_error', msg);
        ws.close();
      }
      this.emitEvent(msg.type, msg);
    };

    ws.onclose = () => {
      if (this.ws !== ws) return;
      this.ws = null;
      if (!this.closedByUser) {
        this.setStatus('disconnected');
        this.scheduleReconnect();
      }
    };

    ws.onerror = () => {};
  }

  scheduleReconnect() {
    if (this.closedByUser || this.reconnectTimer) return;
    const base = Math.min(this.reconnectMaxMs, this.reconnectMinMs * 2 ** this.reconnectAttempt);
    const jitter = Math.floor(Math.random() * 300);
    this.reconnectAttempt += 1;
    this.reconnectTimer = setTimeout(() => {
      this.reconnectTimer = null;
      this.connect();
    }, base + jitter);
  }

  send(obj) {
    if (this.ws && this.ws.readyState === 1) {
      this.ws.send(JSON.stringify(obj));
      return true;
    }
    if (this.pendingQueue.length < 200) this.pendingQueue.push(obj);
    return false;
  }

  subscribeRoom(roomId) {
    this.subscribedRooms.add(Number(roomId));
    this.send({ type: 'subscribe', channel: `room:${Number(roomId)}` });
  }

  unsubscribeRoom(roomId) {
    this.subscribedRooms.delete(Number(roomId));
    this.send({ type: 'unsubscribe', channel: `room:${Number(roomId)}` });
  }

  disconnect() {
    this.closedByUser = true;
    clearTimeout(this.reconnectTimer);
    this.reconnectTimer = null;
    this.pendingQueue = [];
    if (this.ws) {
      this.ws.onclose = null;
      this.ws.close();
      this.ws = null;
    }
    this.setStatus('closed');
  }
}

/**
 * پخش‌کنندهٔ صفحه‌نمایش (مدیر اتاق یا سخنران).
 * به ازای هر تماشاگر یک RTCPeerConnection جدا می‌سازد تا در صورت قطع شدن یک نفر،
 * بقیهٔ تماشاگران تحت تأثیر قرار نگیرند.
 */
export class MasScreenSharePublisher {
  constructor({
    socket,
    startUrl,
    stopUrl,
    roomId = null,
    fetchImpl = defaultApiFetch,
    getDisplayMedia = (constraints) => globalThis.navigator.mediaDevices.getDisplayMedia(constraints),
    RTCPeerConnectionImpl = globalThis.RTCPeerConnection,
    onStateChange = null,
  }) {
    this.socket = socket;
    this.startUrl = startUrl;
    this.stopUrl = stopUrl;
    this.roomId = roomId !== null ? Number(roomId) : null;
    this.fetchImpl = fetchImpl;
    this.getDisplayMedia = getDisplayMedia;
    this.RTCPeerConnectionImpl = RTCPeerConnectionImpl;
    this.onStateChange = onStateChange;

    this.active = false;
    this.starting = false;
    this.stream = null;
    this.roomId = null;
    this.shareTicket = null;
    this.iceServers = [];
    this.peers = new Map(); // peer_id -> RTCPeerConnection
    this.pendingCandidates = new Map();
    this.unsub = socket.internalHandlers;
    if (this.roomId) this.socket.subscribeRoom(this.roomId);
    this.handler = (msg) => this.handleMessage(msg);
    this.unsub.add(this.handler);
    socket.shareRegistrar = () => {
      if (this.active && this.shareTicket) {
        this.socket.send({ type: 'share_register', share_ticket: this.shareTicket });
      }
    };
  }

  setState(state, extra = {}) {
    if (this.onStateChange) {
      this.onStateChange({
        active: this.active,
        starting: this.starting,
        viewerCount: this.peers.size,
        ...extra,
        state,
      });
    }
  }

  async start({ withAudio = false, maxFrameRate = 20 } = {}) {
    if (this.active || this.starting) return;
    this.starting = true;
    this.setState('acquiring');
    let stream = null;
    try {
      stream = await this.getDisplayMedia({
        video: {
          frameRate: { ideal: Math.min(15, maxFrameRate), max: maxFrameRate },
          cursor: 'always',
        },
        audio: withAudio
          ? { echoCancellation: false, noiseSuppression: false, autoGainControl: false }
          : false,
      });
      const res = await this.fetchImpl(this.startUrl, {
        method: 'POST',
        json: { with_audio: withAudio && stream.getAudioTracks().length > 0 },
      });
      this.stream = stream;
      this.shareTicket = res.share_ticket;
      this.iceServers = res.ice_servers?.length ? res.ice_servers : this.socket.iceServers;
      if (! this.roomId) this.roomId = res.screen_share?.room_id || null;
      this.active = true;
      this.starting = false;
      this.setState('publishing', { screenShare: res.screen_share });

      for (const track of stream.getTracks()) {
        track.onended = () => {
          if (this.active) this.stop();
        };
      }
      this.socket.send({ type: 'share_register', share_ticket: this.shareTicket });
    } catch (err) {
      if (stream) for (const t of stream.getTracks()) t.stop();
      this.starting = false;
      this.active = false;
      this.setState('error', { error: err });
      throw err;
    }
  }

  async createPeer(peerId) {
    if (!this.active || !this.stream || this.peers.has(peerId)) return;
    const pc = new this.RTCPeerConnectionImpl({ iceServers: this.iceServers });
    this.peers.set(peerId, pc);
    this.setState('publishing');

    pc.onicecandidate = (ev) => {
      if (ev.candidate) {
        this.socket.send({
          type: 'rtc_signal',
          room_id: this.roomId,
          target: peerId,
          data: { kind: 'ice', candidate: ev.candidate },
        });
      }
    };
    pc.onconnectionstatechange = () => {
      if (['failed', 'closed', 'disconnected'].includes(pc.connectionState)) {
        this.closePeer(peerId);
      }
    };

    for (const track of this.stream.getTracks()) {
      pc.addTrack(track, this.stream);
    }
    const offer = await pc.createOffer();
    await pc.setLocalDescription(offer);
    this.socket.send({
      type: 'rtc_signal',
      room_id: this.roomId,
      target: peerId,
      data: { kind: 'offer', sdp: pc.localDescription },
    });

    const queued = this.pendingCandidates.get(peerId) || [];
    for (const c of queued) await pc.addIceCandidate(c).catch(() => {});
    this.pendingCandidates.delete(peerId);
  }

  closePeer(peerId) {
    const pc = this.peers.get(peerId);
    if (pc) {
      pc.onicecandidate = null;
      pc.onconnectionstatechange = null;
      try { pc.close(); } catch { /* noop */ }
      this.peers.delete(peerId);
      this.setState(this.active ? 'publishing' : 'stopped');
    }
  }

  async handleMessage(msg) {
    if (!this.active) return;
    switch (msg.type) {
      case 'share_registered':
        if (msg.room_id && !this.roomId) this.roomId = msg.room_id;
        break;
      case 'viewer_joined':
        await this.createPeer(msg.peer_id).catch(() => this.closePeer(msg.peer_id));
        break;
      case 'viewer_left':
        this.closePeer(msg.peer_id);
        break;
      case 'rtc_signal': {
        if (msg.from === 'publisher') return;
        const peerId = msg.from;
        const pc = this.peers.get(peerId);
        if (msg.data?.kind === 'answer' && pc) {
          await pc.setRemoteDescription(msg.data.sdp).catch(() => {});
        } else if (msg.data?.kind === 'ice' && msg.data.candidate) {
          if (pc && pc.remoteDescription) {
            await pc.addIceCandidate(msg.data.candidate).catch(() => {});
          } else {
            if (!this.pendingCandidates.has(peerId)) this.pendingCandidates.set(peerId, []);
            this.pendingCandidates.get(peerId).push(msg.data.candidate);
          }
        }
        break;
      }
      case 'share_error':
        if (msg.code !== 'PUBLISHER_PEER_LIMIT') this.stop({ notifyServer: false });
        break;
      case 'publisher_ended':
        this.stop({ notifyServer: false });
        break;
      default:
        break;
    }
  }

  async stop({ notifyServer = true } = {}) {
    const wasActive = this.active || this.starting;
    this.active = false;
    this.starting = false;
    if (wasActive && notifyServer) {
      this.socket.send({ type: 'share_stop' });
    }
    for (const peerId of Array.from(this.peers.keys())) this.closePeer(peerId);
    this.pendingCandidates.clear();
    if (this.stream) {
      for (const t of this.stream.getTracks()) {
        t.onended = null;
        t.stop();
      }
      this.stream = null;
    }
    this.shareTicket = null;
    this.setState('stopped');
    if (wasActive && notifyServer) {
      await this.fetchImpl(this.stopUrl, { method: 'POST', json: {} }).catch(() => {});
    }
  }

  destroy() {
    this.stop({ notifyServer: false });
    this.unsub.delete(this.handler);
    if (this.socket.shareRegistrar) this.socket.shareRegistrar = null;
  }
}

/**
 * تماشاگر صفحه‌نمایش: استریم دریافتی را مستقیماً به <video> متصل می‌کند.
 */
export class MasScreenShareViewer {
  constructor({
    socket,
    videoElement = null,
    RTCPeerConnectionImpl = globalThis.RTCPeerConnection,
    onStateChange = null,
  }) {
    this.socket = socket;
    this.videoElement = videoElement;
    this.RTCPeerConnectionImpl = RTCPeerConnectionImpl;
    this.onStateChange = onStateChange;

    this.pc = null;
    this.stream = null;
    this.active = false;
    this.pendingCandidates = [];
    this.handler = (msg) => this.handleMessage(msg);
    socket.internalHandlers.add(this.handler);
    this.offAuthed = socket.onAuthed(() => {
      if (this.wantsStream) this.socket.send({ type: 'viewer_ready' });
    });
    this.wantsStream = false;
    this.retryTimer = null;
    this.retryCount = 0;
  }

  setState(state, extra = {}) {
    if (this.onStateChange) this.onStateChange({ active: this.active, state, ...extra });
  }

  scheduleRetry() {
    if (!this.wantsStream || this.retryTimer || this.retryCount >= 10) return;
    this.retryCount += 1;
    this.retryTimer = setTimeout(() => {
      this.retryTimer = null;
      if (this.wantsStream && !this.pc) this.socket.send({ type: 'viewer_ready' });
    }, 350);
  }

  setVideoElement(el) {
    this.videoElement = el;
    if (el && this.stream) {
      el.srcObject = this.stream;
      el.play?.().catch(() => {});
    }
  }

  start() {
    this.wantsStream = true;
    this.socket.send({ type: 'viewer_ready' });
    this.setState('waiting');
  }

  async createPeer(iceServers) {
    this.closePeer();
    const servers = iceServers?.length ? iceServers : this.socket.iceServers;
    const pc = new this.RTCPeerConnectionImpl({ iceServers: servers });
    this.pc = pc;
    this.pendingCandidates = [];
    const stream = new globalThis.MediaStream();
    this.stream = stream;

    pc.ontrack = (ev) => {
      const incoming = ev.streams && ev.streams[0] ? ev.streams[0] : stream;
      if (ev.streams && ev.streams[0]) this.stream = incoming;
      else stream.addTrack(ev.track);
      this.active = true;
      this.setVideoElement(this.videoElement);
      this.setState('playing');
    };
    pc.onicecandidate = (ev) => {
      if (ev.candidate) {
        this.socket.send({
          type: 'rtc_signal',
          room_id: this.roomId,
          data: { kind: 'ice', candidate: ev.candidate },
        });
      }
    };
    pc.onconnectionstatechange = () => {
      if (['failed', 'closed'].includes(pc.connectionState)) {
        this.closePeer();
        if (this.wantsStream) {
          this.setState('reconnecting');
          setTimeout(() => {
            if (this.wantsStream) this.socket.send({ type: 'viewer_ready' });
          }, 1000);
        }
      }
    };
    return pc;
  }

  async handleMessage(msg) {
    switch (msg.type) {
      case 'authed':
        if (msg.publisher_active && this.wantsStream) this.socket.send({ type: 'viewer_ready' });
        else if (!msg.publisher_active) this.setState('idle');
        break;
      case 'event':
        if (msg.event === 'screen_share.state') {
          if (msg.payload?.active) {
            this.roomId = this.roomId || Number(String(msg.channel).split(':')[1]);
            if (this.wantsStream) this.socket.send({ type: 'viewer_ready' });
          } else {
            this.closePeer();
            this.setState('idle');
          }
        }
        break;
      case 'share_status':
        if (msg.room_id) this.roomId = msg.room_id;
        if (!msg.active) {
          this.closePeer();
          this.setState('idle');
          // Race guard: viewer may ask just before async share_register finishes on the server.
          this.scheduleRetry();
        } else {
          clearTimeout(this.retryTimer);
          this.retryTimer = null;
          this.setState('negotiating');
        }
        break;
      case 'rtc_signal': {
        if (msg.from !== 'publisher' || !this.wantsStream) return;
        this.roomId = msg.room_id;
        if (msg.data?.kind === 'offer') {
          const pc = this.pc || (await this.createPeer(this.socket.iceServers));
          await pc.setRemoteDescription(msg.data.sdp);
          for (const c of this.pendingCandidates.splice(0)) {
            await pc.addIceCandidate(c).catch(() => {});
          }
          const answer = await pc.createAnswer();
          await pc.setLocalDescription(answer);
          this.socket.send({
            type: 'rtc_signal',
            room_id: this.roomId,
            data: { kind: 'answer', sdp: pc.localDescription },
          });
        } else if (msg.data?.kind === 'ice' && msg.data.candidate) {
          if (this.pc && this.pc.remoteDescription) {
            await this.pc.addIceCandidate(msg.data.candidate).catch(() => {});
          } else {
            this.pendingCandidates.push(msg.data.candidate);
          }
        }
        break;
      }
      case 'publisher_left':
      case 'publisher_ended':
        this.closePeer();
        this.setState('idle');
        break;
      case 'share_error':
        this.setState('error', { code: msg.code });
        break;
      default:
        break;
    }
  }

  closePeer() {
    if (this.pc) {
      this.pc.ontrack = null;
      this.pc.onicecandidate = null;
      this.pc.onconnectionstatechange = null;
      try { this.pc.close(); } catch { /* noop */ }
      this.pc = null;
    }
    this.active = false;
    this.stream = null;
    if (this.videoElement) this.videoElement.srcObject = null;
  }

  stop() {
    this.wantsStream = false;
    clearTimeout(this.retryTimer);
    this.retryTimer = null;
    this.socket.send({ type: 'viewer_leave' });
    this.closePeer();
    this.setState('stopped');
  }

  destroy() {
    this.stop();
    this.offAuthed?.();
    this.socket.internalHandlers.delete(this.handler);
  }
}
