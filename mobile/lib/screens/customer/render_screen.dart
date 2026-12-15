import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/icons.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import 'inquiry_sheet.dart';

/// Realistic photo of a design: the customer's real room with exactly the
/// design's products, rendered on the server (POST then poll /render).
class RenderScreen extends StatefulWidget {
  const RenderScreen({super.key, required this.designId, this.total});

  final int designId;
  final num? total;

  @override
  State<RenderScreen> createState() => _RenderScreenState();
}

class _RenderScreenState extends State<RenderScreen> {
  Map<String, dynamic>? _render;
  String? _error;
  Timer? _poll;
  final _started = DateTime.now();

  String get _path => '/designs/${widget.designId}/render';

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    final api = context.read<Session>().api;
    try {
      var r = (await api.get(_path))['data'] as Map<String, dynamic>;
      // No photo yet, an old one, or a failed one: make a new one.
      if (r['status'] == 'none' ||
          r['status'] == 'failed' ||
          r['stale'] == true) {
        r = (await api.post(_path, {}))['data'] as Map<String, dynamic>;
      }
      _apply(r);
    } catch (e) {
      if (mounted) setState(() => _error = errorText(context, e));
    }
  }

  Future<void> _retry() async {
    setState(() {
      _error = null;
      _render = null;
    });
    try {
      _apply(
        (await context.read<Session>().api.post(_path, {}))['data']
            as Map<String, dynamic>,
      );
    } catch (e) {
      if (mounted) setState(() => _error = errorText(context, e));
    }
  }

  void _apply(Map<String, dynamic> r) {
    if (!mounted) return;
    setState(() => _render = r);
    _poll?.cancel();
    if (r['status'] == 'queued' || r['status'] == 'rendering') {
      _poll = Timer(const Duration(seconds: 4), () async {
        try {
          _apply(
            (await context.read<Session>().api.get(_path))['data']
                as Map<String, dynamic>,
          );
        } catch (_) {
          _apply(r); // network hiccup: keep polling
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final r = _render;
    final url = r?['url'] as String?;
    final working =
        r == null || r['status'] == 'queued' || r['status'] == 'rendering';
    final failed = _error != null || r?['status'] == 'failed';

    return Scaffold(
      backgroundColor: AppColors.cream,
      body: Stack(
        fit: StackFit.expand,
        children: [
          if (url != null)
            Positioned.fill(
              child: InteractiveViewer(
                minScale: 1,
                maxScale: 4,
                child: Image.network(
                  url,
                  fit: BoxFit.cover,
                  width: double.infinity,
                  height: double.infinity,
                ),
              ),
            )
          else
            Positioned.fill(
              child: AppBackground(
                child: Center(
                  child: failed ? _failed(context) : _working(context),
                ),
              ),
            ),
          Positioned(
            top: 0,
            left: 0,
            right: 0,
            child: SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Row(
                  children: [
                    RoundButton(
                      icon: PhosphorIconsRegular.arrowLeft,
                      glass: url != null,
                      label: context.t('back'),
                      onTap: () => Navigator.of(context).pop(),
                    ),
                    const Spacer(),
                    Glass(
                      radius: 22,
                      strong: true,
                      padding: const EdgeInsets.symmetric(
                        horizontal: 14,
                        vertical: 11,
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            PhosphorIconsFill.sparkle,
                            size: 16,
                            color: AppColors.orange,
                          ),
                          const SizedBox(width: 6),
                          Text(
                            context.t('realPhoto'),
                            style: const TextStyle(fontWeight: FontWeight.w500),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          if (url != null)
            Positioned(
              left: 14,
              right: 14,
              bottom: 14,
              child: SafeArea(
                top: false,
                child: Glass(
                  strong: true,
                  radius: 32,
                  padding: const EdgeInsets.fromLTRB(20, 18, 20, 16),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        context.t('realPhotoTitle'),
                        style: const TextStyle(
                          fontSize: 19,
                          fontWeight: FontWeight.w500,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        context.t('realPhotoBody'),
                        style: const TextStyle(
                          color: AppColors.muted,
                          fontSize: 13,
                          height: 1.6,
                        ),
                      ),
                      const SizedBox(height: 14),
                      Row(
                        children: [
                          if (widget.total != null) ...[
                            PriceText(
                              widget.total!,
                              style: const TextStyle(
                                fontSize: 22,
                                fontWeight: FontWeight.w500,
                              ),
                            ),
                            const SizedBox(width: 12),
                          ],
                          Expanded(
                            child: ActionButton(
                              label: context.t('sendInquiry'),
                              icon: PhosphorIconsRegular.shoppingBagOpen,
                              onPressed: () =>
                                  showInquirySheet(context, widget.designId),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            ),
          if (working && url != null)
            const Positioned(
              top: 0,
              left: 0,
              right: 0,
              child: LinearProgressIndicator(minHeight: 3),
            ),
        ],
      ),
    );
  }

  Widget _working(BuildContext context) => Padding(
    padding: const EdgeInsets.all(28),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(30),
          child: Stack(
            alignment: Alignment.center,
            children: [
              Image.asset(
                'assets/images/room-render.jpg',
                width: 230,
                height: 290,
                fit: BoxFit.cover,
                color: Colors.white.withValues(alpha: 0.35),
                colorBlendMode: BlendMode.lighten,
              ),
              const SizedBox(
                width: 54,
                height: 54,
                child: CircularProgressIndicator(strokeWidth: 3),
              ),
            ],
          ),
        ),
        const SizedBox(height: 22),
        Text(
          context.t('realPhotoWorking'),
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w500),
        ),
        const SizedBox(height: 8),
        StreamBuilder(
          stream: Stream.periodic(const Duration(seconds: 1)),
          builder: (context, _) {
            final s = DateTime.now().difference(_started).inSeconds;
            return Text(
              '${context.t('realPhotoWait')} · ${s ~/ 60}:${(s % 60).toString().padLeft(2, '0')}',
              textAlign: TextAlign.center,
              style: const TextStyle(color: AppColors.muted),
            );
          },
        ),
      ],
    ),
  );

  Widget _failed(BuildContext context) => EmptyState(
    icon: PhosphorIconsRegular.warningCircle,
    text: _error ?? (_render?['message'] as String? ?? context.tr('error')),
    action: context.t('retry'),
    onAction: _retry,
  );
}
