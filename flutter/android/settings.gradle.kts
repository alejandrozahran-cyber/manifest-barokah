pluginManagement {
    val flutterSdkPath =
        run {
            val properties = java.util.Properties()
            file("local.properties").inputStream().use { properties.load(it) }
            val flutterSdkPath = properties.getProperty("flutter.sdk")
            require(flutterSdkPath != null) { "flutter.sdk not set in local.properties" }
            flutterSdkPath
        }

    includeBuild("$flutterSdkPath/packages/flutter_tools/gradle")

    repositories {
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}

plugins {
    id("dev.flutter.flutter-plugin-loader") version "1.0.0"
    id("com.android.application") version "9.3.1" apply false
    id("org.jetbrains.kotlin.android") version "2.4.20" apply false
    // Plugin google-services FCM SOS: versi dideklarasikan di
    // sini, diterapkan KONDISIONAL di app/build.gradle.kts hanya
    // bila android/app/google-services.json ada, agar build tanpa
    // file itu (sebelum Zahran membuat proyek Firebase) tidak
    // crash. 4.6.0 = versi stabil terbaru per Nov 2026.
    id("com.google.gms.google-services") version "4.6.0" apply false
}

include(":app")
