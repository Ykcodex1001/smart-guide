import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'core/l10n.dart';
import 'core/session.dart';
import 'core/theme.dart';
import 'screens/auth/login_screen.dart';
import 'screens/auth/onboarding_screen.dart';
import 'screens/customer/customer_shell.dart';
import 'screens/merchant/merchant_shell.dart';
import 'widgets/glass.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(ChangeNotifierProvider(create: (_) => Session()..restore(), child: const SmartFurnitureApp()));
}

class SmartFurnitureApp extends StatelessWidget {
  const SmartFurnitureApp({super.key});

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return MaterialApp(
      title: 'Smart Furniture',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(session.locale),
      locale: Locale(session.locale),
      supportedLocales: L10n.supported.map(Locale.new),
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      home: const _Root(),
    );
  }
}

class _Root extends StatelessWidget {
  const _Root();

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();
    final Widget page;
    if (!s.ready) {
      page = const Scaffold(body: AppBackground(child: Center(child: CircularProgressIndicator(strokeWidth: 2.5, color: AppColors.sage))));
    } else if (!s.onboarded) {
      page = const OnboardingScreen();
    } else if (!s.signedIn) {
      page = const LoginScreen();
    } else if (s.isMerchant) {
      page = const MerchantShell();
    } else {
      page = const CustomerShell();
    }
    return AnimatedSwitcher(duration: const Duration(milliseconds: 250), child: KeyedSubtree(key: ValueKey(page.runtimeType), child: page));
  }
}
