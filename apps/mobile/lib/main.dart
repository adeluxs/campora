import 'package:flutter/material.dart';

void main() {
  runApp(const CamporaApp());
}

class CamporaApp extends StatelessWidget {
  const CamporaApp({super.key});

  @override
  Widget build(BuildContext context) {
    const ink = Color(0xFF100D19);
    const lavender = Color(0xFFB99AFF);
    const lime = Color(0xFFD6FF76);

    return MaterialApp(
      title: 'Campora',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        brightness: Brightness.dark,
        scaffoldBackgroundColor: ink,
        colorScheme: ColorScheme.fromSeed(
          seedColor: lavender,
          brightness: Brightness.dark,
          surface: ink,
        ),
        useMaterial3: true,
      ),
      home: const CamporaWelcomePage(lime: lime, lavender: lavender),
    );
  }
}

class CamporaWelcomePage extends StatelessWidget {
  const CamporaWelcomePage({
    required this.lime,
    required this.lavender,
    super.key,
  });

  final Color lime;
  final Color lavender;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text.rich(
                TextSpan(
                  text: 'campora',
                  style: const TextStyle(
                    fontSize: 28,
                    fontWeight: FontWeight.w800,
                    letterSpacing: -1.5,
                  ),
                  children: [
                    TextSpan(text: '.', style: TextStyle(color: lime)),
                  ],
                ),
              ),
              const Spacer(),
              Text(
                'NIGERIA FIRST. AFRICA NEXT.',
                style: TextStyle(
                  color: lime,
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 2,
                ),
              ),
              const SizedBox(height: 20),
              Text.rich(
                TextSpan(
                  text: 'Where campus\n',
                  children: [
                    TextSpan(
                      text: 'comes alive.',
                      style: TextStyle(color: lavender),
                    ),
                  ],
                ),
                style: const TextStyle(
                  fontSize: 48,
                  height: 1.02,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -2,
                ),
              ),
              const SizedBox(height: 20),
              const Text(
                'Discover the people, stories, sounds and creativity shaping campus life.',
                style: TextStyle(color: Color(0xFFAAA2BB), height: 1.6, fontSize: 16),
              ),
              const Spacer(),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  style: FilledButton.styleFrom(
                    backgroundColor: lime,
                    foregroundColor: const Color(0xFF171222),
                    padding: const EdgeInsets.symmetric(vertical: 17),
                  ),
                  onPressed: () {},
                  child: const Text('Coming soon', style: TextStyle(fontWeight: FontWeight.w800)),
                ),
              ),
              const SizedBox(height: 12),
              const Center(
                child: Text(
                  'Discover · Create · Connect · Belong',
                  style: TextStyle(color: Color(0xFFAAA2BB), fontSize: 12),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
