import React, { useEffect, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { useTheme } from '../context/ThemeContext';
import { api } from '../api/client';
import { useI18n, LANGUAGES, Lang, MODE_LABEL_KEY } from '../i18n';
import { RoomMode } from '../types';

const MODES: RoomMode[] = ['debate', 'election', 'presentation', 'class', 'brainstorming', 'custom'];

/** تنظیمات حرفه‌ای کاربر — همگی در پروفایل (DB) ذخیره می‌شوند. */
export const SettingsPage: React.FC = () => {
  const { user, updateUser } = useAuth();
  const { preference, setTheme } = useTheme();
  const { t, lang, setLang } = useI18n();

  const [notifications, setNotifications] = useState(user?.notifications_enabled ?? true);
  const [capacity, setCapacity] = useState(String(user?.room_defaults?.capacity ?? 10));
  const [duration, setDuration] = useState(String(user?.room_defaults?.global_seconds ?? 300));
  const [roomMode, setRoomMode] = useState<RoomMode>(user?.room_defaults?.room_mode ?? 'custom');
  const [defaultPublic, setDefaultPublic] = useState(Boolean(user?.room_defaults?.public_enabled));
  const [defaultRecording, setDefaultRecording] = useState(Boolean(user?.room_defaults?.recording_enabled));
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [passwordMsg, setPasswordMsg] = useState('');
  const [passwordErr, setPasswordErr] = useState('');
  const [changing, setChanging] = useState(false);

  useEffect(() => {
    if (!user) return;
    setNotifications(user.notifications_enabled ?? true);
    setCapacity(String(user.room_defaults?.capacity ?? 10));
    setDuration(String(user.room_defaults?.global_seconds ?? 300));
    setRoomMode((user.room_defaults?.room_mode as RoomMode) || 'custom');
    setDefaultPublic(Boolean(user.room_defaults?.public_enabled));
    setDefaultRecording(Boolean(user.room_defaults?.recording_enabled));
  }, [user?.id]);

  if (!user) return null;

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setMessage('');
    setError('');
    const payload = {
      preferred_language: lang,
      theme: preference,
      notifications_enabled: notifications,
      room_defaults: {
        capacity: parseInt(capacity, 10) || 10,
        global_seconds: parseInt(duration, 10) || 300,
        room_mode: roomMode,
        public_enabled: defaultPublic,
        recording_enabled: defaultRecording,
      },
    };
    try {
      const data = await api.post('/api/auth/settings', payload);
      if (data?.user) updateUser(data.user);
      setMessage(t('settings.saved'));
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setSaving(false);
    }
  };

  const changePassword = async (e: React.FormEvent) => {
    e.preventDefault();
    setChanging(true);
    setPasswordMsg('');
    setPasswordErr('');
    try {
      await api.post('/api/auth/change-password', {
        current_password: currentPassword,
        new_password: newPassword,
      });
      setCurrentPassword('');
      setNewPassword('');
      setPasswordMsg(t('settings.passwordChanged'));
    } catch (err: any) {
      setPasswordErr(err?.message || t('error.generic'));
    } finally {
      setChanging(false);
    }
  };

  const card = 'bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-4 transition-colors';
  const input = 'w-full px-4 py-2.5 bg-gray-50 dark:bg-slate-800 border border-gray-200 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 outline-none text-sm';
  const label = 'block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1.5';

  return (
    <div className="max-w-4xl mx-auto px-4 py-8 space-y-8">
      <div className="border-b border-gray-100 dark:border-slate-800 pb-4">
        <h1 className="text-2xl font-black text-gray-900 dark:text-white">{t('settings.title')}</h1>
        <p className="text-sm text-gray-500 dark:text-slate-400 mt-1">{t('settings.subtitle')}</p>
      </div>

      {message && <div className="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-sm font-bold rounded-2xl">{message}</div>}
      {error && <div className="p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-sm font-bold rounded-2xl">{error}</div>}

      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div className={card}>
          <h2 className="text-lg font-bold text-gray-800 dark:text-slate-100 border-b border-gray-100 dark:border-slate-800 pb-3">{t('settings.appearance')}</h2>
          <div>
            <label className={label}>{t('settings.language')}</label>
            <div className="grid grid-cols-3 gap-2">
              {LANGUAGES.map((l) => (
                <button
                  key={l.code}
                  type="button"
                  onClick={() => setLang(l.code as Lang)}
                  className={`py-2 rounded-xl text-sm font-bold border transition-colors ${
                    lang === l.code
                      ? 'bg-blue-600 text-white border-blue-600'
                      : 'bg-gray-50 dark:bg-slate-800 text-gray-700 dark:text-slate-200 border-gray-200 dark:border-slate-700'
                  }`}
                >
                  {l.label}
                </button>
              ))}
            </div>
          </div>
          <div>
            <label className={label}>{t('settings.theme')}</label>
            <div className="grid grid-cols-3 gap-2">
              {(['light', 'dark', 'system'] as const).map((mode) => (
                <button
                  key={mode}
                  type="button"
                  onClick={() => setTheme(mode)}
                  className={`py-2 rounded-xl text-sm font-bold border transition-colors ${
                    preference === mode
                      ? 'bg-blue-600 text-white border-blue-600'
                      : 'bg-gray-50 dark:bg-slate-800 text-gray-700 dark:text-slate-200 border-gray-200 dark:border-slate-700'
                  }`}
                >
                  {t(`settings.theme.${mode}`)}
                </button>
              ))}
            </div>
          </div>
          <label className="flex items-center gap-2.5 cursor-pointer text-sm font-bold text-gray-800 dark:text-slate-200 pt-2">
            <input type="checkbox" checked={notifications} onChange={(e) => setNotifications(e.target.checked)} className="w-4 h-4 text-blue-600 rounded" />
            {t('settings.notificationsEnabled')}
          </label>
        </div>

        <div className={card}>
          <h2 className="text-lg font-bold text-gray-800 dark:text-slate-100 border-b border-gray-100 dark:border-slate-800 pb-3">{t('settings.roomDefaults')}</h2>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className={label}>{t('settings.defaultCapacity')}</label>
              <input type="number" min={1} max={1000} value={capacity} onChange={(e) => setCapacity(e.target.value)} className={input} />
            </div>
            <div>
              <label className={label}>{t('settings.defaultDuration')}</label>
              <input type="number" min={10} max={86400} value={duration} onChange={(e) => setDuration(e.target.value)} className={input} />
            </div>
          </div>
          <div>
            <label className={label}>{t('settings.defaultMode')}</label>
            <select value={roomMode} onChange={(e) => setRoomMode(e.target.value as RoomMode)} className={input}>
              {MODES.map((m) => (
                <option key={m} value={m}>{t(MODE_LABEL_KEY[m])}</option>
              ))}
            </select>
          </div>
          <label className="flex items-center gap-2.5 cursor-pointer text-sm font-bold text-gray-800 dark:text-slate-200">
            <input type="checkbox" checked={defaultPublic} onChange={(e) => setDefaultPublic(e.target.checked)} className="w-4 h-4 text-blue-600 rounded" />
            {t('settings.defaultPublic')}
          </label>
          <label className="flex items-center gap-2.5 cursor-pointer text-sm font-bold text-gray-800 dark:text-slate-200">
            <input type="checkbox" checked={defaultRecording} onChange={(e) => setDefaultRecording(e.target.checked)} className="w-4 h-4 text-blue-600 rounded" />
            {t('settings.defaultRecording')}
          </label>
          <div className="pt-2 border-t border-gray-100 dark:border-slate-800">
            <h3 className="text-xs font-bold text-gray-500 dark:text-slate-400 mb-1">{t('settings.privacy')}</h3>
            <p className="text-[11px] text-gray-500 dark:text-slate-400 leading-6">{t('settings.privacyHint')}</p>
          </div>
          <button type="button" onClick={save} disabled={saving} className="w-full py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-sm disabled:opacity-50">
            {saving ? t('common.saving') : t('common.save')}
          </button>
        </div>
      </div>

      <form onSubmit={changePassword} className={card}>
        <h2 className="text-lg font-bold text-gray-800 dark:text-slate-100 border-b border-gray-100 dark:border-slate-800 pb-3">{t('settings.password')}</h2>
        {passwordMsg && <div className="p-3 text-xs font-bold rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300">{passwordMsg}</div>}
        {passwordErr && <div className="p-3 text-xs font-bold rounded-xl bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300">{passwordErr}</div>}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className={label}>{t('settings.currentPassword')}</label>
            <input type="password" required value={currentPassword} onChange={(e) => setCurrentPassword(e.target.value)} className={input} dir="ltr" />
          </div>
          <div>
            <label className={label}>{t('settings.newPassword')}</label>
            <input type="password" required minLength={8} value={newPassword} onChange={(e) => setNewPassword(e.target.value)} className={input} dir="ltr" />
          </div>
        </div>
        <div className="flex justify-end">
          <button type="submit" disabled={changing} className="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-sm disabled:opacity-50">
            {changing ? t('common.saving') : t('settings.changePassword')}
          </button>
        </div>
      </form>
    </div>
  );
};
