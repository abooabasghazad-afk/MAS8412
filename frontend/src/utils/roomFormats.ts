import { RoomFormat } from '../types';

// Editable starting configurations; they do not automate voting or debate rules.
export const roomFormats: Record<RoomFormat, { label: string; description: string; global_seconds: number; timing_mode: 'global' | 'individual'; order_mode: 'manual' | 'alpha' | 'age'; recording_enabled: boolean; live_files_enabled: boolean }> = {
  custom: { label: 'شخصی', description: 'تنظیمات را مطابق نیاز خود انتخاب کنید.', global_seconds: 300, timing_mode: 'global', order_mode: 'manual', recording_enabled: true, live_files_enabled: true },
  debate: { label: 'مناظره', description: 'زمان برابر و ترتیب دستی برای نوبت‌های مناظره.', global_seconds: 300, timing_mode: 'global', order_mode: 'manual', recording_enabled: true, live_files_enabled: false },
  election: { label: 'انتخابات', description: 'زمان برابر برای معرفی نامزدها؛ بدون رأی‌گیری خودکار.', global_seconds: 180, timing_mode: 'global', order_mode: 'manual', recording_enabled: true, live_files_enabled: false },
  presentation: { label: 'ارائه', description: 'زمان مستقل برای هر سخنران و نمایش فایل‌ها.', global_seconds: 900, timing_mode: 'individual', order_mode: 'manual', recording_enabled: true, live_files_enabled: true },
  class: { label: 'کلاس', description: 'زمان مستقل برای تدریس و نمایش فایل‌های آموزشی.', global_seconds: 1800, timing_mode: 'individual', order_mode: 'manual', recording_enabled: false, live_files_enabled: true },
  brainstorm: { label: 'هم‌اندیشی', description: 'نوبت‌های کوتاه و برابر برای مشارکت اعضا.', global_seconds: 180, timing_mode: 'global', order_mode: 'manual', recording_enabled: false, live_files_enabled: true },
};
