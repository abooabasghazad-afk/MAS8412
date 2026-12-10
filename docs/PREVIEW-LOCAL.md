# دیدن نسخهٔ جدید قبل از استقرار (پیش‌نمایش واقعی)

سه راه دارید؛ از ساده به کامل:

| راه | نیازمندی | چه چیزی را نشان می‌دهد |
| --- | --- | --- |
| ۰) پیش‌نمایش سریع محلی | Node.js | ظاهر و جریان کامل UI با داده‌های نمونه (بدون PHP) |
| ۱) اجرا روی کامپیوتر خودتان | PHP 8.2+، Composer | سایت واقعی: ثبت‌نام، ورود، اتاق، اکسل، پنل مدیریت |
| ۲) استیجینگ روی هاست (زیردامنه) | همان هاست فعلی | همان چیزی که بعد از استقرار می‌بینید، با کپی دادهٔ واقعی |

### راه ۰ — پیش‌نمایش سریع (بدون PHP)

اگر فقط می‌خواهید ظاهر و جریان صفحه‌ها را ببینید:

```bash
cd frontend && npm install && npm run build && cd ..
node tools/preview/mock-server.mjs      # http://127.0.0.1:3000
```

این سرور بیلد `frontend/dist` را سرو می‌کند و همهٔ `/api/*` را با داده‌های نمونه جواب می‌دهد
(ورود خودکار، بدون ذخیره‌سازی). برای خروج و دیدن صفحهٔ ورود، از نوار بالا «خروج» بزنید.
پورت با `PORT=4000 node tools/preview/mock-server.mjs` قابل تغییر است.

---

## راه ۱ — اجرا روی کامپیوتر خودتان

### ۱.۱ پیش‌نیازها

- PHP 8.2 یا بالاتر با افزونه‌های: `pdo_mysql` (یا `pdo_sqlite`)، `mbstring`، `fileinfo`، `zip`، `simplexml`، `gd`، `intl`
- Composer 2
- یکی از: MySQL/MariaDB **یا** SQLite (ساده‌ترین راه)

بررسی سریع:

```bash
php -v
php -m | grep -E 'pdo_|mbstring|zip|simplexml|gd|fileinfo'
composer --version
```

### ۱.۲ آماده‌سازی پروژه

```bash
cd /path/to/MAS8412          # ریشهٔ پروژه (همان‌جا که composer.json هست)
composer install
cp .env.example .env
php artisan key:generate
```

### ۱.۳ تنظیم `.env` برای اجرای محلی

حداقل این مقادیر را تغییر دهید:

```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8080

# ساده‌ترین حالت: SQLite (نیازی به نصب MySQL نیست)
DB_CONNECTION=sqlite

# اگر MySQL/MariaDB دارید، این‌ها را جای خط بالا بگذارید:
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=mas_local
# DB_USERNAME=root
# DB_PASSWORD=

# در کامپیوتر شخصی Redis معمولاً نیست:
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync

# کلید ۶۴ نویسه‌ای (hex). ساخت:
#   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
MAS_SECRET_KEY=...۶۴ نویسه...

# محل فایل‌های آپلودی (نسبت به ریشهٔ پروژه)
MAS_STORAGE_DIR=uploads
MAS_COOKIE_SECURE=false
```

ساخت فایل دیتابیس SQLite و پوشه‌های لازم:

```bash
# لینوکس / مک
touch database/database.sqlite
mkdir -p uploads storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache uploads
```

```powershell
# ویندوز (PowerShell)
New-Item database/database.sqlite -ItemType File -Force
New-Item uploads, storage/framework/cache, storage/framework/sessions, storage/framework/views, storage/logs, bootstrap/cache -ItemType Directory -Force
```

### ۱.۴ اجرای مهاجرت‌ها

```bash
php artisan migrate --force
```

### ۱.۵ روشن‌کردن سایت

فایل `public_html/router.php` اضافه شده تا بدون Apache هم همان رفتار `.htaccess` را داشته باشید
(`/api` به لاراول، بقیه به React):

```bash
php -S 127.0.0.1:8080 -t public_html public_html/router.php
```

سپس در مرورگر: **http://127.0.0.1:8080**

> `localhost` از نظر مرورگر «اتصال امن» است، پس میکروفون و ضبط صدا هم روی همین آدرس کار می‌کند.
> برای آزمایش اشتراک صفحه بین دو دستگاه در شبکهٔ محلی، آدرس را با IP بزنید (مثلاً `http://192.168.1.20:8080`)
> که در آن حالت HTTPS معتبر لازم است یا باید از TURN/تنظیمات مرورگر استفاده کنید.

### ۱.۶ ساخت حساب مدیر

1. از `/register` یک کاربر بسازید (مثلاً `admin`).
2. نقشش را مدیر کنید:

```bash
php artisan tinker --execute="\App\Models\User::where('username','admin')->update(['role'=>'admin']);"
```

یا با SQL (اگر MySQL دارید):

```sql
UPDATE users SET role = 'admin' WHERE username = 'admin';
```

سپس با همان حساب وارد شوید؛ مسیر `/admin` باز می‌شود.

### ۱.۷ (جایگزین) اجرا با XAMPP روی ویندوز

1. پروژه را در `C:\mas` بگذارید (نه داخل `htdocs`).
2. در `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

```apache
<VirtualHost *:80>
    ServerName mas.local
    DocumentRoot "C:/mas/public_html"
    <Directory "C:/mas/public_html">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

3. در `C:\Windows\System32\drivers\etc\hosts` این خط را اضافه کنید:

```
127.0.0.1   mas.local
```

4. در `httpd.conf` مطمئن شوید `LoadModule rewrite_module` فعال است؛ سپس Apache را ری‌استارت کنید.
5. آدرس: **http://mas.local** (در این حالت به `php -S` و `router.php` نیازی نیست).

### ۱.۸ تست‌های خودکار (اختیاری)

```bash
php artisan test
```

---

## راه ۲ — استیجینگ روی هاست (قبل از جای‌گزینی سایت اصلی)

این روش دقیقاً همان محیط production است، ولی سایت اصلی دست‌نخورده می‌ماند.

1. **زیردامنه بسازید** (مثلاً `test.example.com`) با Document Root جدا.
   > حتماً زیردامنه باشد، نه زیرپوشه؛ چون فرانت‌اند از مسیرهای مطلق مثل `/assets/...` و `/api/...` استفاده می‌کند.
2. نسخهٔ کامل پروژه را در پوشهٔ زیردامنه آپلود کنید؛ به‌طوری که `public_html/` همان Document Root باشد.
3. **یک دیتابیس جدا** بسازید (مثلاً `mas_staging`) و در `.env` زیردامنه تنظیم کنید.
4. کپی دادهٔ واقعی برای تست:

```bash
mysqldump -u USER -p MAS_DB > prod_copy.sql
mysql -u USER -p mas_staging < prod_copy.sql
```

5. روی سرور:

```bash
cd ~/test.example.com
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
```

6. `test.example.com` را باز کنید و چک‌لیست پایین را اجرا کنید.
7. اگر همه‌چیز درست بود، همین مراحل را روی سایت اصلی انجام دهید (`docs/UPDATE-V2.md`).

> برای میکروفون/اشتراک صفحه در استیجینگ، HTTPS معتبر لازم است (گواهی Let's Encrypt برای زیردامنه).

---

## چک‌لیست تست قبل از استقرار

- [ ] ثبت‌نام/ورود/خروج و بازیابی رمز با کد بازیابی
- [ ] ساخت اتاق با هر ۶ حالت؛ ویرایش حالت و ذخیرهٔ تیم‌ها و ثانیهٔ پاسخ
- [ ] صفحهٔ پخش: شروع/توقف تایمر، جابه‌جایی سخنران، ضبط صدا
- [ ] اتاق «مناظره»: دکمهٔ «شروع تایمر پاسخ» و شمارش معکوس
- [ ] اتاق «ارائه»: «اشتراک صفحه» از مدیر و دیدن تصویر در `/public/TOKEN`
- [ ] اتاق «انتخابات»: رأی‌دادن تماشاگر، نتایج زنده، بازنشانی
- [ ] اتاق «کلاس»: شمارش حضور و مدیریت پرسش‌ها
- [ ] اکسل: دانلود قالب، ورود فایل با پیش‌نمایش، انتخاب افزودن/جایگزینی، خروجی
- [ ] پنل مدیریت: هر ۷ تب، ویرایش/حذف کاربر و اتاق، پاسخ به تیکت، تغییر تنظیمات سایت
- [ ] تغییر زبان فارسی/انگلیسی/عربی + راست‌به‌چپ شدن صحیح همهٔ صفحات
- [ ] موبایل: فهرست اتاق‌ها، جزئیات اتاق، مودال‌ها، نوار بالا، دکمهٔ شناور پشتیبانی
- [ ] ارسال تیکت از دکمهٔ شناور و پاسخ مدیر

---

## نکات رایج

| مشکل | علت / راه‌حل |
| --- | --- |
| صفحهٔ سفید یا ۴۰۴ روی `/rooms` | `mod_rewrite` خاموش است یا `AllowOverride All` تنظیم نشده |
| `Class "ZipArchive" not found` هنگام اکسل | افزونهٔ `zip` فعال نیست (`php -m`) |
| `simplexml` در اکسل | افزونهٔ `SimpleXML` فعال نیست |
| خطای ۵۰۰ بعد از آپلود | `storage/` و `bootstrap/cache/` نوشتنی نیستند؛ `php artisan optimize:clear` |
| میکروفون کار نمی‌کند | باید HTTPS باشد یا `localhost` (استثنای مرورگر) |
| اشتراک صفحه به تماشاگر نمی‌رسد | TURN لازم است: `MAS_TURN_URL` / `MAS_TURN_USERNAME` / `MAS_TURN_CREDENTIAL` در `.env` و `php artisan config:cache` |
| ورود انجام می‌شود ولی سریع خارج می‌شوم | `MAS_SECRET_KEY` خالی یا کمتر از ۳۲ نویسه است |
| دیتابیس خطای `after` روی SQLite | نیازی به کار نیست؛ SQLite این گزینه را نادیده می‌گیرد |

---

## بازگشت سریع

فایل‌های قبلی و دیتابیس را قبل از جای‌گزینی نگه دارید:

```bash
mysqldump -u USER -p MAS_DB > backup_before_v2.sql
```

برای برگشت: فایل‌های قبلی را بازگردانید و در صورت نیاز:

```bash
php artisan migrate:rollback --step=1
```

> مهاجرت جدید فقط جدول/ستون اضافه می‌کند؛ دادهٔ جدول‌های قبلی دست‌نخورده می‌ماند.
