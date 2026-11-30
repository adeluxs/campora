import 'package:flutter/material.dart';

class Brand {
  static const ink = Color(0xFF100D19);
  static const panel = Color(0xFF1B1628);
  static const panel2 = Color(0xFF241D36);
  static const lavender = Color(0xFFB99AFF);
  static const lime = Color(0xFFD6FF76);
  static const muted = Color(0xFFAAA2BB);
  static const danger = Color(0xFFFF7A8A);
}

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: Brand.lavender,
    brightness: Brightness.dark,
    surface: Brand.ink,
    primary: Brand.lime,
    onPrimary: Brand.ink,
    secondary: Brand.lavender,
    error: Brand.danger,
  );
  final base = ThemeData(useMaterial3: true, colorScheme: scheme, scaffoldBackgroundColor: Brand.ink);
  return base.copyWith(
    appBarTheme: const AppBarTheme(backgroundColor: Brand.ink, elevation: 0, centerTitle: false),
    cardTheme: const CardThemeData(color: Brand.panel, margin: EdgeInsets.zero),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Brand.panel2,
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide.none),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Brand.lime,
        foregroundColor: Brand.ink,
        minimumSize: const Size.fromHeight(50),
        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: Colors.white,
        minimumSize: const Size(0, 44),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
        side: const BorderSide(color: Color(0x33FFFFFF)),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: Brand.ink,
      indicatorColor: Brand.lime.withValues(alpha: 0.18),
      labelTextStyle: WidgetStateProperty.all(const TextStyle(fontSize: 11)),
    ),
    chipTheme: base.chipTheme.copyWith(backgroundColor: Brand.panel, side: BorderSide.none),
  );
}
