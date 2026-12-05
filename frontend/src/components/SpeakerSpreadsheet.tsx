import React, { useState } from 'react';
import { api } from '../api/client';
import { Speaker } from '../types';

type Row = { name: string; gender: string; age: number | null; description: string; speaking_seconds: number | null };
const headers = ['name', 'gender', 'age', 'description', 'speaking_seconds'];

export const SpeakerSpreadsheet: React.FC<{ roomId: number; speakers: Speaker[]; onImported: () => Promise<void> }> = ({ roomId, speakers, onImported }) => {
  const [rows, setRows] = useState<Row[]>([]);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const download = async (template: boolean) => {
    try {
      setError('');
      const ExcelJS = await import('exceljs');
      const workbook = new ExcelJS.Workbook();
      const sheet = workbook.addWorksheet('Speakers');
      sheet.addRow(headers);
      if (!template) speakers.filter((s) => s.name.trim()).forEach((s) => sheet.addRow([s.name, s.gender, s.age, s.description, s.speaking_seconds]));
      sheet.columns = [{ width: 28 }, { width: 15 }, { width: 12 }, { width: 40 }, { width: 20 }];
      const buffer = await workbook.xlsx.writeBuffer();
      const url = URL.createObjectURL(new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
      const link = document.createElement('a');
      link.href = url; link.download = template ? 'speakers-template.xlsx' : 'speakers.xlsx'; link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch { setError('ساخت فایل اکسل ناموفق بود.'); }
  };

  const readFile = async (file: File | undefined) => {
    setRows([]); setError('');
    if (!file) return;
    if (!file.name.toLowerCase().endsWith('.xlsx') || file.size > 2 * 1024 * 1024) { setError('فقط فایل XLSX تا حجم ۲ مگابایت پذیرفته می‌شود.'); return; }
    setBusy(true);
    try {
      const data = await file.arrayBuffer();
      // Inspect ZIP directory before ExcelJS expands the archive.
      const { default: JSZip } = await import('jszip');
      const archive = await JSZip.loadAsync(data);
      const entries = Object.values(archive.files).filter((entry) => !entry.dir);
      const expandedSize = entries.reduce((sum, entry) => sum + Number((entry as any)._data?.uncompressedSize ?? Infinity), 0);
      if (entries.length > 200 || expandedSize > 16 * 1024 * 1024) throw new Error('حجم محتوای فایل اکسل بیش از حد مجاز است.');
      const ExcelJS = await import('exceljs');
      const workbook = new ExcelJS.Workbook();
      await workbook.xlsx.load(data);
      const sheet = workbook.worksheets[0];
      if (!sheet || sheet.rowCount > 101 || headers.some((h, i) => sheet.getRow(1).getCell(i + 1).value !== h)) throw new Error('قالب فایل معتبر نیست. قالب نمونه را دانلود کنید؛ حداکثر ۱۰۰ ردیف مجاز است.');
      const result: Row[] = [];
      for (let i = 2; i <= sheet.rowCount; i++) {
        const cells = headers.map((_, index) => sheet.getRow(i).getCell(index + 1).value);
        if (cells.every((value) => value === null || value === '')) continue;
        if (cells.some((value) => value !== null && typeof value !== 'string' && typeof value !== 'number')) throw new Error(`ردیف ${i}: فرمول یا مقدار غیرمتنی مجاز نیست.`);
        const [name, gender, age, description, seconds] = cells;
        const cleanName = String(name ?? '').trim();
        const cleanGender = String(gender ?? '').trim().toLowerCase();
        const ageValue = age === null || age === '' ? null : Number(age);
        const secondsValue = seconds === null || seconds === '' ? null : Number(seconds);
        if (!cleanName || cleanName.length > 120 || !['', 'male', 'female', 'other'].includes(cleanGender) || String(description ?? '').length > 4000 || (ageValue !== null && (!Number.isInteger(ageValue) || ageValue < 1 || ageValue > 120)) || (secondsValue !== null && (!Number.isInteger(secondsValue) || secondsValue < 10 || secondsValue > 86400))) throw new Error(`ردیف ${i}: اطلاعات نام، جنسیت، سن، توضیحات یا زمان معتبر نیست.`);
        result.push({ name: cleanName, gender: cleanGender, age: ageValue, description: String(description ?? ''), speaking_seconds: secondsValue });
      }
      if (!result.length) throw new Error('فایل هیچ سخنرانی ندارد.');
      setRows(result);
    } catch (err: any) { setError(err.message || 'فایل اکسل خوانده نشد.'); }
    finally { setBusy(false); }
  };

  const save = async () => {
    setBusy(true); setError('');
    try { await api.post(`/api/rooms/${roomId}/speakers/import`, { speakers: rows }); setRows([]); await onImported(); }
    catch (err: any) { setError(err.message || 'ورود سخنرانان ناموفق بود.'); }
    finally { setBusy(false); }
  };

  return <div className="space-y-3 text-sm">
    <div className="flex flex-wrap gap-2">
      <button type="button" onClick={() => void download(true)} className="px-3 py-2 rounded-xl bg-gray-100 dark:bg-slate-800 dark:text-white">دانلود قالب اکسل</button>
      <button type="button" onClick={() => void download(false)} className="px-3 py-2 rounded-xl bg-gray-100 dark:bg-slate-800 dark:text-white">دانلود جدول اکسل</button>
      <label className="px-3 py-2 rounded-xl bg-blue-50 dark:bg-blue-950 text-blue-700 dark:text-blue-300 cursor-pointer">انتخاب فایل اکسل<input type="file" accept=".xlsx" className="sr-only" disabled={busy} onChange={(e) => { void readFile(e.target.files?.[0]); e.target.value = ''; }} /></label>
    </div>
    <p className="text-xs text-gray-500 dark:text-slate-400">فقط ردیف‌های خالی و استفاده‌نشده تکمیل می‌شوند. زمان به ثانیه است؛ جنسیت می‌تواند male، female یا other باشد. در زمان‌بندی یکسان، زمان پیش‌فرض اتاق اعمال می‌شود.</p>
    {error && <p role="alert" className="text-red-600">{error}</p>}
    {rows.length > 0 && <div className="space-y-2"><p className="font-bold dark:text-white">پیش‌نمایش {rows.length} سخنران:</p><ol className="max-h-40 overflow-auto list-decimal list-inside dark:text-slate-300">{rows.map((row, index) => <li key={index}>{row.name} — {row.speaking_seconds ?? 'پیش‌فرض'} ثانیه</li>)}</ol><button type="button" disabled={busy} onClick={() => void save()} className="px-4 py-2 rounded-xl bg-blue-600 text-white disabled:opacity-50">تأیید و ثبت همه</button><button type="button" onClick={() => setRows([])} className="px-4 py-2 dark:text-white">انصراف</button></div>}
  </div>;
};
