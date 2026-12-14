import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';

import '../../core/l10n.dart';
import '../../core/nav.dart';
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

  void _external() {
    final i = shellTab.value;
    if (i != null && mounted) {
      shellTab.value = null;
      _go(i);
    }
  }

  @override
  void initState() {
    super.initState();
    shellTab.addListener(_external);
  }

  @override
  void dispose() {
    shellTab.removeListener(_external);
    super.dispose();
  }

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
      bottomNavigationBar: GlassNavBar(index: _index, onTap: _go, center: 2, items: [
        (PhosphorIconsRegular.house, PhosphorIconsFill.house, context.t('home')),
        (PhosphorIconsRegular.storefront, PhosphorIconsFill.storefront, context.t('stores')),
        (PhosphorIconsRegular.cube, PhosphorIconsFill.cube, context.t('design')),
        (PhosphorIconsRegular.bookmarkSimple, PhosphorIconsFill.bookmarkSimple, context.t('saved')),
        (PhosphorIconsRegular.user, PhosphorIconsFill.user, context.t('profile')),
      ]),
    );
  }
}
