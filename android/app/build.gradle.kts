import java.util.Properties

plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.compose)
}

// Dibaca lewat providers.exec supaya tetap benar walau configuration cache aktif.
val gitCommitCount: Int = runCatching {
    providers.exec { commandLine("git", "rev-list", "--count", "HEAD") }.standardOutput.asText.get().trim().toInt()
}.getOrDefault(1)

// Nama APK: gktsinai-absensi-v1.57-c57-release.apk (halaman Aplikasi Android di web membaca versi dari nama ini).
base { archivesName.set("gktsinai-absensi-v1.$gitCommitCount-c$gitCommitCount") }

android {
    namespace = "com.gktsinai.absensi"
    compileSdk {
        version = release(37)
    }

    defaultConfig {
        applicationId = "com.gktsinai.absensi"
        minSdk = 29
        targetSdk = 37
        // Versi otomatis = jumlah commit git (selalu naik). Commit dulu sebelum build release untuk diunggah.
        versionCode = gitCommitCount
        versionName = "1.$gitCommitCount"
    }

    // Kunci tanda tangan release: android/keystore.properties (tidak di-commit; WAJIB di-backup).
    val ks = rootProject.file("keystore.properties").takeIf { it.exists() }?.let { f -> Properties().apply { f.inputStream().use(::load) } }
    signingConfigs {
        if (ks != null) create("release") {
            storeFile = rootProject.file(ks.getProperty("storeFile"))
            storePassword = ks.getProperty("storePassword")
            keyAlias = ks.getProperty("keyAlias")
            keyPassword = ks.getProperty("keyPassword")
        }
    }

    buildTypes {
        debug {
            // Langsung ke server online. Untuk tes ke laptop: ganti alamat server di layar login.
            buildConfigField("String", "DEFAULT_SERVER", "\"https://gktsinai.cattleyaapp.com\"")
            applicationIdSuffix = ".debug"
        }
        release {
            if (ks != null) signingConfig = signingConfigs.getByName("release")
            // HP sungguhan hanya ARM; buang x86 (emulator) agar pustaka pemindai QR tidak dobel ~12 MB.
            ndk { abiFilters += listOf("arm64-v8a", "armeabi-v7a") }
            buildConfigField("String", "DEFAULT_SERVER", "\"https://gktsinai.cattleyaapp.com\"")
            optimization {
                enable = true
            }
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    buildFeatures {
        compose = true
        buildConfig = true
    }
}

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.activity.compose)
    implementation(platform(libs.androidx.compose.bom))
    implementation(libs.androidx.compose.ui)
    implementation(libs.androidx.compose.ui.tooling.preview)
    implementation(libs.androidx.compose.material3)
    implementation(libs.androidx.compose.material.icons)
    implementation(libs.androidx.lifecycle.viewmodel.compose)
    implementation(libs.androidx.lifecycle.runtime.compose)
    implementation(libs.kotlinx.coroutines.android)
    implementation(libs.okhttp)
    implementation(libs.androidx.camera.camera2)
    implementation(libs.androidx.camera.lifecycle)
    implementation(libs.androidx.camera.view)
    implementation(libs.androidx.camera.mlkit.vision)
    implementation(libs.mlkit.barcode.scanning)
    debugImplementation(libs.androidx.compose.ui.tooling)
}
