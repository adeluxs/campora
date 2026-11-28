import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../api/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';

/// Email confirmation, then student verification (school email or ID card).
class VerifyScreen extends StatefulWidget {
  const VerifyScreen({super.key});
  @override
  State<VerifyScreen> createState() => _VerifyScreenState();
}

class _VerifyScreenState extends State<VerifyScreen> {
  final _code = TextEditingController();
  final _schoolEmail = TextEditingController();
  List<University> _universities = [];
  Verification? _current;
  String? _universityId;
  String _method = 'id_card';
  XFile? _idPhoto;
  bool _busy = false;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final api = context.read<Session>().api;
    try {
      final unis = await api.get('/universities');
      final mine = await api.get('/verifications');
      if (!mounted) return;
      setState(() {
        _universities = (unis['data'] as List).map((e) => University.fromJson(Map<String, dynamic>.from(e as Map))).toList();
        final list = mine['data'] as List;
        _current = list.isEmpty ? null : Verification.fromJson(Map<String, dynamic>.from(list.first as Map));
      });
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _verifyEmail() => _run(() async {
        final session = context.read<Session>();
        await session.api.post('/auth/email/verify', {'code': _code.text.trim()});
        _code.clear();
        await session.refresh();
      });

  Future<void> _submitStudent() => _run(() async {
        final session = context.read<Session>();
        final resubmit = _current?.status == 'needs_resubmission';
        if (!resubmit && _universityId == null) throw ApiException('validation', 'Select your university.');
        final form = FormData.fromMap({
          if (!resubmit) 'university_id': _universityId,
          if (!resubmit) 'method': _method,
          if (_method == 'institutional_email' && !resubmit) 'institutional_email': _schoolEmail.text.trim(),
          if (_method == 'id_card' || resubmit)
            'document': await MultipartFile.fromFile(_idPhoto!.path, filename: _idPhoto!.name),
        });
        final res = await session.api.post(resubmit ? '/verifications/${_current!.id}/resubmit' : '/verifications', form);
        setState(() => _current = Verification.fromJson(Map<String, dynamic>.from(res['data'] as Map)));
      });

  Future<void> _confirmSchoolEmail() => _run(() async {
        final session = context.read<Session>();
        final res = await session.api.post('/verifications/${_current!.id}/confirm-email', {'code': _code.text.trim()});
        setState(() => _current = Verification.fromJson(Map<String, dynamic>.from(res['data'] as Map)));
        await session.refresh();
      });

  Future<void> _pickId() async {
    final photo = await ImagePicker().pickImage(source: ImageSource.camera, imageQuality: 80, maxWidth: 2000);
    if (photo != null) setState(() => _idPhoto = photo);
  }

  @override
  Widget build(BuildContext context) {
    final me = context.watch<Session>().me;
    return Scaffold(
      appBar: AppBar(title: const Text('Verification')),
      body: _loading || me == null
          ? const Center(child: CircularProgressIndicator())
          : ListView(padding: const EdgeInsets.all(22), children: [
              if (!me.emailVerified) ..._emailStep() else ..._studentStep(me.user.isVerifiedStudent),
              if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: Brand.danger))),
            ]),
    );
  }

  List<Widget> _emailStep() => [
        const _H('Check your email', 'We sent a 6-digit code to confirm your account.'),
        TextField(controller: _code, keyboardType: TextInputType.number, maxLength: 6, decoration: const InputDecoration(labelText: 'Code', counterText: '')),
        const SizedBox(height: 14),
        FilledButton(onPressed: _busy ? null : _verifyEmail, child: const Text('Verify email')),
        TextButton(
          onPressed: () => _run(() async {
            await context.read<Session>().api.post('/auth/email/resend');
            if (mounted) toast(context, 'New code sent.');
          }),
          child: const Text('Resend code'),
        ),
        TextButton(onPressed: () => context.go('/'), child: const Text('Skip for now')),
      ];

  List<Widget> _studentStep(bool isStudent) {
    final v = _current;
    if (isStudent || v?.status == 'approved') {
      return [
        const _H("You're a verified student 🎓", 'You can post to your campus, join campus battles and appear on leaderboards.'),
        FilledButton(onPressed: () => context.go('/create'), child: const Text('Create your first video')),
      ];
    }
    if (v?.status == 'pending_review') {
      return [
        _H('Verification in review', 'A reviewer will check your evidence for ${v!.universityName ?? 'your campus'}. Your ID is stored privately and deleted after review.'),
        OutlinedButton(onPressed: () => context.go('/'), child: const Text('Back to feed')),
      ];
    }
    if (v?.status == 'awaiting_email_code') {
      return [
        const _H('Confirm your student email', 'Enter the code we sent to your school email.'),
        TextField(controller: _code, keyboardType: TextInputType.number, maxLength: 6, decoration: const InputDecoration(labelText: 'Code', counterText: '')),
        const SizedBox(height: 14),
        FilledButton(onPressed: _busy ? null : _confirmSchoolEmail, child: const Text('Confirm')),
      ];
    }
    final resubmit = v?.status == 'needs_resubmission';
    return [
      const _H('Verify your student status', 'Unlock campus posting, battles and leaderboards. Your ID is never shown publicly.'),
      if (resubmit || v?.status == 'rejected')
        Container(
          padding: const EdgeInsets.all(12),
          margin: const EdgeInsets.only(bottom: 14),
          decoration: BoxDecoration(border: Border.all(color: Brand.danger), borderRadius: BorderRadius.circular(12)),
          child: Text('Reviewer note: ${v?.reason ?? ''}'),
        ),
      if (!resubmit) ...[
        DropdownButtonFormField<String>(
          initialValue: _universityId,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'University'),
          items: [for (final u in _universities) DropdownMenuItem(value: u.id, child: Text(u.name, overflow: TextOverflow.ellipsis))],
          onChanged: (id) => setState(() => _universityId = id),
        ),
        const SizedBox(height: 14),
        SegmentedButton<String>(
          segments: const [
            ButtonSegment(value: 'id_card', label: Text('Student ID'), icon: Icon(Icons.badge_outlined)),
            ButtonSegment(value: 'institutional_email', label: Text('School email'), icon: Icon(Icons.alternate_email)),
          ],
          selected: {_method},
          onSelectionChanged: (s) => setState(() => _method = s.first),
        ),
        const SizedBox(height: 14),
      ],
      if (_method == 'institutional_email' && !resubmit)
        TextField(controller: _schoolEmail, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'School email'))
      else
        OutlinedButton.icon(
          onPressed: _pickId,
          icon: Icon(_idPhoto == null ? Icons.photo_camera_outlined : Icons.check_circle, color: _idPhoto == null ? null : Brand.lime),
          label: Text(_idPhoto == null ? 'Photograph your student ID' : 'ID photo added — tap to retake'),
        ),
      const SizedBox(height: 18),
      FilledButton(
        onPressed: _busy || ((_method == 'id_card' || resubmit) && _idPhoto == null) ? null : _submitStudent,
        child: Text(_busy ? 'Submitting…' : 'Submit for verification'),
      ),
    ];
  }
}

class _H extends StatelessWidget {
  const _H(this.title, this.body);
  final String title, body;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 20),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(title, style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800, letterSpacing: -0.6)),
          const SizedBox(height: 6),
          Text(body, style: const TextStyle(color: Brand.muted)),
        ]),
      );
}
