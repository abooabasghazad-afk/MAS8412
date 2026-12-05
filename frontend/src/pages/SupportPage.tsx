import React, { useEffect, useState } from 'react';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { usePreferences } from '../i18n/preferences';

type Message = { id: number; sender_id: number; body: string; created_at_ms: number };
type Conversation = { id: number; username: string; account_name: string };

export const SupportPage: React.FC = () => {
  const { user } = useAuth();
  const { t, preferences } = usePreferences();
  const isAdmin = user?.role === 'admin';
  const [conversations, setConversations] = useState<Conversation[]>([]);
  const [selected, setSelected] = useState<number | null>(null);
  const [messages, setMessages] = useState<Message[]>([]);
  const [body, setBody] = useState('');
  const [error, setError] = useState('');
  const [sending, setSending] = useState(false);
  const endpoint = isAdmin ? (selected === null ? '' : `/api/admin/support/${selected}`) : '/api/support/messages';

  useEffect(() => {
    if (!isAdmin) return;
    const load = () => api.get('/api/admin/support').then((data) => setConversations(data.users)).catch((err) => setError(err.message));
    void load();
    const timer = window.setInterval(load, 15000);
    return () => window.clearInterval(timer);
  }, [isAdmin]);

  useEffect(() => {
    setMessages([]);
    if (!endpoint) return;
    let active = true;
    const load = () => api.get(endpoint).then((data) => { if (active) setMessages(data.messages); }).catch((err) => { if (active) setError(err.message); });
    void load();
    const timer = window.setInterval(load, 5000);
    return () => { active = false; window.clearInterval(timer); };
  }, [endpoint]);

  const send = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!endpoint || !body.trim() || sending) return;
    setSending(true);
    setError('');
    try {
      await api.post(endpoint, { body });
      setBody('');
      const data = await api.get(endpoint);
      setMessages(data.messages);
    } catch (err: any) { setError(err.message); }
    finally { setSending(false); }
  };

  return <div className="max-w-3xl mx-auto px-4 py-8 space-y-6">
    <h1 className="text-2xl font-black text-gray-900 dark:text-white">{t('supportTitle')}</h1>
    <div className="bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-4">
      {isAdmin && <label className="block text-sm font-bold text-gray-700 dark:text-slate-300">{t('conversation')}
        <select value={selected ?? ''} onChange={(e) => setSelected(e.target.value ? Number(e.target.value) : null)} className="block mt-2 w-full p-3 rounded-xl bg-gray-50 dark:bg-slate-800 dark:text-white border border-gray-200 dark:border-slate-700">
          <option value="">{t('selectUser')}</option>
          {conversations.map((c) => <option key={c.id} value={c.id}>{c.account_name || c.username} ({c.username})</option>)}
        </select>
      </label>}
      {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
      {endpoint && <>
        <div className="h-80 overflow-y-auto space-y-3 p-3 rounded-xl bg-gray-50 dark:bg-slate-800" aria-live="polite">
          {messages.length === 0 && <p className="text-sm text-gray-500">{t('noMessages')}</p>}
          {messages.map((message) => <div key={message.id} className="p-3 rounded-xl bg-white dark:bg-slate-900 text-sm text-gray-900 dark:text-white">
            <div className="text-xs text-blue-600 dark:text-blue-400 font-bold mb-1">{message.sender_id === (isAdmin ? selected : user?.id) ? t('user') : t('support')}</div>
            <p className="whitespace-pre-wrap break-words">{message.body}</p>
            <time className="block text-xs text-gray-400 mt-2">{new Date(message.created_at_ms).toLocaleString(preferences.language === 'en' ? 'en-US' : preferences.language === 'ar' ? 'ar' : 'fa-IR')}</time>
          </div>)}
        </div>
        <form onSubmit={send} className="space-y-3">
          <label htmlFor="support-message" className="sr-only">{t('message')}</label>
          <textarea id="support-message" required maxLength={4000} rows={3} value={body} onChange={(e) => setBody(e.target.value)} className="w-full p-3 rounded-xl bg-gray-50 dark:bg-slate-800 dark:text-white border border-gray-200 dark:border-slate-700" placeholder={t('writeMessage')} />
          <button disabled={sending || !body.trim()} className="px-5 py-2 bg-blue-600 text-white rounded-xl font-bold disabled:opacity-50">{t('send')}</button>
        </form>
      </>}
    </div>
  </div>;
};
