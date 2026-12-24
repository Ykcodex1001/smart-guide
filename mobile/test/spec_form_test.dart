import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:smart_furniture/core/session.dart';
import 'package:smart_furniture/screens/merchant/spec_form_screen.dart';

void main() {
  testWidgets('questionnaire sends the merchant answers to build the model', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final session = Session();
    await session.restore();
    Map<String, dynamic>? sent;
    String? path;
    final client = MockClient((req) async {
      path = req.url.path;
      sent = jsonDecode(req.body) as Map<String, dynamic>;
      return http.Response(jsonEncode({'data': {'id': 7, 'status': 'uploaded'}}), 202, headers: {'content-type': 'application/json'});
    });

    await http.runWithClient(() async {
      await tester.pumpWidget(ChangeNotifierProvider.value(
        value: session,
        child: const MaterialApp(home: SpecFormScreen(productId: 12, type: 'bed')),
      ));
      await tester.pumpAndSettle();

      expect(find.text('أسئلة عن القطعة'), findsOneWidget);
      // Channel headboard, 9 channels, velvet.
      await tester.tap(find.byKey(const Key('choice-channel')));
      await tester.pumpAndSettle();
      final plus = find.descendant(of: find.byKey(const Key('spec-count')), matching: find.byTooltip('+'));
      await tester.tap(plus);
      await tester.pump();
      await tester.tap(plus);
      await tester.ensureVisible(find.byKey(const Key('choice-velvet')).first);
      await tester.tap(find.byKey(const Key('choice-velvet')).first);
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.byKey(const Key('spec-submit')));
      await tester.tap(find.byKey(const Key('spec-submit')));
      await tester.pumpAndSettle();
    }, () => client);

    expect(path, '/api/v1/merchant/products/12/scan');
    expect(sent!['method'], 'form');
    final spec = sent!['spec'] as Map<String, dynamic>;
    expect([spec['shape'], spec['count'], spec['main_material']], ['channel', 9, 'velvet']);
    expect(spec.containsKey('type'), isFalse); // the server takes the type from the category
  });
}
