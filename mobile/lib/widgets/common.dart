import 'package:flutter/foundation.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/l10n.dart';
import '../core/theme.dart';
import 'glass.dart';

/// Glass bottom navigation used by both shells.
class GlassNavBar extends StatelessWidget {
  const GlassNavBar({super.key, required this.index, required this.onTap, required this.items});

  final int index;
  final ValueChanged<int> onTap;
  final List<(IconData, IconData, String)> items;

  @override
  Widget build(BuildContext context) => SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(12, 0, 12, 10),
        child: Glass(
          strong: true,
          radius: 24,
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 6),
          child: Row(children: [
            for (var i = 0; i < items.length; i++)
              Expanded(
                child: InkWell(
                  key: Key('nav-$i'),
                  borderRadius: BorderRadius.circular(18),
                  onTap: () => onTap(i),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    decoration: BoxDecoration(color: i == index ? AppColors.ink : Colors.transparent, borderRadius: BorderRadius.circular(18)),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      Icon(i == index ? items[i].$2 : items[i].$1, size: 22, color: i == index ? Colors.white : AppColors.ink2),
                      const SizedBox(height: 2),
                      Text(items[i].$3, maxLines: 1, overflow: TextOverflow.ellipsis,
                          style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: i == index ? Colors.white : AppColors.ink2)),
                    ]),
                  ),
                ),
              ),
          ]),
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
      padding: const EdgeInsets.all(8),
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Stack(children: [
          NetImage(product['thumbnail_url'], aspect: 4 / 3, radius: 14),
          if (product['model_3d_url'] != null)
            PositionedDirectional(
              top: 6,
              end: 6,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                decoration: BoxDecoration(color: AppColors.glassStrong, borderRadius: BorderRadius.circular(8)),
                child: const Text('3D', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
              ),
            ),
          if (trailing != null) PositionedDirectional(top: 6, start: 6, child: trailing!),
        ]),
        const SizedBox(height: 8),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 4),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(product['name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5)),
            const SizedBox(height: 2),
            Text(
              [if (product['store'] != null) product['store']['store_name'], if (dims.isNotEmpty) '${_n(dims['length'])}×${_n(dims['width'])}×${_n(dims['height'])}'].join(' · '),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppColors.muted, fontSize: 11.5),
            ),
            const SizedBox(height: 6),
            PriceText(product['price'] ?? 0, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
          ]),
        ),
      ]),
    );
  }

  static String _n(dynamic v) => (v is num && v == v.roundToDouble()) ? v.round().toString() : '$v';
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
      'contacted' => const Color(0xFF3B6EA8),
      'confirmed' => AppColors.ok,
      _ => AppColors.muted,
    };
