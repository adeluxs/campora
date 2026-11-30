import 'package:dio/dio.dart';

import '../config.dart';
import 'models.dart';

/// Error with the API's stable error code (see docs/API.md).
class ApiException implements Exception {
  ApiException(this.code, this.message, {this.status, this.fields});
  final String code;
  final String message;
  final int? status;
  final Map<String, dynamic>? fields;

  String get firstFieldError {
    final f = fields;
    if (f == null || f.isEmpty) return message;
    final v = f.values.first;
    return v is List && v.isNotEmpty ? '${v.first}' : message;
  }

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({String? token}) : _token = token {
    _dio = Dio(BaseOptions(
      baseUrl: '${AppConfig.apiBaseUrl}/api/v1',
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
    ));
    _dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      final t = _token;
      if (t != null) options.headers['Authorization'] = 'Bearer $t';
      handler.next(options);
    }));
  }

  late final Dio _dio;
  String? _token;

  /// Called when the API says the token is no longer valid.
  void Function()? onUnauthenticated;

  set token(String? value) => _token = value;
  bool get hasToken => _token != null;

  Future<Map<String, dynamic>> request(String method, String path, {Object? data, Map<String, dynamic>? query}) async {
    try {
      final res = await _dio.request<dynamic>(path, data: data, queryParameters: query, options: Options(method: method));
      final body = res.data;
      return body is Map ? Map<String, dynamic>.from(body) : <String, dynamic>{'success': true};
    } on DioException catch (e) {
      final body = e.response?.data;
      final status = e.response?.statusCode;
      if (status == 401 && _token != null) onUnauthenticated?.call();
      if (body is Map && body['error'] is Map) {
        final err = Map<String, dynamic>.from(body['error'] as Map);
        throw ApiException('${err['code']}', '${err['message']}', status: status,
            fields: err['fields'] is Map ? Map<String, dynamic>.from(err['fields'] as Map) : null);
      }
      if (e.type == DioExceptionType.connectionError || e.type == DioExceptionType.connectionTimeout) {
        throw ApiException('offline', 'No connection. Check your data or Wi-Fi and try again.', status: status);
      }
      throw ApiException('http_error', 'Something went wrong. Please try again.', status: status);
    }
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) => request('GET', path, query: query);
  Future<Map<String, dynamic>> post(String path, [Object? data]) => request('POST', path, data: data);
  Future<Map<String, dynamic>> put(String path, [Object? data]) => request('PUT', path, data: data);
  Future<Map<String, dynamic>> patch(String path, [Object? data]) => request('PATCH', path, data: data);
  Future<Map<String, dynamic>> delete(String path, [Object? data]) => request('DELETE', path, data: data);

  // ── Typed helpers ─────────────────────────────────────────────

  Future<Paged<Video>> videos(String path, {String? cursor, Map<String, dynamic>? query}) async {
    final res = await get(path, query: {...?query, if (cursor != null) 'cursor': cursor});
    final list = (res['data'] as List? ?? const []).map((e) => Video.fromJson(Map<String, dynamic>.from(e as Map))).toList();
    return Paged(list, (res['meta'] as Map?)?['next_cursor'] as String?);
  }

  Future<Video> video(String id) async => Video.fromJson(Map<String, dynamic>.from((await get('/videos/$id'))['data'] as Map));

  Future<Me> me() async => Me.fromJson(Map<String, dynamic>.from((await get('/auth/me'))['data'] as Map));
}
