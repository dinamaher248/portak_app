# Portak App - Project Structure

## 📁 Folder Organization

```
portak_app/
├── lib/
│   ├── config/
│   │   ├── theme.dart              # App theme, colors, text styles
│   │   ├── constants.dart          # App constants and configurations
│   │   └── app_routes.dart         # Navigation routes
│   │
│   ├── models/
│   │   ├── shipment_model.dart
│   │   ├── user_model.dart
│   │   ├── wallet_model.dart
│   │   └── notification_model.dart
│   │
│   ├── screens/
│   │   ├── splash_screen.dart
│   │   ├── onboarding_screen.dart
│   │   ├── login_screen.dart
│   │   ├── dashboard_screen.dart
│   │   ├── add_shipment_screen.dart
│   │   ├── shipment_tracking_screen.dart
│   │   ├── notifications_screen.dart
│   │   ├── wallet_screen.dart
│   │   └── profile_screen.dart
│   │
│   ├── widgets/
│   │   ├── custom_app_bar.dart
│   │   ├── custom_button.dart
│   │   ├── custom_text_field.dart
│   │   ├── shipment_card.dart
│   │   ├── bottom_nav_bar.dart
│   │   └── custom_dialog.dart
│   │
│   ├── services/
│   │   ├── api_service.dart
│   │   ├── storage_service.dart
│   │   └── notification_service.dart
│   │
│   ├── utils/
│   │   ├── validators.dart
│   │   ├── formatters.dart
│   │   └── extensions.dart
│   │
│   └── main.dart                   # Entry point
│
├── assets/
│   ├── images/                     # Background images, logos
│   ├── icons/                      # Custom icons
│   └── fonts/                      # Custom fonts
│
├── pubspec.yaml                    # Dependencies
└── README.md                       # Project documentation
```

## 🎨 Design System

- **Primary Color**: #003366 (Dark Navy Blue)
- **Secondary Color**: #FF9500 (Orange)
- **Background**: #FFFFFF (White)
- **Text Color**: #333333 (Dark Gray)
- **Border Color**: #E0E0E0 (Light Gray)

## 📱 Screens Overview

1. **Splash Screen** - App logo and branding
2. **Onboarding Screen** - Features introduction
3. **Dashboard** - Main home screen with shipments
4. **Add Shipment** - Multi-step form (5 steps)
5. **Shipment Tracking** - Real-time tracking
6. **Notifications** - Notification center
7. **Wallet & Payments** - Payment management
8. **User Profile** - Settings and profile

## 🔄 Navigation Flow

```
Splash → Onboarding → Dashboard (Main)
                   ↓
         ├─ Add Shipment
         ├─ Shipment Details
         ├─ Notifications
         ├─ Wallet
         └─ Profile
```

## 📦 Dependencies

- `flutter_bloc` or `provider` - State management
- `http` - API calls
- `shared_preferences` - Local storage
- `intl` - Internationalization
- `google_maps_flutter` - Maps integration (optional)
- `firebase_messaging` - Push notifications (optional)

---

**Note**: This structure follows Clean Architecture principles for maintainability and scalability.
