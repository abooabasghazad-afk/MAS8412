/** ابزارهای مشترک اشتراک صفحه (WebRTC با سیگنالینگ Polling روی API). */

export function getViewerId(): string {
  const key = 'mas_viewer_id';
  try {
    const existing = localStorage.getItem(key);
    if (existing && /^[A-Za-z0-9_-]{8,64}$/.test(existing)) return existing;
    const raw = crypto.getRandomValues(new Uint8Array(12));
    const id = Array.from(raw).map((b) => b.toString(16).padStart(2, '0')).join('');
    localStorage.setItem(key, id);
    return id;
  } catch {
    return Math.random().toString(36).slice(2, 14);
  }
}

export interface Signal {
  id: number;
  signal_type: 'offer' | 'answer' | 'ice' | 'bye' | 'hello';
  viewer_key: string;
  from_role: 'sharer' | 'viewer';
  payload: any;
  created_at_ms: number;
}

export const RTC_CONFIG: RTCConfiguration = {
  iceServers: [{ urls: 'stun:stun.l.google.com:19302' }],
};

let iceLoaded = false;

/** خواندن سرورهای ICE (از جمله TURN) از تنظیمات عمومی سایت؛ یک‌بار در هر نشست. */
export async function loadIceServers(): Promise<void> {
  if (iceLoaded) return;
  iceLoaded = true;
  try {
    const res = await fetch('/api/site/meta', { headers: { Accept: 'application/json' } });
    if (!res.ok) return;
    const data = await res.json();
    const servers = data?.meta?.ice_servers;
    if (Array.isArray(servers) && servers.length) {
      RTC_CONFIG.iceServers = servers;
    }
  } catch {
    /* شبکه در دسترس نیست؛ STUN پیش‌فرض کافی است */
  }
}
