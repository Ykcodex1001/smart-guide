import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:smart_furniture/core/session.dart';
import 'package:smart_furniture/main.dart';

void main() {
  testWidgets('first launch shows onboarding, then login, in Arabic RTL', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final session = Session();
    await session.restore();
    await tester.pumpWidget(ChangeNotifierProvider.value(value: session, child: const SmartFurnitureApp()));
    await tester.pumpAndSettle();

    expect(find.text('امسح غرفتك'), findsOneWidget);
    expect(Directionality.of(tester.element(find.text('امسح غرفتك'))), TextDirection.rtl);

    await tester.tap(find.text('تخطي'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('login-submit')), findsOneWidget);

    // Switch to French.
    await tester.tap(find.text('FR'));
    await tester.pumpAndSettle();
    expect(find.text('Connexion'), findsWidgets);
    expect(Directionality.of(tester.element(find.text('Connexion').first)), TextDirection.ltr);
  });
}
