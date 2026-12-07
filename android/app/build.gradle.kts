plugins {
    id("com.android.application")
    id("kotlin-android")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

android {
    namespace = "com.example.portak_app"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    kotlinOptions {
        jvmTarget = JavaVersion.VERSION_17.toString()
    }

    defaultConfig {
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    // One flavor per build. Run with, for example:
    //   flutter run --flavor drivers -t lib/main_drivers.dart
    // `legacy` keeps the old application ID and lib/main.dart so existing
    // installs and the old screens still build. The other IDs are working
    // values, to be confirmed before publishing (docs/build_targets.md).
    flavorDimensions += "app"
    productFlavors {
        create("legacy") {
            dimension = "app"
            applicationId = "com.example.portak_app"
            resValue("string", "app_name", "portak")
        }
        create("portak") {
            dimension = "app"
            applicationId = "com.portak.app"
            resValue("string", "app_name", "Portak")
        }
        create("drivers") {
            dimension = "app"
            applicationId = "com.portak.drivers"
            resValue("string", "app_name", "Portak Drivers")
        }
        create("broker") {
            dimension = "app"
            applicationId = "com.portak.broker"
            resValue("string", "app_name", "Portak Broker")
        }
    }

    buildTypes {
        release {
            // TODO: Add your own signing config for the release build.
            // Signing with the debug keys for now, so `flutter run --release` works.
            signingConfig = signingConfigs.getByName("debug")
        }
    }
}

flutter {
    source = "../.."
}
