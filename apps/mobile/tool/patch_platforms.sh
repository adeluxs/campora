#!/usr/bin/env bash
# Applies Campora's native settings to freshly generated platform folders. Safe to re-run.
set -euo pipefail
cd "$(dirname "$0")/.."

MANIFEST=android/app/src/main/AndroidManifest.xml
add_perm() {
  grep -q "android.permission.$1\"" "$MANIFEST" || \
    sed -i "s#<manifest xmlns:android=\"http://schemas.android.com/apk/res/android\">#&\n    <uses-permission android:name=\"android.permission.$1\"/>#" "$MANIFEST"
}
add_perm INTERNET
add_perm POST_NOTIFICATIONS
sed -i 's#android:label="campora"#android:label="Campora"#' "$MANIFEST"

# Local development talks to http://10.0.2.2:8000 — allow cleartext only in debug builds.
DEBUG_MANIFEST=android/app/src/debug/AndroidManifest.xml
grep -q usesCleartextTraffic "$DEBUG_MANIFEST" || \
  sed -i 's#</manifest>#    <application android:usesCleartextTraffic="true"/>\n</manifest>#' "$DEBUG_MANIFEST"

# Firebase Messaging needs minSdk 23; use 24 (Android 7) to match current Flutter defaults.
GRADLE=android/app/build.gradle.kts
[ -f "$GRADLE" ] || GRADLE=android/app/build.gradle
sed -i -E 's/minSdk = flutter.minSdkVersion/minSdk = 24/; s/minSdkVersion flutter.minSdkVersion/minSdkVersion 24/' "$GRADLE"

# iOS usage descriptions for picking videos and ID photos.
PLIST=ios/Runner/Info.plist
add_plist() {
  grep -q "<key>$1</key>" "$PLIST" || \
    sed -i "0,/<dict>/s#<dict>#<dict>\n\t<key>$1</key>\n\t<string>$2</string>#" "$PLIST"
}
add_plist NSPhotoLibraryUsageDescription "Campora needs your photo library to upload videos and your student ID."
add_plist NSCameraUsageDescription "Campora uses the camera to record videos and photograph your student ID."
add_plist NSMicrophoneUsageDescription "Campora records audio with your videos."
sed -i 's#<string>Campora</string>#<string>Campora</string>#' "$PLIST"
echo "Platform folders patched."
