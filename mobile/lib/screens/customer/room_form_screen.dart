import 'dart:convert';
import 'dart:io' show File;

import 'package:apple_spatial_capture/apple_spatial_capture.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';

const roomTypes = ['bedroom', 'living-room', 'dining-room', 'office', 'kids-room'];
const walls = ['north', 'east', 'south', 'west'];

/// Android room scan (ARCore, android/.../RoomScanActivity.kt).
const _arcore = MethodChannel('smartroom/arcore');

/// Whether this device can scan rooms: Apple RoomPlan (iPhone/iPad with LiDAR)
/// or ARCore on Android (most recent phones, no LiDAR needed).
Future<bool> roomScanSupported() async {
  if (kIsWeb) return false;
  try {
    if (defaultTargetPlatform == TargetPlatform.android) return await _arcore.invokeMethod<bool>('isSupported') ?? false;
    if (defaultTargetPlatform == TargetPlatform.iOS) return await AppleSpatialCapture.platform.isRoomPlanSupported();
  } catch (_) {}
  return false;
}

/// Scans the room (RoomPlan on iOS, ARCore on Android), then imports it
/// (dimensions, doors, windows, and on Android the measured colors).
/// Returns the created room, or null when cancelled.
Future<Map<String, dynamic>?> scanRoomWithLidar(BuildContext context, {required String name, required String type}) async {
  final api = context.read<Session>().api;
  if (defaultTargetPlatform == TargetPlatform.android) {
    final json = await _arcore.invokeMethod<String>('scanRoom', {'lang': context.read<Session>().locale});
    if (json == null) return null;
    final scan = jsonDecode(json) as Map<String, dynamic>;
    final res = await api.post('/rooms/import', {
      'name': name,
      'room_type': type,
      'floor_plan': {'walls': scan['walls'], 'openings': scan['openings'], 'source': 'arcore'},
      if (scan['wall_color'] != null) 'wall_color': scan['wall_color'],
      if (scan['floor_color'] != null) 'floor_color': scan['floor_color'],
    });
    return res['data'] as Map<String, dynamic>;
  }
  final usdzPath = await AppleSpatialCapture.platform.startRoomPlanCapture();
  if (usdzPath == null) return null;
  // The plugin writes RoomPlan's CapturedRoom JSON next to the 3D export.
  final jsonFile = File(usdzPath.replaceFirst(RegExp(r'\.usdz$'), '.json'));
  final captured = jsonDecode(await jsonFile.readAsString());
  final res = await api.post('/rooms/import', {'name': name, 'room_type': type, 'captured_room': captured});
  return res['data'] as Map<String, dynamic>;
}

/// Create (or correct) a room: dimensions, doors and windows on a live plan,
/// and photos for the real wall and floor colors.
class RoomFormScreen extends StatefulWidget {
  const RoomFormScreen({super.key, this.room});

  final Map<String, dynamic>? room;

  @override
  State<RoomFormScreen> createState() => _RoomFormScreenState();
}

class _Opening {
  _Opening({required this.type, this.wall = 'north', this.position = 40, this.width = 90, this.height = 210, this.sill = 0});

  String type;
  String wall;
  double position, width, height, sill;

  Map<String, dynamic> toJson() => {
        'opening_type': type,
        'wall_id': wall,
        'position_x': position,
        'position_y': type == 'door' ? 0 : sill,
        'width': width,
        'height': height,
      };
}

class _RoomFormScreenState extends State<RoomFormScreen> {
  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.room?['name'] ?? '');
  late final _length = TextEditingController(text: _cm('length', '400'));
  late final _width = TextEditingController(text: _cm('width', '350'));
  late final _height = TextEditingController(text: _cm('height', '270'));
  late String _type = widget.room?['room_type'] ?? 'bedroom';
  late final List<_Opening> _openings = [
    for (final o in (widget.room?['openings'] as List? ?? []))
      _Opening(type: o['opening_type'], wall: o['wall_id'], position: (o['position_x'] as num).toDouble(), width: (o['width'] as num).toDouble(),
          height: (o['height'] as num).toDouble(), sill: (o['position_y'] as num).toDouble()),
  ];
  List<UploadFile> _photos = [];
  bool _busy = false;
  bool _scanSupported = false;
  String? _error;

  String _cm(String key, String fallback) {
    final v = widget.room?['dimensions']?[key];
    return v == null ? fallback : (v as num).round().toString();
  }

  double get _l => double.tryParse(_length.text) ?? 0;
  double get _w => double.tryParse(_width.text) ?? 0;

  @override
  void initState() {
    super.initState();
    roomScanSupported().then((v) => mounted ? setState(() => _scanSupported = v) : null);
  }

  Future<void> _scan() async {
    if (_name.text.trim().isEmpty) _name.text = context.tr(_type);
    setState(() { _busy = true; _error = null; });
    try {
      final room = await scanRoomWithLidar(context, name: _name.text.trim(), type: _type);
      if (room != null && mounted) {
        final withColors = await _uploadPhotos(room);
        if (mounted) Navigator.of(context).pop(withColors);
      }
    } catch (e) {
      setState(() => _error = errorText(context, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<Map<String, dynamic>> _uploadPhotos(Map<String, dynamic> room) async {
    if (_photos.isEmpty) return room;
    final res = await context.read<Session>().api.multipart('/rooms/${room['id']}/photos', files: {'photos[]': _photos});
    return res['data'];
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() { _busy = true; _error = null; });
    final api = context.read<Session>().api;
    final body = {
      'name': _name.text.trim(),
      'room_type': _type,
      'length': _l,
      'width': _w,
      'height': double.parse(_height.text),
      'openings': _openings.map((o) => o.toJson()).toList(),
    };
    try {
      final res = widget.room == null ? await api.post('/rooms', body) : await api.put('/rooms/${widget.room!['id']}', body);
      final room = await _uploadPhotos(res['data']);
      if (mounted) Navigator.of(context).pop(room);
    } on ApiException catch (e) {
      setState(() => _error = e.fieldErrors.values.isNotEmpty ? e.fieldErrors.values.first : e.message);
    } catch (e) {
      setState(() => _error = errorText(context, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _addOpening(String type) => setState(() => _openings.add(
        type == 'door' ? _Opening(type: 'door', wall: 'south') : _Opening(type: 'window', wall: 'north', width: 120, height: 120, sill: 100),
      ));

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.t(widget.room == null ? 'newRoom' : 'edit'))),
      body: AppBackground(
        child: Form(
          key: _form,
          onChanged: () => setState(() {}),
          child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 40), children: [
            Glass(
              strong: true,
              child: Column(children: [
                TextFormField(controller: _name, decoration: InputDecoration(labelText: context.t('roomName')),
                    validator: (v) => (v ?? '').trim().isEmpty ? context.tr('required') : null),
                const SizedBox(height: 12),
                Wrap(spacing: 8, runSpacing: 8, children: [
                  for (final t in roomTypes)
                    ChoiceChip(
                      label: Text(context.t(t)),
                      selected: _type == t,
                      labelStyle: TextStyle(color: _type == t ? Colors.white : AppColors.ink),
                      showCheckmark: false,
                      onSelected: (_) => setState(() => _type = t),
                    ),
                ]),
              ]),
            ),
            if (widget.room == null && _scanSupported) ...[
              const SizedBox(height: 12),
              Glass(
                onTap: _busy ? null : _scan,
                child: Row(children: [
                  const Icon(PhosphorIconsFill.cube, size: 30, color: AppColors.wood),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(context.t('scanRoom'), style: const TextStyle(fontWeight: FontWeight.w500)),
                      Text(context.t('scanRoomBody'), style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                    ]),
                  ),
                  const Icon(PhosphorIconsRegular.caretRight),
                ]),
              ),
            ],
            SectionTitle(context.t('dimensions')),
            Glass(
              strong: true,
              child: Row(children: [
                Expanded(child: NumberField(controller: _length, label: context.t('length'), suffix: context.t('cm'))),
                const SizedBox(width: 8),
                Expanded(child: NumberField(controller: _width, label: context.t('width'), suffix: context.t('cm'))),
                const SizedBox(width: 8),
                Expanded(child: NumberField(controller: _height, label: context.t('height'), suffix: context.t('cm'))),
              ]),
            ),
            SectionTitle(context.t('openings')),
            if (_l > 0 && _w > 0)
              Glass(
                strong: true,
                padding: const EdgeInsets.all(12),
                child: AspectRatio(aspectRatio: 1.4, child: CustomPaint(painter: _PlanPainter(_l, _w, _openings, context))),
              ),
            const SizedBox(height: 10),
            for (var i = 0; i < _openings.length; i++) ...[
              _OpeningEditor(
                opening: _openings[i],
                onChanged: () => setState(() {}),
                onRemove: () => setState(() => _openings.removeAt(i)),
              ),
              const SizedBox(height: 8),
            ],
            Row(children: [
              Expanded(child: OutlinedButton.icon(onPressed: () => _addOpening('door'), icon: const Icon(PhosphorIconsRegular.door), label: Text(context.t('addDoor')))),
              const SizedBox(width: 8),
              Expanded(child: OutlinedButton.icon(onPressed: () => _addOpening('window'), icon: const Icon(PhosphorIconsRegular.frameCorners), label: Text(context.t('addWindow')))),
            ]),
            SectionTitle(context.t('roomPhotos')),
            Glass(
              strong: true,
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(context.t('roomPhotosBody'), style: const TextStyle(color: AppColors.muted, fontSize: 13)),
                const SizedBox(height: 10),
                Row(children: [
                  OutlinedButton.icon(
                    onPressed: () async {
                      final picked = await MediaPicker.images();
                      setState(() => _photos = [..._photos, ...picked].take(6).toList());
                    },
                    icon: const Icon(PhosphorIconsRegular.camera),
                    label: Text(context.t('addPhotos')),
                  ),
                  const SizedBox(width: 10),
                  if (_photos.isNotEmpty) Text('${_photos.length} ${context.t('photosSelected')}', style: const TextStyle(color: AppColors.muted)),
                ]),
                if (widget.room?['appearance']?['from_photos'] == true) ...[
                  const SizedBox(height: 10),
                  _ColorsRow(appearance: widget.room!['appearance']),
                ],
              ]),
            ),
            if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: AppColors.bad))),
            const SizedBox(height: 18),
            FilledButton(
              key: const Key('room-save'),
              onPressed: _busy ? null : _save,
              child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(context.t('saveRoom')),
            ),
          ]),
        ),
      ),
    );
  }
}

class _ColorsRow extends StatelessWidget {
  const _ColorsRow({required this.appearance});

  final Map<String, dynamic> appearance;

  Color _c(String hex) => Color(int.parse('FF${hex.substring(1)}', radix: 16));

  @override
  Widget build(BuildContext context) => Row(children: [
        const Icon(PhosphorIconsRegular.palette, size: 18, color: AppColors.ok),
        const SizedBox(width: 6),
        Text(context.t('colorsDetected'), style: const TextStyle(color: AppColors.ok, fontSize: 13)),
        const SizedBox(width: 10),
        for (final hex in [appearance['wall_color'], appearance['floor_color']])
          Container(
            margin: const EdgeInsetsDirectional.only(end: 6),
            width: 22,
            height: 22,
            decoration: BoxDecoration(color: _c(hex), borderRadius: BorderRadius.circular(7), border: Border.all(color: AppColors.line)),
          ),
      ]);
}

class _OpeningEditor extends StatelessWidget {
  const _OpeningEditor({required this.opening, required this.onChanged, required this.onRemove});

  final _Opening opening;
  final VoidCallback onChanged;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    Widget num(String label, double value, void Function(double) set) => Expanded(
          child: TextFormField(
            initialValue: value.round().toString(),
            keyboardType: TextInputType.number,
            decoration: InputDecoration(labelText: label, isDense: true, suffixText: context.t('cm')),
            onChanged: (v) {
              final d = double.tryParse(v);
              if (d != null) {
                set(d);
                onChanged();
              }
            },
          ),
        );
    return Glass(
      strong: true,
      padding: const EdgeInsets.all(12),
      child: Column(children: [
        Row(children: [
          Icon(opening.type == 'door' ? PhosphorIconsRegular.door : PhosphorIconsRegular.frameCorners, color: AppColors.wood),
          const SizedBox(width: 8),
          Text(context.t(opening.type), style: const TextStyle(fontWeight: FontWeight.w500)),
          const Spacer(),
          DropdownButton<String>(
            value: opening.wall,
            underline: const SizedBox(),
            items: [for (final w in walls) DropdownMenuItem(value: w, child: Text('${context.t('wall')}: ${context.t(w)}'))],
            onChanged: (w) {
              opening.wall = w!;
              onChanged();
            },
          ),
          IconButton(onPressed: onRemove, icon: const Icon(PhosphorIconsRegular.x, size: 20)),
        ]),
        const SizedBox(height: 6),
        Row(children: [
          num(context.t('fromStart'), opening.position, (v) => opening.position = v),
          const SizedBox(width: 8),
          num(context.t('width'), opening.width, (v) => opening.width = v),
        ]),
        const SizedBox(height: 8),
        Row(children: [
          num(context.t('height'), opening.height, (v) => opening.height = v),
          const SizedBox(width: 8),
          if (opening.type == 'window') num(context.t('sill'), opening.sill, (v) => opening.sill = v) else const Spacer(),
        ]),
      ]),
    );
  }
}

/// Top-down plan: north at the top, x to the right; doors and windows on their walls.
class _PlanPainter extends CustomPainter {
  _PlanPainter(this.length, this.width, this.openings, this.context);

  final double length, width;
  final List<_Opening> openings;
  final BuildContext context;

  @override
  void paint(Canvas canvas, Size size) {
    const pad = 22.0;
    final scale = ((size.width - pad * 2) / length).clamp(0.0, (size.height - pad * 2) / width);
    final w = length * scale, h = width * scale;
    final origin = Offset((size.width - w) / 2, (size.height - h) / 2);
    final rect = origin & Size(w, h);
    canvas.drawRRect(RRect.fromRectAndRadius(rect, const Radius.circular(4)), Paint()..color = const Color(0xFFF3EEE7));
    canvas.drawRect(rect, Paint()
      ..color = AppColors.ink
      ..style = PaintingStyle.stroke
      ..strokeWidth = 4);

    for (final o in openings) {
      final along = o.position * scale, len = o.width * scale;
      late Offset a, b;
      switch (o.wall) {
        case 'north':
          a = origin + Offset(along, 0); b = a + Offset(len, 0);
        case 'south':
          a = origin + Offset(along, h); b = a + Offset(len, 0);
        case 'west':
          a = origin + Offset(0, along); b = a + Offset(0, len);
        default:
          a = origin + Offset(w, along); b = a + Offset(0, len);
      }
      final color = o.type == 'door' ? AppColors.wood : const Color(0xFF5B9BD5);
      canvas.drawLine(a, b, Paint()
        ..color = const Color(0xFFF3EEE7)
        ..strokeWidth = 6);
      canvas.drawLine(a, b, Paint()
        ..color = color
        ..strokeWidth = o.type == 'door' ? 3 : 5
        ..strokeCap = StrokeCap.round);
      if (o.type == 'door') {
        // Swing arc into the room.
        final inward = switch (o.wall) { 'north' => const Offset(0, 1), 'south' => const Offset(0, -1), 'west' => const Offset(1, 0), _ => const Offset(-1, 0) };
        canvas.drawLine(a, a + inward * len, Paint()
          ..color = color.withValues(alpha: 0.6)
          ..strokeWidth = 1.5);
      }
    }
    final style = const TextStyle(fontSize: 11, color: AppColors.muted, fontWeight: FontWeight.w500);
    void label(String text, Offset at) {
      final tp = TextPainter(text: TextSpan(text: text, style: style), textDirection: TextDirection.ltr)..layout();
      tp.paint(canvas, at - Offset(tp.width / 2, tp.height / 2));
    }
    label('${length.round()} ${L10n.tr(Localizations.localeOf(context).languageCode, 'cm')}', Offset(origin.dx + w / 2, origin.dy - 11));
    label(L10n.tr(Localizations.localeOf(context).languageCode, 'north'), Offset(origin.dx + w / 2, origin.dy + 14));
    label('${width.round()}', Offset(origin.dx - 12, origin.dy + h / 2));
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => true;
}
