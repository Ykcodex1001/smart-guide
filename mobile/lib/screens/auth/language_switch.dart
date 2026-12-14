import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/session.dart';
import '../../core/theme.dart';

/// Compact AR / FR / EN selector.
class LanguageSwitch extends StatelessWidget {
  const LanguageSwitch({super.key});

  static const labels = {'ar': 'ع', 'fr': 'FR', 'en': 'EN'};

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(color: AppColors.glassStrong, borderRadius: BorderRadius.circular(12), border: Border.all(color: AppColors.glassBorder)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        for (final entry in labels.entries)
          GestureDetector(
            onTap: () => session.setLocale(entry.key),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 180),
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(color: session.locale == entry.key ? AppColors.ink : Colors.transparent, borderRadius: BorderRadius.circular(9)),
              child: Text(entry.value,
                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600, color: session.locale == entry.key ? Colors.white : AppColors.ink2)),
            ),
          ),
      ]),
    );
  }
}
