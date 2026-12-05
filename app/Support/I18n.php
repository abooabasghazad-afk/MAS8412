<?php

namespace App\Support;

/**
 * ترجمهٔ پیام‌های دامنه (که برای سازگاری کامل با نسخهٔ قبل به فارسی در سرویس‌ها
 * نوشته شده‌اند) به انگلیسی و عربی در لبهٔ خروجی HTTP، بدون تغییر error.code.
 */
class I18n
{
    private const EXACT = [
        'لطفاً ابتدا وارد حساب کاربری خود شوید.' => ['Please sign in to your account first.', 'يرجى تسجيل الدخول إلى حسابك أولاً.'],
        'حساب کاربری شما غیرفعال شده است.' => ['Your account has been deactivated.', 'تم تعطيل حسابك.'],
        'حساب کاربری فعال نیست.' => ['The user account is not active.', 'حساب المستخدم غير نشط.'],
        'نام کاربری یا رمز عبور اشتباه است.' => ['Incorrect username or password.', 'اسم المستخدم أو كلمة المرور غير صحيحة.'],
        'نام کاربری یا کد بازیابی معتبر نیست.' => ['Invalid username or recovery code.', 'اسم المستخدم أو رمز الاسترداد غير صالح.'],
        'نشست نامعتبر است یا منقضی شده است.' => ['The session is invalid or has expired.', 'الجلسة غير صالحة أو منتهية الصلاحية.'],
        'نشست شما به دلیل عدم فعالیت منقضی شده است.' => ['Your session expired due to inactivity.', 'انتهت جلستك بسبب عدم النشاط.'],
        'نشست شما به حداکثر طول مجاز رسیده است. لطفاً دوباره وارد شوید.' => ['Your session reached its maximum lifetime. Please sign in again.', 'بلغت جلستك الحد الأقصى للمدة. يرجى تسجيل الدخول مجدداً.'],
        'توکن نشست ارائه نشده است.' => ['No session token was provided.', 'لم يتم تقديم رمز الجلسة.'],
        'این نام کاربری قبلاً ثبت شده است.' => ['This username is already taken.', 'اسم المستخدم هذا مسجل مسبقاً.'],
        'نام کاربری باید دست‌کم شامل یک حرف یا عدد باشد.' => ['Username must contain at least one letter or number.', 'يجب أن يحتوي اسم المستخدم على حرف أو رقم واحد على الأقل.'],
        'رمز عبور فعلی نادرست است.' => ['The current password is incorrect.', 'كلمة المرور الحالية غير صحيحة.'],
        'رمز عبور جدید نمی‌تواند با رمز عبور فعلی یکسان باشد.' => ['The new password must differ from the current password.', 'يجب أن تختلف كلمة المرور الجديدة عن الحالية.'],
        'رمز عبور باید بین ۸ تا ۱۲۸ کاراکتر باشد.' => ['Password must be between 8 and 128 characters.', 'يجب أن تتكون كلمة المرور من 8 إلى 128 حرفاً.'],
        'رمز عبور جدید باید بین ۸ تا ۱۲۸ کاراکتر باشد.' => ['The new password must be between 8 and 128 characters.', 'يجب أن تتكون كلمة المرور الجديدة من 8 إلى 128 حرفاً.'],
        'ثبت‌نام کاربر جدید موقتاً توسط مدیر سایت غیرفعال است.' => ['New user registration is temporarily disabled by the site administrator.', 'التسجيل الجديد معطل مؤقتاً من قبل مدير الموقع.'],
        'دسترسی به این بخش نیازمند سطح کاربری مدیر (Admin) است.' => ['Administrator access is required for this section.', 'يتطلب الوصول إلى هذا القسم صلاحيات المدير.'],
        'اتاق مورد نظر یافت نشد.' => ['Room not found.', 'الغرفة غير موجودة.'],
        'اتاق یافت نشد.' => ['Room not found.', 'الغرفة غير موجودة.'],
        'اتاق عمومی یافت نشد یا دسترسی عمومی غیرفعال شده است.' => ['Public room not found or public access is disabled.', 'الغرفة العامة غير موجودة أو تم تعطيل الوصول العام.'],
        'لینک تماشاگر نامعتبر است.' => ['Invalid viewer link.', 'رابط المشاهدة غير صالح.'],
        'نام اتاق نمی‌تواند خالی باشد.' => ['Room name cannot be empty.', 'لا يمكن أن يكون اسم الغرفة فارغاً.'],
        'ابتدا دسترسی عمومی اتاق را فعال کنید.' => ['Enable public access for the room first.', 'يرجى تفعيل الوصول العام للغرفة أولاً.'],
        'سخنران مورد نظر یافت نشد.' => ['Speaker not found.', 'المتحدث غير موجود.'],
        'سخنران مورد نظر متعلق به این اتاق نیست.' => ['Speaker does not belong to this room.', 'المتحدث لا ينتمي إلى هذه الغرفة.'],
        'ابتدا حالت سخنران را در تنظیمات اتاق فعال کنید.' => ['Enable speaker mode in room settings first.', 'يرجى تفعيل وضع المتحدث في إعدادات الغرفة أولاً.'],
        'کد سخنران نادرست است یا حالت سخنران فعال نیست.' => ['Incorrect speaker code or speaker mode is disabled.', 'رمز المتحدث غير صحيح أو وضع المتحدث غير مفعل.'],
        'نشست سخنران منقضی شده یا با ورود دستگاه دیگری جایگزین شده است.' => ['Speaker session expired or was replaced by another device.', 'انتهت جلسة المتحدث أو تم استبدالها بجهاز آخر.'],
        'نشست سخنران معتبر نیست.' => ['Invalid speaker session.', 'جلسة المتحدث غير صالحة.'],
        'مالک اتاق آپلود فایل توسط سخنران را فعال نکرده است.' => ['The room owner has not enabled speaker file uploads.', 'لم يفعّل مالك الغرفة رفع الملفات من قبل المتحدثين.'],
        'نمایش فایل‌های زنده در این اتاق مجاز نیست.' => ['Live files are not allowed in this room.', 'عرض الملفات المباشرة غير مسموح في هذه الغرفة.'],
        'فایل مورد نظر یافت نشد.' => ['File not found.', 'الملف غير موجود.'],
        'فایل ارسالی یافت نشد.' => ['No uploaded file was found.', 'لم يتم العثور على ملف مرفوع.'],
        'تایمر در حال اجراست.' => ['The timer is already running.', 'المؤقت يعمل بالفعل.'],
        'هیچ سخنرانی برای شروع در این اتاق وجود ندارد.' => ['There is no speaker to start in this room.', 'لا يوجد متحدث للبدء في هذه الغرفة.'],
        'سخنرانی فعلی یافت نشد.' => ['Current speaker not found.', 'المتحدث الحالي غير موجود.'],
        'سخنرانی یافت نشد.' => ['Speaker not found.', 'المتحدث غير موجود.'],
        'این سخنران پایان یافته است. ابتدا او را از فریز خارج کنید.' => ['This speaker has finished. Unfreeze them first.', 'انتهى دور هذا المتحدث. قم بإلغاء تجميده أولاً.'],
        'این سخنران پایان یافته است.' => ['This speaker has finished.', 'انتهى دور هذا المتحدث.'],
        'ابتدا دربارهٔ ادامهٔ زمان اضافه تصمیم بگیرید.' => ['Decide about continuing overtime first.', 'يرجى اتخاذ قرار بشأن استمرار الوقت الإضافي أولاً.'],
        'برای ادامهٔ زمان اضافه از گزینهٔ «ادامه» استفاده کنید.' => ['Use "Continue" to resume overtime.', 'استخدم "متابعة" لاستئناف الوقت الإضافي.'],
        'در حال حاضر تصمیمی برای زمان اضافه مورد نیاز نیست.' => ['No overtime decision is currently required.', 'لا حاجة لاتخاذ قرار بشأن الوقت الإضافي حالياً.'],
        'امکان از سرگیری وجود ندارد.' => ['Cannot resume right now.', 'لا يمكن الاستئناف حالياً.'],
        'دستور تایمر نامعتبر است.' => ['Invalid timer action.', 'إجراء المؤقت غير صالح.'],
        'شناسهٔ سخنران الزامی است.' => ['Speaker ID is required.', 'معرف المتحدث مطلوب.'],
        'وضعیت اتاق تغییر کرده است؛ لطفاً اطلاعات اتاق را تازه‌سازی کنید.' => ['Room state changed; please refresh the room data.', 'تغيرت حالة الغرفة؛ يرجى تحديث بيانات الغرفة.'],
        'این مرحله در حالت فعلی اتاق فعال نیست.' => ['This phase is not enabled in the current room mode.', 'هذه المرحلة غير مفعلة في وضع الغرفة الحالي.'],
        'مرحلهٔ فرعی در حال اجراست.' => ['The sub-phase timer is already running.', 'مؤقت المرحلة الفرعية يعمل بالفعل.'],
        'مرحلهٔ فرعی فعالی برای ازسرگیری وجود ندارد.' => ['There is no active sub-phase to resume.', 'لا توجد مرحلة فرعية نشطة للاستئناف.'],
        'زمان این مرحله به پایان رسیده است.' => ['Time for this phase has ended.', 'انتهى وقت هذه المرحلة.'],
        'حالت اتاق انتخاب‌شده معتبر نیست.' => ['The selected room mode is invalid.', 'وضع الغرفة المحدد غير صالح.'],
        'اشتراک صفحه‌نمایش در این اتاق غیرفعال است.' => ['Screen sharing is disabled in this room.', 'مشاركة الشاشة معطلة في هذه الغرفة.'],
        'اشتراک صفحه‌نمایش برای سخنران در این اتاق فعال نیست.' => ['Screen sharing for speakers is not enabled in this room.', 'مشاركة الشاشة للمتحدثين غير مفعلة في هذه الغرفة.'],
        'در حال حاضر مدیر اتاق در حال اشتراک صفحه است.' => ['The room owner is currently sharing their screen.', 'يقوم مدير الغرفة حالياً بمشاركة شاشته.'],
        'این نشست اشتراک صفحه متعلق به دستگاه شما نیست.' => ['This screen share session does not belong to your device.', 'جلسة مشاركة الشاشة هذه لا تخص جهازك.'],
        'بالا بردن دست در این اتاق فعال نیست.' => ['Raise hand is not enabled in this room.', 'رفع اليد غير مفعل في هذه الغرفة.'],
        'ارسال درخواست صحبت برای تماشاگران در این اتاق فعال نیست.' => ['Viewer speaking requests are not enabled in this room.', 'طلبات التحدث للمشاهدين غير مفعلة في هذه الغرفة.'],
        'برای بالا بردن دست، نام خود را وارد کنید.' => ['Enter your name to raise your hand.', 'أدخل اسمك لرفع يدك.'],
        'درخواست در حال انتظار یافت نشد.' => ['Pending request not found.', 'الطلب المعلق غير موجود.'],
        'امکان لغو این درخواست بدون کلید مرورگر وجود ندارد.' => ['Cannot cancel this request without its browser key.', 'لا يمكن إلغاء هذا الطلب بدون مفتاح المتصفح.'],
        'یادداشت‌های جلسه در این اتاق فعال نیست.' => ['Session notes are not enabled in this room.', 'ملاحظات الجلسة غير مفعلة في هذه الغرفة.'],
        'یادداشت یافت نشد.' => ['Note not found.', 'الملاحظة غير موجودة.'],
        'متن یادداشت نمی‌تواند خالی باشد.' => ['Note body cannot be empty.', 'لا يمكن أن يكون نص الملاحظة فارغاً.'],
        'بخش پشتیبانی موقتاً توسط مدیر سایت غیرفعال شده است.' => ['Support chat is temporarily disabled by the site administrator.', 'الدعم الفني معطل مؤقتاً من قبل مدير الموقع.'],
        'گفتگوی پشتیبانی یافت نشد.' => ['Support conversation not found.', 'محادثة الدعم غير موجودة.'],
        'موضوع گفتگو نمی‌تواند خالی باشد.' => ['Conversation subject cannot be empty.', 'لا يمكن أن يكون موضوع المحادثة فارغاً.'],
        'متن پیام نمی‌تواند خالی باشد.' => ['Message body cannot be empty.', 'لا يمكن أن يكون نص الرسالة فارغاً.'],
        'پیام نمی‌تواند بیش از ۴۰۰۰ نویسه باشد.' => ['Message cannot exceed 4,000 characters.', 'لا يمكن أن تتجاوز الرسالة 4000 حرف.'],
        'کاربر یافت نشد.' => ['User not found.', 'المستخدم غير موجود.'],
        'امکان غیرفعال کردن حساب کاربری خودتان وجود ندارد.' => ['You cannot deactivate your own account.', 'لا يمكنك تعطيل حسابك الخاص.'],
        'امکان تغییر نقش مدیریتی حساب خودتان وجود ندارد.' => ['You cannot change your own admin role.', 'لا يمكنك تغيير دورك الإداري.'],
        'امکان حذف حساب کاربری خودتان از پنل مدیریت وجود ندارد.' => ['You cannot delete your own account from the admin panel.', 'لا يمكنك حذف حسابك من لوحة الإدارة.'],
        'حداقل یک مدیر فعال باید در سامانه باقی بماند.' => ['At least one active administrator must remain in the system.', 'يجب أن يبقى مدير نشط واحد على الأقل في النظام.'],
        'شما تنها مدیر فعال سامانه هستید؛ پیش از حذف حساب، مدیر دیگری تعیین کنید.' => ['You are the only active admin; assign another admin before deleting your account.', 'أنت المدير النشط الوحيد؛ عيّن مديراً آخر قبل حذف حسابك.'],
        'برای خروج از دستگاه فعلی از دکمهٔ خروج از حساب استفاده کنید.' => ['Use Sign out to end the current device session.', 'استخدم تسجيل الخروج لإنهاء جلسة الجهاز الحالي.'],
        'پارامترهای صفحه‌بندی نامعتبر است.' => ['Invalid pagination parameters.', 'معاملات الترقيم غير صالحة.'],
        'درخواست امنیتی معتبر نیست. لطفاً صفحه را تازه‌سازی کنید.' => ['Invalid security token. Please refresh the page.', 'رمز الأمان غير صالح. يرجى تحديث الصفحة.'],
        'فایل اکسل ارسال نشده است.' => ['No spreadsheet file was uploaded.', 'لم يتم رفع ملف جدول بيانات.'],
        'فایل اکسل خالی است.' => ['The spreadsheet is empty.', 'ملف الجدول فارغ.'],
        'فقط فایل با فرمت .xlsx یا .csv پذیرفته می‌شود.' => ['Only .xlsx or .csv files are accepted.', 'يُقبل فقط ملفات .xlsx أو .csv.'],
        'حجم فایل اکسل نمی‌تواند بیش از ۵ مگابایت باشد.' => ['Spreadsheet size cannot exceed 5 MB.', 'لا يمكن أن يتجاوز حجم ملف الجدول 5 ميغابايت.'],
        'نام سخنران خالی است.' => ['Speaker name is empty.', 'اسم المتحدث فارغ.'],
        'سن باید عدد صحیح بین ۱ تا ۱۲۰ باشد.' => ['Age must be an integer between 1 and 120.', 'يجب أن يكون العمر عدداً صحيحاً بين 1 و120.'],
        'ترتیب نوبت باید عدد صحیح مثبت باشد.' => ['Turn order must be a positive integer.', 'يجب أن يكون ترتيب الدور عدداً صحيحاً موجباً.'],
        'هیچ سطر معتبری برای ورود در فایل یافت نشد.' => ['No valid speaker rows were found in the file.', 'لم يتم العثور على صفوف صالحة في الملف.'],
        'برای جایگزینی فهرست سخنرانان، ابتدا تایمر را متوقف و ضبط‌های فعال را پایان دهید.' => ['Stop the timer and finish active recordings before replacing speakers.', 'أوقف المؤقت وأنهِ التسجيلات النشطة قبل استبدال المتحدثين.'],
        'ارسال واکنش برای این جلسه موقتاً غیرفعال است.' => ['Reactions are temporarily disabled for this session.', 'التفاعلات معطلة مؤقتاً لهذه الجلسة.'],
        'صفحه یا منبع مورد نظر یافت نشد.' => ['The requested page or resource was not found.', 'الصفحة أو المورد المطلوب غير موجود.'],
        'خطای داخلی سرور رخ داده است. لطفاً بعداً تلاش کنید.' => ['An internal server error occurred. Please try again later.', 'حدث خطأ داخلي في الخادم. يرجى المحاولة لاحقاً.'],
        'ورودی نامعتبر است.' => ['Invalid input.', 'مدخلات غير صالحة.'],
        'درخواست نامعتبر است.' => ['Invalid request.', 'طلب غير صالح.'],
        'دادهٔ ارسالی با وضعیت فعلی سامانه تداخل دارد. لطفاً دوباره تلاش کنید.' => ['Submitted data conflicts with the current system state. Please retry.', 'تتعارض البيانات المرسلة مع الحالة الحالية للنظام. حاول مرة أخرى.'],
        'دیتابیس سامانه در دسترس نیست یا هنوز آماده نشده است. لطفاً چند لحظه بعد دوباره تلاش کنید.' => ['The database is unavailable. Please try again in a moment.', 'قاعدة البيانات غير متاحة حالياً. حاول بعد قليل.'],
        'خطایی در پردازش دیتابیس رخ داد. لطفاً دوباره تلاش کنید.' => ['A database error occurred. Please try again.', 'حدث خطأ في قاعدة البيانات. حاول مرة أخرى.'],
    ];

    private const CODE_FALLBACK = [
        'UNAUTHORIZED' => ['Authentication is required or your session has expired.', 'مطلوب تسجيل الدخول أو انتهت صلاحية جلستك.'],
        'FORBIDDEN' => ['You do not have permission to perform this action.', 'ليس لديك إذن لتنفيذ هذا الإجراء.'],
        'NOT_FOUND' => ['The requested resource was not found.', 'المورد المطلوب غير موجود.'],
        'QUOTA_EXCEEDED' => ['Your account or room storage/quota limit has been reached.', 'تم بلوغ حد الحصة أو التخزين لحسابك أو غرفتك.'],
        'RATE_LIMIT_EXCEEDED' => ['Too many requests. Please slow down and try again shortly.', 'طلبات كثيرة جداً. يرجى المحاولة بعد قليل.'],
        'VALIDATION_ERROR' => ['The submitted data is invalid.', 'البيانات المرسلة غير صالحة.'],
    ];

    public static function translate(string $message, ?string $code = null, ?string $locale = null): string
    {
        $locale = Mas::normalizeLocale($locale ?? app()->getLocale());
        if ($locale === 'fa' || $message === '') {
            return $message;
        }
        $idx = $locale === 'ar' ? 1 : 0;

        if (isset(self::EXACT[$message])) {
            return self::EXACT[$message][$idx];
        }

        // الگوهای پارامتردار
        if (preg_match('/^ظرفیت اتاق باید بین (\d+) تا (\d+) نفر باشد\.$/u', $message, $m)) {
            return $locale === 'ar'
                ? "يجب أن تكون سعة الغرفة بين {$m[1]} و{$m[2]} شخصاً."
                : "Room capacity must be between {$m[1]} and {$m[2]}.";
        }
        if (preg_match('/^نام اتاق نمی‌تواند بیش از (\d+) نویسه باشد\.$/u', $message, $m)) {
            return $locale === 'ar'
                ? "لا يمكن أن يتجاوز اسم الغرفة {$m[1]} حرفاً."
                : "Room name cannot exceed {$m[1]} characters.";
        }
        if (preg_match('/^نام سخنران نمی‌تواند بیش از (\d+) نویسه باشد\.$/u', $message, $m)) {
            return $locale === 'ar'
                ? "لا يمكن أن يتجاوز اسم المتحدث {$m[1]} حرفاً."
                : "Speaker name cannot exceed {$m[1]} characters.";
        }
        if (preg_match('/^توضیحات نمی‌تواند بیش از (\d+) نویسه باشد\.$/u', $message, $m)) {
            return $locale === 'ar'
                ? "لا يمكن أن تتجاوز الملاحظات {$m[1]} حرفاً."
                : "Description cannot exceed {$m[1]} characters.";
        }
        if (preg_match('/^شما به سقف مجاز ساخت اتاق \((\d+) اتاق\) رسیده‌اید\.$/u', $message, $m)) {
            return $locale === 'ar'
                ? "لقد وصلت إلى الحد الأقصى المسموح به من الغرف ({$m[1]} غرفة)."
                : "You have reached the maximum allowed number of rooms ({$m[1]}).";
        }
        if (preg_match('/^ظرفیت اتاق \((\d+) نفر\) پر است\./u', $message, $m)) {
            return $locale === 'ar'
                ? "سعة الغرفة ({$m[1]} شخصاً) ممتلئة. يرجى زيادة السعة أولاً."
                : "Room capacity ({$m[1]}) is full. Increase the room capacity first.";
        }
        if (preg_match('/^اطلاعات ارسالی نامعتبر است: (.+)$/u', $message, $m)) {
            $inner = self::translate($m[1], null, $locale);

            return $locale === 'ar' ? "البيانات المرسلة غير صالحة: {$inner}" : "Invalid submitted data: {$inner}";
        }
        if (preg_match('/^تعداد درخواست‌ها از حد مجاز فراتر رفته است/u', $message)) {
            return self::CODE_FALLBACK['RATE_LIMIT_EXCEEDED'][$idx];
        }
        // اگر پیام فارسی/عربی دامنه در نگاشت نبود، در حالت انگلیسی از پیام استاندارد کد استفاده می‌کنیم
        // تا کاربر انگلیسی‌زبان با متن نامفهوم روبه‌رو نشود.
        if ($code !== null && isset(self::CODE_FALLBACK[$code]) && preg_match('/[\x{0600}-\x{06FF}]/u', $message)) {
            return self::CODE_FALLBACK[$code][$idx];
        }

        return $message;
    }
}
