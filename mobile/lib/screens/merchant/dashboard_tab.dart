import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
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
          final inquiries = (await session.api.get('/inquiries'))['data'] as List;
          return {'store': store, 'products': products, 'inquiries': inquiries};
        },
        builder: (context, data, reload) {
          final store = data['store'];
          final products = (data['products'] as List?) ?? [];
          final inquiries = (data['inquiries'] as List?) ?? [];
          final pending = inquiries.where((i) => i['status'] == 'pending').length;
          final published = products.where((p) => p['is_published'] == true).toList();
          final in3d = published.where((p) => p['model_3d_url'] != null).length;
          Future<void> addProduct() async {
            await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ProductFormScreen()));
            reload();
          }

          return ListView(padding: const EdgeInsets.fromLTRB(20, 12, 20, 120), children: [
            Row(children: [
              if (store?['logo'] != null)
                ClipOval(child: Image.network(store['logo'], width: 52, height: 52, fit: BoxFit.cover))
              else
                Container(
                  width: 52,
                  height: 52,
                  decoration: const BoxDecoration(shape: BoxShape.circle, color: AppColors.sage),
                  child: const Icon(PhosphorIconsFill.storefront, color: Colors.white),
                ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(context.t('merchant_role'), style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                  Text(store?['store_name'] ?? context.t('dashboard'), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w500)),
                ]),
              ),
              const LanguageSwitch(),
              IconButton(tooltip: context.t('logout'), onPressed: () => session.logout(), icon: const Icon(PhosphorIconsRegular.signOut)),
            ]),
            const SizedBox(height: 18),
            if (store == null)
              EmptyState(icon: PhosphorIconsRegular.storefront, text: context.t('createStore'), action: context.t('createStore'), onAction: () => onGo(3))
            else ...[
              IntrinsicHeight(
                child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  _Stat(label: context.t('newRequests'), value: '$pending', sub: '${inquiries.length} ${context.t('inquiries')}', sage: true, onTap: () => onGo(2)),
                  const SizedBox(width: 12),
                  _Stat(label: context.t('publishedProducts'), value: '${published.length}', sub: '$in3d ${context.t('all3d')}', onTap: () => onGo(1)),
                ]),
              ),
              const SizedBox(height: 14),
              Glass(
                strong: true,
                radius: 32,
                padding: const EdgeInsets.fromLTRB(20, 18, 14, 18),
                child: Row(children: [
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(context.t('scanNewTitle'), style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w500)),
                      const SizedBox(height: 6),
                      Text(context.t('scanProductBody'), style: const TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.5)),
                      const SizedBox(height: 14),
                      ActionButton(key: const Key('dash-add-product'), label: context.t('startScan'), icon: PhosphorIconsRegular.camera, height: 46, onPressed: addProduct),
                    ]),
                  ),
                  const SizedBox(width: 10),
                  Image.asset('assets/images/cat-sofas.png', width: 110, fit: BoxFit.contain),
                ]),
              ),
              SectionTitle(context.t('latestRequests'), action: inquiries.isEmpty ? null : context.t('seeAll'), onAction: () => onGo(2)),
              if (inquiries.isEmpty)
                Glass(strong: true, child: Center(child: Text(context.t('noRequestsYet'), style: const TextStyle(color: AppColors.muted))))
              else
                for (final q in inquiries.take(3)) ...[
                  Glass(
                    strong: true,
                    radius: 24,
                    padding: const EdgeInsets.all(12),
                    onTap: () => onGo(2),
                    child: Row(children: [
                      ProductImage(((q['items'] as List?)?.isNotEmpty ?? false) ? q['items'][0]['thumbnail_url'] : null, size: 54, radius: 16, padding: 3),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(q['customer']?['full_name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w500)),
                          const SizedBox(height: 2),
                          Text('${(q['items'] as List?)?.length ?? 0} ${context.t('items')}', style: const TextStyle(color: AppColors.muted, fontSize: 12)),
                          PriceText(q['total_price'] ?? 0, style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 15)),
                        ]),
                      ),
                      StatusChip(inquiryStatusLabel(context, q['status']), color: inquiryStatusColor(q['status'])),
                    ]),
                  ),
                  const SizedBox(height: 10),
                ],
            ],
          ]);
        },
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value, required this.sub, this.sage = false, this.onTap});

  final String label;
  final String value;
  final String sub;
  final bool sage;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final fg = sage ? Colors.white : AppColors.ink;
    final muted = sage ? const Color(0xD9FFFFFF) : AppColors.muted;
    return Expanded(
      child: Glass(
        strong: true,
        radius: 28,
        color: sage ? AppColors.sage : null,
        onTap: onTap,
        padding: const EdgeInsets.all(18),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: muted, fontSize: 13)),
          const SizedBox(height: 8),
          Text(value, style: TextStyle(fontSize: 34, fontWeight: FontWeight.w500, color: fg, height: 1.1)),
          const SizedBox(height: 4),
          Text(sub, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: muted, fontSize: 12)),
        ]),
      ),
    );
  }
}
