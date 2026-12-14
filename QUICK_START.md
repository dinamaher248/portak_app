# بدء سريع — PORTAK (Flutter)

## التشغيل

```
flutter pub get
flutter gen-l10n
```

لا يوجد ملف تشغيل افتراضي؛ مرّر `-t` دائمًا. أضف `--dart-define=PORTAK_DEMO=true`
لتفعيل الدخول التجريبي (الكود `123456`).

| التطبيق | الأمر |
|---|---|
| Portak (العميل) | `flutter run --flavor portak -t lib/main_portak.dart --dart-define=PORTAK_DEMO=true` |
| Portak Drivers | `flutter run --flavor drivers -t lib/main_drivers.dart --dart-define=PORTAK_DEMO=true` |
| Portak Broker | `flutter run --flavor broker -t lib/main_broker.dart --dart-define=PORTAK_DEMO=true` |
| البوابات (ويب فقط) | `flutter run -d chrome -t lib/main_portal.dart --dart-define=PORTAK_DEMO=true` |

الويب لأي تطبيق: `flutter run -d chrome -t lib/main_<app>.dart --dart-define=PORTAK_DEMO=true`.
البناء للإصدار موجود في `docs/build_targets.md`.

## حسابات تجريبية (الهاتف أو البريد، والكود `123456`)

| التطبيق | الهاتف | البريد |
|---|---|---|
| Portak | +249900000001 | customer@demo.test |
| Drivers (مستقل) | +249900000002 | driver@demo.test |
| Drivers (سائق شركة) | +249900000004 | companydriver@demo.test |
| Broker | +249900000003 | broker@demo.test |
| البوابات: الإدارة | +249900000005 | admin@demo.test |
| البوابات: شريك الصين | +8610000000006 | china@demo.test |
| البوابات: شريك التخزين | +249900000007 | storage@demo.test |
| البوابات: شركة نقل | +249900000009 | transport@demo.test |
| البوابات: صلاحية مسحوبة | +249900000008 | former@demo.test |

كل البيانات وهمية وتضيع عند إغلاق التطبيق أو تحديث صفحة الويب.

## الصفحات والروابط

| التطبيق | التبويبات | روابط أخرى |
|---|---|---|
| Portak | `/` الرئيسية، `/tracking`، `/wallet`، `/account` | `/request`، `/tracking/:id`، `/account/profile`، `/account/settings`، `/account/support`، `/account/documents` |
| Drivers | `/` المهام، `/trips`، `/account` | `/trips/:id` |
| Broker | `/` التخليص، `/account` | `/clearance/:id` |
| البوابات | `/` | `/portal/admin`، `/portal/chinaPartner`، `/portal/storagePartner`، `/portal/transportCompany` (بصلاحية فعّالة فقط) |

أي رابط قبل تسجيل الدخول يعرض شاشة الدخول أولًا، وبعدها يفتح الصفحة المطلوبة.
رابط غير معروف يعيد إلى الصفحة الرئيسية.

## الاختبار

```
flutter analyze
flutter test
```

## أين أعدّل؟

| ما تريد تغييره | الملف |
|---|---|
| قواعد طلب الشحن (الخدمات، المستندات، المسار 3) | `lib/apps/portak/shipment_request/domain/shipment_rules.dart` |
| قواعد التخليص | `lib/apps/broker/clearance/domain/clearance_rules.dart` |
| مراحل شريك الصين / التخزين وحق الرفض | `lib/portals/partners/domain/china_rules.dart` و `storage_rules.dart` |
| مراحل الرحلة وحد رسالة الدعم | `lib/apps/drivers/trip/domain/trip.dart` و `lib/apps/portak/account/domain/account.dart` |
| مهلة الإسناد (30 دقيقة تجريبية) | `lib/shared/transport/data/mock_transport_repository.dart` |
| عملة الأسعار (تجريبية) | `lib/apps/portak/wallet/domain/wallet.dart` و `lib/shared/transport/domain/price.dart` |
| النصوص (عربي / إنجليزي) | `lib/core/l10n/arb/app_ar.arb` و `app_en.arb` ثم `flutter gen-l10n` |
| ربط الـ API الحقيقي | معاملات `portakRoutes` و `driversRoutes` و `brokerRoutes` و `portalRoutes`، ثم `lib/main_*.dart`. التفاصيل في `docs/api_readiness_report.md` |
