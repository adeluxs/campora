/// Build-time configuration. Pass values with --dart-define, e.g.
/// flutter run --dart-define=API_BASE_URL=https://api.campora.app
class AppConfig {
  /// Laravel API origin (no trailing slash). Android emulator reaches the host machine on 10.0.2.2.
  static const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000');

  /// Public website, used for share links and legal pages.
  static const siteUrl = String.fromEnvironment('SITE_URL', defaultValue: 'https://campora.app');

  // Firebase (push notifications). Leave empty to run without push.
  static const firebaseApiKey = String.fromEnvironment('FIREBASE_API_KEY');
  static const firebaseAppId = String.fromEnvironment('FIREBASE_APP_ID');
  static const firebaseSenderId = String.fromEnvironment('FIREBASE_SENDER_ID');
  static const firebaseProjectId = String.fromEnvironment('FIREBASE_PROJECT_ID');

  static bool get pushEnabled =>
      firebaseApiKey.isNotEmpty && firebaseAppId.isNotEmpty && firebaseSenderId.isNotEmpty && firebaseProjectId.isNotEmpty;

  static const minAge = 18;
}
