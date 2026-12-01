# دليل نشر وتثبيت منظومة وثيق على سيرفر cPanel (HostGator)
### النطاق الفرعي: `https://watheeq.dctechjo.com`
### قاعدة البيانات: `juygbnte_dctechjo_watheeq`

---

## 📋 الخطوات العملية خطوة بخطوة:

### الخطوة 1: إنشاء قاعدة البيانات في cPanel
1. ادخل إلى لوحة تحكم **cPanel** في الاستضافة.
2. توجه إلى **MySQL Databases**.
3. قم بإنشاء قاعدة بيانات باسم: `juygbnte_dctechjo_watheeq`.
4. تأكد من إضافة مستخدم قاعدة البيانات إلى قاعدة البيانات وإعطائه **ALL PRIVILEGES**.

---

### الخطوة 2: إنشاء النطاق الفرعي (Subdomain)
1. في cPanel اذهب إلى **Domains** أو **Subdomains**.
2. أضف النطاق الفرعي:
   * **Subdomain:** `watheeq`
   * **Domain:** `dctechjo.com`
   * **Document Root:** 
     * *إذا كان بإمكانك تحديده:* اختر `watheeq.dctechjo.com/public`
     * *إذا تم إنشاؤه افتراضياً كـ `watheeq.dctechjo.com`:* فقد وضعنا لك ملف `.htaccess` يقوم بالتحويل تلقائياً إلى مجلد `public`.

---

### الخطوة 3: رفع ملفات المشروع عبر Git أو File Manager

#### الخيار (أ) - عبر Git Version Control في cPanel (الأسهل والأسرع):
1. افتح **Git Version Control** في cPanel.
2. اضغط **Create**.
3. أدخل رابط مستودع GitHub:
   ```
   https://github.com/AmmarAl-saadi/WATHEEQ.git
   ```
4. حدد مسار المجلد (مثلاً `watheeq.dctechjo.com`).
5. اضغط **Create**.

#### الخيار (ب) - رفع ملف ZIP عبر File Manager:
1. قم بضغط مجلد المشروع (بدون مجلد vendor لتوفير الحجم).
2. ارفعه إلى مسار النطاق الفرعي وفك الضغط.
3. قم بتشغيل `composer install --no-dev --optimize-autoloader` عبر الـ Terminal.

---

### الخطوة 4: ضبط ملف البيئة `.env`
1. داخل مجلد المشروع على السيرفر، انسخ محتويات ملف `.env.example` إلى ملف باسم **`.env`**.
2. تأكد من احتواء الملف على الإعدادات المناسبة لبيئة الإنتاج:
```env
APP_NAME="وثيق - Watheeq ERP"
APP_ENV=production
APP_KEY=base64:GENERATE_YOUR_OWN_SECURE_KEY_WITH_KEY_GENERATE
APP_DEBUG=false
APP_URL=https://watheeq.dctechjo.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD=YOUR_STRONG_DATABASE_PASSWORD
```

> **ملاحظة أمنية هامة:** لا تشارك كلمات المرور أو مفاتيح التطبيق السرية في المستودعات العامة أو ملفات التوثيق. قم بتوليد مفتاح جديد للأمان عبر:
> ```bash
> php artisan key:generate
> ```

---

### الخطوة 5: تهيئة الجداول وتشغيل المايجريشن
من خلال الـ **Terminal** داخل cPanel (أو عبر SSH)، ادخل لمجلد المشروع واكتب:
```bash
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

### الخطوة 6: تسجيل الدخول
افتح المتصفح على:
👉 **`https://watheeq.dctechjo.com/login`**

* قم بتسجيل الدخول باستخدام بيانات حساب المشرف الذي قمت بإنشائه أو تهيئته عبر معالج الإعداد الأولي `/setup`.
* يرجى تغيير كلمة المرور فوراً بعد تسجيل الدخول لأول مرة من شاشة إعدادات المستخدمين.
