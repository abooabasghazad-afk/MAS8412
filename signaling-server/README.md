# MAS Signaling Server (WebSocket + WebRTC)

سرور مستقل Node.js 20+ برای رویدادهای لحظه‌ای و سیگنالینگ اشتراک صفحه‌نمایش WebRTC در MAS. هیچ مدیا (صوت/تصویر) از این سرور عبور نمی‌کند؛ فقط پیام‌های JSON کوچک (رویدادها، SDP و ICE) جابه‌جا می‌شوند.

## اجرا

```bash
cp .env.example .env
npm ci
npm test
npm start
```

بررسی سلامت:
```bash
curl http://127.0.0.1:8787/healthz
# {"ok":true,"clients":0,"publishers":0,"uptime_s":12}
```

## متغیرهای محیطی

| متغیر | پیش‌فرض | توضیح |
|---|---|---|
| `HOST` | `0.0.0.0` | آدرس bind |
| `PORT` | `8787` | پورت HTTP + WebSocket |
| `MAS_REALTIME_SECRET` | از `MAS_SECRET_KEY` | راز HMAC مشترک با لاراول؛ اگر کمتر از ۳۲ کاراکتر باشد سرور start نمی‌شود |
| `MAS_PHP_INTERNAL_URL` | `http://127.0.0.1:8000` | ریشهٔ بک‌اند لاراول برای وب‌هوک‌های داخلی |
| `MAS_WS_ALLOWED_ORIGINS` | خالی | فهرست مبداهای مجاز با کاما؛ اگر خالی باشد همهٔ مبدأها پذیرفته می‌شوند (احراز هویت با بلیت HMAC است) |
| `MAS_WS_AUTH_TIMEOUT_MS` | `5000` | مهلت ارسال پیام `auth` پس از اتصال |
| `MAS_WS_PING_INTERVAL_MS` | `25000` | فاصلهٔ ping/pong زنده‌بودن |
| `MAS_PUBLISHER_GRACE_MS` | `8000` | مهلت اتصال مجدد ناشر پیش از پایان پخش |
| `MAS_MAX_PEERS_PER_PUBLISHER` | `150` | حداکثر تماشاگر هم‌زمان برای هر پخش |
| `MAS_MAX_CONNECTIONS_PER_IP` | `200` | حداکثر اتصال هم‌زمان از هر IP |

## سقف‌های حفاظتی

- حداکثر اندازهٔ هر پیام WS: **64 KB**
- محدودیت نرخ هر سوکت: **120 پیام در ثانیه** (در صورت تخلف سوکت با کد `1008` بسته می‌شود)
- حداکثر اتصال هم‌زمان از هر IP: **200**
- بسته شدن خودکار سوکت‌های بدون `auth` پس از ۵ ثانیه و سوکت‌های مرده پس از عدم پاسخ pong

## پروتکل HTTP داخلی

### `POST /internal/publish`
از سمت لاراول (`RealtimeService::publish`) فراخوانی می‌شود:
- هدر `X-MAS-Signature`: hex رشتهٔ `HMAC-SHA256(secret, raw_body)`
- بدنه:
  ```json
  { "channel": "room:12", "event": "timer.state", "payload": { "...": "..." } }
  ```
- کانال‌های مجاز: `room:<id>`، `user:<id>`، `support_thread:<id>`، `admins`
- اگر `event` برابر `screen_share.state` با `payload.active=false` یا `room.deleted` باشد، پخش‌کنندهٔ آن اتاق فوراً آزاد می‌شود (بدون انتظار ۸ ثانیه‌ای).

### وب‌هوک‌های خروجی به لاراول (امضای `X-MAS-Signature` روی raw body)
1. `POST {MAS_PHP_INTERNAL_URL}/api/internal/realtime/verify-share` با بدنهٔ `{"share_ticket":"..."}` → انتظار `{"authorized":true,"room_id":N,"session":ms}`
2. `POST {MAS_PHP_INTERNAL_URL}/api/internal/realtime/publisher-disconnected` با بدنهٔ `{"room_id":N,"session":ms}` → لاراول فقط اگر `screen_share_started_at_ms === session` باشد پخش را متوقف می‌کند (تا قطع سوکت قدیمی، پخش جدید را خاموش نکند).

## پروتکل WebSocket (`/ws`)

فرمت بلیت: `<base64url(json_claims)>.<base64url(hmac_sha256_secret(payload))>`، صادرشده توسط لاراول.

### کلاینت → سرور

| `type` | فیلدها | توضیح |
|---|---|---|
| `auth` | `ticket` | اولین پیام الزامی؛ `typ` بلیت یکی از `user`/`viewer`/`speaker` |
| `subscribe` | `channel: "room:N"` | بلیت `user` فقط برای اتاق‌های مالک (`claims.rooms`)؛ `viewer`/`speaker` به اتاق بلیت خودشان محدودند |
| `unsubscribe` | `channel: "room:N"` | لغو اشتراک رویدادهای اتاق |
| `share_register` | `share_ticket` | ثبت پخش‌کننده؛ تطابق اتاق/سخنران + تأیید از وب‌هوک PHP |
| `share_stop` | — | توقف پخش توسط ناشر |
| `viewer_ready` | — | درخواست تماشای پخش اتاق (فقط `viewer`/`speaker`) |
| `viewer_leave` | — | خروج تماشاگر از پخش |
| `rtc_signal` | `room_id`, `target?`, `data` | `target` فقط برای ناشر→تماشاگر؛ تماشاگر→ناشر نیازی به `target` ندارد. `data` نمونه: `{kind:'offer'\|'answer', sdp}` یا `{kind:'ice', candidate}` |
| `ping` | — | پاسخ `pong` |

### سرور → کلاینت

| `type` | فیلدهای مهم |
|---|---|
| `authed` | `client_id`, `role`, `publisher_active`, `max_peers` |
| `auth_error` | `code` |
| `subscribed` | `channel`, `publisher_active`, `max_peers` |
| `event` | `channel`, `event`, `payload`, `ts` |
| `share_registered` | `room_id`, `session`, `max_peers`, `reconnected?` |
| `share_error` | `code`: `INVALID_SHARE_TICKET`, `SHARE_ROOM_MISMATCH`, `SHARE_SPEAKER_MISMATCH`, `SHARE_NOT_AUTHORIZED`, `VERIFY_FAILED`, `PUBLISHER_PEER_LIMIT` |
| `share_status` | `active`, `room_id` |
| `viewer_joined` | `peer_id`, `room_id`, `resumed?` (به ناشر) |
| `viewer_left` | `peer_id`, `room_id` (به ناشر) |
| `rtc_signal` | `room_id`, `from: "publisher" \| peer_id`, `data` |
| `publisher_left` | `room_id` (قطع موقت ناشر؛ تماشاگر منتظر reconnect می‌ماند) |
| `publisher_ended` | `room_id` (پایان قطعی پخش) |

## تست‌ها

```bash
npm test
```
- `test/signaling.test.js` — احراز بلیت HMAC، مالکیت اتاق، تحویل رویدادهای امضاشدهٔ PHP، داوری پخش‌کننده و وب‌هوک قطع اتصال.
- `test/browser-client.test.mjs` — اجرای واقعی `resources/js/lib/masRealtime.js` (ناشر و تماشاگر) در برابر همین سرور با مذاکرهٔ کامل SDP/ICE و توقف از طریق `track.onended`.
