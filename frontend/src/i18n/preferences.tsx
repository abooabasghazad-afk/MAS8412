import React, { createContext, useContext, useEffect, useState } from 'react';

type Language = 'fa' | 'en' | 'ar';
type Preferences = { language: Language; sound: boolean; vibration: boolean; textSize: 'normal' | 'large' };
const defaults: Preferences = { language: 'fa', sound: true, vibration: true, textSize: 'normal' };
const key = 'mas_preferences_v1';
export function readPreferences(): Preferences {
  try {
    const saved = JSON.parse(localStorage.getItem(key) || '{}');
    return {
      language: ['fa', 'en', 'ar'].includes(saved.language) ? saved.language : defaults.language,
      sound: typeof saved.sound === 'boolean' ? saved.sound : defaults.sound,
      vibration: typeof saved.vibration === 'boolean' ? saved.vibration : defaults.vibration,
      textSize: saved.textSize === 'large' ? 'large' : 'normal',
    };
  } catch { return defaults; }
}
const words = {
  settings: ['تنظیمات', 'Settings', 'الإعدادات'],
  rooms: ['اتاق‌ها', 'Rooms', 'الغرف'],
  menu: ['منو', 'Menu', 'القائمة'],
  account: ['پروفایل', 'Profile', 'الملف الشخصي'],
  support: ['پشتیبانی', 'Support', 'الدعم'],
  admin: ['پنل مدیریت', 'Admin dashboard', 'لوحة الإدارة'],
  guide: ['راهنمای سامانه', 'Guide', 'الدليل'],
  logout: ['خروج', 'Sign out', 'تسجيل الخروج'],
  login: ['ورود', 'Sign in', 'تسجيل الدخول'],
  register: ['ثبت‌نام رایگان', 'Register', 'إنشاء حساب'],
  brand: ['مدیریت زمان سخنرانی', 'Speech time management', 'إدارة وقت الخطابات'],
  language: ['زبان', 'Language', 'اللغة'],
  appearance: ['ظاهر', 'Appearance', 'المظهر'],
  light: ['روشن', 'Light', 'فاتح'],
  dark: ['تاریک', 'Dark', 'داكن'],
  sound: ['هشدار صوتی تایمر', 'Timer sound alerts', 'التنبيه الصوتي للمؤقت'],
  vibration: ['لرزش هنگام هشدار', 'Vibration alerts', 'الاهتزاز عند التنبيه'],
  textSize: ['اندازهٔ متن', 'Text size', 'حجم النص'],
  normal: ['عادی', 'Normal', 'عادي'],
  large: ['بزرگ', 'Large', 'كبير'],
  local: ['این تنظیمات فقط در همین مرورگر ذخیره می‌شوند.', 'These settings are stored only in this browser.', 'تُحفظ هذه الإعدادات في هذا المتصفح فقط.'],
  partial: ['ترجمهٔ صفحات هنوز کامل نشده و ممکن است بعضی بخش‌ها فارسی نمایش داده شوند.', 'Translation is in progress; some pages are still in Persian.', 'الترجمة قيد التنفيذ؛ قد تظهر بعض الصفحات بالفارسية.'],
  profile: ['منطقهٔ زمانی و تقویم در پروفایل', 'Time zone and calendar in profile', 'المنطقة الزمنية والتقويم في الملف الشخصي'],
  loginTitle: ['ورود به حساب کاربری', 'Sign in to your account', 'تسجيل الدخول إلى حسابك'],
  loginSubtitle: ['برای مدیریت اتاق‌ها و زمان‌بندی سخنرانی وارد شوید', 'Sign in to manage rooms and speech schedules', 'سجّل الدخول لإدارة الغرف وجداول الخطابات'],
  username: ['نام کاربری', 'Username', 'اسم المستخدم'],
  password: ['رمز عبور', 'Password', 'كلمة المرور'],
  signInProgress: ['در حال ورود…', 'Signing in…', 'جارٍ تسجيل الدخول…'],
  noAccount: ['حساب کاربری ندارید؟', 'No account?', 'ليس لديك حساب؟'],
  forgotPassword: ['رمز عبور را فراموش کرده‌اید؟', 'Forgot your password?', 'هل نسيت كلمة المرور؟'],
  invalidLogin: ['نام کاربری یا رمز عبور نادرست است.', 'Incorrect username or password.', 'اسم المستخدم أو كلمة المرور غير صحيحة.'],
  screenTitle: ['اشتراک صفحهٔ نمایش', 'Screen sharing', 'مشاركة الشاشة'],
  screenPublisherHelp: ['ابتدا متصل شوید، سپس صفحه یا پنجره را انتخاب کنید. صدای دستگاه ارسال نمی‌شود.', 'Connect first, then select a screen or window. Device audio is not shared.', 'اتصل أولاً ثم اختر شاشة أو نافذة. لا تتم مشاركة صوت الجهاز.'],
  screenViewerHelp: ['برای دیدن صفحهٔ به‌اشتراک‌گذاشته‌شده متصل شوید.', 'Connect to view shared screens.', 'اتصل لمشاهدة الشاشة المشتركة.'],
  connectScreen: ['اتصال به اشتراک صفحه', 'Connect to screen sharing', 'الاتصال بمشاركة الشاشة'],
  connecting: ['در حال اتصال…', 'Connecting…', 'جارٍ الاتصال…'],
  startSharing: ['شروع اشتراک صفحه', 'Start sharing', 'بدء مشاركة الشاشة'],
  stopSharing: ['توقف اشتراک', 'Stop sharing', 'إيقاف المشاركة'],
  disconnect: ['قطع اتصال', 'Disconnect', 'قطع الاتصال'],
  sharingActive: ['صفحهٔ شما در حال اشتراک است.', 'Your screen is being shared.', 'تتم مشاركة شاشتك الآن.'],
  waitingForScreen: ['متصل؛ در انتظار صفحهٔ به‌اشتراک‌گذاشته‌شده.', 'Connected; waiting for a shared screen.', 'متصل؛ بانتظار شاشة مشتركة.'],
  screenUnsupported: ['اشتراک صفحه در این مرورگر پشتیبانی نمی‌شود یا اتصال امن نیست.', 'Screen sharing is unsupported or the connection is not secure.', 'مشاركة الشاشة غير مدعومة أو الاتصال غير آمن.'],
  screenError: ['اشتراک صفحه آغاز نشد.', 'Screen sharing could not start.', 'تعذّر بدء مشاركة الشاشة.'],
  connectError: ['اتصال اشتراک صفحه برقرار نشد.', 'Could not connect to screen sharing.', 'تعذّر الاتصال بمشاركة الشاشة.'],
  supportTitle: ['پشتیبانی سامانه', 'Support', 'دعم النظام'],
  conversation: ['گفت‌وگوی کاربر', 'User conversation', 'محادثة المستخدم'],
  selectUser: ['انتخاب کاربر', 'Select a user', 'اختر مستخدماً'],
  noMessages: ['هنوز پیامی وجود ندارد.', 'No messages yet.', 'لا توجد رسائل بعد.'],
  user: ['کاربر', 'User', 'المستخدم'],
  message: ['متن پیام', 'Message', 'الرسالة'],
  writeMessage: ['پیام خود را بنویسید', 'Write your message', 'اكتب رسالتك'],
  send: ['ارسال پیام', 'Send message', 'إرسال الرسالة'],

} as const;
type Word = keyof typeof words;
type Context = { preferences: Preferences; update: (next: Partial<Preferences>) => void; t: (word: Word) => string };
const PreferencesContext = createContext<Context | null>(null);

export const PreferencesProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [preferences, setPreferences] = useState<Preferences>(readPreferences);
  useEffect(() => {
    document.documentElement.lang = preferences.language;
    document.documentElement.dir = preferences.language === 'en' ? 'ltr' : 'rtl';
    document.documentElement.style.fontSize = preferences.textSize === 'large' ? '112.5%' : '';
    try { localStorage.setItem(key, JSON.stringify(preferences)); } catch { /* private browsing */ }
  }, [preferences]);
  const update = (next: Partial<Preferences>) => setPreferences((previous) => ({ ...previous, ...next }));
  const t = (word: Word) => words[word][preferences.language === 'fa' ? 0 : preferences.language === 'en' ? 1 : 2];
  return <PreferencesContext.Provider value={{ preferences, update, t }}>{children}</PreferencesContext.Provider>;
};
export function usePreferences(): Context {
  const context = useContext(PreferencesContext);
  if (!context) throw new Error('PreferencesProvider is missing');
  return context;
}
