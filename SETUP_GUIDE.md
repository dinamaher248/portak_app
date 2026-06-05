# Portak App - Setup & Implementation Guide

## 📋 Table of Contents
1. [Project Overview](#project-overview)
2. [Prerequisites](#prerequisites)
3. [Installation Steps](#installation-steps)
4. [Project Structure Explanation](#project-structure-explanation)
5. [How to Use Each Component](#how-to-use-each-component)
6. [Next Steps](#next-steps)

---

## 🎯 Project Overview

**Portak** is a professional Flutter logistics application designed to simplify shipping and cargo management from ports to final destinations. The app integrates:

- **Customs Clearance Management** - Handle all customs procedures
- **Real-time Tracking** - Track shipments from start to finish
- **Storage Services** - Manage warehouse storage
- **Wallet & Payments** - Secure payment processing
- **Notifications** - Real-time updates on shipment status

### Key Features
✅ User Authentication & Profiles
✅ Shipment Management (Create, Track, Update)
✅ Real-time Location Tracking
✅ Wallet & Payment Integration
✅ Notification System
✅ Multi-user Support (Traders, Drivers, Admins)

---

## 📦 Prerequisites

Before you start, ensure you have:

1. **Flutter SDK** (version 3.0.0 or higher)
   - Download from: https://flutter.dev/docs/get-started/install

2. **Android Studio** with Flutter plugin
   - Download from: https://developer.android.com/studio

3. **Xcode** (for iOS development - macOS only)
   - Download from: App Store

4. **Git** for version control
   - Download from: https://git-scm.com/

### Verify Installation
```bash
flutter --version
flutter doctor
```

---

## 🚀 Installation Steps

### Step 1: Create Flutter Project
```bash
# Navigate to your desired directory
cd /path/to/projects

# Create a new Flutter project
flutter create --org com.portak portak_app

# Navigate into the project
cd portak_app
```

### Step 2: Copy Project Files
Copy all files from this project structure into your Flutter project:

```
lib/
├── config/
│   ├── theme.dart
│   ├── constants.dart
│   └── app_routes.dart
├── models/
│   ├── shipment_model.dart
│   ├── user_model.dart
│   ├── wallet_model.dart
│   └── notification_model.dart
├── screens/
│   ├── splash_screen.dart
│   ├── onboarding_screen.dart
│   ├── dashboard_screen.dart
│   ├── add_shipment_screen.dart
│   ├── shipment_tracking_screen.dart
│   ├── notifications_screen.dart
│   ├── wallet_screen.dart
│   └── profile_screen.dart
├── widgets/
│   ├── custom_app_bar.dart
│   ├── custom_button.dart
│   ├── custom_text_field.dart
│   ├── shipment_card.dart
│   ├── bottom_nav_bar.dart
│   └── custom_dialog.dart
├── services/
│   ├── api_service.dart
│   ├── storage_service.dart
│   └── notification_service.dart
├── utils/
│   ├── validators.dart
│   ├── formatters.dart
│   └── extensions.dart
└── main.dart
```

### Step 3: Update pubspec.yaml
Replace the `pubspec.yaml` file with the one provided in this project. Then run:

```bash
flutter pub get
```

### Step 4: Run the App
```bash
# For Android
flutter run

# For iOS (macOS only)
flutter run -d ios

# For Web (if enabled)
flutter run -d chrome
```

---

## 📁 Project Structure Explanation

### `config/` - Configuration Files

#### `theme.dart`
Defines the entire visual design system:
- **AppColors**: All colors used in the app (primary, secondary, status colors)
- **AppTextStyles**: Text styles for consistency (headings, body, labels)
- **AppTheme**: Material theme configuration

**Usage:**
```dart
import 'config/theme.dart';

// Use colors
Container(
  color: AppColors.primaryDark,
  child: Text('Hello', style: AppTextStyles.heading1),
)
```

#### `constants.dart`
App-wide constants and configuration:
- **AppConstants**: API URLs, timeouts, validation rules
- **AppStrings**: All UI text strings (for easy localization)
- **AppDimensions**: Spacing, padding, border radius values

**Usage:**
```dart
import 'config/constants.dart';

Text(AppStrings.welcome),
SizedBox(height: AppDimensions.paddingMedium),
```

### `models/` - Data Models

Data classes representing your app's entities:

#### `shipment_model.dart`
```dart
Shipment(
  id: '1',
  trackingNumber: 'PSH-001',
  name: 'Electronics Batch',
  status: 'in_transit',
  // ... other fields
)
```

**Features:**
- JSON serialization (fromJson/toJson)
- Immutability with copyWith()
- Type-safe data handling

#### `user_model.dart`
Represents user data and authentication responses.

#### `wallet_model.dart`
Handles wallet balance and transaction history.

#### `notification_model.dart`
Represents in-app notifications.

### `screens/` - UI Screens

Each screen is a complete page in your app:

#### `splash_screen.dart`
- Initial loading screen
- Animated logo and app name
- Auto-navigates to onboarding

#### `onboarding_screen.dart`
- Feature introduction (3 pages)
- Page indicators
- Skip and Next buttons

#### `dashboard_screen.dart`
- Main home screen
- Welcome section
- Statistics cards
- Active shipments list
- Bottom navigation

**How to Add a New Screen:**

1. Create a new file in `screens/`
```dart
class MyScreen extends StatefulWidget {
  @override
  State<MyScreen> createState() => _MyScreenState();
}

class _MyScreenState extends State<MyScreen> {
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: CustomAppBar(title: 'My Screen'),
      body: // Your content here
    );
  }
}
```

2. Add route to `main.dart`
```dart
routes: {
  '/my_screen': (context) => const MyScreen(),
}
```

3. Navigate to it
```dart
Navigator.of(context).pushNamed('/my_screen');
```

### `widgets/` - Reusable Components

Pre-built UI components for consistency:

#### `custom_button.dart`
Reusable button with multiple types:
```dart
CustomButton(
  label: 'Click Me',
  onPressed: () {},
  type: ButtonType.primary,
  width: double.infinity,
)
```

**Button Types:**
- `primary` - Main action button
- `secondary` - Alternative action
- `outline` - Bordered button
- `text` - Text-only button

#### `custom_text_field.dart`
Form input with validation:
```dart
CustomTextField(
  label: 'Email',
  hint: 'Enter your email',
  validator: Validators.validateEmail,
  onChanged: (value) {},
)
```

#### `shipment_card.dart`
Displays shipment information:
```dart
ShipmentCard(
  shipment: shipment,
  onTap: () => navigateToDetails(),
  onTrackTap: () => navigateToTracking(),
)
```

#### `custom_app_bar.dart`
Consistent app bar across screens:
```dart
CustomAppBar(
  title: 'Screen Title',
  showBackButton: true,
  actions: [/* optional actions */],
)
```

#### `bottom_nav_bar.dart`
Navigation bar with 4 main sections:
```dart
CustomBottomNavBar(
  currentIndex: _selectedIndex,
  onTap: (index) => setState(() => _selectedIndex = index),
  items: [
    BottomNavItem(icon: Icons.home, label: 'Home'),
    // ... more items
  ],
)
```

### `services/` - Business Logic

Services handle data operations:

#### `api_service.dart` (To be created)
Handles all API calls:
```dart
class ApiService {
  Future<List<Shipment>> getShipments() async {
    // API call
  }
  
  Future<void> createShipment(Shipment shipment) async {
    // API call
  }
}
```

#### `storage_service.dart` (To be created)
Local data persistence:
```dart
class StorageService {
  Future<void> saveUser(User user) async {
    // Save to SharedPreferences
  }
}
```

#### `notification_service.dart` (To be created)
Push notifications and alerts:
```dart
class NotificationService {
  void showNotification(String title, String message) {
    // Show notification
  }
}
```

### `utils/` - Helper Functions

#### `validators.dart`
Form validation functions:
```dart
String? error = Validators.validateEmail('test@example.com');
String? error = Validators.validatePassword('password123');
String? error = Validators.validatePhone('123456789');
```

**Available Validators:**
- `validateEmail()` - Email format
- `validatePassword()` - Password strength
- `validatePhone()` - Phone number format
- `validateName()` - Name validation
- `validateRequired()` - Required field
- `validateNumber()` - Number format
- `validateUrl()` - URL format
- `validatePasswordMatch()` - Password confirmation
- `validateMinLength()` - Minimum length
- `validateMaxLength()` - Maximum length

---

## 🔧 How to Use Each Component

### Using Theme & Colors

```dart
import 'package:flutter/material.dart';
import 'config/theme.dart';

// In any widget
Container(
  color: AppColors.primaryDark,
  padding: EdgeInsets.all(AppDimensions.paddingMedium),
  child: Text(
    'Hello World',
    style: AppTextStyles.heading1,
  ),
)
```

### Creating a Form

```dart
import 'widgets/custom_text_field.dart';
import 'utils/validators.dart';

class MyForm extends StatefulWidget {
  @override
  State<MyForm> createState() => _MyFormState();
}

class _MyFormState extends State<MyForm> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();

  @override
  Widget build(BuildContext context) {
    return Form(
      key: _formKey,
      child: Column(
        children: [
          CustomTextField(
            label: 'Email',
            controller: _emailController,
            validator: Validators.validateEmail,
            keyboardType: TextInputType.emailAddress,
          ),
          SizedBox(height: AppDimensions.paddingMedium),
          CustomTextField(
            label: 'Password',
            controller: _passwordController,
            validator: Validators.validatePassword,
            obscureText: true,
          ),
          SizedBox(height: AppDimensions.paddingLarge),
          CustomButton(
            label: 'Submit',
            onPressed: () {
              if (_formKey.currentState!.validate()) {
                // Process form
              }
            },
            width: double.infinity,
          ),
        ],
      ),
    );
  }

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }
}
```

### Displaying Shipments

```dart
import 'widgets/shipment_card.dart';
import 'models/shipment_model.dart';

class ShipmentsScreen extends StatelessWidget {
  final List<Shipment> shipments = [
    // Your shipment data
  ];

  @override
  Widget build(BuildContext context) {
    return ListView.builder(
      itemCount: shipments.length,
      itemBuilder: (context, index) {
        return ShipmentCard(
          shipment: shipments[index],
          onTap: () {
            Navigator.of(context).pushNamed(
              '/shipment_details',
              arguments: shipments[index].id,
            );
          },
          onTrackTap: () {
            Navigator.of(context).pushNamed(
              '/shipment_tracking',
              arguments: shipments[index].id,
            );
          },
        );
      },
    );
  }
}
```

---

## 📝 Next Steps

### Phase 1: Complete Remaining Screens
Create the following screens using the same pattern:

1. **LoginScreen** - User authentication
2. **AddShipmentScreen** - Multi-step form (5 steps)
3. **ShipmentTrackingScreen** - Real-time tracking with map
4. **NotificationsScreen** - Notification center
5. **WalletScreen** - Payment management
6. **ProfileScreen** - User profile and settings

### Phase 2: Implement Services
Create and implement:

1. **ApiService** - Connect to backend API
2. **StorageService** - Local data persistence
3. **NotificationService** - Push notifications

### Phase 3: State Management
Choose and implement:

- **Provider** (recommended for simplicity)
- **Bloc** (recommended for complexity)
- **Riverpod** (modern alternative)

### Phase 4: Testing
Add unit and widget tests:

```bash
flutter test
```

### Phase 5: Deployment
- Build APK for Android
- Build IPA for iOS
- Deploy to App Stores

---

## 🚀 Quick Commands

```bash
# Get dependencies
flutter pub get

# Run app
flutter run

# Build APK (Android)
flutter build apk --release

# Build IPA (iOS)
flutter build ios --release

# Run tests
flutter test

# Format code
flutter format lib/

# Analyze code
flutter analyze

# Clean build
flutter clean
```

---

## 📚 Resources

- **Flutter Documentation**: https://flutter.dev/docs
- **Dart Documentation**: https://dart.dev/guides
- **Material Design**: https://material.io/design
- **Firebase**: https://firebase.google.com/docs/flutter/setup

---

## 💡 Best Practices

1. **Always use const constructors** for better performance
2. **Extract widgets** to keep files organized
3. **Use meaningful variable names**
4. **Comment complex logic**
5. **Follow the project structure** for consistency
6. **Use validators** for all form inputs
7. **Handle errors gracefully**
8. **Test your code** regularly

---

## 🆘 Troubleshooting

### "Flutter command not found"
```bash
# Add Flutter to PATH
export PATH="$PATH:`pwd`/flutter/bin"
```

### "Gradle build failed"
```bash
flutter clean
flutter pub get
flutter run
```

### "Dependency conflict"
```bash
flutter pub upgrade
flutter pub get
```

### "Hot reload not working"
```bash
# Stop and restart
flutter run
```

---

## 📞 Support

For issues or questions:
1. Check the Flutter documentation
2. Review the code comments
3. Check Stack Overflow
4. Open an issue on GitHub

---

**Happy Coding! 🎉**
