import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import 'router.dart';
import 'services/push.dart';
import 'state/session.dart';
import 'theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await PushService.init();
  final session = Session();
  runApp(ChangeNotifierProvider.value(value: session, child: CamporaApp(session: session)));
  await session.restore();
  if (session.signedIn) PushService.register(session.api);
}

class CamporaApp extends StatefulWidget {
  const CamporaApp({super.key, required this.session});
  final Session session;
  @override
  State<CamporaApp> createState() => _CamporaAppState();
}

class _CamporaAppState extends State<CamporaApp> {
  late final GoRouter _router = buildRouter(widget.session);

  @override
  Widget build(BuildContext context) {
    final ready = context.watch<Session>().ready;
    if (!ready) {
      return MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: buildTheme(),
        home: const Scaffold(body: Center(child: _Wordmark())),
      );
    }
    return MaterialApp.router(
      title: 'Campora',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      routerConfig: _router,
    );
  }
}

class _Wordmark extends StatelessWidget {
  const _Wordmark();
  @override
  Widget build(BuildContext context) => const Text.rich(TextSpan(children: [
        TextSpan(text: 'campora', style: TextStyle(fontSize: 40, fontWeight: FontWeight.w800, letterSpacing: -2)),
        TextSpan(text: '.', style: TextStyle(fontSize: 40, fontWeight: FontWeight.w800, color: Brand.lime)),
      ]));
}
