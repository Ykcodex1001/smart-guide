import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import 'product_screen.dart';

class StoresTab extends StatefulWidget {
  const StoresTab({super.key});

  @override
  State<StoresTab> createState() => _StoresTabState();
}

class _StoresTabState extends State<StoresTab> {
  String _search = '';
  int _version = 0;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return SafeArea(
      bottom: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(context.t('stores'), style: Theme.of(context).textTheme.headlineMedium),
          const SizedBox(height: 12),
          TextField(
            decoration: InputDecoration(hintText: context.t('search'), prefixIcon: const Icon(PhosphorIconsRegular.magnifyingGlass)),
            onSubmitted: (v) => setState(() { _search = v.trim(); _version++; }),
          ),
          const SizedBox(height: 12),
          Expanded(
            child: AsyncView(
              key: ValueKey(_version),
              load: () async => (await api.get('/stores', {'search': _search}))['data'] as List,
              builder: (context, stores, _) => stores.isEmpty
                  ? EmptyState(icon: PhosphorIconsRegular.storefront, text: context.t('noResults'))
                  : ListView.separated(
                      padding: const EdgeInsets.only(bottom: 110),
                      itemCount: stores.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 10),
                      itemBuilder: (context, i) => _StoreTile(store: stores[i]),
                    ),
            ),
          ),
        ]),
      ),
    );
  }
}

class _StoreTile extends StatelessWidget {
  const _StoreTile({required this.store});

  final Map<String, dynamic> store;

  @override
  Widget build(BuildContext context) => Glass(
        strong: true,
        padding: const EdgeInsets.all(12),
        onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => StoreScreen(store: store))),
        child: Row(children: [
          SizedBox(width: 56, height: 56, child: store['logo'] != null ? NetImage(store['logo'], radius: 16) : _initial(store['store_name'] ?? '?')),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(store['store_name'] ?? '', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
              const SizedBox(height: 3),
              Row(children: [
                const Icon(PhosphorIconsRegular.mapPin, size: 14, color: AppColors.muted),
                const SizedBox(width: 3),
                Text(store['wilaya'] ?? '—', style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                const SizedBox(width: 10),
                Text('${store['products_count'] ?? 0} ${context.t('productsCount')}', style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
              ]),
            ]),
          ),
          const Icon(PhosphorIconsRegular.caretRight, color: AppColors.muted),
        ]),
      );

  Widget _initial(String name) => Container(
        decoration: BoxDecoration(color: AppColors.woodSoft, borderRadius: BorderRadius.circular(16)),
        alignment: Alignment.center,
        child: Text(name.characters.first.toUpperCase(), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: AppColors.wood)),
      );
}

class StoreScreen extends StatelessWidget {
  const StoreScreen({super.key, required this.store});

  final Map<String, dynamic> store;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      appBar: AppBar(title: Text(store['store_name'] ?? '')),
      body: AppBackground(
        child: AsyncView(
          load: () async => (await api.get('/products', {'store_ids': [store['id']], 'per_page': 50}))['data'] as List,
          builder: (context, products, _) => Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              if (store['description'] != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(store['description'], style: const TextStyle(color: AppColors.muted))),
              Expanded(
                child: products.isEmpty
                    ? EmptyState(icon: PhosphorIconsRegular.armchair, text: context.t('noResults'))
                    : ProductGrid(products: products, onTap: (p) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ProductScreen(productId: p['id'])))),
              ),
            ]),
          ),
        ),
      ),
    );
  }
}
