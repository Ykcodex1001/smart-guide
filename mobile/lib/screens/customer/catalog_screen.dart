import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import 'product_screen.dart';

/// Products of a category or a search, from every store.
class CatalogScreen extends StatelessWidget {
  const CatalogScreen({super.key, required this.title, this.categoryId, this.search});

  final String title;
  final int? categoryId;
  final String? search;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      body: AppBackground(
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                RoundButton(icon: PhosphorIconsRegular.arrowLeft, label: context.t('back'), onTap: () => Navigator.of(context).pop()),
                const SizedBox(width: 12),
                Expanded(child: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.titleLarge)),
              ]),
              const SizedBox(height: 14),
              Expanded(
                child: AsyncView(
                  load: () async => (await api.get('/products', {
                    'per_page': 40,
                    if (categoryId != null) 'category_id': categoryId,
                    if (search != null && search!.isNotEmpty) 'search': search,
                  }))['data'] as List,
                  builder: (context, products, _) => products.isEmpty
                      ? EmptyState(icon: PhosphorIconsRegular.armchair, text: context.t('noResults'))
                      : SingleChildScrollView(
                          padding: const EdgeInsets.only(bottom: 30),
                          child: ProductGrid(
                            shrinkWrap: true,
                            products: products,
                            onTap: (p) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ProductScreen(productId: p['id']))),
                          ),
                        ),
                ),
              ),
            ]),
          ),
        ),
      ),
    );
  }
}
