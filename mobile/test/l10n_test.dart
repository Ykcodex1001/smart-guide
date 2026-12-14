import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:smart_furniture/core/l10n.dart';

void main() {
  test('every language has the same keys', () {
    final en = L10n.strings['en']!.keys.toSet();
    for (final lang in L10n.supported) {
      expect(L10n.strings[lang]!.keys.toSet(), en, reason: lang);
    }
  });

  test('every key used in the app exists', () {
    final used = <String>{};
    final pattern = RegExp(r"""\.(?:t|tr)\('([a-zA-Z0-9_\-]+)'\)""");
    for (final f in Directory('lib').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart'))) {
      for (final m in pattern.allMatches(f.readAsStringSync())) {
        used.add(m.group(1)!);
      }
    }
    final missing = used.where((k) => !L10n.strings['en']!.containsKey(k)).toList();
    expect(missing, isEmpty);
  });

  test('money format', () {
    expect(formatMoney(250000, 'fr'), '250 000 DZD');
    expect(formatMoney(1200, 'ar'), '1 200 دج');
  });
}
