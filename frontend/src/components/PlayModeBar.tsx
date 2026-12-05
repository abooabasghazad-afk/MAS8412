import React, { useEffect, useRef, useState } from 'react';
import { TimerState } from '../types';
import { useI18n, modeLabel } from '../i18n';
import { formatMs } from '../utils/formatters';
import { useScreenShareBroadcaster } from '../utils/useScreenShareBroadcaster';
import { api } from '../api/client';

interface Props {
  roomId: number;
  state: TimerState | null;
}

/** نوار حالت اتاق در صفحهٔ پخش: تایمر پاسخ (مناظره)، اشتراک صفحه، بحث آزاد. */
export const PlayModeBar: React.FC<Props> = ({ roomId, state }) => {
  const { t } = useI18n();
  const config = state?.mode_config || {};
  const mode = state?.room_mode || 'custom';
  const timerEnabled = config.timer_enabled !== false;
  const rebuttalSeconds = Number(config.rebuttal_seconds ?? 0);

  const [rebuttalLeft, setRebuttalLeft] = useState(0);
  const [rebuttalRunning, setRebuttalRunning] = useState(false);
  const [shareState, setShareState] = useState<any>(null);
  const intervalRef = useRef<number | null>(null);

  const broadcaster = useScreenShareBroadcaster({
    baseUrl: '',
    fetchSignalsUrl: `/api/rooms/${roomId}/screen-share/signals`,
    sendSignalUrl: `/api/rooms/${roomId}/screen-share/signals`,
    startUrl: `/api/rooms/${roomId}/screen-share/start`,
    stopUrl: `/api/rooms/${roomId}/screen-share/stop`,
  });

  useEffect(() => {
    if (!rebuttalRunning) {
      if (intervalRef.current) window.clearInterval(intervalRef.current);
      return;
    }
    intervalRef.current = window.setInterval(() => {
      setRebuttalLeft((prev) => {
        if (prev <= 1) {
          setRebuttalRunning(false);
          return 0;
        }
        return prev - 1;
      });
    }, 1000);
    return () => {
      if (intervalRef.current) window.clearInterval(intervalRef.current);
    };
  }, [rebuttalRunning]);

  useEffect(() => {
    if (state?.screen_share_enabled) {
      void api.get(`/api/rooms/${roomId}/screen-share`).then((data) => setShareState(data.session)).catch(() => undefined);
    }
  }, [roomId, state?.screen_share_enabled]);

  if (!state) return null;

  return (
    <div className="w-full max-w-5xl mx-auto px-4">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-100 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 py-3">
        <div className="flex items-center gap-2">
          <span className="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 text-xs font-bold">
            {modeLabel(mode)}
          </span>
          {!timerEnabled && (
            <span className="text-xs font-bold text-emerald-700 dark:text-emerald-400">
              🕊 {t('mode.brainstorming.desc')}
            </span>
          )}
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {Boolean(config.rebuttal_enabled) && rebuttalSeconds > 0 && (
            <div className="flex items-center gap-2">
              {rebuttalRunning || rebuttalLeft > 0 ? (
                <>
                  <span className="font-mono text-sm font-black text-amber-700 dark:text-amber-400">{formatMs(rebuttalLeft * 1000)}</span>
                  <button
                    type="button"
                    onClick={() => { setRebuttalRunning(false); setRebuttalLeft(0); }}
                    className="px-3 py-1.5 rounded-xl bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 text-xs font-bold"
                  >
                    {t('detail.rebuttal.stop')}
                  </button>
                </>
              ) : (
                <button
                  type="button"
                  onClick={() => { setRebuttalLeft(rebuttalSeconds); setRebuttalRunning(true); }}
                  className="px-3 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold"
                >
                  ⏱ {t('detail.rebuttal.start')}
                </button>
              )}
            </div>
          )}

          {state.screen_share_enabled && (
            broadcaster.active ? (
              <button
                type="button"
                onClick={() => void broadcaster.stop()}
                className="px-3 py-1.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-bold"
              >
                ⏹ {t('detail.screenShare.stop')} ({broadcaster.viewerCount})
              </button>
            ) : (
              <button
                type="button"
                onClick={() => void broadcaster.start()}
                disabled={broadcaster.starting}
                className="px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold disabled:opacity-50"
              >
                🖥 {t('detail.screenShare.start')}
              </button>
            )
          )}

          {shareState?.active && !broadcaster.active && (
            <span className="text-xs font-bold text-emerald-700 dark:text-emerald-400">
              {t('detail.screenShare.active')}: {shareState.sharer_name}
            </span>
          )}
        </div>
      </div>

      {broadcaster.error && (
        <p className="mt-2 text-xs font-bold text-red-600 dark:text-red-400">{t('detail.screenShare.unsupported')}</p>
      )}
    </div>
  );
};
