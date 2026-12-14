import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../auth/language_switch.dart';
import 'product_form_screen.dart';

class DashboardTab extends StatelessWidget {
  const DashboardTab({super.key, required this.onGo});

  final void Function(int tab) onGo;

  @override
  Widget build(BuildContext context) {
    final session = context.read<Session>();
    return SafeArea(
      bottom: false,
      child: AsyncView<Map<String, dynamic>>(
        load: () async {
          Map<String, dynamic>? store;
          try {
            store = (await session.api.get('/merchant/store'))['data'];
          } on ApiException catch (e) {
            if (e.status != 404) rethrow;
          }
          if (store == null) return {'store': null};
          final products = (await session.api.get('/merchant/products'))['data'] as List;
          final inquiries = (await session.api.get('/inquiries', {'status': 'pending'}))['data'] as List;
          return {'store': store, 'products': products, 'pending': inquiries.length};
        },
        builder: (context, data, reload) {
          final store = data['store'];
          return ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 110), children: [
            Row(children: [
              Expanded(child: Text(store?['store_name'] ?? context.t('dashboard'), style: Theme.of(context).textTheme.headlineMedium)),
              const LanguageSwitch(),
              IconButton(onPressed: () => session.logout(), icon: const Icon(PhosphorIconsRegular.signOut)),
            ]),
            const SizedBox(height: 14),
            if (store == null)
              EmptyState(icon: PhosphorIconsRegular.storefront, text: context.t('createStore'), action: context.t('createStore'), onAction: () => onGo(3))
            else ...[
              Row(children: [
                _Stat(icon: PhosphorIconsRegular.armchair, label: context.t('productsTotal'), value: '${(data['products'] as List).length}'),
                const SizedBox(width: 10),
                _Stat(icon: PhosphorIconsRegular.globeSimple, label: context.t('published'), value: '${(data['products'] as List).where((p) => p['is_published'] == true).length}'),
                const SizedBox(width: 10),
                _Stat(icon: PhosphorIconsRegular.tray, label: context.t('pendingInquiries'), value: '${data['pending']}', highlight: (data['pending'] as int) > 0, onTap: () => onGo(2)),
              ]),
              const SizedBox(height: 16),
              Glass(
                onTap: () async {
                  await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ProductFormScreen()));
                  reload();
                },
                child: Row(children: [
                  Container(width: 48, height: 48, decoration: BoxDecoration(color: AppColors.ink, borderRadius: BorderRadius.circular(14)), child: const Icon(PhosphorIconsRegular.plus, color: Colors.white)),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(context.t('addProduct'), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
                      Text(context.t('scanProductBody'), maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                    ]),
                  ),
                ]),
              ),
              const SizedBox(height: 10),
              Glass(
                onTap: () => onGo(1),
                child: Row(children: [
                  Container(width: 48, height: 48, decoration: BoxDecoration(color: AppColors.woodSoft, borderRadius: BorderRadius.circular(14)), child: const Icon(PhosphorIconsFill.cube, color: AppColors.wood)),
                  const SizedBox(width: 12),
                  Expanded(child: Text(context.t('scanProduct'), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15))),
                  const Icon(PhosphorIconsRegular.caretRight),
                ]),
              ),
            ],
          ]);
        },
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.icon, required this.label, required this.value, this.highlight = false, this.onTap});

  final IconData icon;
  final String label;
  final String value;
  final bool highlight;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Expanded(
        child: Glass(
          strong: true,
          onTap: onTap,
          padding: const EdgeInsets.all(14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Icon(icon, size: 20, color: highlight ? AppColors.wood : AppColors.muted),
            const SizedBox(height: 10),
            Text(value, style: TextStyle(fontSize: 24, fontWeight: FontWeight.w700, color: highlight ? AppColors.wood : AppColors.ink)),
            Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: AppColors.muted, fontSize: 12)),
          ]),
        ),
      );
}
