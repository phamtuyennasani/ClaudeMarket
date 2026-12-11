import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Thông báo đẩy: cấu hình Firebase nằm ở android/app/google-services.json (không đưa vào git, tải ở Firebase
// console, xem backend/docs/thong-bao-day-firebase.md). Chưa có tệp thì app vẫn dựng và chạy, chỉ không
// nhận thông báo đẩy.
if (file("google-services.json").exists()) {
    apply(plugin = "com.google.gms.google-services")
}

// Khóa ký bản phát hành: android/key.properties (không đưa vào git), xem README mục "Ký bản Android".
val keystoreFile = rootProject.file("key.properties")
val keystoreProperties = Properties().apply {
    if (keystoreFile.exists()) keystoreFile.inputStream().use { load(it) }
}
val hasReleaseKey = keystoreFile.exists()

// Chỉ để chạy thử `flutter run --release` trên máy phát triển khi chưa có khóa phát hành.
// Bản ký bằng khóa debug không được gửi cho ai: khóa debug ai cũng có.
val allowDebugSigning = System.getenv("APP_SAP_ALLOW_DEBUG_SIGNING") == "1"

android {
    namespace = "vn.claudemarket.app_sap"
    // flutter_local_notifications 23 và androidx.core 1.19 đòi dựng với API 37 (Flutter mặc định 36).
    // Chỉ là bản SDK để dựng; targetSdk và minSdk vẫn theo Flutter, app không đổi cách chạy trên máy.
    compileSdk = 37
    ndkVersion = flutter.ndkVersion

    compileOptions {
        // flutter_local_notifications (hiện thông báo đẩy khi app đang mở) cần thư viện Java mới trên Android cũ.
        isCoreLibraryDesugaringEnabled = true
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "vn.claudemarket.app_sap"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (hasReleaseKey) {
            create("release") {
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
                storeFile = rootProject.file(keystoreProperties.getProperty("storeFile"))
                storePassword = keystoreProperties.getProperty("storePassword")
            }
        }
    }

    buildTypes {
        release {
            signingConfig = when {
                hasReleaseKey -> signingConfigs.getByName("release")
                allowDebugSigning -> signingConfigs.getByName("debug")
                else -> null
            }
        }
    }
}

// Không có khóa phát hành thì dừng bản release ngay từ đầu, thay vì âm thầm ký bằng khóa debug.
gradle.taskGraph.whenReady {
    val releaseTasks = setOf("assembleRelease", "bundleRelease", "packageRelease", "packageReleaseBundle")
    val buildsRelease = allTasks.any { it.project == project && it.name in releaseTasks }
    if (buildsRelease && !hasReleaseKey && !allowDebugSigning) {
        throw GradleException(
            "Chưa có khóa ký bản phát hành: thiếu android/key.properties. " +
                "Tạo khóa theo README mục \"Ký bản Android\". " +
                "Chỉ chạy thử trên máy phát triển thì đặt biến môi trường APP_SAP_ALLOW_DEBUG_SIGNING=1.",
        )
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}
