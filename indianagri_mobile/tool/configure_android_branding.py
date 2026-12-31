#!/usr/bin/env python3
"""Configure AndroidManifest.xml, launcher icons, and native white splash screen."""

import base64
import os
import re
import shutil
from PIL import Image, ImageDraw

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LOGO_PATH = os.path.join(ROOT, "assets", "images", "indianagri_logo.jpg")
ANDROID_MAIN = os.path.join(ROOT, "android", "app", "src", "main")
MANIFEST_PATH = os.path.join(ANDROID_MAIN, "AndroidManifest.xml")
RES_DIR = os.path.join(ANDROID_MAIN, "res")


def patch_manifest() -> None:
    with open(MANIFEST_PATH, "r", encoding="utf-8") as f:
        content = f.read()

    # Add required network permissions if absent.
    if "android.permission.INTERNET" not in content:
        content = content.replace(
            "<application",
            '<uses-permission android:name="android.permission.INTERNET" />\n'
            '    <uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />\n'
            "    <application",
        )

    # Set launcher display name cleanly from indianagri_mobile -> Indianagriexam.
    content = re.sub(
        r'android:label="[^"]*"',
        'android:label="Indianagriexam"',
        content,
        count=1,
    )

    if "usesCleartextTraffic" not in content:
        content = content.replace(
            "<application",
            '<application android:usesCleartextTraffic="true"',
        )

    # Add deep link intent-filter for browser-based Google Sign-In callback (indianagriexam://auth).
    if 'android:scheme="indianagriexam"' not in content and "</activity>" in content:
        deep_link_filter = (
            "\n            <intent-filter>\n"
            '                <action android:name="android.intent.action.VIEW" />\n'
            '                <category android:name="android.intent.category.DEFAULT" />\n'
            '                <category android:name="android.intent.category.BROWSABLE" />\n'
            '                <data android:scheme="indianagriexam" android:host="auth" />\n'
            "            </intent-filter>\n"
            "        </activity>"
        )
        content = content.replace("</activity>", deep_link_filter, 1)

    # Allow Android 11+ UPI app discovery for native Razorpay UPI Intent flows.
    if 'android:scheme="upi"' not in content and "</manifest>" in content:
        upi_queries = (
            "    <queries>\n"
            "        <intent>\n"
            '            <action android:name="android.intent.action.VIEW" />\n'
            '            <data android:scheme="upi" />\n'
            "        </intent>\n"
            "    </queries>\n"
            "</manifest>"
        )
        content = content.replace("</manifest>", upi_queries, 1)

    with open(MANIFEST_PATH, "w", encoding="utf-8") as f:
        f.write(content)


def patch_gradle_settings() -> None:
    mirror_kts = 'maven { url = uri("https://maven-central.storage-download.googleapis.com/maven2") }'
    mirror_groovy = "maven { url 'https://maven-central.storage-download.googleapis.com/maven2' }"

    for rel in (
        "android/settings.gradle.kts",
        "android/settings.gradle",
        "android/build.gradle.kts",
        "android/build.gradle",
    ):
        path = os.path.join(ROOT, rel)
        if not os.path.exists(path):
            continue
        with open(path, "r", encoding="utf-8") as f:
            txt = f.read()

        changed = False
        if "google()" not in txt:
            txt = txt.replace("repositories {", "repositories {\n        google()\n        mavenCentral()")
            changed = True

        mirror_line = mirror_kts if rel.endswith(".kts") else mirror_groovy
        if "maven-central.storage-download.googleapis.com" not in txt and "repositories {" in txt:
            txt = txt.replace("repositories {", f"repositories {{\n        {mirror_line}")
            changed = True

        if changed:
            with open(path, "w", encoding="utf-8") as f:
                f.write(txt)


def make_square_white_logo(logo: Image.Image, size: int, padding_ratio: float = 0.08) -> Image.Image:
    canvas = Image.new("RGBA", (size, size), (255, 255, 255, 255))
    inner = max(1, int(size * (1.0 - 2.0 * padding_ratio)))
    fitted = logo.copy()
    fitted.thumbnail((inner, inner), Image.Resampling.LANCZOS)
    offset = ((size - fitted.width) // 2, (size - fitted.height) // 2)
    canvas.paste(fitted, offset, fitted if fitted.mode == "RGBA" else None)
    return canvas


def make_round_icon(square_img: Image.Image) -> Image.Image:
    size = square_img.width
    mask = Image.new("L", (size, size), 0)
    draw = ImageDraw.Draw(mask)
    draw.ellipse((0, 0, size - 1, size - 1), fill=255)
    out = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    out.paste(square_img, (0, 0), mask)
    return out


def generate_launcher_icons_and_splash() -> None:
    if not os.path.exists(LOGO_PATH):
        raise FileNotFoundError(f"Logo missing at {LOGO_PATH}")

    logo = Image.open(LOGO_PATH).convert("RGBA")

    # 1. Generate legacy + density mipmaps.
    densities = {
        "mipmap-mdpi": 48,
        "mipmap-hdpi": 72,
        "mipmap-xhdpi": 96,
        "mipmap-xxhdpi": 144,
        "mipmap-xxxhdpi": 192,
    }
    for folder, px in densities.items():
        d_path = os.path.join(RES_DIR, folder)
        os.makedirs(d_path, exist_ok=True)
        sq = make_square_white_logo(logo, px, padding_ratio=0.06)
        sq.save(os.path.join(d_path, "ic_launcher.png"), "PNG")
        make_round_icon(sq).save(os.path.join(d_path, "ic_launcher_round.png"), "PNG")

    # 2. Configure clean Adaptive Icon (API 26+) with safe padding so launcher masks never clip the logo.
    anydpi = os.path.join(RES_DIR, "mipmap-anydpi-v26")
    os.makedirs(anydpi, exist_ok=True)
    adaptive_fg = make_square_white_logo(logo, 432, padding_ratio=0.18)
    adaptive_fg.save(os.path.join(RES_DIR, "mipmap-xxxhdpi", "ic_launcher_foreground.png"), "PNG")

    values_dir = os.path.join(RES_DIR, "values")
    os.makedirs(values_dir, exist_ok=True)
    with open(os.path.join(values_dir, "ic_launcher_background.xml"), "w", encoding="utf-8") as f:
        f.write('<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="ic_launcher_background">#FFFFFF</color>\n</resources>\n')

    adaptive_xml = (
        '<?xml version="1.0" encoding="utf-8"?>\n'
        '<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">\n'
        '    <background android:drawable="@color/ic_launcher_background"/>\n'
        '    <foreground android:drawable="@mipmap/ic_launcher_foreground"/>\n'
        '</adaptive-icon>\n'
    )
    for xml_name in ("ic_launcher.xml", "ic_launcher_round.xml"):
        with open(os.path.join(anydpi, xml_name), "w", encoding="utf-8") as f:
            f.write(adaptive_xml)

    # 3. Configure clean pure-white native launch splash screen + centered official logo.
    drawable_dir = os.path.join(RES_DIR, "drawable")
    os.makedirs(drawable_dir, exist_ok=True)
    splash_logo = make_square_white_logo(logo, 600, padding_ratio=0.04)
    splash_logo.save(os.path.join(drawable_dir, "splash_logo.png"), "PNG")

    launch_bg_xml = (
        '<?xml version="1.0" encoding="utf-8"?>\n'
        '<layer-list xmlns:android="http://schemas.android.com/apk/res/android">\n'
        '    <item android:drawable="@android:color/white" />\n'
        '    <item>\n'
        '        <bitmap\n'
        '            android:gravity="center"\n'
        '            android:src="@drawable/splash_logo" />\n'
        '    </item>\n'
        '</layer-list>\n'
    )
    for d in ("drawable", "drawable-v21"):
        ddir = os.path.join(RES_DIR, d)
        os.makedirs(ddir, exist_ok=True)
        with open(os.path.join(ddir, "launch_background.xml"), "w", encoding="utf-8") as f:
            f.write(launch_bg_xml)

    # Ensure dark-mode native launch screen also opens on clean white + official logo.
    night_styles = os.path.join(RES_DIR, "values-night", "styles.xml")
    if os.path.exists(night_styles):
        with open(night_styles, "r", encoding="utf-8") as f:
            st = f.read()
        st = st.replace("@android:color/black", "@android:color/white")
        with open(night_styles, "w", encoding="utf-8") as f:
            f.write(st)


def configure_release_signing() -> None:
    """Decode release keystore from CI env secrets and configure Gradle signing."""
    ks_b64 = os.environ.get("ANDROID_KEYSTORE_BASE64", "").strip()
    ks_pass = os.environ.get("ANDROID_KEYSTORE_PASSWORD", "")
    key_alias = os.environ.get("ANDROID_KEY_ALIAS", "").strip()
    key_pass = os.environ.get("ANDROID_KEY_PASSWORD", "")

    if not (ks_b64 and ks_pass and key_alias and key_pass):
        print("Release keystore env vars not set; keeping default debug signing.")
        return

    android_dir = os.path.join(ROOT, "android")
    app_dir = os.path.join(android_dir, "app")
    keystore_path = os.path.join(app_dir, "release-keystore.jks")
    key_props_path = os.path.join(android_dir, "key.properties")

    with open(keystore_path, "wb") as f:
        f.write(base64.b64decode(ks_b64))

    with open(key_props_path, "w", encoding="utf-8") as f:
        f.write(
            f"storePassword={ks_pass}\n"
            f"keyPassword={key_pass}\n"
            f"keyAlias={key_alias}\n"
            "storeFile=release-keystore.jks\n"
        )

    kts_path = os.path.join(app_dir, "build.gradle.kts")
    groovy_path = os.path.join(app_dir, "build.gradle")

    if os.path.exists(kts_path):
        with open(kts_path, "r", encoding="utf-8") as f:
            gradle = f.read()

        if "keystoreProperties" not in gradle:
            imports = "import java.util.Properties\nimport java.io.FileInputStream\n\n"
            loader = (
                "val keystoreProperties = Properties()\n"
                'val keystorePropertiesFile = rootProject.file("key.properties")\n'
                "if (keystorePropertiesFile.exists()) {\n"
                "    keystoreProperties.load(FileInputStream(keystorePropertiesFile))\n"
                "}\n\n"
                "android {"
            )
            signing_cfg = (
                "android {\n"
                "    signingConfigs {\n"
                '        create("release") {\n'
                "            if (keystorePropertiesFile.exists()) {\n"
                '                keyAlias = keystoreProperties.getProperty("keyAlias")\n'
                '                keyPassword = keystoreProperties.getProperty("keyPassword")\n'
                '                storeFile = keystoreProperties.getProperty("storeFile")?.let { file(it) }\n'
                '                storePassword = keystoreProperties.getProperty("storePassword")\n'
                "            }\n"
                "        }\n"
                "    }"
            )
            gradle = imports + gradle
            gradle = gradle.replace("android {", loader, 1)
            gradle = gradle.replace("android {", signing_cfg, 1)
            gradle = gradle.replace(
                'signingConfig = signingConfigs.getByName("debug")',
                'signingConfig = if (keystorePropertiesFile.exists()) signingConfigs.getByName("release") else signingConfigs.getByName("debug")',
            )
            with open(kts_path, "w", encoding="utf-8") as f:
                f.write(gradle)
        print("Configured Kotlin DSL release signing in android/app/build.gradle.kts.")
    elif os.path.exists(groovy_path):
        with open(groovy_path, "r", encoding="utf-8") as f:
            gradle = f.read()

        if "keystoreProperties" not in gradle:
            loader = (
                "def keystoreProperties = new Properties()\n"
                "def keystorePropertiesFile = rootProject.file('key.properties')\n"
                "if (keystorePropertiesFile.exists()) {\n"
                "    keystoreProperties.load(new FileInputStream(keystorePropertiesFile))\n"
                "}\n\n"
                "android {"
            )
            signing_cfg = (
                "android {\n"
                "    signingConfigs {\n"
                "        release {\n"
                "            if (keystorePropertiesFile.exists()) {\n"
                "                keyAlias keystoreProperties['keyAlias']\n"
                "                keyPassword keystoreProperties['keyPassword']\n"
                "                storeFile keystoreProperties['storeFile'] ? file(keystoreProperties['storeFile']) : null\n"
                "                storePassword keystoreProperties['storePassword']\n"
                "            }\n"
                "        }\n"
                "    }"
            )
            gradle = gradle.replace("android {", loader, 1)
            gradle = gradle.replace("android {", signing_cfg, 1)
            gradle = gradle.replace(
                "signingConfig signingConfigs.debug",
                "signingConfig keystorePropertiesFile.exists() ? signingConfigs.release : signingConfigs.debug",
            )
            with open(groovy_path, "w", encoding="utf-8") as f:
                f.write(gradle)
        print("Configured Groovy release signing in android/app/build.gradle.")


def configure_razorpay_proguard() -> None:
    """Create ProGuard rules for Razorpay release APK builds."""
    app_dir = os.path.join(ROOT, "android", "app")
    os.makedirs(app_dir, exist_ok=True)
    proguard_path = os.path.join(app_dir, "proguard-rules.pro")
    rules = (
        "-keepattributes *Annotation*\n"
        "-dontwarn com.razorpay.**\n"
        "-dontwarn proguard.annotation.**\n"
        "-keep class com.razorpay.** { *; }\n"
        "-optimizations !method/inlining/\n"
        "-keepclasseswithmembers class * {\n"
        "    public void onPayment*(...);\n"
        "}\n"
    )
    with open(proguard_path, "w", encoding="utf-8") as f:
        f.write(rules)

    kts_path = os.path.join(app_dir, "build.gradle.kts")
    if os.path.exists(kts_path):
        with open(kts_path, "r", encoding="utf-8") as f:
            txt = f.read()
        if "proguard-rules.pro" not in txt:
            target = 'signingConfig = if (keystorePropertiesFile.exists()) signingConfigs.getByName("release") else signingConfigs.getByName("debug")'
            replacement = (
                target
                + '\n            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")'
            )
            if target in txt:
                txt = txt.replace(target, replacement, 1)
                with open(kts_path, "w", encoding="utf-8") as f:
                    f.write(txt)


def enable_screenshot_protection() -> None:
    """Apply Android FLAG_SECURE in MainActivity to block screenshots and screen recording app-wide."""
    java_root = os.path.join(ANDROID_MAIN, "kotlin")
    alt_root = os.path.join(ANDROID_MAIN, "java")
    patched = False

    for search_root in (java_root, alt_root):
        if not os.path.isdir(search_root):
            continue
        for dirpath, _, filenames in os.walk(search_root):
            for fname in filenames:
                if fname == "MainActivity.kt":
                    p = os.path.join(dirpath, fname)
                    with open(p, "r", encoding="utf-8") as f:
                        src = f.read()
                    if "FLAG_SECURE" in src:
                        patched = True
                        continue
                    imports = (
                        "import android.os.Bundle\n"
                        "import android.view.WindowManager\n"
                    )
                    if "import io.flutter.embedding.android.FlutterActivity" in src:
                        src = src.replace(
                            "import io.flutter.embedding.android.FlutterActivity",
                            imports + "import io.flutter.embedding.android.FlutterActivity",
                            1,
                        )
                    else:
                        src = imports + src

                    kt_on_create = (
                        "    override fun onCreate(savedInstanceState: Bundle?) {\n"
                        "        super.onCreate(savedInstanceState)\n"
                        "        window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)\n"
                        "    }\n"
                    )
                    if re.search(r"class\s+MainActivity\s*:\s*FlutterActivity\s*\(\s*\)\s*\{", src):
                        src = re.sub(
                            r"(class\s+MainActivity\s*:\s*FlutterActivity\s*\(\s*\)\s*\{)",
                            r"\1\n" + kt_on_create,
                            src,
                            count=1,
                        )
                    elif re.search(r"class\s+MainActivity\s*:\s*FlutterActivity\s*\(\s*\)", src):
                        src = re.sub(
                            r"class\s+MainActivity\s*:\s*FlutterActivity\s*\(\s*\)",
                            "class MainActivity : FlutterActivity() {\n" + kt_on_create + "}",
                            src,
                            count=1,
                        )
                    with open(p, "w", encoding="utf-8") as f:
                        f.write(src)
                    patched = True
                    print(f"Enabled FLAG_SECURE in {p}")
                elif fname == "MainActivity.java":
                    p = os.path.join(dirpath, fname)
                    with open(p, "r", encoding="utf-8") as f:
                        src = f.read()
                    if "FLAG_SECURE" in src:
                        patched = True
                        continue
                    imports = (
                        "import android.os.Bundle;\n"
                        "import android.view.WindowManager;\n"
                    )
                    src = src.replace(
                        "import io.flutter.embedding.android.FlutterActivity;",
                        imports + "import io.flutter.embedding.android.FlutterActivity;",
                        1,
                    )
                    src = re.sub(
                        r"(public class MainActivity extends FlutterActivity\s*\{)",
                        r"\1\n    @Override\n    protected void onCreate(Bundle savedInstanceState) {\n"
                        r"        super.onCreate(savedInstanceState);\n"
                        r"        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);\n"
                        r"    }\n",
                        src,
                        count=1,
                    )
                    with open(p, "w", encoding="utf-8") as f:
                        f.write(src)
                    patched = True
                    print(f"Enabled FLAG_SECURE in {p}")

    if not patched:
        print("WARNING: MainActivity not found to apply FLAG_SECURE.")


if __name__ == "__main__":
    patch_manifest()
    patch_gradle_settings()
    generate_launcher_icons_and_splash()
    configure_release_signing()
    configure_razorpay_proguard()
    enable_screenshot_protection()
    print("Android branding, launcher icons, splash, signing, Razorpay ProGuard, and FLAG_SECURE configured cleanly.")
