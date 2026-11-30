import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import 'package:video_player/video_player.dart';

import '../api/api_client.dart';
import '../services/tus_uploader.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';

enum _Stage { pick, uploading, details, done }

/// Record or pick a video, upload it straight to the video provider (resumable), then add details and publish.
class CreateScreen extends StatefulWidget {
  const CreateScreen({super.key});
  @override
  State<CreateScreen> createState() => _CreateScreenState();
}

class _CreateScreenState extends State<CreateScreen> {
  static const _storage = FlutterSecureStorage();

  _Stage _stage = _Stage.pick;
  XFile? _file;
  String? _videoId;
  TusUploader? _tus;
  double _progress = 0;
  bool _paused = false;
  String? _error;
  List<Map<String, dynamic>> _categories = [];

  final _caption = TextEditingController();
  int? _categoryId;
  String _visibility = 'public';
  String _comments = 'everyone';
  bool _tagCampus = true;

  @override
  void dispose() {
    _tus?.dispose();
    _caption.dispose();
    super.dispose();
  }

  Future<void> _pick(ImageSource source) async {
    final f = await ImagePicker().pickVideo(source: source, maxDuration: const Duration(minutes: 3));
    if (f != null) setState(() => _file = f);
  }

  String _pendingKey(File f, int size) => 'upload:${base64Url.encode(utf8.encode('${f.path}:$size'))}';

  Future<void> _start() async {
    final picked = _file;
    if (picked == null) return;
    final api = context.read<Session>().api;
    final file = File(picked.path);
    final size = await file.length();
    final key = _pendingKey(file, size);
    setState(() {
      _error = null;
      _stage = _Stage.uploading;
      _progress = 0;
    });

    try {
      // Resume an unfinished upload of the same file after an app restart.
      Map<String, dynamic>? session;
      final saved = await _storage.read(key: key);
      if (saved != null) session = Map<String, dynamic>.from(jsonDecode(saved) as Map);

      if (session == null) {
        final duration = await _duration(file);
        final res = await api.post('/videos/upload-sessions', {
          'file_name': picked.name,
          'mime_type': picked.name.toLowerCase().endsWith('.mov') ? 'video/quicktime' : 'video/mp4',
          'size_bytes': size,
          if (duration != null) 'duration_seconds': duration,
          'resumable': true,
        });
        final data = Map<String, dynamic>.from(res['data'] as Map);
        final upload = Map<String, dynamic>.from(data['upload'] as Map);
        session = {'video_id': data['video_id'], 'url': upload['url'], 'method': upload['method'], 'protocol': upload['protocol']};
        if (session['protocol'] == 'tus') await _storage.write(key: key, value: jsonEncode(session));
      }
      _videoId = '${session['video_id']}';

      if (session['protocol'] == 'tus') {
        final tus = TusUploader(url: '${session['url']}', file: file);
        _tus = tus;
        tus.progress.listen((p) {
          if (mounted) setState(() => _progress = p);
        });
        await tus.upload();
      } else {
        await Dio().request<void>(
          '${session['url']}',
          data: file.openRead(),
          options: Options(method: '${session['method']}', headers: {Headers.contentLengthHeader: size, 'Content-Type': 'video/mp4'}),
          onSendProgress: (s, t) {
            if (mounted) setState(() => _progress = s / t);
          },
        );
      }

      await _storage.delete(key: key);
      await api.post('/videos/$_videoId/uploaded');
      final cats = await api.get('/categories');
      if (!mounted) return;
      setState(() {
        _categories = ((cats['data'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
        _stage = _Stage.details;
      });
    } on TusPaused {
      if (mounted) setState(() => _paused = true);
    } on TusExpired {
      await _storage.delete(key: key);
      if (mounted) {
        setState(() {
          _stage = _Stage.pick;
          _error = 'That upload expired. Tap Upload to start again.';
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _paused = true;
          _error = e is ApiException ? e.message : 'Connection lost. Your upload is saved — tap Resume when you have signal.';
        });
      }
    }
  }

  Future<double?> _duration(File f) async {
    final c = VideoPlayerController.file(f);
    try {
      await c.initialize();
      return c.value.duration.inMilliseconds / 1000;
    } catch (_) {
      return null;
    } finally {
      await c.dispose();
    }
  }

  void _togglePause() {
    if (_paused) {
      setState(() {
        _paused = false;
        _error = null;
      });
      _start();
    } else {
      _tus?.pause();
    }
  }

  Future<void> _publish() async {
    final session = context.read<Session>();
    final campus = session.me?.user.isVerifiedStudent == true ? session.me?.user.university : null;
    try {
      await session.api.patch('/videos/$_videoId', {
        'caption': _caption.text.trim(),
        'category_id': _categoryId,
        'visibility': _visibility,
        'comment_permission': _comments,
        if (campus != null && _tagCampus) 'university_id': campus.id,
      });
      await session.api.post('/videos/$_videoId/publish');
      if (mounted) setState(() => _stage = _Stage.done);
    } catch (e) {
      if (mounted) toast(context, errorText(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final me = context.watch<Session>().me;
    return Scaffold(
      appBar: AppBar(title: const Text('New video')),
      body: SafeArea(
        child: me == null
            ? const Center(child: CircularProgressIndicator())
            : !me.canPublish
                ? _NotEligible(emailVerified: me.emailVerified)
                : ListView(padding: const EdgeInsets.all(20), children: [
                    ...switch (_stage) {
                      _Stage.pick => _pickStep(),
                      _Stage.uploading => _uploadStep(),
                      _Stage.details => _detailsStep(me.user.isVerifiedStudent ? me.user.university?.shortName : null),
                      _Stage.done => _doneStep(),
                    },
                    if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: Brand.danger))),
                  ]),
      ),
    );
  }

  List<Widget> _pickStep() => [
        const Text('15 seconds to 3 minutes. Uploads survive weak signal — if your data drops, it continues where it stopped.',
            style: TextStyle(color: Brand.muted)),
        const SizedBox(height: 16),
        Row(children: [
          Expanded(child: OutlinedButton.icon(onPressed: () => _pick(ImageSource.camera), icon: const Icon(Icons.videocam_outlined), label: const Text('Record'))),
          const SizedBox(width: 10),
          Expanded(child: OutlinedButton.icon(onPressed: () => _pick(ImageSource.gallery), icon: const Icon(Icons.video_library_outlined), label: const Text('Upload'))),
        ]),
        if (_file != null) ...[
          const SizedBox(height: 16),
          ListTile(leading: const Icon(Icons.movie, color: Brand.lime), title: Text(_file!.name, overflow: TextOverflow.ellipsis), contentPadding: EdgeInsets.zero),
          FilledButton(onPressed: _start, child: const Text('Upload')),
        ],
      ];

  List<Widget> _uploadStep() => [
        const SizedBox(height: 30),
        LinearProgressIndicator(value: _progress, minHeight: 10, borderRadius: BorderRadius.circular(99), color: Brand.lime),
        const SizedBox(height: 10),
        Text('${(_progress * 100).round()}% uploaded${_paused ? ' — paused' : ''}', textAlign: TextAlign.center),
        const SizedBox(height: 16),
        OutlinedButton(onPressed: _togglePause, child: Text(_paused ? 'Resume' : 'Pause')),
      ];

  List<Widget> _detailsStep(String? campus) => [
        TextField(controller: _caption, maxLength: 2200, maxLines: 4, decoration: const InputDecoration(hintText: 'Say something. Add #hashtags and @mentions.')),
        const SizedBox(height: 10),
        DropdownButtonFormField<int>(
          initialValue: _categoryId,
          decoration: const InputDecoration(labelText: 'Category'),
          items: [for (final c in _categories) DropdownMenuItem(value: c['id'] as int, child: Text('${c['name']}'))],
          onChanged: (v) => setState(() => _categoryId = v),
        ),
        if (campus != null)
          SwitchListTile(value: _tagCampus, onChanged: (v) => setState(() => _tagCampus = v), title: Text('Post to $campus campus'), contentPadding: EdgeInsets.zero),
        const SizedBox(height: 6),
        DropdownButtonFormField<String>(
          initialValue: _visibility,
          decoration: const InputDecoration(labelText: 'Who can watch'),
          items: const [
            DropdownMenuItem(value: 'public', child: Text('Everyone')),
            DropdownMenuItem(value: 'followers', child: Text('Followers')),
            DropdownMenuItem(value: 'private', child: Text('Only me')),
          ],
          onChanged: (v) => setState(() => _visibility = v ?? 'public'),
        ),
        const SizedBox(height: 10),
        DropdownButtonFormField<String>(
          initialValue: _comments,
          decoration: const InputDecoration(labelText: 'Who can comment'),
          items: const [
            DropdownMenuItem(value: 'everyone', child: Text('Everyone')),
            DropdownMenuItem(value: 'followers', child: Text('Followers')),
            DropdownMenuItem(value: 'nobody', child: Text('No one')),
          ],
          onChanged: (v) => setState(() => _comments = v ?? 'everyone'),
        ),
        const SizedBox(height: 18),
        FilledButton(onPressed: _publish, child: const Text('Publish')),
      ];

  List<Widget> _doneStep() => [
        const SizedBox(height: 40),
        const Icon(Icons.check_circle, color: Brand.lime, size: 64),
        const SizedBox(height: 12),
        const Text('Sent for publishing ✨', textAlign: TextAlign.center, style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        const Text("It goes live as soon as processing and safety checks finish. We'll notify you.", textAlign: TextAlign.center, style: TextStyle(color: Brand.muted)),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: () => setState(() {
            _stage = _Stage.pick;
            _file = null;
            _caption.clear();
            _progress = 0;
          }),
          child: const Text('Post another'),
        ),
      ];
}

class _NotEligible extends StatelessWidget {
  const _NotEligible({required this.emailVerified});
  final bool emailVerified;
  @override
  Widget build(BuildContext context) => ListView(padding: const EdgeInsets.all(24), children: [
        const Text('Start creating', style: TextStyle(fontSize: 26, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        const Text('Verify your student status to post to your campus — or create as an independent creator.', style: TextStyle(color: Brand.muted)),
        const SizedBox(height: 20),
        FilledButton(onPressed: () => context.push('/verify'), child: Text(emailVerified ? 'Verify student status' : 'Verify your email first')),
        if (emailVerified) ...[
          const SizedBox(height: 10),
          OutlinedButton(
            onPressed: () async {
              final session = context.read<Session>();
              try {
                await session.api.post('/me/creator');
                await session.refresh();
              } catch (e) {
                if (context.mounted) toast(context, errorText(e));
              }
            },
            child: const Text('Continue as independent creator'),
          ),
        ],
      ]);
}
