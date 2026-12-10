import React, { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../api/client';
import { useI18n } from '../i18n';
import { PublicRoomState, VoteResults, RoomQuestion } from '../types';
import { getViewerId, RTC_CONFIG } from '../utils/webrtc';

interface Props {
  token: string;
  state: PublicRoomState;
}

/** تعامل تماشاگران: رأی‌گیری، پرسش، حضور و تماشای اشتراک صفحه. */
export const PublicInteractionPanel: React.FC<Props> = ({ token, state }) => {
  const { t } = useI18n();
  const config = state.mode_config || {};
  const voting = Boolean(config.voting_enabled);
  const questionsEnabled = Boolean(config.questions_enabled);
  const attendanceEnabled = Boolean(config.attendance_enabled);
  const screenShareEnabled = Boolean(state.screen_share_enabled);

  const [votes, setVotes] = useState<VoteResults | null>(null);
  const [questions, setQuestions] = useState<RoomQuestion[]>([]);
  const [authorName, setAuthorName] = useState('');
  const [questionText, setQuestionText] = useState('');
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const [sending, setSending] = useState(false);

  const [shareSession, setShareSession] = useState<any>(null);
  const [shareState, setShareState] = useState<'idle' | 'connecting' | 'connected' | 'failed'>('idle');
  const videoRef = useRef<HTMLVideoElement | null>(null);
  const pcRef = useRef<RTCPeerConnection | null>(null);
  const sessionRef = useRef<number>(0);
  const lastSignalRef = useRef<number>(0);
  const candidatesRef = useRef<RTCIceCandidateInit[]>([]);

  const headers = { 'X-Viewer-Id': getViewerId() };

  const loadVotes = useCallback(async () => {
    if (!voting) return;
    try {
      const data = await api.get(`/api/public/${token}/votes`, headers);
      setVotes(data.results);
    } catch {
      /* ignore */
    }
  }, [token, voting]);

  const loadQuestions = useCallback(async () => {
    if (!questionsEnabled) return;
    try {
      const data = await api.get(`/api/public/${token}/questions`, headers);
      setQuestions(data.questions || []);
    } catch {
      /* ignore */
    }
  }, [token, questionsEnabled]);

  useEffect(() => {
    void loadVotes();
    const timer = window.setInterval(() => void loadVotes(), 5000);
    return () => window.clearInterval(timer);
  }, [loadVotes]);

  useEffect(() => {
    void loadQuestions();
    const timer = window.setInterval(() => void loadQuestions(), 8000);
    return () => window.clearInterval(timer);
  }, [loadQuestions]);

  // ثبت حضور
  useEffect(() => {
    if (!attendanceEnabled) return;
    const beat = async () => {
      try {
        await api.postWithHeaders(`/api/public/${token}/attendance`, { display_name: authorName }, headers);
      } catch {
        /* ignore */
      }
    };
    void beat();
    const timer = window.setInterval(() => void beat(), 45000);
    return () => window.clearInterval(timer);
  }, [attendanceEnabled, token, authorName]);

  const vote = async (candidateId: number) => {
    setError('');
    setNotice('');
    try {
      const data = await api.postWithHeaders(`/api/public/${token}/votes`, { candidate_speaker_id: candidateId }, headers);
      setVotes(data.results);
      setNotice(t('public.voted'));
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const ask = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!questionText.trim()) return;
    setSending(true);
    setError('');
    try {
      await api.postWithHeaders(`/api/public/${token}/questions`, { author_name: authorName, text: questionText }, headers);
      setQuestionText('');
      setNotice(t('public.questionSent'));
      await loadQuestions();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setSending(false);
    }
  };

  const closeConnection = () => {
    pcRef.current?.close();
    pcRef.current = null;
    candidatesRef.current = [];
    sessionRef.current = 0;
    lastSignalRef.current = 0;
    if (videoRef.current) videoRef.current.srcObject = null;
    setShareSession(null);
    setShareState('idle');
  };

  const connectToShare = useCallback(
    async (session: any) => {
      if (!session || pcRef.current) return;
      setShareState('connecting');
      try {
        const pc = new RTCPeerConnection(RTC_CONFIG);
        pcRef.current = pc;
        sessionRef.current = session.session_id;
        lastSignalRef.current = 0;

        pc.ontrack = (event) => {
          if (videoRef.current && event.streams[0]) {
            videoRef.current.srcObject = event.streams[0];
            void videoRef.current.play().catch(() => undefined);
            setShareState('connected');
          }
        };
        pc.onconnectionstatechange = () => {
          if (pc.connectionState === 'failed') {
            setShareState('failed');
          }
        };
        pc.onicecandidate = (event) => {
          if (event.candidate) {
            void api
              .postWithHeaders(
                `/api/public/${token}/screen-share/signals`,
                {
                  session_id: sessionRef.current,
                  signal_type: 'ice',
                  payload: { candidate: event.candidate.toJSON() },
                },
                headers,
              )
              .catch(() => undefined);
          }
        };

        await api.postWithHeaders(
          `/api/public/${token}/screen-share/signals`,
          { session_id: sessionRef.current, signal_type: 'hello', payload: {} },
          headers,
        );
      } catch {
        setShareState('failed');
      }
    },
    [token],
  );

  const handleSignal = useCallback(async (signal: any) => {
    const pc = pcRef.current;
    if (!pc) return;
    try {
      if (signal.signal_type === 'offer' && signal.payload?.sdp) {
        await pc.setRemoteDescription({ type: 'offer', sdp: signal.payload.sdp });
        const answer = await pc.createAnswer();
        await pc.setLocalDescription(answer);
        await api.postWithHeaders(
          `/api/public/${token}/screen-share/signals`,
          {
            session_id: sessionRef.current,
            signal_type: 'answer',
            payload: { sdp: pc.localDescription?.sdp, type: 'answer' },
          },
          headers,
        );
        for (const candidate of candidatesRef.current) {
          await pc.addIceCandidate(candidate).catch(() => undefined);
        }
        candidatesRef.current = [];
      } else if (signal.signal_type === 'ice' && signal.payload?.candidate) {
        if (pc.remoteDescription) {
          await pc.addIceCandidate(signal.payload.candidate).catch(() => undefined);
        } else {
          candidatesRef.current.push(signal.payload.candidate);
        }
      } else if (signal.signal_type === 'bye') {
        closeConnection();
      }
    } catch {
      /* ignore malformed signals */
    }
  }, [token]);

  // کشف نشست فعال + Polling سیگنال‌ها
  useEffect(() => {
    if (!screenShareEnabled) return;
    let stopped = false;

    const discover = async () => {
      try {
        const data = await api.get(`/api/public/${token}/screen-share`, headers);
        if (stopped) return;
        setShareSession(data.session);
        if (data.session && data.session.session_id !== sessionRef.current) {
          compactReset();
          await connectToShare(data.session);
        }
        if (!data.session && sessionRef.current) {
          closeConnection();
        }
      } catch {
        /* ignore */
      }
    };

    const compactReset = () => {
      pcRef.current?.close();
      pcRef.current = null;
      sessionRef.current = 0;
      lastSignalRef.current = 0;
      candidatesRef.current = [];
    };

    const pollSignals = async () => {
      if (!sessionRef.current) return;
      try {
        const data = await api.get(
          `/api/public/${token}/screen-share/signals?session_id=${sessionRef.current}&after_id=${lastSignalRef.current}`,
          headers,
        );
        for (const signal of data.signals || []) {
          lastSignalRef.current = Math.max(lastSignalRef.current, signal.id);
          await handleSignal(signal);
        }
      } catch {
        /* transient */
      }
    };

    void discover();
    const discoverTimer = window.setInterval(() => void discover(), 4000);
    const signalTimer = window.setInterval(() => void pollSignals(), 1300);

    return () => {
      stopped = true;
      window.clearInterval(discoverTimer);
      window.clearInterval(signalTimer);
      closeConnection();
    };
  }, [screenShareEnabled, token, connectToShare, handleSignal]);

  if (!voting && !questionsEnabled && !screenShareEnabled) return null;

  const card = 'bg-slate-900/80 border border-slate-800 rounded-3xl p-5 space-y-3';

  return (
    <section className="w-full space-y-4" dir="inherit">
      {notice && <p role="status" className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs font-bold text-emerald-300">{notice}</p>}
      {error && <p role="alert" className="rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs font-bold text-red-300">{error}</p>}

      {screenShareEnabled && (
        <div className={card}>
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-bold text-white">🖥 {t('public.screenShare')}</h3>
            <span className="text-[11px] font-bold text-slate-400">
              {shareSession?.active ? t('detail.screenShare.active') : t('public.screenShare.waiting')}
            </span>
          </div>
          {shareSession?.active ? (
            <div className="rounded-2xl overflow-hidden bg-black border border-slate-800 aspect-video">
              <video ref={videoRef} autoPlay playsInline muted={false} className="w-full h-full object-contain" />
            </div>
          ) : (
            <p className="text-xs text-slate-500">{t('public.screenShare.waiting')}</p>
          )}
          {shareState === 'connecting' && <p className="text-xs text-amber-300">{t('public.screenShare.connecting')}</p>}
          {shareState === 'failed' && <p className="text-xs text-red-300">{t('public.screenShare.failed')}</p>}
        </div>
      )}

      {voting && (
        <div className={card}>
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-bold text-white">🗳 {t('detail.votes')}</h3>
            <span className="text-[11px] font-bold text-slate-400">{t('detail.votes.total')}: {votes?.total_votes ?? 0}</span>
          </div>
          <div className="space-y-2">
            {(votes?.candidates || []).map((candidate) => {
              const percent = votes && votes.total_votes > 0 ? Math.round((candidate.votes / votes.total_votes) * 100) : 0;
              const voted = votes?.my_vote === candidate.speaker_id;
              return (
                <button
                  key={candidate.speaker_id}
                  type="button"
                  onClick={() => void vote(candidate.speaker_id)}
                  disabled={Boolean(votes?.my_vote)}
                  className={`w-full text-start rounded-2xl border p-3 transition-colors ${
                    voted ? 'border-blue-500 bg-blue-500/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-600'
                  } disabled:cursor-default`}
                >
                  <div className="flex items-center justify-between text-xs font-bold text-slate-200">
                    <span>{candidate.name || '—'} {candidate.team ? `· ${candidate.team}` : ''}</span>
                    <span>{candidate.votes} ({percent}%)</span>
                  </div>
                  <div className="mt-2 h-1.5 rounded-full bg-slate-800 overflow-hidden">
                    <div className="h-full bg-blue-500" style={{ width: `${percent}%` }} />
                  </div>
                </button>
              );
            })}
          </div>
        </div>
      )}

      {questionsEnabled && (
        <div className={card}>
          <h3 className="text-sm font-bold text-white">❓ {t('public.questions')}</h3>
          <form onSubmit={ask} className="space-y-2">
            <input
              value={authorName}
              onChange={(e) => setAuthorName(e.target.value)}
              placeholder={t('public.yourName')}
              maxLength={120}
              className="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-sm text-white outline-none focus:border-blue-500"
            />
            <textarea
              value={questionText}
              onChange={(e) => setQuestionText(e.target.value)}
              placeholder={t('public.questionText')}
              rows={2}
              maxLength={2000}
              className="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-sm text-white outline-none focus:border-blue-500"
            />
            <button type="submit" disabled={sending || !questionText.trim()} className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold disabled:opacity-50">
              {t('public.askQuestion')}
            </button>
          </form>
          {questions.length > 0 && (
            <div className="max-h-48 overflow-y-auto space-y-2 pt-2 border-t border-slate-800">
              {questions.slice(0, 20).map((q) => (
                <div key={q.id} className="text-xs text-slate-300">
                  <span className="font-bold text-slate-100">{q.author_name || t('public.yourName')}:</span> {q.text}
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {attendanceEnabled && (
        <div className={card}>
          <h3 className="text-sm font-bold text-white">✅ {t('detail.attendance')}</h3>
          <p className="text-xs text-slate-400">{t('public.attendance')}</p>
        </div>
      )}
    </section>
  );
};
