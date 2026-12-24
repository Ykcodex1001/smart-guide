import 'package:file_picker/file_picker.dart';
import 'package:flutter/foundation.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/icons.dart';

import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../../widgets/view3d/view3d.dart';
import 'product_form_screen.dart';
import 'scan_screens.dart';
import 'spec_form_screen.dart';

/// Merchant view of one product: 3D model, scan, publishing.
class MerchantProductScreen extends StatefulWidget {
  const MerchantProductScreen({super.key, required this.productId});

  final int productId;

  @override
  State<MerchantProductScreen> createState() => _MerchantProductScreenState();
}

class _MerchantProductScreenState extends State<MerchantProductScreen> {
  int _version = 0;
  bool _busy = false;

  Api get _api => context.read<Session>().api;

  Future<void> _act(Future<void> Function() action) async {
    setState(() => _busy = true);
    try {
      await action();
      setState(() => _version++);
    } catch (e) {
      if (mounted) showMessage(context, errorText(context, e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _uploadGlb() async {
    final picked = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: ['glb'],
    );
    if (picked.isEmpty) return;
    final f = picked.first;
    final upload = kIsWeb || f.path == null
        ? UploadFile(name: f.name, bytes: await f.readAsBytes())
        : UploadFile(name: f.name, path: f.path);
    await _act(
      () => _api.multipart(
        '/merchant/products/${widget.productId}/model',
        files: {
          'model': [upload],
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final locale = context.watch<Session>().locale;
    return Scaffold(
      appBar: AppBar(),
      body: AppBackground(
        child: AsyncView(
          key: ValueKey(_version),
          load: () async {
            final product = (await _api.get(
              '/merchant/products/${widget.productId}',
            ))['data'];
            final scans =
                (await _api.get(
                      '/merchant/products/${widget.productId}/scans',
                    ))['data']
                    as List;
            return {'product': product, 'scans': scans};
          },
          builder: (context, data, reload) {
            final p = data['product'] as Map<String, dynamic>;
            final scans = data['scans'] as List;
            final latest = scans.isNotEmpty ? scans.first : null;
            final blockers = (p['publish_blockers'] as List).cast<String>();
            final dims = p['dimensions'];
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 40),
              children: [
                Text(p['name'], style: Theme.of(context).textTheme.titleLarge),
                const SizedBox(height: 4),
                Row(
                  children: [
                    PriceText(p['price']),
                    const SizedBox(width: 10),
                    Text(
                      '${(dims['length'] as num).round()}×${(dims['width'] as num).round()}×${(dims['height'] as num).round()} ${context.t('cm')}',
                      style: const TextStyle(color: AppColors.muted),
                    ),
                    const Spacer(),
                    StatusChip(
                      context.t(p['is_published'] ? 'published' : 'draft'),
                      color: p['is_published'] ? AppColors.ok : AppColors.muted,
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                ClipRRect(
                  borderRadius: BorderRadius.circular(24),
                  child: SizedBox(
                    height: 280,
                    child: p['model_3d_url'] != null
                        ? View3D(
                            url: Config.modelViewer(
                              p['model_3d_url'],
                              lang: locale,
                            ),
                          )
                        : Glass(
                            child: Center(
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(
                                    PhosphorIconsRegular.cube,
                                    size: 40,
                                    color: AppColors.muted,
                                  ),
                                  const SizedBox(height: 8),
                                  Text(
                                    context.t('noModel'),
                                    style: const TextStyle(
                                      color: AppColors.muted,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                  ),
                ),
                if (latest != null &&
                    [
                      'uploaded',
                      'validating',
                      'reconstructing',
                      'finishing',
                      'review',
                      'capture_rejected',
                      'failed',
                    ].contains(latest['status'])) ...[
                  const SizedBox(height: 12),
                  Glass(
                    strong: true,
                    onTap: () async {
                      await Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) =>
                              ScanReviewScreen(scanId: latest['id']),
                        ),
                      );
                      reload();
                    },
                    child: Row(
                      children: [
                        const Icon(
                          PhosphorIconsFill.cube,
                          color: AppColors.wood,
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            '${context.t('scanStatus')}: ${latest['status_label']}',
                            style: const TextStyle(fontWeight: FontWeight.w500),
                          ),
                        ),
                        const Icon(PhosphorIconsRegular.caretRight),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        key: const Key('scan-product'),
                        onPressed: _busy
                            ? null
                            : () async {
                                final scan = await Navigator.of(context)
                                    .push<Map<String, dynamic>>(
                                      MaterialPageRoute(
                                        builder: (_) =>
                                            ScanCaptureScreen(product: p),
                                      ),
                                    );
                                if (scan != null && context.mounted) {
                                  await Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) =>
                                          ScanReviewScreen(scanId: scan['id']),
                                    ),
                                  );
                                }
                                reload();
                              },
                        icon: const Icon(PhosphorIconsRegular.camera, size: 18),
                        label: Text(context.t('scanProduct')),
                      ),
                    ),
                    const SizedBox(width: 8),
                    OutlinedButton.icon(
                      onPressed: _busy ? null : _uploadGlb,
                      icon: const Icon(
                        PhosphorIconsRegular.fileArrowUp,
                        size: 18,
                      ),
                      label: Text(context.t('uploadModel')),
                    ),
                  ],
                ),
                if (p['builder_type'] != null) ...[
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    key: const Key('spec-form'),
                    onPressed: _busy
                        ? null
                        : () async {
                            final scan = await Navigator.of(context)
                                .push<Map<String, dynamic>>(
                                  MaterialPageRoute(
                                    builder: (_) => SpecFormScreen(
                                      productId: p['id'],
                                      type: p['builder_type'],
                                    ),
                                  ),
                                );
                            if (scan != null && context.mounted) {
                              await Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) =>
                                      ScanReviewScreen(scanId: scan['id']),
                                ),
                              );
                            }
                            reload();
                          },
                    icon: const Icon(
                      PhosphorIconsRegular.pencilSimple,
                      size: 18,
                    ),
                    label: Text(context.t('answerQuestions')),
                  ),
                ],
                if (!p['is_published'] && blockers.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  Glass(
                    strong: true,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          context.t('blockers'),
                          style: const TextStyle(fontWeight: FontWeight.w500),
                        ),
                        const SizedBox(height: 6),
                        for (final b in blockers)
                          Row(
                            children: [
                              const Icon(
                                PhosphorIconsRegular.warningCircle,
                                size: 16,
                                color: AppColors.bad,
                              ),
                              const SizedBox(width: 6),
                              Text(context.t('blocker_$b')),
                            ],
                          ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: p['is_published']
                          ? OutlinedButton(
                              onPressed: _busy
                                  ? null
                                  : () => _act(
                                      () => _api.post(
                                        '/merchant/products/${p['id']}/unpublish',
                                      ),
                                    ),
                              child: Text(context.t('unpublish')),
                            )
                          : FilledButton(
                              key: const Key('publish'),
                              onPressed: _busy || blockers.isNotEmpty
                                  ? null
                                  : () => _act(
                                      () => _api.post(
                                        '/merchant/products/${p['id']}/publish',
                                      ),
                                    ),
                              child: Text(context.t('publish')),
                            ),
                    ),
                    const SizedBox(width: 8),
                    OutlinedButton.icon(
                      onPressed: () async {
                        await Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => ProductFormScreen(product: p),
                          ),
                        );
                        reload();
                      },
                      icon: const Icon(
                        PhosphorIconsRegular.pencilSimple,
                        size: 18,
                      ),
                      label: Text(context.t('edit')),
                    ),
                    const SizedBox(width: 8),
                    IconButton(
                      onPressed: _busy
                          ? null
                          : () => _act(() async {
                              await _api.delete(
                                '/merchant/products/${p['id']}',
                              );
                              if (context.mounted) Navigator.of(context).pop();
                            }),
                      icon: const Icon(
                        PhosphorIconsRegular.trash,
                        color: AppColors.bad,
                      ),
                    ),
                  ],
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
