import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/api_client.dart';
import '../config.dart';
import '../services/push.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, this.next});
  final String? next;
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _login = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    final session = context.read<Session>();
    try {
      await session.login(_login.text.trim(), _password.text);
      PushService.register(session.api);
      if (mounted) context.go(widget.next ?? '/');
    } catch (e) {
      setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => _AuthScaffold(
        title: 'Welcome back',
        subtitle: 'Log in with your email, phone or username.',
        children: [
          TextField(controller: _login, decoration: const InputDecoration(labelText: 'Email, phone or username'), autofillHints: const [AutofillHints.username]),
          const SizedBox(height: 12),
          TextField(controller: _password, obscureText: true, decoration: const InputDecoration(labelText: 'Password'),
              autofillHints: const [AutofillHints.password], onSubmitted: (_) => _submit()),
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: Brand.danger))),
          const SizedBox(height: 18),
          FilledButton(onPressed: _busy ? null : _submit, child: Text(_busy ? 'Please wait…' : 'Log in')),
          TextButton(onPressed: () => context.push('/signup'), child: const Text('New here? Create an account')),
        ],
      );
}

class SignupScreen extends StatefulWidget {
  const SignupScreen({super.key});
  @override
  State<SignupScreen> createState() => _SignupScreenState();
}

class _SignupScreenState extends State<SignupScreen> {
  final _name = TextEditingController();
  final _username = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  DateTime? _dob;
  bool _agree = false;
  bool _busy = false;
  String? _error;

  Future<void> _pickDob() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime(now.year - 20),
      firstDate: DateTime(now.year - 90),
      lastDate: now,
      helpText: 'Date of birth',
    );
    if (picked != null) setState(() => _dob = picked);
  }

  Future<void> _submit() async {
    if (_dob == null) {
      setState(() => _error = 'Add your date of birth.');
      return;
    }
    if (!_agree) {
      setState(() => _error = 'Please accept the guidelines, terms and privacy policy.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    final session = context.read<Session>();
    try {
      await session.register({
        'name': _name.text.trim(),
        'username': _username.text.trim(),
        'email': _email.text.trim(),
        'password': _password.text,
        'date_of_birth': '${_dob!.year}-${_dob!.month.toString().padLeft(2, '0')}-${_dob!.day.toString().padLeft(2, '0')}',
      });
      PushService.register(session.api);
      if (mounted) context.go('/verify');
    } on ApiException catch (e) {
      setState(() => _error = e.firstFieldError);
    } catch (e) {
      setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => _AuthScaffold(
        title: 'Join Campora',
        subtitle: 'Watch, create and connect with your campus.',
        children: [
          TextField(controller: _name, decoration: const InputDecoration(labelText: 'Full name'), textCapitalization: TextCapitalization.words),
          const SizedBox(height: 12),
          TextField(controller: _username, decoration: const InputDecoration(labelText: 'Username', prefixText: '@')),
          const SizedBox(height: 12),
          TextField(controller: _email, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email')),
          const SizedBox(height: 12),
          TextField(controller: _password, obscureText: true, decoration: const InputDecoration(labelText: 'Password (8+ characters, letters and numbers)')),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: _pickDob,
            icon: const Icon(Icons.cake_outlined),
            label: Text(_dob == null ? 'Date of birth' : '${_dob!.day}/${_dob!.month}/${_dob!.year}'),
          ),
          CheckboxListTile(
            value: _agree,
            onChanged: (v) => setState(() => _agree = v ?? false),
            contentPadding: EdgeInsets.zero,
            controlAffinity: ListTileControlAffinity.leading,
            title: Wrap(children: [
              Text("I'm ${AppConfig.minAge}+ and agree to the "),
              _Link('Guidelines', '/legal/community-guidelines'),
              const Text(', '),
              _Link('Terms', '/legal/terms'),
              const Text(' and '),
              _Link('Privacy Policy', '/legal/privacy'),
            ]),
          ),
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(_error!, style: const TextStyle(color: Brand.danger))),
          const SizedBox(height: 12),
          FilledButton(onPressed: _busy ? null : _submit, child: Text(_busy ? 'Creating account…' : 'Create account')),
          TextButton(onPressed: () => context.pop(), child: const Text('Already on Campora? Log in')),
        ],
      );
}

class _Link extends StatelessWidget {
  const _Link(this.label, this.path);
  final String label, path;
  @override
  Widget build(BuildContext context) => GestureDetector(
        onTap: () => launchUrl(Uri.parse('${AppConfig.siteUrl}$path'), mode: LaunchMode.externalApplication),
        child: Text(label, style: const TextStyle(color: Brand.lavender, decoration: TextDecoration.underline)),
      );
}

class _AuthScaffold extends StatelessWidget {
  const _AuthScaffold({required this.title, required this.subtitle, required this.children});
  final String title, subtitle;
  final List<Widget> children;
  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(),
        body: SafeArea(
          child: ListView(padding: const EdgeInsets.fromLTRB(24, 0, 24, 32), children: [
            const Text.rich(TextSpan(children: [
              TextSpan(text: 'campora', style: TextStyle(fontSize: 30, fontWeight: FontWeight.w800, letterSpacing: -1.4)),
              TextSpan(text: '.', style: TextStyle(fontSize: 30, fontWeight: FontWeight.w800, color: Brand.lime)),
            ])),
            const SizedBox(height: 18),
            Text(title, style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: -0.8)),
            const SizedBox(height: 6),
            Text(subtitle, style: const TextStyle(color: Brand.muted)),
            const SizedBox(height: 24),
            ...children,
          ]),
        ),
      );
}
