import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import 'product_screen.dart';

class HomeTab extends StatelessWidget {
  const HomeTab({super.key, required this.onDesign, required this.onStores});

  final VoidCallback onDesign;
  final VoidCallback onStores;

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final firstName = (session.user?['full_name'] ?? '').toString().split(' ').first;
    return SafeArea(
      bottom: false,
      child: AsyncView(
        load: () async => (await session.api.get('/products', {'per_page': 12, 'sort': 'newest'}))['data'] as List,
        builder: (context, products, reload) => RefreshIndicator(
          onRefresh: () async => reload(),
          child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 110), children: [
            Text('${context.t('hello')} $firstName', style: const TextStyle(color: AppColors.muted, fontSize: 15)),
            const SizedBox(height: 4),
            Text(context.t('appName'), style: Theme.of(context).textTheme.headlineMedium),
            const SizedBox(height: 16),
            _Hero(onTap: onDesign),
            SectionTitle(context.t('newArrivals'), action: context.t('seeAll'), onAction: onStores),
            if (products.isEmpty)
              EmptyState(icon: Icons.chair_outlined, text: context.t('noResults'))
            else
              ProductGrid(
                shrinkWrap: true,
                products: products,
                onTap: (p) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ProductScreen(productId: p['id']))),
              ),
          ]),
        ),
      ),
    );
  }
}

class _Hero extends StatelessWidget {
  const _Hero({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => ClipRRect(
        borderRadius: BorderRadius.circular(26),
        child: Container(
          padding: const EdgeInsets.all(22),
          decoration: const BoxDecoration(
            gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF1C1F23), Color(0xFF3A342D)]),
          ),
          child: Stack(children: [
            const PositionedDirectional(end: -10, bottom: -18, child: Icon(Icons.weekend_rounded, size: 130, color: Color(0x22FFFFFF))),
            Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(color: const Color(0x33B98252), borderRadius: BorderRadius.circular(999)),
                child: const Text('3D · AI', style: TextStyle(color: Color(0xFFE9C9A8), fontSize: 12, fontWeight: FontWeight.w700)),
              ),
              const SizedBox(height: 12),
              Text(context.t('designMyRoom'), style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w700)),
              const SizedBox(height: 6),
              Text(context.t('designMyRoomBody'), style: const TextStyle(color: Color(0xCCFFFFFF), height: 1.45)),
              const SizedBox(height: 16),
              FilledButton.icon(
                key: const Key('hero-start'),
                style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: AppColors.ink),
                onPressed: onTap,
                icon: const Icon(Icons.arrow_forward_rounded, size: 18),
                label: Text(context.t('startDesign')),
              ),
            ]),
          ]),
        ),
      );
}
