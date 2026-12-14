import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import 'catalog_screen.dart';
import 'product_screen.dart';

/// Category tiles shown on the home screen, with their bundled photos.
const _tileSlugs = ['sofas', 'beds', 'wardrobes', 'desks', 'armchairs', 'coffee-tables', 'shelves', 'nightstands', 'dressers', 'chairs', 'dining-tables', 'office-chairs', 'tv-units', 'buffets'];

class HomeTab extends StatelessWidget {
  const HomeTab({super.key, required this.onDesign, required this.onStores});

  final VoidCallback onDesign;
  final VoidCallback onStores;

  void _open(BuildContext context, Widget screen) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return SafeArea(
      bottom: false,
      child: AsyncView(
        load: () async {
          final r = await Future.wait([
            session.api.get('/products', {'per_page': 12, 'sort': 'newest'}),
            session.api.get('/categories'),
          ]);
          return (r[0]['data'] as List, r[1]['data'] as List);
        },
        builder: (context, data, reload) {
          final (products, categories) = data;
          final tiles = <Map<String, dynamic>>[
            for (final c in categories) ...[c, ...((c['children'] as List?) ?? [])],
          ].where((c) => _tileSlugs.contains(c['slug'])).toList()
            ..sort((a, b) => _tileSlugs.indexOf(a['slug']).compareTo(_tileSlugs.indexOf(b['slug'])));
          return RefreshIndicator(
            color: AppColors.sage,
            onRefresh: () async => reload(),
            child: ListView(padding: const EdgeInsets.fromLTRB(20, 10, 20, 120), children: [
              Row(children: [
                RoundButton(key: const Key('home-scan'), icon: PhosphorIconsRegular.scan, label: context.t('scanRoom'), onTap: onDesign),
                const Spacer(),
                RoundButton(icon: PhosphorIconsRegular.squaresFour, label: context.t('stores'), onTap: onStores),
              ]),
              const SizedBox(height: 18),
              Text(context.t('homeTitle'), style: Theme.of(context).textTheme.headlineMedium),
              const SizedBox(height: 18),
              Row(children: [
                Expanded(
                  child: Glass(
                    strong: true,
                    radius: 22,
                    padding: EdgeInsets.zero,
                    child: TextField(
                      textInputAction: TextInputAction.search,
                      decoration: InputDecoration(
                        hintText: context.t('searchHint'),
                        hintStyle: const TextStyle(color: AppColors.muted, fontWeight: FontWeight.w300),
                        prefixIcon: const Icon(PhosphorIconsRegular.magnifyingGlass, color: AppColors.muted, size: 20),
                        filled: false,
                        border: InputBorder.none,
                        enabledBorder: InputBorder.none,
                        focusedBorder: InputBorder.none,
                      ),
                      onSubmitted: (v) {
                        if (v.trim().isNotEmpty) _open(context, CatalogScreen(title: v.trim(), search: v.trim()));
                      },
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                RoundButton(
                  icon: PhosphorIconsRegular.slidersHorizontal,
                  label: context.t('stores'),
                  color: Colors.white,
                  background: AppColors.sage,
                  onTap: onStores,
                ),
              ]),
              const SizedBox(height: 26),
              _Hero(onTap: onDesign),
              if (tiles.isNotEmpty) ...[
                const SizedBox(height: 20),
                SizedBox(
                  height: 102,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: tiles.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 14),
                    itemBuilder: (context, i) => _CategoryTile(
                      category: tiles[i],
                      onTap: () => _open(context, CatalogScreen(title: tiles[i]['name'] ?? '', categoryId: tiles[i]['id'])),
                    ),
                  ),
                ),
              ],
              SectionTitle(context.t('newArrivals'), action: context.t('seeAll'), onAction: onStores),
              if (products.isEmpty)
                EmptyState(icon: PhosphorIconsRegular.armchair, text: context.t('noResults'))
              else
                for (final p in products) ...[
                  ProductRow(product: p, onTap: () => _open(context, ProductScreen(productId: p['id']))),
                  const SizedBox(height: 12),
                ],
            ]),
          );
        },
      ),
    );
  }
}

class _Hero extends StatelessWidget {
  const _Hero({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => SizedBox(
        height: 190,
        child: Stack(clipBehavior: Clip.none, children: [
          Positioned.fill(
            child: DecoratedBox(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(32),
                gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF8A9875), AppColors.sageDeep]),
                boxShadow: const [BoxShadow(color: Color(0x405E6B4D), blurRadius: 30, offset: Offset(0, 16))],
              ),
            ),
          ),
          // The armchair floats out of the card, as in the design.
          PositionedDirectional(
            end: 6,
            top: -30,
            bottom: 10,
            width: 150,
            child: IgnorePointer(child: Image.asset('assets/images/hero-chair.png', fit: BoxFit.contain)),
          ),
          PositionedDirectional(
            start: 22,
            top: 22,
            bottom: 18,
            width: 190,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(context.t('heroTitle'), style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w500, height: 1.25)),
              const SizedBox(height: 6),
              Text(context.t('heroBody'), style: const TextStyle(color: Color(0xD9FFFFFF), fontSize: 13, fontWeight: FontWeight.w300)),
              const Spacer(),
              Semantics(
                button: true,
                child: Material(
                  color: const Color(0x38FFFFFF),
                  shape: const StadiumBorder(side: BorderSide(color: Color(0x59FFFFFF))),
                  child: InkWell(
                    key: const Key('hero-start'),
                    customBorder: const StadiumBorder(),
                    onTap: onTap,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 9),
                      child: Row(mainAxisSize: MainAxisSize.min, children: [
                        Text(context.t('startDesign'), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w500)),
                        const SizedBox(width: 8),
                        const Icon(PhosphorIconsRegular.arrowRight, color: Colors.white, size: 16),
                      ]),
                    ),
                  ),
                ),
              ),
            ]),
          ),
        ]),
      );
}

class _CategoryTile extends StatelessWidget {
  const _CategoryTile({required this.category, required this.onTap});

  final Map<String, dynamic> category;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => SizedBox(
        width: 74,
        child: Column(children: [
          Glass(
            strong: true,
            radius: 24,
            padding: const EdgeInsets.all(10),
            onTap: onTap,
            label: category['name'],
            child: SizedBox(width: 52, height: 52, child: Image.asset('assets/images/cat-${category['slug']}.png', fit: BoxFit.contain)),
          ),
          const SizedBox(height: 8),
          Text(category['name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12.5, color: AppColors.ink2)),
        ]),
      );
}
