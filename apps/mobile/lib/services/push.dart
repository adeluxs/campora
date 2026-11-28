import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../config.dart';

/// Registers this device for push notifications when Firebase is configured via --dart-define.
class PushService {
  static bool _initialised = false;

  static Future<void> init() async {
    if (!AppConfig.pushEnabled || _initialised) return;
    try {
      await Firebase.initializeApp(
        options: const FirebaseOptions(
          apiKey: AppConfig.firebaseApiKey,
          appId: AppConfig.firebaseAppId,
          messagingSenderId: AppConfig.firebaseSenderId,
          projectId: AppConfig.firebaseProjectId,
        ),
      );
      _initialised = true;
    } catch (e) {
      debugPrint('Push disabled: $e');
    }
  }

  /// Ask permission and send the token to the API. Safe to call after every sign-in.
  static Future<void> register(ApiClient api) async {
    if (!_initialised) return;
    final messaging = FirebaseMessaging.instance;
    final settings = await messaging.requestPermission();
    if (settings.authorizationStatus == AuthorizationStatus.denied) return;
    final platform = Platform.isIOS ? 'ios' : 'android';
    Future<void> send(String? token) async {
      if (token == null) return;
      try {
        await api.post('/devices', {'token': token, 'platform': platform});
      } catch (_) {
        // Retried on the next app start.
      }
    }

    await send(await messaging.getToken());
    messaging.onTokenRefresh.listen(send);
  }

  static Future<void> unregister(ApiClient api) async {
    if (!_initialised) return;
    final token = await FirebaseMessaging.instance.getToken();
    if (token != null) {
      try {
        await api.delete('/devices', {'token': token});
      } catch (_) {}
    }
  }
}
