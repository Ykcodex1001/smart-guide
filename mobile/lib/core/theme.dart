import 'package:material_ui/material_ui.dart';

/// Design v2 (docs/design): warm cream, sage brand, orange actions, soft white glass.
class AppColors {
  static const cream = Color(0xFFF3EEE5);
  static const sage = Color(0xFF7D8B68);
  static const sageDeep = Color(0xFF5E6B4D);
  static const sageSoft = Color(0xFFDDE3D2);
  static const orange = Color(0xFFF2994A);
  static const orange2 = Color(0xFFF6B26B);
  static const orangeSoft = Color(0xFFFDEBD8);
  static const ink = Color(0xFF2A2925);
  static const ink2 = Color(0xFF57544D);
  static const muted = Color(0xFF9C978D);
  static const line = Color(0x142A2925);
  static const wood = Color(0xFFD9792A); // accent text on light surfaces
  static const woodSoft = orangeSoft;
  static const ok = sageDeep;
  static const bad = Color(0xFFC8553D);
  static const bg = cream;
  static const glass = Color(0x99FFFFFF);
  static const glassStrong = Color(0xB8FFFFFF);
  static const glassBorder = Color(0xCCFFFFFF);

  static const actionGradient = LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [orange2, orange]);
  static const shadow = [
    BoxShadow(color: Color(0x245E5440), blurRadius: 40, offset: Offset(0, 18)),
    BoxShadow(color: Color(0x0F5E5440), blurRadius: 6, offset: Offset(0, 2)),
  ];
}

class AppTheme {
  static const radius = 28.0;

  static ThemeData light(String locale) {
    final base = ThemeData(
      useMaterial3: true,
      colorScheme: ColorScheme.fromSeed(seedColor: AppColors.sage, primary: AppColors.sageDeep, secondary: AppColors.orange, surface: Colors.white),
      scaffoldBackgroundColor: AppColors.bg,
      // Readex Pro (bundled, OFL): one family for Arabic and Latin.
      fontFamily: 'ReadexPro',
      fontFamilyFallback: const ['Roboto', 'Noto Sans Arabic', 'Tahoma'],
    );
    final text = base.textTheme.apply(bodyColor: AppColors.ink, displayColor: AppColors.ink);
    return base.copyWith(
      textTheme: text.copyWith(
        headlineMedium: text.headlineMedium?.copyWith(fontWeight: FontWeight.w500, fontSize: 30, height: 1.25),
        titleLarge: text.titleLarge?.copyWith(fontWeight: FontWeight.w500),
        titleMedium: text.titleMedium?.copyWith(fontWeight: FontWeight.w500, fontSize: 17),
        bodyMedium: text.bodyMedium?.copyWith(height: 1.5),
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: Colors.transparent,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        foregroundColor: AppColors.ink,
        centerTitle: false,
        titleTextStyle: TextStyle(fontFamily: 'ReadexPro', fontSize: 20, fontWeight: FontWeight.w500, color: AppColors.ink),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: AppColors.glassStrong,
        contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(20), borderSide: const BorderSide(color: Color(0xCCFFFFFF))),
        enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(20), borderSide: const BorderSide(color: Color(0xCCFFFFFF))),
        focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(20), borderSide: const BorderSide(color: AppColors.sage, width: 1.4)),
        labelStyle: const TextStyle(color: AppColors.muted),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: AppColors.orange,
          foregroundColor: Colors.white,
          minimumSize: const Size(48, 54),
          shape: const StadiumBorder(),
          elevation: 0,
          textStyle: const TextStyle(fontFamily: 'ReadexPro', fontSize: 15, fontWeight: FontWeight.w500),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: AppColors.ink,
          minimumSize: const Size(48, 50),
          side: const BorderSide(color: Color(0xE6FFFFFF)),
          backgroundColor: Colors.white,
          shape: const StadiumBorder(),
          textStyle: const TextStyle(fontFamily: 'ReadexPro', fontSize: 14, fontWeight: FontWeight.w500),
        ),
      ),
      chipTheme: base.chipTheme.copyWith(
        backgroundColor: AppColors.glassStrong,
        selectedColor: AppColors.sageSoft,
        checkmarkColor: AppColors.sageDeep,
        side: const BorderSide(color: Color(0xCCFFFFFF)),
        shape: const StadiumBorder(),
        labelStyle: const TextStyle(fontFamily: 'ReadexPro', fontSize: 13, fontWeight: FontWeight.w400, color: AppColors.ink),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: AppColors.ink.withValues(alpha: 0.9),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
      ),
      sliderTheme: const SliderThemeData(activeTrackColor: AppColors.sage, inactiveTrackColor: Color(0xFFE6E1D7), thumbColor: Colors.white, overlayColor: Color(0x227D8B68), trackHeight: 4),
      progressIndicatorTheme: const ProgressIndicatorThemeData(color: AppColors.sage),
      textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(foregroundColor: AppColors.sageDeep, textStyle: const TextStyle(fontFamily: 'ReadexPro', fontWeight: FontWeight.w500))),
      dividerTheme: const DividerThemeData(color: AppColors.line, space: 1),
    );
  }
}
