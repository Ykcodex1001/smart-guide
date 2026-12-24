import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../core/icons.dart';

import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';
import '../../widgets/view3d/view3d.dart';
import 'spec_form_screen.dart';

/// Capture photos (20+) or a walk-around video of the product and upload them.
class ScanCaptureScreen extends StatefulWidget {
  const ScanCaptureScreen({super.key, required this.product});

  final Map<String, dynamic> product;

  @override
  State<ScanCaptureScreen> createState() => _ScanCaptureScreenState();
}

class _ScanCaptureScreenState extends State<ScanCaptureScreen> {
  List<UploadFile> _photos = [];
  UploadFile? _video;
  bool _busy = false;
  String? _error;

  /// claude: fast photo -> 3D from a few photos; kiri: exact photogrammetry copy (20+ photos or a video).
  String _engine = 'claude';

  int get minPhotos => _engine == 'claude' ? 3 : 20;

  Future<void> _upload() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final api = context.read<Session>().api;
      final res = _video != null
          ? await api.multipart(
              '/merchant/products/${widget.product['id']}/scan',
              fields: {'method': 'video'},
              files: {
                'video': [_video!],
              },
            )
          : await api.multipart(
              '/merchant/products/${widget.product['id']}/scan',
              fields: {
                'method': 'photos',
                'engine': _engine,
                'photos_count': '${_photos.length}',
              },
              files: {'photos[]': _photos},
            );
      if (mounted) Navigator.of(context).pop(res['data']);
    } on ApiException catch (e) {
      setState(
        () => _error = e.fieldErrors.values.isNotEmpty
            ? e.fieldErrors.values.first
            : e.message,
      );
    } catch (e) {
      setState(() => _error = errorText(context, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final ready = _video != null || _photos.length >= minPhotos;
    return Scaffold(
      appBar: AppBar(title: Text(context.t('scanProduct'))),
      body: AppBackground(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 40),
          children: [
            Glass(
              strong: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    widget.product['name'],
                    style: const TextStyle(
                      fontWeight: FontWeight.w500,
                      fontSize: 16,
                    ),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    context.t('scanProductBody'),
                    style: const TextStyle(color: AppColors.ink2, height: 1.45),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(
                        PhosphorIconsRegular.lightbulb,
                        size: 18,
                        color: AppColors.wood,
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          context.t('scanTips'),
                          style: const TextStyle(
                            color: AppColors.muted,
                            fontSize: 13,
                            height: 1.4,
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: _EngineOption(
                    key: const Key('engine-claude'),
                    icon: PhosphorIconsFill.sparkle,
                    title: context.t('engineAi'),
                    subtitle: context.t('engineAiBody'),
                    selected: _engine == 'claude',
                    onTap: () => setState(() {
                      _engine = 'claude';
                      _video = null;
                      _photos = _photos.take(8).toList();
                    }),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _EngineOption(
                    key: const Key('engine-kiri'),
                    icon: PhosphorIconsRegular.cube,
                    title: context.t('engineScan'),
                    subtitle: context.t('engineScanBody'),
                    selected: _engine == 'kiri',
                    onTap: () => setState(() => _engine = 'kiri'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            if (_engine == 'kiri') ...[
              const _OrbitGuide(),
              const SizedBox(height: 12),
            ],
            Row(
              children: [
                Expanded(
                  child: _CaptureOption(
                    icon: PhosphorIconsRegular.images,
                    title: context.t('takePhotos'),
                    subtitle: _photos.isEmpty
                        ? context.t(
                            _engine == 'claude' ? 'minPhotosAi' : 'minPhotos',
                          )
                        : '${_photos.length} ${context.t('photosSelected')}',
                    selected: _photos.isNotEmpty && _video == null,
                    onTap: () async {
                      final picked = await MediaPicker.images();
                      if (picked.isNotEmpty) {
                        setState(() {
                          _video = null;
                          _photos = [
                            ..._photos,
                            ...picked,
                          ].take(_engine == 'claude' ? 8 : 300).toList();
                        });
                      }
                    },
                  ),
                ),
                if (_engine == 'kiri') ...[
                  const SizedBox(width: 10),
                  Expanded(
                    child: _CaptureOption(
                      icon: PhosphorIconsRegular.videoCamera,
                      title: context.t('recordVideo'),
                      subtitle: _video?.name ?? '≤ 3 min · 1080p',
                      selected: _video != null,
                      onTap: () async {
                        final v = await MediaPicker.video();
                        if (v != null) {
                          setState(() {
                            _video = v;
                            _photos = [];
                          });
                        }
                      },
                    ),
                  ),
                ],
              ],
            ),
            if (_photos.isNotEmpty && _photos.length < minPhotos) ...[
              const SizedBox(height: 10),
              LinearProgressIndicator(
                value: _photos.length / minPhotos,
                minHeight: 5,
                color: AppColors.wood,
                backgroundColor: AppColors.line,
                borderRadius: BorderRadius.circular(4),
              ),
            ],
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  _error!,
                  style: const TextStyle(color: AppColors.bad),
                ),
              ),
            const SizedBox(height: 20),
            FilledButton.icon(
              key: const Key('scan-upload'),
              onPressed: ready && !_busy ? _upload : null,
              icon: _busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : const Icon(PhosphorIconsRegular.cloudArrowUp),
              label: Text(context.t(_busy ? 'uploading' : 'upload')),
            ),
          ],
        ),
      ),
    );
  }
}

class _EngineOption extends StatelessWidget {
  const _EngineOption({
    super.key,
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String title, subtitle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Glass(
    strong: true,
    radius: 24,
    color: selected ? AppColors.sageSoft : null,
    onTap: onTap,
    label: title,
    padding: const EdgeInsets.all(14),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Icon(
              icon,
              size: 20,
              color: selected ? AppColors.sageDeep : AppColors.muted,
            ),
            const Spacer(),
            Icon(
              selected
                  ? PhosphorIconsFill.checkCircle
                  : PhosphorIconsRegular.circle,
              size: 18,
              color: selected ? AppColors.sageDeep : AppColors.muted,
            ),
          ],
        ),
        const SizedBox(height: 8),
        Text(title, style: const TextStyle(fontWeight: FontWeight.w500)),
        const SizedBox(height: 2),
        Text(
          subtitle,
          style: const TextStyle(
            color: AppColors.muted,
            fontSize: 12,
            height: 1.4,
          ),
        ),
      ],
    ),
  );
}

class _CaptureOption extends StatelessWidget {
  const _CaptureOption({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String title, subtitle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Glass(
    strong: true,
    onTap: onTap,
    child: Column(
      children: [
        Icon(icon, size: 30, color: selected ? AppColors.wood : AppColors.ink),
        const SizedBox(height: 8),
        Text(title, style: const TextStyle(fontWeight: FontWeight.w500)),
        const SizedBox(height: 2),
        Text(
          subtitle,
          textAlign: TextAlign.center,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
          style: const TextStyle(color: AppColors.muted, fontSize: 12),
        ),
      ],
    ),
  );
}

/// Simple diagram: walk around the product in two circles (low and high).
class _OrbitGuide extends StatelessWidget {
  const _OrbitGuide();

  @override
  Widget build(BuildContext context) => Glass(
    strong: true,
    child: SizedBox(
      height: 120,
      child: CustomPaint(
        painter: _OrbitPainter(),
        child: const Center(
          child: Icon(
            PhosphorIconsFill.armchair,
            size: 40,
            color: AppColors.sageDeep,
          ),
        ),
      ),
    ),
  );
}

class _OrbitPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final c = size.center(Offset.zero);
    for (final (rx, ry) in [
      (size.width * 0.32, 34.0),
      (size.width * 0.22, 22.0),
    ]) {
      canvas.drawOval(
        Rect.fromCenter(center: c, width: rx * 2, height: ry * 2),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = AppColors.wood.withValues(alpha: 0.7),
      );
      for (var i = 0; i < 12; i++) {
        final a = i * 3.14159 * 2 / 12;
        canvas.drawCircle(
          c + Offset(rx * _cos(a), ry * _sin(a)),
          3,
          Paint()..color = AppColors.ink,
        );
      }
    }
  }

  double _cos(double a) => (a == 0)
      ? 1
      : (a - a * a * a / 6 + a * a * a * a * a / 120 == 0 ? 0 : _c(a));
  double _sin(double a) => _s(a);
  static double _c(double a) => _s(a + 3.14159 / 2);
  static double _s(double a) {
    a = a % (2 * 3.14159);
    if (a > 3.14159) a -= 2 * 3.14159;
    var term = a, sum = a;
    for (var n = 1; n < 8; n++) {
      term *= -a * a / ((2 * n) * (2 * n + 1));
      sum += term;
    }
    return sum;
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

/// Follows a scan through validation, reconstruction and calibration, then
/// lets the merchant check the 3D model, fix its orientation and approve it.
class ScanReviewScreen extends StatefulWidget {
  const ScanReviewScreen({super.key, required this.scanId});

  final int scanId;

  @override
  State<ScanReviewScreen> createState() => _ScanReviewScreenState();
}

class _ScanReviewScreenState extends State<ScanReviewScreen> {
  Map<String, dynamic>? _scan;
  Timer? _timer;
  bool _busy = false;
  String? _error;

  static const active = [
    'uploaded',
    'validating',
    'reconstructing',
    'finishing',
  ];
  static const steps = [
    'uploaded',
    'validating',
    'reconstructing',
    'finishing',
    'review',
  ];

  Api get _api => context.read<Session>().api;

  @override
  void initState() {
    super.initState();
    _poll();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _poll() async {
    try {
      final scan = (await _api.get(
        '/merchant/scans/${widget.scanId}/status',
      ))['data'];
      if (!mounted) return;
      setState(() => _scan = scan);
      _timer?.cancel();
      if (active.contains(scan['status'])) {
        _timer = Timer(const Duration(seconds: 4), _poll);
      }
    } catch (e) {
      if (mounted) setState(() => _error = errorText(context, e));
    }
  }

  Future<void> _post(String action, [Map<String, dynamic>? body]) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await _api.post('/merchant/scans/${widget.scanId}/$action', body);
      if (action == 'approve' || action == 'reject') {
        if (mounted) Navigator.of(context).pop(true);
        return;
      }
      await _poll();
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final scan = _scan;
    final locale = context.watch<Session>().locale;
    return Scaffold(
      appBar: AppBar(title: Text(context.t('scanStatus'))),
      body: AppBackground(
        child: scan == null
            ? const Center(
                child: CircularProgressIndicator(
                  strokeWidth: 2.5,
                  color: AppColors.sage,
                ),
              )
            : ListView(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 40),
                children: [
                  _Steps(current: scan['status'], steps: steps),
                  const SizedBox(height: 14),
                  if (active.contains(scan['status']))
                    Glass(
                      strong: true,
                      child: Row(
                        children: [
                          const SizedBox(
                            width: 22,
                            height: 22,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.2,
                              color: AppColors.wood,
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Text(
                              scan['status_label'],
                              style: const TextStyle(
                                fontWeight: FontWeight.w500,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  if (scan['status'] == 'capture_rejected' ||
                      scan['status'] == 'failed')
                    Glass(
                      strong: true,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(
                                PhosphorIconsRegular.warningCircle,
                                color: AppColors.bad,
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: Text(
                                  scan['failure_message'] ??
                                      scan['status_label'],
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w500,
                                  ),
                                ),
                              ),
                            ],
                          ),
                          for (final a
                              in (scan['capture']?['advice'] as List? ?? []))
                            Padding(
                              padding: const EdgeInsets.only(top: 8),
                              child: Text(
                                '• ${a['message']}',
                                style: const TextStyle(color: AppColors.ink2),
                              ),
                            ),
                        ],
                      ),
                    ),
                  if (scan['status'] == 'review' &&
                      scan['preview_model_url'] != null) ...[
                    ClipRRect(
                      borderRadius: BorderRadius.circular(24),
                      child: SizedBox(
                        height: 320,
                        child: View3D(
                          key: ValueKey(scan['preview_model_url']),
                          url: Config.modelViewer(
                            scan['preview_model_url'],
                            lang: locale,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    if (scan['ai'] != null) ...[
                      Glass(
                        strong: true,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                const Icon(
                                  PhosphorIconsFill.sparkle,
                                  size: 18,
                                  color: AppColors.orange,
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: Text(
                                    context.t('aiReading'),
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w500,
                                    ),
                                  ),
                                ),
                                if (scan['ai']['confidence'] != null)
                                  StatusChip(
                                    '${context.t('aiConfidence')} ${((scan['ai']['confidence'] as num) * 100).round()}%',
                                    color: AppColors.sageDeep,
                                  ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            Text(
                              scan['ai']['summary'] ?? '',
                              style: const TextStyle(
                                color: AppColors.ink2,
                                height: 1.5,
                              ),
                            ),
                            const SizedBox(height: 10),
                            OutlinedButton.icon(
                              key: const Key('spec-edit'),
                              onPressed:
                                  _busy || scan['ai']['spec']?['type'] == null
                                  ? null
                                  : () async {
                                      final spec = Map<String, dynamic>.from(
                                        scan['ai']['spec'],
                                      );
                                      final res = await Navigator.of(context)
                                          .push<Map<String, dynamic>>(
                                            MaterialPageRoute(
                                              builder: (_) => SpecFormScreen(
                                                productId: scan['product_id'],
                                                type: spec['type'],
                                                scanId: scan['id'],
                                                initial: spec,
                                              ),
                                            ),
                                          );
                                      if (res != null) _poll();
                                    },
                              icon: const Icon(
                                PhosphorIconsRegular.pencilSimple,
                                size: 18,
                              ),
                              label: Text(context.t('fixAnswers')),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 12),
                    ],
                    _Calibration(calibration: scan['calibration']),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        for (final (key, icon) in [
                          ('flip', PhosphorIconsRegular.flipHorizontal),
                          ('turn', PhosphorIconsRegular.arrowCounterClockwise),
                          ('front_back', PhosphorIconsRegular.arrowsLeftRight),
                        ])
                          OutlinedButton.icon(
                            onPressed: _busy
                                ? null
                                : () => _post('adjust', {
                                    'corrections': [
                                      ...(scan['corrections'] as List),
                                      key,
                                    ],
                                  }),
                            icon: Icon(icon, size: 18),
                            label: Text(
                              context.t(
                                key == 'front_back' ? 'frontBack' : key,
                              ),
                            ),
                          ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    Row(
                      children: [
                        Expanded(
                          child: FilledButton.icon(
                            key: const Key('scan-approve'),
                            onPressed: _busy || scan['can_approve'] != true
                                ? null
                                : () => _post('approve'),
                            icon: const Icon(PhosphorIconsRegular.check),
                            label: Text(context.t('approve')),
                          ),
                        ),
                        const SizedBox(width: 8),
                        OutlinedButton(
                          onPressed: _busy ? null : () => _post('reject'),
                          child: Text(context.t('reject')),
                        ),
                      ],
                    ),
                  ],
                  if (_error != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 12),
                      child: Text(
                        _error!,
                        style: const TextStyle(color: AppColors.bad),
                      ),
                    ),
                  const SizedBox(height: 8),
                  Text(
                    '${scan['provider']}'.toUpperCase(),
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 11,
                      letterSpacing: 1,
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}

class _Steps extends StatelessWidget {
  const _Steps({required this.current, required this.steps});

  final String current;
  final List<String> steps;

  @override
  Widget build(BuildContext context) {
    final index = steps.indexOf(current);
    final failed = index < 0 && current != 'approved';
    return Row(
      children: [
        for (var i = 0; i < steps.length; i++) ...[
          Expanded(
            child: Container(
              height: 5,
              decoration: BoxDecoration(
                color: failed
                    ? AppColors.bad.withValues(alpha: 0.4)
                    : (i <= index || current == 'approved'
                          ? AppColors.ink
                          : AppColors.line),
                borderRadius: BorderRadius.circular(4),
              ),
            ),
          ),
          if (i < steps.length - 1) const SizedBox(width: 4),
        ],
      ],
    );
  }
}

class _Calibration extends StatelessWidget {
  const _Calibration({required this.calibration});

  final Map<String, dynamic>? calibration;

  @override
  Widget build(BuildContext context) {
    final c = calibration;
    if (c == null) return const SizedBox();
    final ok = c['within_tolerance'] == true;
    final m = c['measured_cm'], d = c['deviation_pct'];
    String fmt(String k) =>
        '${(m[k] as num).round()} ${context.t('cm')}  (${(d[k] as num) >= 0 ? '+' : ''}${d[k]}%)';
    return Glass(
      strong: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                ok ? PhosphorIconsFill.sealCheck : PhosphorIconsRegular.ruler,
                color: ok ? AppColors.ok : AppColors.bad,
              ),
              const SizedBox(width: 8),
              Text(
                context.t('measured'),
                style: const TextStyle(fontWeight: FontWeight.w500),
              ),
            ],
          ),
          const SizedBox(height: 8),
          for (final k in ['length', 'width', 'height'])
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Row(
                children: [
                  Text(
                    context.t(k),
                    style: const TextStyle(color: AppColors.muted),
                  ),
                  const Spacer(),
                  Text(fmt(k)),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
