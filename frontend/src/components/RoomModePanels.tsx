import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../api/client';
import { useI18n, modeLabel } from '../i18n';
import { RoomDetail, VoteResults, RoomQuestion, AttendanceSummary } from '../types';
import { useScreenShareBroadcaster } from '../utils/useScreenShareBroadcaster';
import { formatMs } from '../utils/formatters';

interface Props {
  room: RoomDetail;
  onRefresh: () => Promise<void> | void;
}

/** پنل‌های حالت اتاق: رأی‌گیری، پرسش‌وپاسخ، حضور و اشتراک صفحه. */
export const RoomModePanels: React.FC<Props> = ({ room, onRefresh }) => {
  const { t } = useI18n();
  const [votes, setVotes] = useState<VoteResults | null>(null);
  const [questions, setQuestions] = useState<RoomQuestion[]>([]);
  const [attendance, setAttendance] = useState<AttendanceSummary | null>(null);
  const [busy, setBusy] = useState(false);

  const config = room.mode_config || {};
  const voting = Boolean(config.voting_enabled);
  const questionsEnabled = Boolean(config.questions_enabled);
  const attendanceEnabled = Boolean(config.attendance_enabled);
  const screenShare = Boolean(room.screen_share_enabled);

  const broadcaster = useScreenShareBroadcaster({
    baseUrl: '',
    fetchSignalsUrl: `/api/rooms/${room.id}/screen-share/signals`,
    sendSignalUrl: `/api/rooms/${room.id}/screen-share/signals`,
    startUrl: `/api/rooms/${room.id}/screen-share/start`,
    stopUrl: `/api/rooms/${room.id}/screen-share/stop`,
  });

  const loadVotes = useCallback(async () => {
    if (!voting) return;
    try {
      const data = await api.get(`/api/rooms/${room.id}/votes`);
      setVotes(data.results);
    } catch {
      /* ignore */
    }
  }, [room.id, voting]);

  const loadQuestions = useCallback(async () => {
    if (!questionsEnabled) return;
    try {
      const data = await api.get(`/api/rooms/${room.id}/questions`);
      setQuestions(data.questions || []);
    } catch {
      /* ignore */
    }
  }, [room.id, questionsEnabled]);

  const loadAttendance = useCallback(async () => {
    if (!attendanceEnabled) return;
    try {
      const data = await api.get(`/api/rooms/${room.id}/attendance`);
      setAttendance(data.attendance);
    } catch {
      /* ignore */
    }
  }, [room.id, attendanceEnabled]);

  useEffect(() => {
    void loadVotes();
    const timer = window.setInterval(() => void loadVotes(), 6000);
    return () => window.clearInterval(timer);
  }, [loadVotes]);

  useEffect(() => {
    void loadQuestions();
    const timer = window.setInterval(() => void loadQuestions(), 8000);
    return () => window.clearInterval(timer);
  }, [loadQuestions]);

  useEffect(() => {
    void loadAttendance();
    const timer = window.setInterval(() => void loadAttendance(), 12000);
    return () => window.clearInterval(timer);
  }, [loadAttendance]);

  const resetVotes = async () => {
    setBusy(true);
    try {
      await api.post(`/api/rooms/${room.id}/votes/reset`);
      await loadVotes();
    } finally {
      setBusy(false);
    }
  };

  const setQuestionStatus = async (questionId: number, status: string) => {
    try {
      await api.post(`/api/rooms/${room.id}/questions/${questionId}/status`, { status });
      await loadQuestions();
    } catch {
      /* ignore */
    }
  };

  const deleteQuestion = async (questionId: number) => {
    try {
      await api.delete(`/api/rooms/${room.id}/questions/${questionId}`);
      await loadQuestions();
    } catch {
      /* ignore */
    }
  };

  const configChips = [
    { on: config.timer_enabled !== false, label: t('detail.timer') },
    { on: Boolean(config.rebuttal_enabled), label: t('detail.rebuttal') },
    { on: voting, label: t('detail.votes') },
    { on: questionsEnabled, label: t('detail.questions') },
    { on: attendanceEnabled, label: t('detail.attendance') },
    { on: screenShare, label: t('detail.screenShare') },
  ];

  const card = 'bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-4 transition-colors';

  return (
    <div className="space-y-6">
      <div className="bg-gradient-to-l from-indigo-50 to-white dark:from-indigo-950/40 dark:to-slate-900 p-5 rounded-3xl border border-indigo-100 dark:border-indigo-900 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="w-10 h-10 rounded-2xl bg-indigo-600 text-white flex items-center justify-center text-lg">🎛</span>
          <div>
            <p className="text-xs font-bold text-indigo-700 dark:text-indigo-300">{t('detail.mode')}</p>
            <h3 className="text-lg font-black text-gray-900 dark:text-white">
              {room.room_mode === 'custom' && room.custom_mode_label ? room.custom_mode_label : modeLabel(room.room_mode)}
            </h3>
          </div>
        </div>
        <div className="flex flex-wrap gap-1.5">
          {configChips.filter((c) => c.on).map((c) => (
            <span key={c.label} className="px-2.5 py-1 rounded-lg bg-white/80 dark:bg-slate-800 text-[11px] font-bold text-indigo-700 dark:text-indigo-300 border border-indigo-100 dark:border-indigo-900">
              {c.label}
            </span>
          ))}
        </div>
      </div>

      {voting && (
        <div className={card}>
          <div className="flex items-center justify-between border-b border-gray-100 dark:border-slate-800 pb-3">
            <h3 className="font-bold text-gray-900 dark:text-white">{t('detail.votes')}</h3>
            <div className="flex items-center gap-2">
              <span className="text-xs font-bold text-gray-500 dark:text-slate-400">
                {t('detail.votes.total')}: {votes?.total_votes ?? 0}
              </span>
              <button type="button" onClick={() => void resetVotes()} disabled={busy} className="text-xs font-bold text-amber-700 dark:text-amber-400 hover:underline disabled:opacity-50">
                {t('detail.votes.reset')}
              </button>
            </div>
          </div>
          <div className="space-y-2">
            {(votes?.candidates || []).length === 0 ? (
              <p className="text-xs text-gray-500 dark:text-slate-400">{t('speaker.empty')}</p>
            ) : (
              votes?.candidates.map((candidate) => {
                const percent = votes.total_votes > 0 ? Math.round((candidate.votes / votes.total_votes) * 100) : 0;
                return (
                  <div key={candidate.speaker_id} className="space-y-1">
                    <div className="flex items-center justify-between text-xs font-bold text-gray-700 dark:text-slate-200">
                      <span>{candidate.name || '—'} {candidate.team ? `· ${candidate.team}` : ''}</span>
                      <span>{candidate.votes} ({percent}%)</span>
                    </div>
                    <div className="h-2 rounded-full bg-gray-100 dark:bg-slate-800 overflow-hidden">
                      <div className="h-full bg-blue-600" style={{ width: `${percent}%` }} />
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      )}

      {questionsEnabled && (
        <div className={card}>
          <h3 className="font-bold text-gray-900 dark:text-white border-b border-gray-100 dark:border-slate-800 pb-3">{t('detail.questions')}</h3>
          {questions.length === 0 ? (
            <p className="text-xs text-gray-500 dark:text-slate-400">{t('detail.questions.empty')}</p>
          ) : (
            <div className="space-y-2 max-h-72 overflow-y-auto">
              {questions.map((q) => (
                <div key={q.id} className="p-3 rounded-2xl bg-gray-50 dark:bg-slate-800/60 border border-gray-100 dark:border-slate-800">
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <p className="text-xs font-bold text-gray-500 dark:text-slate-400">{q.author_name || t('public.yourName')}</p>
                      <p className="text-sm text-gray-800 dark:text-slate-100 whitespace-pre-wrap">{q.text}</p>
                    </div>
                    <span className={`px-2 py-0.5 rounded-lg text-[11px] font-bold ${
                      q.status === 'answered'
                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'
                        : q.status === 'closed'
                        ? 'bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-slate-300'
                        : 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300'
                    }`}>
                      {t(`detail.questions.${q.status === 'answered' ? 'answer' : q.status === 'closed' ? 'closed' : 'pending'}`)}
                    </span>
                  </div>
                  <div className="flex items-center gap-3 mt-2 text-[11px] font-bold">
                    <button type="button" onClick={() => void setQuestionStatus(q.id, 'answered')} className="text-emerald-600 dark:text-emerald-400 hover:underline">
                      {t('detail.questions.answer')}
                    </button>
                    <button type="button" onClick={() => void setQuestionStatus(q.id, 'closed')} className="text-gray-500 dark:text-slate-400 hover:underline">
                      {t('detail.questions.closed')}
                    </button>
                    <button type="button" onClick={() => void deleteQuestion(q.id)} className="text-red-500 hover:underline">
                      {t('common.delete')}
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {attendanceEnabled && (
        <div className={card}>
          <h3 className="font-bold text-gray-900 dark:text-white border-b border-gray-100 dark:border-slate-800 pb-3">{t('detail.attendance')}</h3>
          <div className="grid grid-cols-2 gap-3">
            <div className="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-100 dark:border-emerald-900">
              <p className="text-xs font-bold text-emerald-700 dark:text-emerald-300">{t('detail.attendance.active')}</p>
              <p className="text-2xl font-black text-emerald-800 dark:text-emerald-200">{attendance?.active_count ?? 0}</p>
            </div>
            <div className="p-4 rounded-2xl bg-gray-50 dark:bg-slate-800/60 border border-gray-100 dark:border-slate-800">
              <p className="text-xs font-bold text-gray-600 dark:text-slate-300">{t('detail.attendance.total')}</p>
              <p className="text-2xl font-black text-gray-800 dark:text-slate-100">{attendance?.total_count ?? 0}</p>
            </div>
          </div>
          {(attendance?.attendees || []).length > 0 && (
            <div className="max-h-40 overflow-y-auto divide-y divide-gray-100 dark:divide-slate-800">
              {attendance?.attendees.slice(0, 50).map((a) => (
                <div key={a.viewer_key} className="flex items-center justify-between py-1.5 text-xs">
                  <span className="font-bold text-gray-700 dark:text-slate-200 truncate max-w-[14rem]">{a.display_name || a.viewer_key.slice(-6)}</span>
                  <span className={a.active ? 'text-emerald-600 dark:text-emerald-400 font-bold' : 'text-gray-400 dark:text-slate-500'}>
                     {a.active ? '●' : '○'}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {screenShare && (
        <div className={card}>
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 dark:border-slate-800 pb-3">
            <div>
              <h3 className="font-bold text-gray-900 dark:text-white">{t('detail.screenShare')}</h3>
              <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                {broadcaster.active ? `${t('detail.screenShare.active')} · ${broadcaster.viewerCount} 👁` : t('detail.screenShare.inactive')}
              </p>
            </div>
            {broadcaster.active ? (
              <button type="button" onClick={() => void broadcaster.stop()} className="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-bold">
                {t('detail.screenShare.stop')}
              </button>
            ) : (
              <button
                type="button"
                onClick={() => void broadcaster.start()}
                disabled={broadcaster.starting}
                className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold disabled:opacity-50"
              >
                {broadcaster.starting ? t('common.loading') : t('detail.screenShare.start')}
              </button>
            )}
          </div>
          {broadcaster.error && <p className="text-xs font-bold text-red-600 dark:text-red-400">{t('detail.screenShare.unsupported')}</p>}
          <p className="text-xs text-gray-500 dark:text-slate-400 leading-6">{t('public.screenShare.waiting')}</p>
        </div>
      )}

      {config.rebuttal_enabled && (
        <div className={card}>
          <div className="flex items-center justify-between">
            <div>
              <h3 className="font-bold text-gray-900 dark:text-white">{t('detail.rebuttal')}</h3>
              <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">{formatMs((Number(config.rebuttal_seconds) || 0) * 1000)}</p>
            </div>
            <button type="button" onClick={() => void onRefresh()} className="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-600 dark:text-slate-300">
              {t('common.refresh')}
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
