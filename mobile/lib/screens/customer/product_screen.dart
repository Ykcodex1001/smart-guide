import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../../widgets/view3d/view3d.dart';

class ProductScreen extends StatelessWidget {
  const ProductScreen({super.key, required this.productId});

  final int productId;

  @override
  Widget build(BuildContext context) {
    final session = context.read<Session>();
    return Scaffold(
      extendBodyBehindAppBar: true,
      appBar: AppBar(),
      body: AppBackground(
        child: AsyncView(
          load: () async => (await session.api.get('/products/$productId'))['data'] as Map<String, dynamic>,
          builder: (context, p, _) {
            final dims = p['dimensions'] as Map<String, dynamic>;
            final images = (p['images'] as List?) ?? [];
            return ListView(padding: const EdgeInsets.fromLTRB(16, 90, 16, 32), children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(24),
                child: SizedBox(
                  height: 300,
                  child: p['model_3d_url'] != null
                      ? View3D(url: Config.modelViewer(p['model_3d_url'], lang: session.locale))
                      : NetImage(images.isNotEmpty ? images.first['url'] : p['thumbnail_url'], radius: 0),
                ),
              ),
              if (images.length > 1) ...[
                const SizedBox(height: 10),
                SizedBox(
                  height: 64,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: images.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 8),
                    itemBuilder: (_, i) => SizedBox(width: 64, child: NetImage(images[i]['url'], radius: 12)),
                  ),
                ),
              ],
              const SizedBox(height: 16),
              Text(p['name'], style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 4),
              Text(p['store']?['store_name'] ?? '', style: const TextStyle(color: AppColors.muted)),
              const SizedBox(height: 12),
              PriceText(p['price'], style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
              const SizedBox(height: 16),
              Glass(
                strong: true,
                child: Row(children: [
                  _Dim(context.t('length'), dims['length']),
                  _Dim(context.t('width'), dims['width']),
                  _Dim(context.t('height'), dims['height']),
                ]),
              ),
              if ((p['variants'] as List?)?.isNotEmpty ?? false) ...[
                SectionTitle(context.t('variants')),
                Wrap(spacing: 8, runSpacing: 8, children: [
                  for (final v in p['variants'])
                    Chip(label: Text([v['color'], v['material']].whereType<String>().join(' · ') +
                        ((v['price_adjustment'] ?? 0) != 0 ? '  ${(v['price_adjustment'] > 0 ? '+' : '')}${formatMoney(v['price_adjustment'], session.locale)}' : ''))),
                ]),
              ],
              if (p['stock_quantity'] != null) ...[
                const SizedBox(height: 12),
                StatusChip('${context.t('inStock')}: ${p['stock_quantity']}', color: AppColors.ok),
              ],
              if ((p['description'] ?? '').toString().isNotEmpty) ...[
                SectionTitle(context.t('description')),
                Text(p['description'], style: const TextStyle(height: 1.5, color: AppColors.ink2)),
              ],
              const SizedBox(height: 20),
              OutlinedButton.icon(
                onPressed: () => _contact(context, p['store']['id']),
                icon: const Icon(Icons.call_outlined),
                label: Text(context.t('contactStore')),
              ),
            ]);
          },
        ),
      ),
    );
  }

  Future<void> _contact(BuildContext context, int storeId) async {
    final store = (await context.read<Session>().api.get('/stores/$storeId'))['data'];
    final phone = store['phone'];
    if (phone != null) await launchUrl(Uri(scheme: 'tel', path: phone));
  }
}

class _Dim extends StatelessWidget {
  const _Dim(this.label, this.value);

  final String label;
  final dynamic value;

  @override
  Widget build(BuildContext context) => Expanded(
        child: Column(children: [
          Text(label, style: const TextStyle(color: AppColors.muted, fontSize: 12)),
          const SizedBox(height: 4),
          Text('${(value as num).round()} ${context.t('cm')}', style: const TextStyle(fontWeight: FontWeight.w600)),
        ]),
      );
}
