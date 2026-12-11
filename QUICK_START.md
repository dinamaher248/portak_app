# Portak App - Quick Start Guide

## 🚀 البدء السريع - Quick Start

### المتطلبات الأساسية (Requirements):
- ✅ Android Studio مثبت
- ✅ Flutter SDK مثبت
- ✅ Dart Plugin في Android Studio
- ✅ Flutter Plugin في Android Studio

---

## 📥 خطوات التثبيت (Installation Steps):

### **الخطوة 1: فتح المشروع**

1. افتح Android Studio
2. اختر **File → Open**
3. اختر مجلد `portak_app_project`
4. انتظر حتى ينتهي Android Studio من الفهرسة

### **الخطوة 2: تحميل المكتبات**

في Terminal (أسفل Android Studio)، اكتب:

```bash
flutter pub get
```

أو انقر على **"Pub get"** إذا ظهرت الزر.

### **الخطوة 3: اختيار الجهاز**

1. انقر على dropdown الأجهزة (أعلى يمين الشاشة)
2. اختر:
   - **Android Emulator** (محاكي)
   - **Physical Device** (جهاز حقيقي)

### **الخطوة 4: تشغيل التطبيق**

اضغط على الزر الأخضر ▶️ (Run) أو اضغط **Shift + F10**

---

## 📁 هيكلية المشروع (Project Structure):

```
portak_app/
├── lib/
│   ├── config/                 # الإعدادات والثيمات
│   │   ├── theme.dart         # الألوان والأنماط
│   │   └── constants.dart      # الثوابت
│   │
│   ├── models/                 # نماذج البيانات
│   │   ├── shipment_model.dart
│   │   ├── user_model.dart
│   │   ├── driver_model.dart
│   │   ├── customs_model.dart
│   │   ├── storage_model.dart
│   │   └── wallet_model.dart
│   │
│   ├── screens/                # الشاشات
│   │   ├── splash_screen.dart
│   │   ├── onboarding_screen.dart
│   │   ├── dashboard_screen.dart
│   │   ├── storage_selection_screen.dart
│   │   ├── driver/
│   │   │   └── driver_dashboard_screen.dart
│   │   └── customs/
│   │       └── customs_dashboard_screen.dart
│   │
│   ├── widgets/                # المكونات المشتركة
│   │   ├── custom_button.dart
│   │   ├── custom_text_field.dart
│   │   ├── custom_app_bar.dart
│   │   ├── shipment_card.dart
│   │   └── bottom_nav_bar.dart
│   │
│   ├── utils/                  # الأدوات المساعدة
│   │   └── validators.dart
│   │
│   └── main.dart               # نقطة الدخول
│
├── pubspec.yaml                # المكتبات
├── android/                    # كود Android
├── ios/                        # كود iOS
└── README.md                   # التوثيق
```

---

## 🎯 الشاشات المتاحة (Available Screens):

### **تطبيق التاجر (Trader App):**
1. ✅ Splash Screen - شاشة البداية
2. ✅ Onboarding Screen - التعريف
3. ✅ Dashboard Screen - لوحة التحكم الرئيسية
4. ✅ Storage Selection - اختيار المخزن المؤقت

### **تطبيق السائق (Driver App):**
1. ✅ Driver Dashboard - لوحة تحكم السائق
2. ✅ Available Jobs - الوظائف المتاحة
3. ✅ Job Details - تفاصيل الوظيفة

### **تطبيق ملخص الجمارك (Customs App):**
1. ✅ Customs Dashboard - لوحة التحكم
2. ✅ Shipment Queue - قائمة الشحنات
3. ✅ Clearance Detail - تفاصيل التصفية

---

## 🔧 الميزات الرئيسية (Features):

✅ **Clean Architecture** - هيكلية نظيفة واحترافية
✅ **Responsive Design** - يعمل على جميع الأجهزة
✅ **Material Design 3** - أحدث معايير التصميم
✅ **Form Validation** - تحقق من المدخلات
✅ **Reusable Widgets** - مكونات قابلة لإعادة الاستخدام
✅ **Multi-App System** - 3 تطبيقات مترابطة
✅ **Real-time Updates** - تحديث الحالة الفورية
✅ **Storage Management** - إدارة المخازن المؤقتة

---

## 🎨 الألوان الأساسية (Colors):

| اللون | الكود | الاستخدام |
|-------|-------|----------|
| Primary Dark | #1A3A52 | اللون الأساسي |
| Secondary | #FF6B35 | اللون الثانوي |
| Success | #4CAF50 | النجاح |
| Warning | #FFC107 | التحذير |
| Error | #F44336 | الخطأ |
| White | #FFFFFF | الأبيض |

---

## 🚨 استكشاف الأخطاء (Troubleshooting):

### **الخطأ: "Flutter SDK not found"**
```bash
# تحقق من مسار Flutter
which flutter

# أو قم بتعيينه يدويًا في Android Studio
File → Settings → Languages & Frameworks → Flutter
```

### **الخطأ: "Device not detected"**
```bash
# تحقق من الأجهزة المتصلة
flutter devices

# إذا كان جهاز Android:
# 1. فعّل USB Debugging
# 2. أعد توصيل الكابل
# 3. اكتب: adb devices
```

### **الخطأ: "Build failed"**
```bash
# نظف وأعد البناء
flutter clean
flutter pub get
flutter run
```

### **Hot Reload لا يعمل**
اضغط **Shift + R** لإعادة تشغيل كاملة

---

## 📱 الاختبار على أجهزة مختلفة (Testing):

### **Android Emulator:**
```bash
flutter emulators
flutter emulators --launch <emulator_id>
flutter run
```

### **جهاز حقيقي:**
```bash
# تفعيل USB Debugging:
# Settings → About Phone → Build Number (اضغط 7 مرات)
# Settings → Developer Options → USB Debugging

flutter run
```

### **Web:**
```bash
flutter run -d chrome
```

---

## 🔑 الاختصارات المهمة (Keyboard Shortcuts):

| الإجراء | Windows/Linux | macOS |
|--------|---------------|-------|
| تشغيل | Shift + F10 | Ctrl + R |
| Debug | Shift + F9 | Ctrl + D |
| Hot Reload | R (في Terminal) | R (في Terminal) |
| البحث عن ملف | Ctrl + P | Cmd + P |
| البحث عن نص | Ctrl + F | Cmd + F |
| تنسيق الكود | Ctrl + Alt + L | Cmd + Alt + L |

---

## 📚 الملفات الإضافية (Additional Files):

- `SETUP_GUIDE.md` - شرح مفصل لكل جزء
- `IMPLEMENTATION_ROADMAP.md` - خارطة طريق التطوير
- `ANDROID_STUDIO_SETUP.md` - خطوات الاستيراد
- `PROJECT_STRUCTURE.md` - شرح الهيكلية

---

## 🎓 خطوات التطوير (Development Steps):

### **1. استكشاف الكود:**
- افتح `lib/main_portak.dart` (وبقية ملفات `lib/main_*.dart`) لفهم نقطة الدخول
- اقرأ `lib/config/theme.dart` لفهم الألوان
- استكشف `lib/screens/` لرؤية الشاشات

### **2. تعديل الشاشات:**
- غيّر الألوان في `theme.dart`
- عدّل النصوص في `constants.dart`
- أضف شاشات جديدة في `screens/`

### **3. استخدام Hot Reload:**
- اضغط R في Terminal لرؤية التغييرات فوراً
- لا تحتاج لإعادة تشغيل كاملة

### **4. الاختبار:**
- اختبر على أجهزة مختلفة
- تحقق من جميع الشاشات
- اختبر الملاحة

---

## 🚀 النشر (Deployment):

### **إنشاء APK (Android):**
```bash
flutter build apk --release
```

### **إنشاء AAB (Google Play):**
```bash
flutter build appbundle --release
```

### **إنشاء IPA (iOS):**
```bash
flutter build ios --release
```

---

## 📞 الدعم (Support):

إذا واجهت مشاكل:
1. تحقق من الملفات المرفقة
2. ابحث عن الخطأ على Google
3. تحقق من [Flutter Docs](https://flutter.dev/docs)
4. ابحث على [Stack Overflow](https://stackoverflow.com/questions/tagged/flutter)

---

## ✅ قائمة التحقق (Verification Checklist):

بعد التثبيت، تحقق من:

- [ ] المشروع يفتح بدون أخطاء
- [ ] `flutter pub get` نجح
- [ ] الجهاز/المحاكي مختار
- [ ] التطبيق يعمل بدون أخطاء
- [ ] تظهر شاشة Splash
- [ ] يمكن الانتقال للـ Onboarding
- [ ] يعمل Hot Reload (اضغط R)
- [ ] جميع الأزرار تعمل

---

**أنت الآن جاهز للبدء! 🎉**

استمتع بالتطوير! 🚀

---

**آخر تحديث:** May 2026
**الإصدار:** 1.0.0
