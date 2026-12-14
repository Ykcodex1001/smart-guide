import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';

import '../../core/l10n.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import '../shared/inquiries_screen.dart';
import 'dashboard_tab.dart';
import 'products_tab.dart';
import 'store_tab.dart';

class MerchantShell extends StatefulWidget {
  const MerchantShell({super.key});

  @override
  State<MerchantShell> createState() => _MerchantShellState();
}

class _MerchantShellState extends State<MerchantShell> {
  int _index = 0;
  int _version = 0;

  void _go(int i) => setState(() { _index = i; _version++; });

  @override
  Widget build(BuildContext context) {
    final tabs = [
      DashboardTab(key: ValueKey('dash-$_version'), onGo: _go),
      ProductsTab(key: ValueKey('prod-$_version')),
      SafeArea(
        bottom: false,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Padding(padding: const EdgeInsets.fromLTRB(16, 12, 16, 8), child: Text(context.t('inquiries'), style: Theme.of(context).textTheme.headlineMedium)),
          Expanded(child: InquiriesList(key: ValueKey('inq-$_version'))),
        ]),
      ),
      StoreTab(key: ValueKey('store-$_version')),
    ];
    return Scaffold(
      extendBody: true,
      body: AppBackground(child: IndexedStack(index: _index, children: tabs)),
      bottomNavigationBar: GlassNavBar(index: _index, onTap: _go, items: [
        (PhosphorIconsRegular.squaresFour, PhosphorIconsFill.squaresFour, context.t('dashboard')),
        (PhosphorIconsRegular.armchair, PhosphorIconsFill.armchair, context.t('myProducts')),
        (PhosphorIconsRegular.tray, PhosphorIconsFill.tray, context.t('inquiries')),
        (PhosphorIconsRegular.storefront, PhosphorIconsFill.storefront, context.t('myStore')),
      ]),
    );
  }
}
