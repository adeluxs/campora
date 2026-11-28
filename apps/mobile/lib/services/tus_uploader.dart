import 'dart:async';
import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:dio/dio.dart';

/// Minimal tus 1.0 client for Cloudflare Stream direct uploads (and the local fake provider).
///
/// The upload URL already exists (created by our API), so the client only needs HEAD (where are we?) and
/// PATCH (send the next chunk). A dropped connection just means: wait, HEAD, continue from the server's offset.
class TusUploader {
  TusUploader({required this.url, required this.file, this.chunkSize = 5 * 1024 * 1024});

  final String url;
  final File file;

  /// Cloudflare requires chunks of at least 5 MiB in multiples of 256 KiB (except the last one).
  final int chunkSize;

  // A separate client: no API base URL and, importantly, no Campora auth header sent to the video provider.
  final Dio _dio = Dio(BaseOptions(connectTimeout: const Duration(seconds: 20), sendTimeout: const Duration(minutes: 2)));
  CancelToken? _cancel;
  bool _paused = false;

  final _progress = StreamController<double>.broadcast();
  Stream<double> get progress => _progress.stream;

  void pause() {
    _paused = true;
    _cancel?.cancel('paused');
  }

  /// Uploads until complete. Retries with backoff on network errors; throws [TusPaused] if paused,
  /// [TusExpired] if the upload URL no longer exists.
  Future<void> upload() async {
    _paused = false;
    final total = await file.length();
    final raf = await file.open();
    var attempt = 0;
    try {
      var offset = await _offset();
      while (offset < total) {
        if (_paused) throw TusPaused();
        final len = min(chunkSize, total - offset);
        await raf.setPosition(offset);
        final Uint8List bytes = await raf.read(len);
        _cancel = CancelToken();
        try {
          final res = await _dio.patch<void>(
            url,
            data: Stream<List<int>>.fromIterable([bytes]),
            cancelToken: _cancel,
            options: Options(headers: {
              'Tus-Resumable': '1.0.0',
              'Upload-Offset': '$offset',
              'Content-Type': 'application/offset+octet-stream',
              Headers.contentLengthHeader: len,
            }),
            onSendProgress: (sent, _) => _progress.add((offset + sent) / total),
          );
          offset = int.tryParse(res.headers.value('upload-offset') ?? '') ?? offset + len;
          attempt = 0;
          _progress.add(offset / total);
        } on DioException catch (e) {
          if (_paused || CancelToken.isCancel(e)) throw TusPaused();
          final status = e.response?.statusCode;
          if (status == 404 || status == 410) throw TusExpired();
          if (status == 409) {
            offset = await _offset(); // server has a different offset; resume from it
            continue;
          }
          attempt++;
          if (attempt > 8) rethrow;
          await Future<void>.delayed(Duration(seconds: min(60, pow(2, attempt).toInt())));
          offset = await _offset();
        }
      }
      _progress.add(1);
    } finally {
      await raf.close();
    }
  }

  Future<int> _offset() async {
    for (var attempt = 0;; attempt++) {
      try {
        final res = await _dio.head<void>(url, options: Options(headers: {'Tus-Resumable': '1.0.0'}));
        return int.tryParse(res.headers.value('upload-offset') ?? '0') ?? 0;
      } on DioException catch (e) {
        final status = e.response?.statusCode;
        if (status == 404 || status == 410) throw TusExpired();
        if (_paused) throw TusPaused();
        if (attempt >= 8) rethrow;
        await Future<void>.delayed(Duration(seconds: min(60, pow(2, attempt + 1).toInt())));
      }
    }
  }

  void dispose() {
    _cancel?.cancel();
    _progress.close();
  }
}

class TusPaused implements Exception {}

class TusExpired implements Exception {}
