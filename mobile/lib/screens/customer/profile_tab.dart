import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../auth/language_switch.dart';
import '../shared/inquiries_screen.dart';

class ProfileTab extends StatelessWidget {
  const ProfileTab({super.key});

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final user = session.user ?? {};
    return SafeArea(
      bottom: false,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Glass(
            strong: true,
            child: Row(children: [
              CircleAvatar(
                radius: 26,
                backgroundColor: AppColors.ink,
                child: Text((user['full_name'] ?? '?').toString().characters.first.toUpperCase(), style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w700)),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(user['full_name'] ?? '', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                  Text(user['phone'] ?? '', style: const TextStyle(color: AppColors.muted)),
                ]),
              ),
              IconButton(
                key: const Key('logout'),
                tooltip: context.t('logout'),
                onPressed: () => context.read<Session>().logout(),
                icon: const Icon(PhosphorIconsRegular.signOut),
              ),
            ]),
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(children: [Text(context.t('language'), style: const TextStyle(fontWeight: FontWeight.w600)), const Spacer(), const LanguageSwitch()]),
        ),
        Padding(padding: const EdgeInsets.fromLTRB(16, 4, 16, 0), child: SectionTitle(context.t('myInquiries'))),
        const Expanded(child: InquiriesList()),
      ]),
    );
  }
}
