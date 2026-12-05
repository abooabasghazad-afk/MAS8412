import React, { useEffect, useRef, useState } from 'react';
import { api } from '../api/client';
import { usePreferences } from '../i18n/preferences';
import type { Room, RemoteTrack, RemoteTrackPublication, RemoteParticipant, LocalTrackPublication } from 'livekit-client';

type Props = { endpoint: string; canPublish: boolean; authorization?: string };

export const ScreenShare: React.FC<Props> = ({ endpoint, canPublish, authorization }) => {
  const { t } = usePreferences();
  const roomRef = useRef<Room | null>(null);
  const videosRef = useRef<HTMLDivElement>(null);
  const generation = useRef(0);
  const [connected, setConnected] = useState(false);
  const [busy, setBusy] = useState(false);
  const [sharing, setSharing] = useState(false);
  const [error, setError] = useState('');

  const disconnect = () => {
    generation.current += 1;
    const room = roomRef.current;
    roomRef.current = null;
    void room?.disconnect();
    videosRef.current?.replaceChildren();
    setConnected(false); setSharing(false); setBusy(false);
  };

  useEffect(() => {
    return () => {
      generation.current += 1;
      const room = roomRef.current;
      roomRef.current = null;
      void room?.disconnect();
      videosRef.current?.replaceChildren();
    };
  }, [endpoint, authorization]);

  const connect = async () => {
    if (busy || connected) return;
    const current = ++generation.current;
    setBusy(true); setError('');
    let room: Room | null = null;
    try {
      const [livekit, credentials] = await Promise.all([
        import('livekit-client'),
        authorization ? api.postWithHeaders(endpoint, {}, { Authorization: `Bearer ${authorization}` }) : api.post(endpoint, {}),
      ]);
      if (generation.current !== current) return;
      room = new livekit.Room({ adaptiveStream: true, dynacast: true });
      roomRef.current = room;
      const attach = (track: RemoteTrack, publication: RemoteTrackPublication, _participant: RemoteParticipant) => {
        if (publication.source !== livekit.Track.Source.ScreenShare || track.kind !== livekit.Track.Kind.Video) return;
        const video = track.attach();
        video.className = 'w-full max-h-[65vh] rounded-xl bg-black object-contain';
        video.setAttribute('playsinline', 'true');
        videosRef.current?.appendChild(video);
      };
      room.on(livekit.RoomEvent.TrackSubscribed, attach);
      room.on(livekit.RoomEvent.TrackUnsubscribed, (track) => track.detach().forEach((element) => element.remove()));
      room.on(livekit.RoomEvent.LocalTrackUnpublished, (publication: LocalTrackPublication) => {
        if (publication.source === livekit.Track.Source.ScreenShare) setSharing(false);
      });
      room.on(livekit.RoomEvent.Disconnected, () => {
        if (roomRef.current !== room) return;
        roomRef.current = null; videosRef.current?.replaceChildren(); setConnected(false); setSharing(false);
      });
      await room.connect(credentials.url, credentials.token);
      if (generation.current !== current) { await room.disconnect(); return; }
      setConnected(true);
    } catch (err: any) {
      if (generation.current === current) {
        roomRef.current = null;
        setError(err.message || t('connectError'));
      }
      await room?.disconnect();
    } finally { if (generation.current === current) setBusy(false); }
  };

  const toggleShare = async () => {
    const room = roomRef.current;
    if (!room || busy) return;
    if (!sharing && !navigator.mediaDevices?.getDisplayMedia) { setError(t('screenUnsupported')); return; }
    setBusy(true); setError('');
    try {
      await room.localParticipant.setScreenShareEnabled(!sharing, { audio: false });
      setSharing(room.localParticipant.isScreenShareEnabled);
    } catch (err: any) { setError(err.message || t('screenError')); }
    finally { setBusy(false); }
  };

  return <section className="mx-4 my-4 rounded-2xl border border-slate-700 bg-slate-800 p-4 space-y-3 text-white">
    <h2 className="font-bold">{t('screenTitle')}</h2>
    <p className="text-xs text-slate-300">{canPublish ? t('screenPublisherHelp') : t('screenViewerHelp')}</p>
    {error && <p role="alert" className="text-sm text-red-300">{error}</p>}
    <div className="flex flex-wrap gap-2">
      {!connected ? <button type="button" disabled={busy} onClick={() => void connect()} className="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold disabled:opacity-50">{busy ? t('connecting') : t('connectScreen')}</button> : <>
        {canPublish && <button type="button" disabled={busy} onClick={() => void toggleShare()} className="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold disabled:opacity-50">{sharing ? t('stopSharing') : t('startSharing')}</button>}
        <button type="button" onClick={disconnect} className="rounded-xl bg-slate-700 px-4 py-2 text-sm font-bold">{t('disconnect')}</button>
      </>}
    </div>
    {connected && <p className="text-xs text-slate-400">{sharing ? t('sharingActive') : t('waitingForScreen')}</p>}
    <div ref={videosRef} className="space-y-3" />
  </section>;
};
