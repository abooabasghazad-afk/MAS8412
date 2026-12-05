import React from 'react';
import { Link } from 'react-router-dom';
import { usePreferences } from '../i18n/preferences';
import { useTheme } from '../context/ThemeContext';

export const SettingsPage: React.FC = () => {
  const { preferences, update, t } = usePreferences();
  const { theme, setTheme } = useTheme();
  const inputClass = 'block w-full mt-2 px-4 py-2.5 bg-gray-50 dark:bg-slate-800 border border-gray-200 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-sm';
  return <div className="max-w-3xl mx-auto px-4 py-8 space-y-6">
    <h1 className="text-2xl font-black text-gray-900 dark:text-white">{t('settings')}</h1>
    <div className="bg-white dark:bg-slate-900 p-6 sm:p-8 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-5 text-sm text-gray-800 dark:text-slate-200">
      <p>{t('local')}</p>
      <label className="block font-bold">{t('language')}
        <select className={inputClass} value={preferences.language} onChange={(e) => update({ language: e.target.value as 'fa' | 'en' | 'ar' })}>
          <option value="fa">فارسی</option><option value="en">English</option><option value="ar">العربية</option>
        </select>
      </label>
      {preferences.language !== 'fa' && <p className="p-3 rounded-xl bg-amber-50 dark:bg-amber-950 text-amber-800 dark:text-amber-200">{t('partial')}</p>}
      <label className="block font-bold">{t('appearance')}
        <select className={inputClass} value={theme} onChange={(e) => setTheme(e.target.value as 'light' | 'dark')}><option value="light">{t('light')}</option><option value="dark">{t('dark')}</option></select>
      </label>
      <label className="block font-bold">{t('textSize')}
        <select className={inputClass} value={preferences.textSize} onChange={(e) => update({ textSize: e.target.value as 'normal' | 'large' })}><option value="normal">{t('normal')}</option><option value="large">{t('large')}</option></select>
      </label>
      <label className="flex items-center gap-3"><input type="checkbox" checked={preferences.sound} onChange={(e) => update({ sound: e.target.checked })} />{t('sound')}</label>
      <label className="flex items-center gap-3"><input type="checkbox" checked={preferences.vibration} onChange={(e) => update({ vibration: e.target.checked })} />{t('vibration')}</label>
      <Link className="text-blue-600 dark:text-blue-400 font-bold" to="/profile">{t('profile')} ←</Link>
    </div>
  </div>;
};
