import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../api/api_client.dart';
import '../api/models.dart';

/// Holds the signed-in user and the API client. Tokens live in the platform keystore.
class Session extends ChangeNotifier {
  Session() {
    api.onUnauthenticated = () => _clear();
  }

  static const _storage = FlutterSecureStorage();
  static const _tokenKey = 'campora_token';

  final ApiClient api = ApiClient();
  Me? me;
  bool ready = false;

  bool get signedIn => me != null;

  Future<void> restore() async {
    final token = await _storage.read(key: _tokenKey);
    if (token != null) {
      api.token = token;
      try {
        me = await api.me();
      } on ApiException catch (e) {
        if (e.status == 401) await _clear(notify: false);
      }
    }
    ready = true;
    notifyListeners();
  }

  Future<void> login(String login, String password) =>
      _authenticate('/auth/login', {'login': login, 'password': password, 'device_name': 'Campora app'});

  Future<void> register(Map<String, dynamic> data) => _authenticate('/auth/register', {...data, 'device_name': 'Campora app'});

  Future<void> _authenticate(String path, Map<String, dynamic> body) async {
    final res = await api.post(path, body);
    final data = Map<String, dynamic>.from(res['data'] as Map);
    final token = '${data['token']}';
    await _storage.write(key: _tokenKey, value: token);
    api.token = token;
    me = Me.fromJson(Map<String, dynamic>.from(data['user'] as Map));
    notifyListeners();
  }

  Future<void> refresh() async {
    if (!api.hasToken) return;
    me = await api.me();
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await api.post('/auth/logout');
    } catch (_) {
      // Token may already be invalid; clearing locally is enough.
    }
    await _clear();
  }

  Future<void> _clear({bool notify = true}) async {
    await _storage.delete(key: _tokenKey);
    api.token = null;
    me = null;
    if (notify) notifyListeners();
  }
}
