# How to Import Portak Project into Android Studio

## 📋 Prerequisites

Before starting, ensure you have:

1. ✅ **Android Studio** installed (latest version)
2. ✅ **Flutter Plugin** installed in Android Studio
3. ✅ **Dart Plugin** installed in Android Studio
4. ✅ **Flutter SDK** installed on your system
5. ✅ **Git** installed (optional but recommended)

### Verify Flutter Installation
```bash
flutter --version
flutter doctor
```

---

## 🚀 Step-by-Step Import Guide

### **Step 1: Open Android Studio**

1. Launch Android Studio
2. Click on **"File"** → **"New"** → **"Project from Version Control"** (or **"Open"** if you have the folder)

### **Step 2: Option A - Import from Folder**

If you have the `portak_app_project` folder on your computer:

1. Go to **File** → **Open**
2. Navigate to the `portak_app_project` folder
3. Click **"Open"**
4. Android Studio will detect it as a Flutter project
5. Click **"Get dependencies"** when prompted

### **Step 2: Option B - Clone from Git**

If you want to clone from a repository:

1. Go to **File** → **New** → **Project from Version Control**
2. Select **"Git"**
3. Paste the repository URL
4. Choose a local path
5. Click **"Clone"**

### **Step 3: Wait for Indexing**

Android Studio will:
- Index the project files
- Download dependencies
- Configure the Flutter SDK

⏳ This may take 2-5 minutes on first import.

### **Step 4: Configure Flutter SDK (if needed)**

If Android Studio doesn't detect Flutter:

1. Go to **File** → **Settings** (or **Android Studio** → **Preferences** on macOS)
2. Search for **"Flutter"**
3. Set the **Flutter SDK path** to your Flutter installation directory
4. Example: `/home/username/flutter` or `C:\flutter`
5. Click **"Apply"** → **"OK"**

### **Step 5: Get Dependencies**

In the terminal at the bottom of Android Studio, run:

```bash
flutter pub get
```

Or click the **"Pub get"** button that appears in the editor.

### **Step 6: Select Device**

Before running, select a device:

1. Click the **device selector** dropdown (top right)
2. Choose:
   - **Android Emulator** (if you have one configured)
   - **Physical Android Device** (if connected)
   - **iOS Simulator** (if on macOS)
   - **Chrome** (for web)

### **Step 7: Run the App**

Choose one of these methods:

#### **Method 1: Using the Run Button**
- Click the green **"Run"** button (▶️) in the toolbar
- Or press **Shift + F10** (Windows/Linux) or **Ctrl + R** (macOS)

#### **Method 2: Using Terminal**
```bash
flutter run
```

#### **Method 3: Using Debug Mode**
- Click the green **"Debug"** button (🐛) to run with debugging

### **Step 8: Wait for Build**

The first build will take some time:
- Gradle will download dependencies
- Flutter will compile the app
- The app will install on the device/emulator

⏳ First build: 2-5 minutes
⚡ Subsequent builds: 30 seconds - 2 minutes

### **Step 9: App Runs!**

Once complete, you'll see:
- The Portak app running on your device/emulator
- Splash screen with the Portak logo
- Navigation to onboarding screen

---

## 🎯 Project Structure in Android Studio

Once imported, you'll see this structure:

```
portak_app/
├── android/              # Android-specific code
├── ios/                  # iOS-specific code
├── lib/                  # Main Dart code (THIS IS WHERE YOU WORK)
│   ├── config/
│   ├── models/
│   ├── screens/
│   ├── widgets/
│   ├── services/
│   ├── utils/
│   └── main.dart
├── test/                 # Unit tests
├── integration_test/     # Integration tests
├── assets/               # Images, fonts, etc.
├── pubspec.yaml         # Dependencies
└── README.md            # Documentation
```

---

## 🔨 Common Tasks in Android Studio

### **Opening a File**
- Use **Ctrl + P** (Windows/Linux) or **Cmd + P** (macOS)
- Type the filename to search
- Press Enter to open

### **Finding a Class or Function**
- Use **Ctrl + Shift + F** (Windows/Linux) or **Cmd + Shift + F** (macOS)
- Type what you're looking for
- Results appear in the search panel

### **Running Specific Screen**
Edit `main.dart` and change the home screen:

```dart
void main() {
  runApp(const PortakApp());
}

// In PortakApp, change:
home: const DashboardScreen(),  // Instead of SplashScreen
```

### **Hot Reload**
- Press **R** in the terminal (after `flutter run`)
- Or click the hot reload button
- Changes appear instantly without rebuilding

### **Hot Restart**
- Press **Shift + R** in the terminal
- Full app restart (slower than hot reload)

### **Stop App**
- Press **Q** in the terminal
- Or click the stop button in Android Studio

---

## 📱 Testing on Different Devices

### **Android Emulator**

1. Open **AVD Manager** (Tools → Device Manager)
2. Create a new virtual device if needed
3. Select it from the device dropdown
4. Run the app

### **Physical Android Device**

1. Enable **Developer Mode** on your phone:
   - Go to Settings → About Phone
   - Tap "Build Number" 7 times
   - Go back to Settings → Developer Options
   - Enable "USB Debugging"

2. Connect via USB cable
3. Select device from dropdown
4. Run the app

### **iOS Simulator** (macOS only)

```bash
open -a Simulator
flutter run
```

### **Web** (Chrome)

```bash
flutter run -d chrome
```

---

## 🐛 Debugging

### **View Logs**
- Open the **"Run"** tab at the bottom
- Logs appear in real-time as the app runs

### **Set Breakpoints**
1. Click on the line number in the editor
2. A red dot appears
3. Run in debug mode
4. App pauses at breakpoint
5. Inspect variables in the debug panel

### **Debug Console**
- Open **"Debug Console"** tab
- Type Dart expressions to evaluate
- Useful for checking variable values

---

## 🚨 Troubleshooting

### **"Flutter SDK not found"**
```bash
# Find Flutter path
which flutter

# Set in Android Studio:
File → Settings → Languages & Frameworks → Flutter
# Paste the path
```

### **"Device not detected"**
```bash
# Check connected devices
flutter devices

# If Android device not showing:
# 1. Enable USB Debugging on phone
# 2. Reconnect USB cable
# 3. Run: adb devices
```

### **"Build failed"**
```bash
# Clean and rebuild
flutter clean
flutter pub get
flutter run
```

### **"Gradle error"**
```bash
# Update Gradle
cd android
./gradlew --version

# Or clean Gradle cache
flutter clean
```

### **"Hot reload not working"**
- Press **Shift + R** for hot restart
- Or stop and run again

### **"App crashes on startup"**
- Check the logs in the Run tab
- Look for red error messages
- Common issues: missing dependencies, wrong imports

---

## 📚 Useful Keyboard Shortcuts

| Action | Windows/Linux | macOS |
|--------|---------------|-------|
| Run App | Shift + F10 | Ctrl + R |
| Debug App | Shift + F9 | Ctrl + D |
| Hot Reload | R (in terminal) | R (in terminal) |
| Hot Restart | Shift + R (in terminal) | Shift + R (in terminal) |
| Find File | Ctrl + P | Cmd + P |
| Find Text | Ctrl + F | Cmd + F |
| Replace | Ctrl + H | Cmd + H |
| Go to Line | Ctrl + G | Cmd + G |
| Format Code | Ctrl + Alt + L | Cmd + Alt + L |
| Organize Imports | Ctrl + Alt + O | Cmd + Alt + O |

---

## ✅ Verification Checklist

After setup, verify everything works:

- [ ] Project opens without errors
- [ ] Dependencies downloaded successfully
- [ ] Device/emulator selected
- [ ] App runs without crashing
- [ ] Splash screen appears
- [ ] Can navigate to onboarding
- [ ] Bottom navigation works
- [ ] Hot reload works (press R)

---

## 🎓 Next Steps

1. **Explore the Code** - Open each file and understand the structure
2. **Run the App** - See it in action
3. **Modify a Widget** - Try changing a color or text
4. **Use Hot Reload** - See changes instantly
5. **Read the Documentation** - Check SETUP_GUIDE.md for detailed explanations

---

## 📞 Need Help?

If you encounter issues:

1. Check the **Run** tab for error messages
2. Search the error message on Google
3. Check Flutter documentation: https://flutter.dev/docs
4. Check Stack Overflow: https://stackoverflow.com/questions/tagged/flutter

---

**Happy Coding! 🚀**

Now you're ready to start developing the Portak app!
