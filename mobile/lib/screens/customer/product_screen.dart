import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/nav.dart';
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
      body: AppBackground(
        child: AsyncView(
          load: () async => (await session.api.get('/products/$productId'))['data'] as Map<String, dynamic>,
          builder: (context, p, _) => _ProductView(product: p),
        ),
      ),
    );
  }
}

class _ProductView extends StatefulWidget {
  const _ProductView({required this.product});

  final Map<String, dynamic> product;

  @override
  State<_ProductView> createState() => _ProductViewState();
}

class _ProductViewState extends State<_ProductView> {
  bool _show3d = false;
  int _variant = -1;
  int _qty = 1;

  Map<String, dynamic> get p => widget.product;

  num get _unitPrice => (p['price'] as num) + (_variant >= 0 ? ((p['variants'] as List)[_variant]['price_adjustment'] as num? ?? 0) : 0);

  @override
  Widget build(BuildContext context) {
    final session = context.read<Session>();
    final dims = p['dimensions'] as Map<String, dynamic>;
    final images = (p['images'] as List?) ?? [];
    final variants = (p['variants'] as List?) ?? [];
    // The cut-out studio photo (PNG) sits best on the disc; catalog photos go below.
    final cutout = images.map((i) => i['url'] as String).where((u) => u.toLowerCase().endsWith('.png')).firstOrNull;
    final photo = cutout ?? p['thumbnail_url'] ?? (images.isNotEmpty ? images.first['url'] : null);
    final gallery = images.map((i) => i['url'] as String).where((u) => u != photo).toList();
    final has3d = p['model_3d_url'] != null;
    final dimsText = '${_n(dims['length'])} × ${_n(dims['width'])} × ${_n(dims['height'])} ${context.t('cm')}';

    return Column(children: [
      // Product on its disc (or the live 3D model).
      SizedBox(
        height: 380,
        child: SafeArea(
          bottom: false,
          child: Stack(children: [
            if (_show3d && has3d)
              Positioned.fill(
                top: 64,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(28),
                    child: View3D(url: Config.modelViewer(p['model_3d_url'], lang: session.locale)),
                  ),
                ),
              )
            else ...[
              Positioned(
                left: 40,
                right: 40,
                bottom: 22,
                height: 80,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    borderRadius: const BorderRadius.all(Radius.elliptical(300, 80)),
                    gradient: RadialGradient(colors: [Colors.white.withValues(alpha: 0.95), Colors.white.withValues(alpha: 0.3), Colors.white.withValues(alpha: 0)], stops: const [0, 0.6, 1]),
                    border: Border.all(color: AppColors.sage.withValues(alpha: 0.3), width: 1.2),
                  ),
                ),
              ),
              Positioned(
                left: 44,
                right: 44,
                top: 56,
                bottom: 48,
                child: photo == null
                    ? const Icon(PhosphorIconsRegular.armchair, size: 90, color: AppColors.muted)
                    : Image.network(photo, fit: BoxFit.contain, alignment: Alignment.bottomCenter,
                        errorBuilder: (_, _, _) => const Icon(PhosphorIconsRegular.imageBroken, size: 60, color: AppColors.muted)),
              ),
            ],
            PositionedDirectional(
              start: 16,
              top: 8,
              child: RoundButton(icon: PhosphorIconsRegular.arrowLeft, label: context.t('back'), onTap: () => Navigator.of(context).pop()),
            ),
            PositionedDirectional(
              end: 16,
              top: 8,
              child: RoundButton(
                icon: PhosphorIconsRegular.phone,
                color: AppColors.orange,
                label: context.t('contactStore'),
                onTap: () => _contact(context, p['store']['id']),
              ),
            ),
            if (has3d)
              Positioned(
                bottom: 6,
                left: 0,
                right: 0,
                child: Center(
                  child: Glass(
                    key: const Key('toggle-3d'),
                    radius: 14,
                    strong: true,
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
                    label: context.t('view3d'),
                    onTap: () => setState(() => _show3d = !_show3d),
                    child: Row(mainAxisSize: MainAxisSize.min, children: [
                      Icon(_show3d ? PhosphorIconsRegular.image : PhosphorIconsRegular.arrowsClockwise, size: 15),
                      const SizedBox(width: 6),
                      Text(_show3d ? dimsText : context.t('turn360'), textDirection: TextDirection.ltr, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w500)),
                    ]),
                  ),
                ),
              ),
          ]),
        ),
      ),
      // Details card.
      Expanded(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 10, 14, 14),
          child: Glass(
            strong: true,
            radius: 36,
            padding: const EdgeInsets.fromLTRB(22, 20, 22, 18),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Expanded(
                child: ListView(padding: EdgeInsets.zero, children: [
                  Row(children: [
                    _Stepper(value: _qty, onChanged: (v) => setState(() => _qty = v)),
                    const Spacer(),
                    for (var i = 0; i < variants.length && i < 5; i++)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(start: 8),
                        child: Tooltip(
                          message: [variants[i]['color'], variants[i]['material']].whereType<String>().join(' · '),
                          child: GestureDetector(
                            onTap: () => setState(() => _variant = _variant == i ? -1 : i),
                            child: Container(
                              width: 26,
                              height: 26,
                              decoration: BoxDecoration(
                                shape: BoxShape.circle,
                                color: swatchColor(variants[i]['color']),
                                boxShadow: _variant == i ? const [BoxShadow(color: Colors.white, spreadRadius: 2), BoxShadow(color: AppColors.sage, spreadRadius: 4)] : null,
                              ),
                            ),
                          ),
                        ),
                      ),
                  ]),
                  const SizedBox(height: 16),
                  Text(p['store']?['store_name'] ?? '', style: const TextStyle(color: AppColors.orange, fontSize: 13, fontWeight: FontWeight.w500)),
                  const SizedBox(height: 4),
                  Text(p['name'], style: const TextStyle(fontSize: 23, fontWeight: FontWeight.w500, height: 1.25)),
                  const SizedBox(height: 10),
                  Wrap(spacing: 8, runSpacing: 8, children: [
                    _Chip(PhosphorIconsRegular.ruler, dimsText),
                    if (p['stock_quantity'] != null) _Chip(PhosphorIconsRegular.package, '${context.t('inStock')}: ${p['stock_quantity']}'),
                    if (has3d) const _Chip(PhosphorIconsRegular.cube, '3D'),
                  ]),
                  if (gallery.isNotEmpty) ...[
                    const SizedBox(height: 14),
                    SizedBox(
                      height: 92,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        itemCount: gallery.length,
                        separatorBuilder: (_, _) => const SizedBox(width: 8),
                        itemBuilder: (context, i) => GestureDetector(
                          onTap: () => showDialog<void>(
                            context: context,
                            builder: (_) => Dialog(
                              backgroundColor: Colors.transparent,
                              insetPadding: const EdgeInsets.all(16),
                              child: ClipRRect(borderRadius: BorderRadius.circular(24), child: InteractiveViewer(child: Image.network(gallery[i], fit: BoxFit.contain))),
                            ),
                          ),
                          child: ClipRRect(borderRadius: BorderRadius.circular(18), child: Image.network(gallery[i], width: 92, height: 92, fit: BoxFit.cover)),
                        ),
                      ),
                    ),
                  ],
                  if ((p['description'] ?? '').toString().isNotEmpty) ...[
                    const SizedBox(height: 12),
                    Text(p['description'], style: const TextStyle(height: 1.75, color: AppColors.muted, fontSize: 13.5, fontWeight: FontWeight.w300)),
                  ],
                ]),
              ),
              const SizedBox(height: 14),
              Row(children: [
                Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(context.t('total'), style: const TextStyle(color: AppColors.muted, fontSize: 12)),
                  PriceText(_unitPrice * _qty, style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w500)),
                ]),
                const SizedBox(width: 14),
                Expanded(
                  child: ActionButton(
                    key: const Key('try-in-room'),
                    label: context.t('tryInRoom'),
                    icon: PhosphorIconsRegular.cube,
                    onPressed: () {
                      Navigator.of(context).popUntil((r) => r.isFirst);
                      shellTab.value = designTab;
                    },
                  ),
                ),
              ]),
            ]),
          ),
        ),
      ),
    ]);
  }

  static String _n(dynamic v) => (v is num && v == v.roundToDouble()) ? v.round().toString() : '$v';

  Future<void> _contact(BuildContext context, int storeId) async {
    final store = (await context.read<Session>().api.get('/stores/$storeId'))['data'];
    final phone = store['phone'];
    if (phone != null) await launchUrl(Uri(scheme: 'tel', path: phone));
  }
}

class _Stepper extends StatelessWidget {
  const _Stepper({required this.value, required this.onChanged});

  final int value;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) => Container(
        height: 36,
        decoration: BoxDecoration(color: AppColors.cream, borderRadius: BorderRadius.circular(18)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          IconButton(
            tooltip: '−',
            visualDensity: VisualDensity.compact,
            iconSize: 16,
            onPressed: value > 1 ? () => onChanged(value - 1) : null,
            icon: const Icon(PhosphorIconsRegular.minus),
          ),
          Text('$value', style: const TextStyle(fontWeight: FontWeight.w500)),
          IconButton(
            tooltip: '+',
            visualDensity: VisualDensity.compact,
            iconSize: 16,
            onPressed: value < 20 ? () => onChanged(value + 1) : null,
            icon: const Icon(PhosphorIconsRegular.plus),
          ),
        ]),
      );
}

class _Chip extends StatelessWidget {
  const _Chip(this.icon, this.text);

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
        decoration: BoxDecoration(color: AppColors.cream, borderRadius: BorderRadius.circular(12)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          Icon(icon, size: 14, color: AppColors.sageDeep),
          const SizedBox(width: 6),
          Text(text, textDirection: TextDirection.ltr, style: const TextStyle(fontSize: 12, color: AppColors.ink2)),
        ]),
      );
}

/// Swatch color for a variant color name (fr / en / ar), sage when unknown.
Color swatchColor(String? name) {
  final n = (name ?? '').toLowerCase();
  const map = {
    'noir': 0xFF2B2B2B, 'black': 0xFF2B2B2B, 'أسود': 0xFF2B2B2B,
    'blanc': 0xFFF4F1EA, 'white': 0xFFF4F1EA, 'أبيض': 0xFFF4F1EA,
    'gris': 0xFF8E9098, 'grey': 0xFF8E9098, 'gray': 0xFF8E9098, 'رمادي': 0xFF8E9098,
    'beige': 0xFFD8C7A6, 'بيج': 0xFFD8C7A6,
    'marron': 0xFF7A5238, 'brown': 0xFF7A5238, 'بني': 0xFF7A5238,
    'bois': 0xFFC08A5B, 'wood': 0xFFC08A5B, 'chêne': 0xFFC79A66, 'oak': 0xFFC79A66, 'noyer': 0xFF6B4A33, 'walnut': 0xFF6B4A33,
    'bleu': 0xFF6F86A6, 'blue': 0xFF6F86A6, 'أزرق': 0xFF6F86A6,
    'vert': 0xFF8A9A73, 'green': 0xFF8A9A73, 'أخضر': 0xFF8A9A73,
    'rouge': 0xFFB5523F, 'red': 0xFFB5523F, 'أحمر': 0xFFB5523F,
  };
  for (final e in map.entries) {
    if (n.contains(e.key)) return Color(e.value);
  }
  return AppColors.sage;
}
