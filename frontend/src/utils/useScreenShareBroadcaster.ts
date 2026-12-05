import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../api/client';

interface Session {
  session_id: number;
  sharer_type: string;
  sharer_name: string;
  started_at_ms: number;
  active: boolean;
}

const POLL_MS = 1200;

/**
 * پخش‌کنندهٔ اشتراک صفحه: مدیر اتاق یا سخنران صفحه را می‌گیرد و برای هر تماشاگر
 * یک اتصال WebRTC جدا می‌سازد. سیگنال‌ها از طریق API رد و بدل می‌شوند.
 */
export function useScreenShareBroadcaster(opts: {
  baseUrl: string;
  fetchSignalsUrl: string;
  sendSignalUrl: string;
  stopUrl: string;
  startUrl: string;
}) {
  const [active, setActive] = useState(false);
  const [session, setSession] = useState<Session | null>(null);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState('');
  const [viewerCount, setViewerCount] = useState(0);

  const streamRef = useRef<MediaStream | null>(null);
  const peersRef = useRef<Map<string, RTCPeerConnection>>(new Map());
  const sessionRef = useRef<number>(0);
  const lastSignalRef = useRef<number>(0);
  const pollTimer = useRef<number | null>(null);
  const pendingCandidates = useRef<Map<string, RTCIceCandidateInit[]>>(new Map());

  const cleanupPeers = useCallback(() => {
    peersRef.current.forEach((pc) => pc.close());
    peersRef.current.clear();
    pendingCandidates.current.clear();
    setViewerCount(0);
  }, []);

  const stopAll = useCallback(async () => {
    if (pollTimer.current) {
      window.clearInterval(pollTimer.current);
      pollTimer.current = null;
    }
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    cleanupPeers();
    if (sessionRef.current) {
      try {
        await api.post(opts.stopUrl, { session_id: sessionRef.current });
      } catch {
        /* بی‌اهمیت: نشست در سرور هم بسته می‌شود */
      }
    }
    sessionRef.current = 0;
    lastSignalRef.current = 0;
    setActive(false);
    setSession(null);
  }, [cleanupPeers, opts.stopUrl]);

  const createPeer = useCallback(
    (viewerKey: string) => {
      const pc = new RTCPeerConnection({
        iceServers: [{ urls: 'stun:stun.l.google.com:19302' }],
      });
      streamRef.current?.getTracks().forEach((track) => pc.addTrack(track, streamRef.current as MediaStream));

      pc.onicecandidate = (event) => {
        if (event.candidate) {
          void api
            .post(opts.sendSignalUrl, {
              session_id: sessionRef.current,
              viewer_key: viewerKey,
              signal_type: 'ice',
              payload: { candidate: event.candidate.toJSON() },
            })
            .catch(() => undefined);
        }
      };
      pc.onconnectionstatechange = () => {
        if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
          pc.close();
          peersRef.current.delete(viewerKey);
          setViewerCount(peersRef.current.size);
        }
      };
      peersRef.current.set(viewerKey, pc);
      setViewerCount(peersRef.current.size);

      return pc;
    },
    [opts.sendSignalUrl],
  );

  const handleSignal = useCallback(
    async (signal: any) => {
      const viewerKey = signal.viewer_key as string;
      const pc = peersRef.current.get(viewerKey);
      try {
        if (signal.signal_type === 'hello') {
          if (peersRef.current.has(viewerKey)) return;
          const peer = createPeer(viewerKey);
          const offer = await peer.createOffer();
          await peer.setLocalDescription(offer);
          await api.post(opts.sendSignalUrl, {
            session_id: sessionRef.current,
            viewer_key: viewerKey,
            signal_type: 'offer',
            payload: { sdp: peer.localDescription?.sdp, type: 'offer' },
          });
          return;
        }
        if (!pc) return;
        if (signal.signal_type === 'answer') {
          const payload = signal.payload || {};
          if (payload.sdp) {
            await pc.setRemoteDescription({ type: 'answer', sdp: payload.sdp });
            const queued = pendingCandidates.current.get(viewerKey) || [];
            for (const candidate of queued) {
              await pc.addIceCandidate(candidate).catch(() => undefined);
            }
            pendingCandidates.current.delete(viewerKey);
          }
        } else if (signal.signal_type === 'ice') {
          const candidate = signal.payload?.candidate;
          if (!candidate) return;
          if (pc.remoteDescription) {
            await pc.addIceCandidate(candidate).catch(() => undefined);
          } else {
            const queued = pendingCandidates.current.get(viewerKey) || [];
            queued.push(candidate);
            pendingCandidates.current.set(viewerKey, queued);
          }
        } else if (signal.signal_type === 'bye') {
          pc.close();
          peersRef.current.delete(viewerKey);
          setViewerCount(peersRef.current.size);
        }
      } catch {
        /* سیگنال نامعتبر نادیده گرفته می‌شود */
      }
    },
    [createPeer, opts.sendSignalUrl],
  );

  const poll = useCallback(async () => {
    if (!sessionRef.current) return;
    try {
      const data = await api.get(`${opts.fetchSignalsUrl}?session_id=${sessionRef.current}&after_id=${lastSignalRef.current}`);
      const signals: any[] = data.signals || [];
      for (const signal of signals) {
        lastSignalRef.current = Math.max(lastSignalRef.current, signal.id);
        await handleSignal(signal);
      }
    } catch {
      /* خطای گذرای شبکه */
    }
  }, [handleSignal, opts.fetchSignalsUrl]);

  const start = useCallback(async () => {
    setStarting(true);
    setError('');
    try {
      if (!navigator.mediaDevices?.getDisplayMedia) {
        throw new Error('unsupported');
      }
      const media = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
      streamRef.current = media;
      const data = await api.post(opts.startUrl, {});
      const next: Session = data.session;
      sessionRef.current = next.session_id;
      lastSignalRef.current = 0;
      setSession(next);
      setActive(true);
      media.getVideoTracks()[0]?.addEventListener('ended', () => {
        void stopAll();
      });
      if (pollTimer.current) window.clearInterval(pollTimer.current);
      pollTimer.current = window.setInterval(() => {
        void poll();
      }, POLL_MS);
    } catch (err: any) {
      setError(err?.message || 'screen-share-failed');
      streamRef.current?.getTracks().forEach((track) => track.stop());
      streamRef.current = null;
    } finally {
      setStarting(false);
    }
  }, [opts.startUrl, poll, stopAll]);

  useEffect(() => {
    return () => {
      if (pollTimer.current) window.clearInterval(pollTimer.current);
      streamRef.current?.getTracks().forEach((track) => track.stop());
      peersRef.current.forEach((pc) => pc.close());
      peersRef.current.clear();
    };
  }, []);

  return { active, session, starting, error, viewerCount, start, stop: stopAll };
}
