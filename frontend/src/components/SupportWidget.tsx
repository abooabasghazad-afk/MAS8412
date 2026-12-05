import React, { useEffect, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { api } from '../api/client';
import { useI18n } from '../i18n';
import { SupportTicket } from '../types';
import { Modal } from './Modal';
import { formatDate } from '../utils/formatters';

/** دکمهٔ شناور پشتیبانی + سامانهٔ تیکت. در همهٔ صفحات نمایش داده می‌شود. */
export const SupportWidget: React.FC = () => {
  const { user } = useAuth();
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [enabled, setEnabled] = useState(true);
  const [tickets, setTickets] = useState<SupportTicket[]>([]);
  const [active, setActive] = useState<SupportTicket | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [creating, setCreating] = useState(false);
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [reply, setReply] = useState('');

  const load = async () => {
    setLoading(true);
    setError('');
    try {
      const data = await api.get('/api/support');
      setEnabled(Boolean(data.enabled));
      setTickets(data.tickets || []);
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (open && user) void load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, user?.id]);

  if (!user) return null;

  const openTicket = async (id: number) => {
    setLoading(true);
    try {
      const data = await api.get(`/api/support/${id}`);
      setActive(data.ticket);
      setCreating(false);
      setNotice('');
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  const createTicket = async () => {
    if (!message.trim()) return;
    setLoading(true);
    setError('');
    try {
      const data = await api.post('/api/support', { subject, message });
      setNotice(t('support.sent'));
      setSubject('');
      setMessage('');
      setCreating(false);
      setActive(data.ticket);
      await load();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  const sendReply = async () => {
    if (!active || !reply.trim()) return;
    setLoading(true);
    setError('');
    try {
      const data = await api.post(`/api/support/${active.id}/reply`, { message: reply });
      setActive(data.ticket);
      setReply('');
      setNotice(t('support.replySent'));
      await load();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  const closeTicket = async () => {
    if (!active) return;
    setLoading(true);
    try {
      const data = await api.post(`/api/support/${active.id}/close`);
      setActive(data.ticket);
      await load();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  const statusBadge = (status: string) => {
    const map: Record<string, string> = {
      open: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800',
      answered: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800',
      closed: 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    };
    return (
      <span className={`px-2 py-0.5 rounded-lg border text-[11px] font-bold ${map[status] || map.open}`}>
        {t(`support.status.${status}`)}
      </span>
    );
  };

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="fixed bottom-5 end-5 z-40 flex items-center gap-2 rounded-full bg-blue-600 hover:bg-blue-700 text-white px-4 py-3 font-bold text-sm shadow-xl shadow-blue-600/30 transition-transform hover:-translate-y-0.5"
        aria-label={t('support.button')}
      >
        <span aria-hidden>🎧</span>
        <span className="hidden sm:inline">{t('support.button')}</span>
      </button>

      <Modal isOpen={open} onClose={() => setOpen(false)} title={t('support.title')} maxWidth="max-w-2xl">
        {!enabled ? (
          <p className="text-sm text-gray-600 dark:text-slate-300">{t('support.disabled')}</p>
        ) : (
          <div className="space-y-4">
            {error && (
              <div className="p-3 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-sm">
                {error}
              </div>
            )}
            {notice && (
              <div className="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-sm">
                {notice}
              </div>
            )}

            {active ? (
              <div className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <h4 className="font-black text-gray-900 dark:text-white">{active.subject}</h4>
                    <p className="text-xs text-gray-500 dark:text-slate-400">
                      {formatDate(active.created_at_ms, user.calendar, user.timezone)}
                    </p>
                  </div>
                  <div className="flex items-center gap-2">
                    {statusBadge(active.status)}
                    {active.status !== 'closed' && (
                      <button type="button" onClick={() => void closeTicket()} disabled={loading} className="text-xs font-bold text-red-600 dark:text-red-400 hover:underline disabled:opacity-50">
                        {t('support.close')}
                      </button>
                    )}
                  </div>
                </div>

                <div className="max-h-72 overflow-y-auto space-y-2 p-1">
                  {(active.messages || []).map((m) => (
                    <div
                      key={m.id}
                      className={`rounded-2xl p-3 text-sm border ${
                        m.sender_role === 'admin'
                          ? 'bg-blue-50 dark:bg-blue-950/30 border-blue-100 dark:border-blue-900'
                          : 'bg-gray-50 dark:bg-slate-800 border-gray-100 dark:border-slate-700'
                      }`}
                    >
                      <div className="flex items-center justify-between text-[11px] font-bold text-gray-500 dark:text-slate-400 mb-1">
                        <span>{m.sender_role === 'admin' ? t('support.admin') : t('support.you')}</span>
                        <span>{formatDate(m.created_at_ms, user.calendar, user.timezone)}</span>
                      </div>
                      <p className="whitespace-pre-wrap text-gray-800 dark:text-slate-100">{m.message}</p>
                    </div>
                  ))}
                </div>

                {active.status !== 'closed' && (
                  <div className="flex items-end gap-2">
                    <textarea
                      value={reply}
                      onChange={(e) => setReply(e.target.value)}
                      rows={2}
                      className="flex-1 px-3 py-2 rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800 text-sm text-gray-900 dark:text-white outline-none focus:border-blue-600"
                      placeholder={t('support.replyPlaceholder')}
                    />
                    <button type="button" onClick={() => void sendReply()} disabled={loading || !reply.trim()} className="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold disabled:opacity-50">
                      {t('support.send')}
                    </button>
                  </div>
                )}

                <button type="button" onClick={() => { setActive(null); setNotice(''); }} className="text-xs font-bold text-gray-500 dark:text-slate-400 hover:underline">
                  {t('common.back')}
                </button>
              </div>
            ) : creating ? (
              <div className="space-y-3">
                <div>
                  <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1.5">{t('support.subject')}</label>
                  <input
                    value={subject}
                    onChange={(e) => setSubject(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800 text-sm text-gray-900 dark:text-white outline-none focus:border-blue-600"
                    maxLength={200}
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1.5">{t('support.message')}</label>
                  <textarea
                    value={message}
                    onChange={(e) => setMessage(e.target.value)}
                    rows={5}
                    className="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800 text-sm text-gray-900 dark:text-white outline-none focus:border-blue-600"
                    maxLength={5000}
                  />
                </div>
                <div className="flex justify-end gap-2">
                  <button type="button" onClick={() => setCreating(false)} className="px-4 py-2 rounded-xl border border-gray-300 dark:border-slate-700 text-sm font-bold text-gray-700 dark:text-slate-300">
                    {t('common.cancel')}
                  </button>
                  <button type="button" onClick={() => void createTicket()} disabled={loading || !message.trim()} className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold disabled:opacity-50">
                    {t('support.send')}
                  </button>
                </div>
              </div>
            ) : (
              <div className="space-y-3">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-gray-500 dark:text-slate-400">
                    {loading ? t('common.loading') : `${tickets.length}`}
                  </span>
                  <button type="button" onClick={() => setCreating(true)} className="px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                    + {t('support.new')}
                  </button>
                </div>
                {tickets.length === 0 ? (
                  <p className="text-sm text-gray-500 dark:text-slate-400 text-center py-6">{t('support.empty')}</p>
                ) : (
                  <div className="divide-y divide-gray-100 dark:divide-slate-800 max-h-80 overflow-y-auto">
                    {tickets.map((ticket) => (
                      <button
                        key={ticket.id}
                        type="button"
                        onClick={() => void openTicket(ticket.id)}
                        className="w-full text-start py-3 flex items-center justify-between gap-3 hover:bg-gray-50 dark:hover:bg-slate-800/60 px-1 rounded-lg transition-colors"
                      >
                        <div className="min-w-0">
                          <p className="font-bold text-sm text-gray-900 dark:text-white truncate">{ticket.subject}</p>
                          <p className="text-[11px] text-gray-500 dark:text-slate-400">
                            {formatDate(ticket.last_message_at_ms, user.calendar, user.timezone)}
                          </p>
                        </div>
                        {statusBadge(ticket.status)}
                      </button>
                    ))}
                  </div>
                )}
              </div>
            )}
          </div>
        )}
      </Modal>
    </>
  );
};
