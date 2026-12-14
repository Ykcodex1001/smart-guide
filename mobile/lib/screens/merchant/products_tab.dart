import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import 'merchant_product_screen.dart';
import 'product_form_screen.dart';

class ProductsTab extends StatefulWidget {
  const ProductsTab({super.key});

  @override
  State<ProductsTab> createState() => _ProductsTabState();
}

class _ProductsTabState extends State<ProductsTab> {
  int _version = 0;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return SafeArea(
      bottom: false,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Row(children: [
            Expanded(child: Text(context.t('myProducts'), style: Theme.of(context).textTheme.headlineMedium)),
            FilledButton.icon(
              key: const Key('add-product'),
              onPressed: () async {
                await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ProductFormScreen()));
                setState(() => _version++);
              },
              icon: const Icon(PhosphorIconsRegular.plus, size: 18),
              label: Text(context.t('addProduct')),
            ),
          ]),
        ),
        Expanded(
          child: AsyncView(
            key: ValueKey(_version),
            load: () async => (await api.get('/merchant/products'))['data'] as List,
            builder: (context, products, _) => products.isEmpty
                ? EmptyState(icon: PhosphorIconsRegular.armchair, text: context.t('noResults'))
                : ListView.separated(
                    padding: const EdgeInsets.fromLTRB(16, 4, 16, 110),
                    itemCount: products.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 10),
                    itemBuilder: (context, i) => _ProductRow(
                      product: products[i],
                      onTap: () async {
                        await Navigator.of(context).push(MaterialPageRoute(builder: (_) => MerchantProductScreen(productId: products[i]['id'])));
                        setState(() => _version++);
                      },
                    ),
                  ),
          ),
        ),
      ]),
    );
  }
}

class _ProductRow extends StatelessWidget {
  const _ProductRow({required this.product, required this.onTap});

  final Map<String, dynamic> product;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final published = product['is_published'] == true;
    final scan = product['scan_status'] as String;
    return Glass(
      strong: true,
      padding: const EdgeInsets.all(10),
      onTap: onTap,
      child: Row(children: [
        SizedBox(width: 64, height: 64, child: NetImage(product['thumbnail_url'], radius: 14)),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(product['name'], maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 2),
            PriceText(product['price'], style: const TextStyle(fontWeight: FontWeight.w600, color: AppColors.ink2)),
            const SizedBox(height: 6),
            Wrap(spacing: 6, children: [
              StatusChip(context.t(published ? 'published' : 'draft'), color: published ? AppColors.ok : AppColors.muted),
              StatusChip(product['model_3d_url'] != null ? '3D ✓' : '3D —', color: product['model_3d_url'] != null ? AppColors.ink2 : AppColors.bad),
              if (scan == 'processing' || scan == 'uploaded' || scan == 'review') StatusChip(context.t('scanStatus'), color: AppColors.wood),
            ]),
          ]),
        ),
        const Icon(PhosphorIconsRegular.caretRight, color: AppColors.muted),
      ]),
    );
  }
}
