# MAS — سامانهٔ مدیریت سخنرانان و زمان‌بندی جلسات (نسخهٔ ۲)

بک‌اند **Laravel 12 / PHP 8.2+** به‌همراه سرور مستقل **WebSocket + سیگنالینگ WebRTC** (Node.js 20+) برای مدیریت جلسات، مناظره، رأی‌گیری، کلاس درس، طوفان فکری و ارائه با به‌روزرسانی لحظه‌ای و اشتراک صفحه‌نمایش زنده.

---

## فهرست

1. [امکانات نسخهٔ ۲](#امکانات-نسخهٔ-۲)
2. [معماری](#معماری)
3. [راه‌اندازی سریع با Docker Compose](#راه‌اندازی-سریع-با-docker-compose)
4. [راه‌اندازی محلی (بدون Docker)](#راه‌اندازی-محلی-بدون-docker)
5. [پروکسی وب‌سوکت `/ws`](#پروکسی-وبسوکت-ws)
6. [راه‌اندازی TURN (coturn) برای شبکه‌های NAT سخت‌گیر](#راه‌اندازی-turn-coturn)
7. [استقرار روی هاست اشتراکی (cPanel / Apache)](#استقرار-روی-هاست-اشتراکی-cpanel--apache)
8. [متغیرهای محیطی](#متغیرهای-محیطی)
9. [مرور API نسخهٔ ۲](#مرور-api-نسخهٔ-۲)
10. [کلاینت مرورگر Realtime/WebRTC](#کلاینت-مرورگر-realtimewebrtc)
11. [تست‌ها](#تست‌ها)
12. [چک‌لیست امنیتی پیش از انتشار](#چک‌لیست-امنیتی-پیش-از-انتشار)

---

## امکانات نسخهٔ ۲

| بخش | توضیح |
|---|---|
| **۶ مد اتاق** | `custom` (دستی)، `debate` (مناظره دوطرفه با نوبت یک‌درمیان و مرحلهٔ نقد)، `election` (رأی‌گیری با شعار کاندیدا)، `presentation` (ارائه + پرسش‌وپاسخ)، `classroom` (کلاس با صف درخواست صحبت)، `brainstorming` (طوفان فکری با یادداشت جمعی و اضافه‌زمان خودکار) |
| **مراحل تایمر (Phases)** | فازهای `main`، `rebuttal` (نقد) و `qa` (پرسش‌وپاسخ) با سقف زمان مستقل، شروع/توقف/پایان فاز و جلوگیری از هم‌پوشانی با تایمر اصلی |
| **سه‌زبانه + RTL/LTR** | فارسی (`fa`)، انگلیسی (`en`) و عربی (`ar`)؛ ترجمهٔ پیام‌های خطا و اعتبارسنجی سمت سرور با حفظ `error.code` ثابت؛ گزارش PDF به هر سه زبان؛ حفظ املای عربی (`ي، ك، ة`) در زبان عربی و نیم‌فاصله (`U+200C`) در همهٔ زبان‌ها |
| **اشتراک صفحه‌نمایش WebRTC** | پخش توسط مدیر اتاق یا سخنران مجاز (صوت اختیاری)، داوری تک‌پخش‌کننده در اتاق، بلیت HMAC کوتاه‌عمر، توقف خودکار با خروج سخنران یا غیرفعال شدن دسترسی عمومی، آزادسازی خودکار پس از قطع سوکت ناشر (مهلت ۸ ثانیه) |
| **اکسل سخنرانان** | دانلود قالب `.xlsx`، خروجی `.xlsx` / `.csv` سازگار با اکسل، درون‌ریزی با پیش‌نمایش (`dry_run`)، گزارش خطای سطر‌به‌سطر، حالت `append` / `replace`، افزایش خودکار ظرفیت، پشتیبانی ارقام فارسی/عربی و زمان `mm:ss` / `hh:mm:ss` / ثانیه، خنثی‌سازی فرمول‌ها و دفاع در برابر XXE |
| **تعامل جلسه** | صف درخواست صحبت مهمان/سخنران، تأیید یا رد توسط مدیر با تخصیص خودکار اسلات، یادداشت‌های جمعی با سنجاق و سطح دسترسی عمومی/خصوصی |
| **تنظیمات حرفه‌ای کاربر** | زبان، قالب اعداد، تم، ترجیحات اعلان (مرج عمیق) و **پیش‌فرض‌های ساخت اتاق** برای هر کاربر |
| **گفتگوی پشتیبانی** | تیکت چندپیامی کاربر ↔ مدیر با شمارندهٔ خوانده‌نشده، دسته‌بندی، بستن/بازکردن گفتگو و اعلان لحظه‌ای |
| **داشبورد مدیریت** | تنظیمات سراسری سایت (باز/بسته‌کردن ثبت‌نام و پشتیبانی، اعلان سراسری، زبان پیش‌فرض، سقف سهمیه‌ها)، مدیریت کاربران (نقش، فعال/غیرفعال، حذف امن، بازنشانی رمز موقت)، سهمیهٔ اختصاصی هر کاربر، آمار تحلیلی و خروجی CSV لاگ ممیزی |

> **وضعیت فرانت‌اند:** پوشهٔ `public_html/` در حال حاضر شامل بیلد نسخهٔ ۱ رابط کاربری است. ماژول آمادهٔ مرورگر در `resources/js/lib/masRealtime.js` قرار دارد و پس از دریافت سورس React، رابط نسخهٔ ۲ روی همان طراحی ساخته و در `public_html/` جایگزین می‌شود.

---

## معماری

```text
Browser (React SPA + masRealtime.js)
   ├── HTTPS /api/* ──────────► Nginx / Apache ──► PHP-FPM (Laravel 12)
   │                                                  ├── PostgreSQL / MySQL / SQLite
   │                                                  ├── Redis (Cache / Rate limit در حالت Redis)
   │                                                  └── POST /internal/publish (HMAC-SHA256)
   │                                                             │
   └── WSS /ws ─────────────────► Reverse Proxy ──► Node signaling-server (:8787)
                                                          ├── GET  /healthz
                                                          ├── WS   /ws (auth ticket + WebRTC SDP/ICE)
                                                          └── POST /api/internal/realtime/* (HMAC) ──► Laravel

WebRTC media (screen + optional audio): مرورگر پخش‌کننده ◄── P2P / TURN ──► مرورگر تماشاگر
ویدئو از سرور PHP یا Node عبور نمی‌کند؛ Node فقط رویدادها و SDP/ICE را جابه‌جا می‌کند.
```

پوشه‌های اصلی:
- `app/Services/` — منطق دامنه (`RoomModeService`, `TimerService`, `ScreenShareService`, `SpreadsheetService`, `SpeakerImportService`, `SupportService`, `SiteSettings`, `QuotaService`, `RealtimeService`, `PdfReportService`, ...)
- `routes/api.php` — تمام مسیرهای REST و وب‌هوک‌های داخلی امضاشده
- `signaling-server/` — سرور Node.js بدون وابستگی سنگین (فقط `ws`)
- `resources/js/lib/masRealtime.js` — کلاینت ES Module مرورگر برای سوکت، پخش‌کننده و تماشاگر WebRTC
- `deploy/` — پیکربندی Nginx (`nginx.conf`)، ایمیج وب (`Dockerfile.web`) و نمونهٔ coturn
- `docker-compose.yml` — اجرای یکپارچهٔ `db`، `redis`، `app`، `scheduler`، `signaling`، `web` و `coturn` (پروفایل اختیاری)

---

## راه‌اندازی سریع با Docker Compose

پیش‌نیاز: Docker 24+ و Docker Compose v2.

```bash
# ۱) تولید رازهای امن (هرکدام حداقل ۳۲ بایت تصادفی)
export MAS_SECRET_KEY="$(openssl rand -hex 32)"
export MAS_REALTIME_SECRET="$(openssl rand -hex 32)"
export DB_PASSWORD="$(openssl rand -hex 16)"

# ۲) ساخت و اجرای سرویس‌ها
docker compose up -d --build

# ۳) ساخت کاربر مدیر (کاربر را ابتدا در رابط وب ثبت‌نام کنید یا از گزینهٔ رمز استفاده کنید)
docker compose exec app php artisan mas:create-admin admin --password='Strong-Password-123!'
```

سامانه روی `http://localhost:8080` در دسترس است (با `WEB_PORT=9090` قابل تغییر است). مایگریشن‌ها هنگام بالا آمدن کانتینر `app` به‌صورت خودکار در `docker-entrypoint.sh` اجرا می‌شوند.

### تولید (HTTPS)
پشت TLS termination (مثلاً Cloudflare، Caddy یا Nginx میزبان):
- `APP_URL=https://your-domain.example`
- `MAS_PUBLIC_BASE_URL=https://your-domain.example`
- `MAS_COOKIE_SECURE=true`
- `WEB_PORT=127.0.0.1:8080` (یا فقط شبکهٔ داخلی) و پروکسی پشتی با پشتیبانی WebSocket

---

## راه‌اندازی محلی (بدون Docker)

پیش‌نیازها:
- **PHP 8.2+** با افزونه‌های `pdo_pgsql` (یا `pdo_mysql` / `pdo_sqlite`)، `mbstring`, `openssl`, `zip`, `dom`, `xml`, `xmlreader`, `fileinfo`, `curl` و **Argon2id** (`sodium`/`password_hash` با Argon2id).
- **Composer 2**
- **Node.js 20+**

### ۱) بک‌اند لاراول

```bash
cp .env.example .env
composer install --no-dev --optimize-autoloader

php artisan key:generate
# مقدار MAS_SECRET_KEY را با خروجی `openssl rand -hex 32` در .env پر کنید.

# برای توسعهٔ سریع با SQLite:
# DB_CONNECTION=sqlite و ساخت فایل database/database.sqlite
touch database/database.sqlite

php artisan migrate --force
php artisan serve --host=0.0.0.0 --port=8000
```

### ۲) سرور سیگنالینگ Node

```bash
cd signaling-server
cp .env.example .env
npm ci
# در .env: MAS_REALTIME_SECRET را دقیقاً برابر بک‌اند قرار دهید
# و MAS_PHP_INTERNAL_URL=http://127.0.0.1:8000 تنظیم کنید.
npm start        # گوش دادن روی 0.0.0.0:8787
```

در بک‌اند:
- `MAS_REALTIME_INTERNAL_URL=http://127.0.0.1:8787`
- `MAS_REALTIME_WS_URL=ws://localhost:8787/ws` (در توسعهٔ جداگانه؛ در پروداکشن هم‌دامنه خالی بگذارید تا `/ws` استفاده شود)

### ۳) زمان‌بند نگهداری

در پروداکشن بدون کانتینر `scheduler`، یکی از دو مورد زیر را اجرا کنید:
```bash
php artisan schedule:work
# یا در cron هر دقیقه:
* * * * * cd /path/to/MAS && php artisan schedule:run >> /dev/null 2>&1
```

---

## پروکسی وب‌سوکت `/ws`

کلاینت مرورگر اگر `ws_url` خالی برگردد، به‌طور خودکار به `wss://<same-host>/ws` وصل می‌شود. سرور وب باید `/ws` را با هدرهای Upgrade به پورت `8787` پروکسی کند.

### Nginx (موجود در `deploy/nginx.conf`)

```nginx
location /ws {
    proxy_pass http://signaling:8787;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_read_timeout 3600s;
    proxy_send_timeout 3600s;
}
```

### Apache (`mod_proxy` + `mod_proxy_wstunnel`)

```apache
ProxyPreserveHost On
RewriteEngine On
RewriteCond %{HTTP:Upgrade} =websocket [NC]
RewriteCond %{HTTP:Connection} upgrade [NC]
RewriteRule ^/?ws/?$ "ws://127.0.0.1:8787/ws" [P,L]
```
(نسخهٔ سازگار با `.htaccess` در `public_html/.htaccess` قرار دارد.)

### سرور وب‌سوکت خارجی / دامنهٔ جدا
اگر پروکسی `/ws` ممکن نیست، Node را روی یک زیردامنه (مثلاً `wss://rt.example.com/ws`) مستقر کنید و در `.env` بک‌اند تنظیم کنید:
```dotenv
MAS_REALTIME_WS_URL=wss://rt.example.com/ws
```
و در Node مبداً مجاز را محدود کنید:
```dotenv
MAS_WS_ALLOWED_ORIGINS=https://your-domain.example
```

> اگر سرور Node موقتاً در دسترس نباشد، API لاراول بدون خطا به کار خود ادامه می‌دهد و فرانت‌اند می‌تواند از پولینگ شرطی `ETag` استفاده کند.

---

## راه‌اندازی TURN (coturn)

اتصال مستقیم P2P در بسیاری از شبکه‌ها با STUN برقرار می‌شود، اما برای NAT متقارن/فایروال‌های سازمانی TURN لازم است.

۱. فایل نمونه را کپی کنید:
```bash
cp deploy/coturn/turnserver.conf.example deploy/coturn/turnserver.conf
```
۲. یک راز تولید کرده و **همین رشتهٔ دقیق** را در هر دو جا قرار دهید:
```bash
export MAS_TURN_SECRET="$(openssl rand -hex 32)"
```
- در `turnserver.conf`:
  ```ini
  use-auth-secret
  static-auth-secret=<MAS_TURN_SECRET>
  realm=turn.your-domain.example
  ```
- در `.env` بک‌اند:
  ```dotenv
  MAS_TURN_URLS=turn:turn.your-domain.example:3478?transport=udp,turn:turn.your-domain.example:3478?transport=tcp
  MAS_TURN_SECRET=<MAS_TURN_SECRET>
  ```
۳. اجرا در Docker:
```bash
docker compose --profile turn up -d coturn
```
۴. پورت‌های لازم روی فایروال:
- `3478/tcp` و `3478/udp` (کنترل TURN)
- `5349/tcp` (TLS در صورت فعال‌سازی `turns:`)
- بازهٔ رله UDP (پیش‌فرض `49152-65535/udp` یا همان `min-port`/`max-port` تنظیم‌شده در coturn)

لاراول با استاندارد TURN REST API (`username = "<expiry_unix>:mas<random>"` و `credential = base64(HMAC-SHA1(secret, username))`) اعتبارنامهٔ موقت ۱ ساعته می‌سازد (`MAS_TURN_TTL_SECONDS`). برای TURN شخص ثالث با نام کاربری/رمز ثابت، از `MAS_TURN_USERNAME` و `MAS_TURN_CREDENTIAL` استفاده کنید.

---

## استقرار روی هاست اشتراکی (cPanel / Apache)

- ریشهٔ وب (`public_html/`) هم SPA و هم `index.php` لاراول را سرو می‌کند؛ `.htaccess` مسیرهای `/api/*`، `/health` و `/ready` را به لاراول و بقیه را به `index.html` می‌فرستد.
- محتوای پوشهٔ `public/` لاراول در `public_html/` قرار می‌گیرد و در `public_html/index.php` مسیر `../vendor/autoload.php` و `../bootstrap/app.php` (یا مسیر نصب لاراول خارج از `public_html`) تنظیم می‌شود.
- دسترسی نوشتن به `storage/` و `bootstrap/cache/` لازم است.
- **محدودیت‌ها در هاست اشتراکی معمولی:**
  - اجرای دائمی Node.js معمولاً ممکن نیست (مگر CloudLinux Node.js Selector یا VPS جداگانه). در این حالت:
    - بدون Node: قابلیت‌های اصلی و تایمر از طریق HTTP کار می‌کنند ولی اشتراک صفحهٔ زنده و push لحظه‌ای غیرفعال می‌ماند.
    - با Node خارجی: سرویس `signaling-server` را روی یک VPS کوچک اجرا کنید، `MAS_REALTIME_INTERNAL_URL` را به آدرس HTTPS آن و `MAS_REALTIME_WS_URL` را به `wss://rt.example.com/ws` بدهید. وب‌هوک `MAS_PHP_INTERNAL_URL` در VPS باید به `https://your-domain.example` اشاره کند.
  - `exec`/`proc_open` یا حجم آپلود PHP ممکن است محدود باشد؛ سقف آپلود را با `MAS_MAX_UPLOAD_MB` و مدیر سایت هماهنگ کنید.
- cron نگهداری در cPanel:
  ```cron
  */5 * * * * /usr/local/bin/php /home/USER/mas/artisan mas:maintenance >> /dev/null 2>&1
  ```

---

## متغیرهای محیطی

| متغیر | پیش‌فرض | توضیح |
|---|---|---|
| `MAS_SECRET_KEY` | — (الزامی در تولید) | راز اصلی HMAC توکن‌ها؛ حداقل ۳۲ کاراکتر |
| `MAS_PUBLIC_BASE_URL` | خالی | دامنهٔ عمومی برای ساخت لینک تماشاگر |
| `MAS_COOKIE_SECURE` | `true` در production | کوکی فقط روی HTTPS |
| `MAS_STORAGE_BACKEND` | `local` | `local` یا `s3` |
| `MAS_STORAGE_DIR` | `storage/app/uploads` | مسیر ذخیرهٔ فایل‌ها و ضبط‌ها |
| `MAS_MAX_UPLOAD_MB` | `50` | سقف حجم فایل آپلودی |
| `HASH_DRIVER` | `argon2id` | در تست‌ها/هاست‌های فاقد Argon2 می‌توان `bcrypt` گذاشت |
| `MAS_REALTIME_WS_URL` | خالی | آدرس عمومی WS؛ اگر خالی باشد `/ws` هم‌دامنه |
| `MAS_REALTIME_INTERNAL_URL` | `http://127.0.0.1:8787` | آدرس داخلی Node از دید PHP |
| `MAS_REALTIME_SECRET` | از `MAS_SECRET_KEY` | راز مشترک PHP ↔ Node (حداقل ۳۲ کاراکتر) |
| `MAS_REALTIME_TICKET_TTL_SECONDS` | `120` | عمر بلیت اتصال WebSocket |
| `MAS_REALTIME_SHARE_TICKET_TTL_SECONDS` | `7200` | عمر بلیت پخش صفحه‌نمایش |
| `MAS_STUN_URLS` | `stun:stun.l.google.com:19302` | فهرست STUN جداشده با کاما |
| `MAS_TURN_URLS` | خالی | فهرست TURN (`turn:` / `turns:`) |
| `MAS_TURN_SECRET` | خالی | راز مشترک `static-auth-secret` در coturn |
| `MAS_TURN_USER_PREFIX` | `mas` | پیشوند نام کاربری موقت TURN |
| `MAS_TURN_TTL_SECONDS` | `3600` | عمر اعتبارنامهٔ موقت TURN |
| `MAS_TURN_USERNAME` / `MAS_TURN_CREDENTIAL` | خالی | اعتبارنامهٔ ثابت TURN (جایگزین `MAS_TURN_SECRET`) |

متغیرهای سهمیهٔ پیش‌فرض (`MAS_MAX_ROOMS_PER_USER`, `MAS_MAX_USER_STORAGE_MB`, `MAS_MAX_ROOM_STORAGE_MB`, `MAS_MAX_ROOM_CAPACITY`, ...) از **داشبورد مدیریت → تنظیمات سایت** نیز قابل تغییرند (مقادیر ذخیره‌شده در دیتابیس بر مقدار پیش‌فرض `.env` اولویت دارند).

---

## مرور API نسخهٔ ۲

تمام پاسخ‌های خطا پوشش یکنواخت زیر را دارند:
```json
{ "ok": false, "error": { "code": "MACHINE_READABLE_CODE", "message": "متن ترجمه‌شده", "details": {} } }
```
انتخاب زبان با هدر `X-Mas-Locale` یا `Accept-Language`، پارامتر `?lang=`، تنظیمات کاربر و در نهایت پیش‌فرض سایت انجام می‌شود. پاسخ‌های API هدر `Content-Language` دارند.

| گروه | متد و مسیر | دسترسی |
|---|---|---|
| بوت‌استرپ | `GET /api/bootstrap` (کاتالوگ مدها، زبان‌ها، تنظیمات عمومی سایت، اعلان) | عمومی |
| احراز هویت | `POST /api/auth/register`، `login`، `logout`، `recover-password`، `GET /api/auth/me` | عمومی / نشست |
| تنظیمات کاربر | `GET /api/settings`، `PATCH /api/settings` (زبان، تم، ترجیحات، `default_room_settings`) | کاربر |
| اتاق‌ها | `POST /api/rooms` (با `room_mode`, `mode_settings`)، `GET /api/rooms/{id}`، `PUT /api/rooms/{id}`، `DELETE` | مالک |
| تایمر و فازها | `GET /api/rooms/{id}/timer/state`، `POST /api/rooms/{id}/timer/action` (`start`, `pause`, `finish`, `start_phase`, `end_phase`, `next`, `previous`, ...) | مالک / عمومی (GET) |
| صف درخواست صحبت | `POST /api/public/{token}/hands`، `DELETE .../hands/{id}` (مهمان با `client_key`)<br>`GET /api/rooms/{id}/hands`، `POST /api/rooms/{id}/hands/{id}/resolve` (`approve`/`reject`) | مهمان / مالک |
| یادداشت‌های جلسه | `GET|POST /api/rooms/{id}/notes`، `PATCH|DELETE /api/rooms/{id}/notes/{noteId}` | مالک |
| اکسل سخنرانان | `GET /api/rooms/{id}/speakers/import-template`، `GET .../speakers/export?format=xlsx\|csv&lang=fa\|en\|ar`<br>`POST /api/rooms/{id}/speakers/import` (`file`, `mode=append\|replace`, `dry_run`, `capacity_policy=fit\|expand`) | مالک |
| اشتراک صفحه (مالک) | `GET /api/rooms/{id}/screen-share`، `POST .../screen-share/start`، `POST .../screen-share/stop` | مالک |
| اشتراک صفحه (سخنران) | `POST /api/public/{token}/speaker/screen-share/start`، `POST .../stop` | Bearer سخنران |
| بلیت Realtime | `GET /api/realtime/ticket` (کاربر)، `GET /api/realtime/public/{token}/ticket` (تماشاگر)، `GET /api/realtime/speaker/{token}/ticket` | متناظر |
| گزارش PDF | `GET /api/rooms/{id}/report/pdf`، `GET /api/public/{token}/report/pdf?lang=fa\|en\|ar` | مالک / عمومی |
| پشتیبانی کاربر | `GET|POST /api/support/threads`، `GET /api/support/threads/{id}`، `POST .../messages`، `PATCH /api/support/threads/{id}` (بستن/بازکردن)، `GET /api/support/unread` | کاربر |
| مدیریت سایت | `GET|PATCH /api/admin/site-settings` | مدیر |
| مدیریت کاربران | `PATCH /api/admin/users/{id}` (نقش، فعال/غیرفعال، سهمیه‌ها)، `DELETE /api/admin/users/{id}`، `POST /api/admin/users/{id}/reset-password` | مدیر |
| آمار و پشتیبانی مدیر | `GET /api/admin/analytics?days=30`، `GET /api/admin/audit-logs/export`، `GET /api/admin/support/threads`، `POST /api/admin/support/threads/{id}/messages`، `PATCH .../{id}` | مدیر |
| وب‌هوک داخلی Node | `POST /api/internal/realtime/verify-share`، `POST /api/internal/realtime/publisher-disconnected` | امضای `X-MAS-Signature` |

---

## کلاینت مرورگر Realtime/WebRTC

ماژول `resources/js/lib/masRealtime.js` بدون وابستگی خارجی است و مستقیماً در React/Vite قابل import است:

```js
import {
  MasRealtimeSocket,
  MasScreenSharePublisher,
  MasScreenShareViewer,
} from './lib/masRealtime.js';

// ۱) اتصال مدیر اتاق و دریافت رویدادهای زنده
const socket = new MasRealtimeSocket({ ticketUrl: '/api/realtime/ticket' });
socket.on('*', (eventName, payload) => {
  // timer.state, room.updated, hand.raise, screen_share.state, support.message, ...
});
socket.connect();
socket.subscribeRoom(roomId);

// ۲) پخش صفحه‌نمایش (مدیر)
const publisher = new MasScreenSharePublisher({
  socket,
  roomId,
  startUrl: `/api/rooms/${roomId}/screen-share/start`,
  stopUrl: `/api/rooms/${roomId}/screen-share/stop`,
});
await publisher.start({ withAudio: false });
// توقف: await publisher.stop() — یا دکمهٔ «Stop sharing» خود مرورگر

// ۳) تماشاگر (در صفحهٔ /public/:token)
const viewerSocket = new MasRealtimeSocket({
  ticketUrl: `/api/realtime/public/${publicToken}/ticket`,
});
const viewer = new MasScreenShareViewer({ socket: viewerSocket, videoElement: videoRef.current });
viewerSocket.connect();
viewer.start();
```

جزئیات پروتکل WebSocket در [`signaling-server/README.md`](signaling-server/README.md) مستند شده است.

---

## تست‌ها

### بک‌اند PHP (۶۱ تست Unit + Feature)
```bash
composer install          # نصب dev dependencies شامل phpunit ^11.5
php artisan test
# یا فقط تست‌های v2:
php artisan test --filter='RoomModes|SpeakerSpreadsheet|ScreenShareAndRealtime|SettingsSupportAdminV2|SpreadsheetAndLocale'
```
تست‌ها روی SQLite درون‌حافظه (`:memory:`) و `HASH_DRIVER=bcrypt` اجرا می‌شوند و به دیتابیس یا فایل‌های واقعی دست نمی‌زنند.

### سرور سیگنالینگ + کلاینت WebRTC مرورگر (۵ تست)
```bash
cd signaling-server
npm ci
npm test
```
این مجموعه علاوه بر تست‌های سرور، ماژول واقعی `masRealtime.js` را به سرور Node بالاآمده وصل کرده و تبادل کامل `offer → answer → ICE` و توقف پخش را آزمایش می‌کند.

---

## چک‌لیست امنیتی پیش از انتشار

- [ ] `APP_DEBUG=false` و `MAS_ENV=production`
- [ ] `MAS_SECRET_KEY` و `MAS_REALTIME_SECRET` تصادفی و حداقل ۳۲ کاراکتر
- [ ] `MAS_COOKIE_SECURE=true` پشت HTTPS
- [ ] حذف فایل‌های باقی‌ماندهٔ عیب‌یابی از وب‌روت در هاست‌های قدیمی (مانند `public_html/setup_admin.php`، `zz-upload-test.txt`، آرشیوهای `.zip` و لاگ‌های متنی داخل `public_html/`)
- [ ] اجرای منظم `mas:maintenance` از طریق `scheduler` یا cron
- [ ] پشتیبان‌گیری از دیتابیس و پوشهٔ آپلودها (`MAS_STORAGE_DIR`)
