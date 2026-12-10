import React, { useState } from 'react';
import { LANGUAGES, useI18n, Lang } from '../i18n';
import { useAuth } from '../context/AuthContext';
import { api } from '../api/client';

/** انتخاب زبان — بلافاصله جهت صفحه را عوض می‌کند و در پروفایل ذخیره می‌شود. */
export const LanguageSwitcher: React.FC<{ compact?: boolean }> = ({ compact = false }) => {
  const { lang, setLang, t } = useI18n();
  const { user, updateUser } = useAuth();
  const [open, setOpen] = useState(false);
  const [saving, setSaving] = useState(false);

  const change = async (next: Lang) => {
    setLang(next);
    setOpen(false);
    if (!user) return;
    updateUser({ preferred_language: next });
    setSaving(true);
    try {
      await api.post('/api/auth/settings', { preferred_language: next });
    } catch {
      /* ذخیرهٔ محلی انجام شده؛ خطای شبکه نباید انتخاب زبان را لغو کند */
    } finally {
      setSaving(false);
    }
  };

  const currentLabel = LANGUAGES.find((l) => l.code === lang)?.label ?? t("فارسی");

  return (
    <div className="relative">
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        disabled={saving}
        aria-label={t('common.language')}
        title={t('common.language')}
        className="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-800 flex items-center gap-1.5 transition-colors disabled:opacity-60"
      >
        <span aria-hidden>🌐</span>
        <span className={compact ? 'hidden sm:inline' : ''}>{currentLabel}</span>
      </button>
      {open && (
        <>
          <div className="fixed inset-0 z-40" onClick={() => setOpen(false)} />
          <div className="absolute z-50 mt-2 end-0 min-w-[10rem] rounded-xl border border-gray-100 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-xl overflow-hidden">
            {LANGUAGES.map((l) => (
              <button
                key={l.code}
                type="button"
                onClick={() => void change(l.code)}
                className={`w-full text-start px-4 py-2.5 text-sm font-bold transition-colors ${
                  l.code === lang
                    ? 'bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300'
                    : 'text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-800'
                }`}
              >
                {l.label}
              </button>
            ))}
          </div>
        </>
      )}
    </div>
  );
};
