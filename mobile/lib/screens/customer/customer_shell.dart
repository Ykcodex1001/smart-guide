import 'package:material_ui/material_ui.dart';

import '../../core/l10n.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import 'home_tab.dart';
import 'profile_tab.dart';
import 'saved_tab.dart';
import 'stores_tab.dart';
import 'design_wizard.dart';

class CustomerShell extends StatefulWidget {
  const CustomerShell({super.key});

  @override
  State<CustomerShell> createState() => _CustomerShellState();
}

class _CustomerShellState extends State<CustomerShell> {
  int _index = 0;
  int _savedVersion = 0;

  void _go(int i) => setState(() => _index = i);

  @override
  Widget build(BuildContext context) {
    final tabs = [
      HomeTab(onDesign: () => _go(2), onStores: () => _go(1)),
      const StoresTab(),
      DesignWizard(key: ValueKey('wizard-$_savedVersion'), onSaved: () => setState(() { _savedVersion++; _index = 3; })),
      SavedTab(key: ValueKey('saved-$_savedVersion')),
      const ProfileTab(),
    ];
    return Scaffold(
      extendBody: true,
      body: AppBackground(child: IndexedStack(index: _index, children: tabs)),
      bottomNavigationBar: GlassNavBar(index: _index, onTap: _go, items: [
        (Icons.home_outlined, Icons.home_rounded, context.t('home')),
        (Icons.storefront_outlined, Icons.storefront_rounded, context.t('stores')),
        (Icons.view_in_ar_outlined, Icons.view_in_ar_rounded, context.t('design')),
        (Icons.bookmark_border_rounded, Icons.bookmark_rounded, context.t('saved')),
        (Icons.person_outline_rounded, Icons.person_rounded, context.t('profile')),
      ]),
    );
  }
}
