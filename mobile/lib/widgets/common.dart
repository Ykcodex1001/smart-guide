import 'package:flutter/foundation.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';
import '../core/icons.dart';

import '../core/api.dart';
import '../core/l10n.dart';
import '../core/theme.dart';
import 'glass.dart';

/// Floating glass tab bar: icons with an orange dot under the active one and,
/// optionally, a raised orange center action (the design tab).
class GlassNavBar extends StatelessWidget {
  const GlassNavBar({super.key, required this.index, required this.onTap, required this.items, this.center});

  final int index;
  final ValueChanged<int> onTap;
  final List<(IconData, IconData, String)> items;

  /// Index of the item drawn as the raised orange button.
  final int? center;

  @override
  Widget build(BuildContext context) => SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(18, 0, 18, 14),
        child: SizedBox(
          height: 86,
          child: Stack(clipBehavior: Clip.none, alignment: Alignment.bottomCenter, children: [
            Glass(
              strong: true,
              radius: 35,
              padding: const EdgeInsets.symmetric(horizontal: 8),
              child: SizedBox(
                height: 70,
                child: Row(children: [
                  for (var i = 0; i < items.length; i++)
                    Expanded(
                      child: i == center
                          ? Semantics(button: true, selected: i == index, label: items[i].$3, child: const SizedBox.expand())
                          : _Tab(key: Key('nav-$i'), item: items[i], on: i == index, onTap: () => onTap(i)),
                    ),
                ]),
              ),
            ),
            if (center != null)
              Positioned(
                bottom: 30,
                child: Tooltip(
                  message: items[center!].$3,
                  child: Semantics(
                    button: true,
                    selected: index == center,
                    label: items[center!].$3,
                    child: GestureDetector(
                      key: Key('nav-$center'),
                      onTap: () => onTap(center!),
                      child: Container(
                        width: 62,
                        height: 62,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          gradient: AppColors.actionGradient,
                          border: Border.all(color: const Color(0xB3FFFFFF), width: 5),
                          boxShadow: const [BoxShadow(color: Color(0x73F2994A), blurRadius: 24, offset: Offset(0, 12))],
                        ),
                        child: Icon(index == center ? items[center!].$2 : items[center!].$1, color: Colors.white, size: 26),
                      ),
                    ),
                  ),
                ),
              ),
          ]),
        ),
      );
}

class _Tab extends StatelessWidget {
  const _Tab({super.key, required this.item, required this.on, required this.onTap});

  final (IconData, IconData, String) item;
  final bool on;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Tooltip(
        message: item.$3,
        child: Semantics(
          button: true,
          selected: on,
          label: item.$3,
          excludeSemantics: true,
          child: InkResponse(
            onTap: onTap,
            radius: 30,
            child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
              Icon(on ? item.$2 : item.$1, size: 24, color: on ? AppColors.sageDeep : AppColors.muted),
              const SizedBox(height: 5),
              AnimatedContainer(
                duration: const Duration(milliseconds: 180),
                width: 5,
                height: 5,
                decoration: BoxDecoration(shape: BoxShape.circle, color: on ? AppColors.orange : Colors.transparent),
              ),
            ]),
          ),
        ),
      );
}

/// Product photo on a soft tile (cut-out photos sit on the tile color).
class ProductImage extends StatelessWidget {
  const ProductImage(this.url, {super.key, this.size, this.radius = 20, this.background = const Color(0xFFF7F3EC), this.padding = 6});

  final String? url;
  final double? size;
  final double radius;
  final Color background;
  final double padding;

  @override
  Widget build(BuildContext context) => Container(
        width: size,
        height: size,
        decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(radius)),
        padding: EdgeInsets.all(padding),
        child: url == null || url!.isEmpty
            ? const Icon(PhosphorIconsRegular.armchair, color: AppColors.muted)
            : ClipRRect(
                borderRadius: BorderRadius.circular(radius - padding),
                child: Image.network(url!, fit: BoxFit.contain, errorBuilder: (_, _, _) => const Icon(PhosphorIconsRegular.imageBroken, color: AppColors.muted)),
              ),
      );
}

/// Product tile: image, name, store, price.
class ProductCard extends StatelessWidget {
  const ProductCard({super.key, required this.product, this.onTap, this.trailing});

  final Map<String, dynamic> product;
  final VoidCallback? onTap;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final dims = product['dimensions'] as Map<String, dynamic>? ?? {};
    return Glass(
      strong: true,
      radius: 26,
      padding: const EdgeInsets.all(8),
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Stack(children: [
          AspectRatio(aspectRatio: 4 / 3, child: ProductImage(product['thumbnail_url'], radius: 20)),
          if (product['model_3d_url'] != null)
            PositionedDirectional(
              top: 6,
              end: 6,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(10)),
                child: const Text('3D', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w500, color: AppColors.sageDeep)),
              ),
            ),
          if (trailing != null) PositionedDirectional(top: 6, start: 6, child: trailing!),
        ]),
        const SizedBox(height: 8),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 4),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(product['name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 13.5)),
            const SizedBox(height: 2),
            Text(
              [if (product['store'] != null) product['store']['store_name'], if (dims.isNotEmpty) '${_n(dims['length'])}×${_n(dims['width'])}×${_n(dims['height'])}'].join(' · '),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppColors.muted, fontSize: 11.5),
            ),
            const SizedBox(height: 6),
            PriceText(product['price'] ?? 0, style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 15)),
          ]),
        ),
      ]),
    );
  }

  static String _n(dynamic v) => (v is num && v == v.roundToDouble()) ? v.round().toString() : '$v';
}

/// Wide product card: photo, name, store, price (home list).
class ProductRow extends StatelessWidget {
  const ProductRow({super.key, required this.product, this.onTap});

  final Map<String, dynamic> product;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Glass(
        strong: true,
        radius: 28,
        padding: const EdgeInsets.all(10),
        onTap: onTap,
        child: Row(children: [
          ProductImage(product['thumbnail_url'], size: 76, radius: 20, background: AppColors.sageSoft),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(product['name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 15)),
              const SizedBox(height: 2),
              Row(children: [
                const Icon(PhosphorIconsRegular.mapPin, size: 13, color: AppColors.muted),
                const SizedBox(width: 4),
                Flexible(child: Text(product['store']?['store_name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: AppColors.muted, fontSize: 12))),
              ]),
              const SizedBox(height: 6),
              PriceText(product['price'] ?? 0, style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 17)),
            ]),
          ),
          if (product['model_3d_url'] != null)
            Container(
              width: 40,
              height: 40,
              decoration: const BoxDecoration(color: AppColors.sageSoft, shape: BoxShape.circle),
              child: const Icon(PhosphorIconsRegular.cube, size: 19, color: AppColors.sageDeep),
            ),
        ]),
      );
}

/// Grid that adapts its columns to the width.
class ProductGrid extends StatelessWidget {
  const ProductGrid({super.key, required this.products, required this.onTap, this.shrinkWrap = false});

  final List products;
  final void Function(Map<String, dynamic>) onTap;
  final bool shrinkWrap;

  @override
  Widget build(BuildContext context) => LayoutBuilder(builder: (context, c) {
        final cols = (c.maxWidth / 190).floor().clamp(2, 5);
        return GridView.builder(
          shrinkWrap: shrinkWrap,
          physics: shrinkWrap ? const NeverScrollableScrollPhysics() : null,
          padding: EdgeInsets.zero,
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: cols, mainAxisSpacing: 10, crossAxisSpacing: 10, childAspectRatio: 0.74),
          itemCount: products.length,
          itemBuilder: (_, i) => ProductCard(product: products[i], onTap: () => onTap(products[i])),
        );
      });
}

/// Pick images (camera or gallery) or a video, as upload files.
class MediaPicker {
  static final _picker = ImagePicker();

  static Future<UploadFile> _toUpload(XFile f) async =>
      kIsWeb ? UploadFile(name: f.name, bytes: await f.readAsBytes()) : UploadFile(name: f.name, path: f.path);

  static Future<List<UploadFile>> images({bool camera = false}) async {
    if (camera && !kIsWeb) {
      final f = await _picker.pickImage(source: ImageSource.camera, imageQuality: 92, maxWidth: 2400);
      return f == null ? [] : [await _toUpload(f)];
    }
    final files = await _picker.pickMultiImage(imageQuality: 92, maxWidth: 2400);
    return Future.wait(files.map(_toUpload));
  }

  static Future<UploadFile?> video({bool camera = true}) async {
    final f = await _picker.pickVideo(source: camera && !kIsWeb ? ImageSource.camera : ImageSource.gallery, maxDuration: const Duration(minutes: 3));
    return f == null ? null : _toUpload(f);
  }
}

String inquiryStatusLabel(BuildContext context, String status) => context.t(status);

Color inquiryStatusColor(String status) => switch (status) {
      'pending' => AppColors.wood,
      'contacted' => const Color(0xFF5B7FA6),
      'confirmed' => AppColors.ok,
      _ => AppColors.muted,
    };
