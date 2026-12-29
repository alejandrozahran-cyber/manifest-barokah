import java.io.FileInputStream
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// FCM SOS darurat: plugin google-services HANYA diterapkan bila
// google-services.json sudah dipasang Zahran di folder ini
// (flutter/android/app/, di-.gitignore, JANGAN commit file aslinya
// ke repo publik ini — langkahnya di flutter/README.md "Aktivasi
// FCM SOS"). Tanpa file itu build tetap jalan dan aplikasi
// berfungsi dengan polling SOS; status di aplikasi "FCM belum
// aktif". Versi plugin dideklarasikan di settings.gradle.kts.
if (file("google-services.json").exists()) {
    apply(plugin = "com.google.gms.google-services")
} else {
    println(
        "PERINGATAN: android/app/google-services.json belum ada — " +
            "FCM SOS belum aktif di build ini (SOS lewat polling " +
            "saat aplikasi terbuka). Lihat flutter/README.md " +
            "\"Aktivasi FCM SOS\"."
    )
}

// Signing rilis TANPA commit keystore/sandi:
// 1) CI: env KEYSTORE_PATH, KEYSTORE_PASSWORD, KEY_ALIAS, KEY_PASSWORD
//    (GitHub Actions secrets; keystore di-decode dari secret base64 ke
//    file sementara di runner, jangan pernah masuk repo).
// 2) Lokal: android/key.properties (sudah di-.gitignore) berisi
//    storeFile/storePassword/keyAlias/keyPassword — lihat
//    android/key.properties.example.
// Bila keduanya belum ada, build release LOKAL tetap jalan dengan debug
// key (cukup install manual, BELUM layak Play Store) + peringatan.
// Bila REQUIRE_RELEASE_SIGNING=true (diset workflow template setelah
// secret keystore dipasang), signing rilis tidak lengkap membuat build
// GAGAL JELAS (audit 6). Selama secret belum dipasang Zahran, CI aktif
// tetap membangun APK debug-signed dengan peringatan keras di log agar
// distribusi internal tidak putus. Konfigurasi SEBAGIAN selalu gagal.
val keystoreProperties = Properties()
val keystorePropertiesFile = rootProject.file("key.properties")
if (keystorePropertiesFile.exists()) {
    keystoreProperties.load(FileInputStream(keystorePropertiesFile))
}
fun signingValue(envName: String, propertyName: String): String? =
    System.getenv(envName)?.takeIf { it.isNotBlank() }
        ?: keystoreProperties.getProperty(propertyName)?.takeIf { it.isNotBlank() }

val releaseStoreFile = signingValue("KEYSTORE_PATH", "storeFile")
val releaseStorePassword = signingValue("KEYSTORE_PASSWORD", "storePassword")
val releaseKeyAlias = signingValue("KEY_ALIAS", "keyAlias")
val releaseKeyPassword = signingValue("KEY_PASSWORD", "keyPassword")
val nilaiSigning = listOf(
    releaseStoreFile, releaseStorePassword, releaseKeyAlias, releaseKeyPassword
)
val signingSebagian = nilaiSigning.any { it != null } &&
    !nilaiSigning.all { it != null }
val fileKeystoreAda = releaseStoreFile != null && file(releaseStoreFile).exists()
val hasReleaseSigning = nilaiSigning.all { it != null } && fileKeystoreAda
val wajibSigningRilis =
    System.getenv("REQUIRE_RELEASE_SIGNING")?.equals("true", true) == true
if (signingSebagian) {
    throw GradleException(
        "Konfigurasi signing rilis TIDAK LENGKAP: isi semua " +
            "KEYSTORE_PATH, KEYSTORE_PASSWORD, KEY_ALIAS, KEY_PASSWORD " +
            "(atau android/key.properties lengkap), atau kosongkan semua " +
            "untuk build lokal debug key. Build dihentikan."
    )
}
if (nilaiSigning.all { it != null } && !fileKeystoreAda) {
    throw GradleException(
        "File keystore rilis tidak ditemukan di KEYSTORE_PATH/storeFile. " +
            "Build dihentikan agar tidak jatuh ke debug key."
    )
}
if (wajibSigningRilis && !hasReleaseSigning) {
    throw GradleException(
        "Signing rilis wajib (REQUIRE_RELEASE_SIGNING=true) tetapi " +
            "secret keystore tidak lengkap. Build dihentikan; APK rilis " +
            "tidak boleh ditandatangani debug key."
    )
}

android {
    namespace = "id.barokahtour.barokah_manifest"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "id.barokahtour.barokah_manifest"
        // maplibre_gl 0.28.x menuntut Android API 24+; jangan
        // turun di bawah itu walau default Flutter berubah.
        minSdk = maxOf(flutter.minSdkVersion, 24)
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (hasReleaseSigning) {
            create("release") {
                storeFile = file(releaseStoreFile!!)
                storePassword = releaseStorePassword
                keyAlias = releaseKeyAlias
                keyPassword = releaseKeyPassword
            }
        }
    }

    buildTypes {
        release {
            signingConfig = if (hasReleaseSigning) {
                signingConfigs.getByName("release")
            } else {
                println(
                    "PERINGATAN LOKAL: keystore rilis belum diatur (env " +
                        "KEYSTORE_* atau android/key.properties). APK release " +
                        "ini ditandatangani DEBUG key — hanya install manual, " +
                        "bukan Play Store/CI. Set REQUIRE_RELEASE_SIGNING=true " +
                        "untuk membuat build gagal bila keystore tidak lengkap."
                )
                signingConfigs.getByName("debug")
            }
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

dependencies {
    // ManifestFcmService.kt (subclass service firebase_messaging)
    // butuh kelas FirebaseMessagingService/RemoteMessage saat
    // compile. Dependensi eksplisit ini menyelaraskan versi
    // dengan BoM yang dibawa firebase_messaging 17.x (BoM 35.3.0, terbaru Des 2026);
    // Gradle memilih versi tertinggi bila plugin membawa lebih
    // baru. Tanpa google-services.json dependensi ini tetap
    // compile dan aplikasi jalan (tidak ada pesan FCM datang).
    implementation(platform("com.google.firebase:firebase-bom:35.3.0"))
    implementation("com.google.firebase:firebase-messaging")
}

flutter {
    source = "../.."
}
