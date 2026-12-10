import React, { useRef, useState } from 'react';
import { Modal } from './Modal';
import { api } from '../api/client';
import { useI18n } from '../i18n';

interface Props {
  isOpen: boolean;
  onClose: () => void;
  roomId: number;
  onImported: () => Promise<void> | void;
}

/** ورود سخنرانان از اکسل: پیش‌نمایش، سپس انتخاب جایگزینی یا افزودن. */
export const SpeakerImportModal: React.FC<Props> = ({ isOpen, onClose, roomId, onImported }) => {
  const { t } = useI18n();
  const inputRef = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<any[]>([]);
  const [count, setCount] = useState(0);
  const [mode, setMode] = useState<'replace' | 'add'>('add');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const reset = () => {
    setFile(null);
    setPreview([]);
    setCount(0);
    setError('');
    setSuccess('');
  };

  const pick = async (selected: File | null) => {
    if (!selected) return;
    setFile(selected);
    setError('');
    setSuccess('');
    const fd = new FormData();
    fd.append('file', selected);
    setLoading(true);
    try {
      const data = await api.upload(`/api/rooms/${roomId}/speakers/import/preview`, fd);
      setPreview(data.preview || []);
      setCount(data.count || 0);
    } catch (err: any) {
      setFile(null);
      setPreview([]);
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  const doImport = async () => {
    if (!file) return;
    setLoading(true);
    setError('');
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('mode', mode);
      await api.upload(`/api/rooms/${roomId}/speakers/import`, fd);
      setSuccess(t('speaker.import.success'));
      await onImported();
      window.setTimeout(() => {
        reset();
        onClose();
      }, 900);
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  };

  const close = () => {
    reset();
    onClose();
  };

  return (
    <Modal isOpen={isOpen} onClose={close} title={t('speaker.import.title')} maxWidth="max-w-2xl">
      <div className="space-y-4">
        <p className="text-xs text-gray-500 dark:text-slate-400 leading-6">{t('speaker.import.hint')}</p>

        {error && <div className="p-3 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs font-bold">{error}</div>}
        {success && <div className="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-xs font-bold">{success}</div>}

        <div className="flex flex-wrap items-center gap-2">
          <input
            ref={inputRef}
            type="file"
            accept=".xlsx"
            className="hidden"
            onChange={(e) => void pick(e.target.files?.[0] || null)}
          />
          <button
            type="button"
            onClick={() => inputRef.current?.click()}
            className="px-4 py-2 rounded-xl bg-gray-50 dark:bg-slate-800 border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-700 dark:text-slate-200"
          >
            {t('speaker.import.choose')}
          </button>
          <a
            href="/api/rooms/speakers/template"
            className="px-4 py-2 rounded-xl border border-blue-200 dark:border-blue-800 text-blue-700 dark:text-blue-300 text-xs font-bold"
          >
            {t('speaker.import.template')}
          </a>
          {file && <span className="text-xs font-bold text-gray-600 dark:text-slate-300 truncate max-w-[12rem]">{file.name}</span>}
        </div>

        {count > 0 && (
          <div className="space-y-2">
            <p className="text-xs font-bold text-gray-700 dark:text-slate-300">
              {t('speaker.import.count')}: {count}
            </p>
            <div className="max-h-52 overflow-auto rounded-xl border border-gray-100 dark:border-slate-800">
              <table className="w-full text-xs text-start">
                <thead className="bg-gray-50 dark:bg-slate-800 text-gray-500 dark:text-slate-400">
                  <tr>
                    <th className="p-2 text-start">{t('speaker.name')}</th>
                    <th className="p-2 text-start">{t('speaker.gender')}</th>
                    <th className="p-2 text-start">{t('speaker.age')}</th>
                    <th className="p-2 text-start">{t('speaker.speakingSeconds')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50 dark:divide-slate-800">
                  {preview.map((row, i) => (
                    <tr key={i}>
                      <td className="p-2 font-bold text-gray-800 dark:text-slate-200">{row.name}</td>
                      <td className="p-2 text-gray-600 dark:text-slate-300">{row.gender || '—'}</td>
                      <td className="p-2 text-gray-600 dark:text-slate-300">{row.age ?? '—'}</td>
                      <td className="p-2 text-gray-600 dark:text-slate-300">{row.speaking_seconds ?? '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <button
                type="button"
                onClick={() => setMode('add')}
                className={`px-3 py-2 rounded-xl border text-xs font-bold ${mode === 'add' ? 'bg-blue-600 text-white border-blue-600' : 'bg-gray-50 dark:bg-slate-800 border-gray-200 dark:border-slate-700 text-gray-700 dark:text-slate-200'}`}
              >
                {t('speaker.import.add')}
              </button>
              <button
                type="button"
                onClick={() => setMode('replace')}
                className={`px-3 py-2 rounded-xl border text-xs font-bold ${mode === 'replace' ? 'bg-red-600 text-white border-red-600' : 'bg-gray-50 dark:bg-slate-800 border-gray-200 dark:border-slate-700 text-gray-700 dark:text-slate-200'}`}
              >
                {t('speaker.import.replace')}
              </button>
            </div>
          </div>
        )}

        <div className="flex justify-end gap-2 pt-3 border-t border-gray-100 dark:border-slate-800">
          <button type="button" onClick={close} className="px-4 py-2 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-600 dark:text-slate-300">
            {t('common.cancel')}
          </button>
          <button
            type="button"
            onClick={() => void doImport()}
            disabled={!file || count === 0 || loading || Boolean(success)}
            className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold disabled:opacity-50"
          >
            {loading ? t('common.loading') : t('speaker.import.doImport')}
          </button>
        </div>
      </div>
    </Modal>
  );
};
