import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../../widgets/common.dart';
import 'render_screen.dart';
import 'room_editor_screen.dart';
import 'room_form_screen.dart';

/// Room -> budget -> stores -> generated designs (real products only).
class DesignWizard extends StatefulWidget {
  const DesignWizard({super.key, required this.onSaved});

  final VoidCallback onSaved;

  @override
  State<DesignWizard> createState() => _DesignWizardState();
}

class _DesignWizardState extends State<DesignWizard> {
  int _step = 0;
  Map<String, dynamic>? _room;
  final _budget = TextEditingController(text: '250000');
  String _storeMode = 'all'; // all | one | multi
  final Set<int> _stores = {};
  List? _results;
  Map<String, dynamic>? _error;
  bool _busy = false;
  int _roomsVersion = 0;

  Api get _api => context.read<Session>().api;

  Future<void> _generate() async {
    setState(() { _busy = true; _error = null; _step = 3; });
    try {
      final res = await _api.post('/designs/generate', {
        'room_id': _room!['id'],
        'budget': double.parse(_budget.text),
        if (_storeMode != 'all') 'store_ids': _stores.toList(),
      });
      setState(() => _results = res['data']);
    } on ApiException catch (e) {
      setState(() { _results = null; _error = {'message': e.message, ...?e.body?['error']}; });
    } catch (e) {
      setState(() { _results = null; _error = {'message': errorText(context, e)}; });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final steps = ['stepRoom', 'stepBudget', 'stepStores', 'stepResult'];
    return SafeArea(
      bottom: false,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Row(children: [
            if (_step > 0) IconButton(onPressed: () => setState(() => _step = _step == 3 ? 2 : _step - 1), icon: const Icon(PhosphorIconsRegular.arrowLeft)),
            Text(context.t('designMyRoom'), style: Theme.of(context).textTheme.headlineMedium),
          ]),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(children: [
            for (var i = 0; i < steps.length; i++) ...[
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  AnimatedContainer(
                    duration: const Duration(milliseconds: 200),
                    height: 4,
                    decoration: BoxDecoration(color: i <= _step ? AppColors.sage : AppColors.line, borderRadius: BorderRadius.circular(4)),
                  ),
                  const SizedBox(height: 6),
                  Text(context.t(steps[i]), style: TextStyle(fontSize: 11.5, color: i <= _step ? AppColors.sageDeep : AppColors.muted, fontWeight: FontWeight.w500)),
                ]),
              ),
              if (i < steps.length - 1) const SizedBox(width: 6),
            ],
          ]),
        ),
        const SizedBox(height: 8),
        Expanded(child: AnimatedSwitcher(duration: const Duration(milliseconds: 200), child: KeyedSubtree(key: ValueKey(_step), child: _body()))),
      ]),
    );
  }

  Widget _body() => switch (_step) {
        0 => _roomStep(),
        1 => _budgetStep(),
        2 => _storesStep(),
        _ => _resultStep(),
      };

  Widget _roomStep() => AsyncView(
        key: ValueKey(_roomsVersion),
        load: () async => (await _api.get('/rooms'))['data'] as List,
        builder: (context, rooms, _) => ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 110), children: [
          Glass(
            key: const Key('new-room'),
            onTap: () async {
              final room = await Navigator.of(context).push<Map<String, dynamic>>(MaterialPageRoute(builder: (_) => const RoomFormScreen()));
              if (room != null) setState(() { _room = room; _roomsVersion++; _step = 1; });
            },
            child: Row(children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(color: AppColors.sageDeep, borderRadius: BorderRadius.circular(14)),
                child: const Icon(PhosphorIconsRegular.plus, color: Colors.white),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(context.t('newRoom'), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
                  Text(context.t('measureRoomBody'), style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                ]),
              ),
            ]),
          ),
          if (rooms.isNotEmpty) SectionTitle(context.t('myRooms')),
          for (final r in rooms) ...[
            _RoomTile(
              room: r,
              selected: _room?['id'] == r['id'],
              onTap: () => setState(() { _room = r; _step = 1; }),
              onEdit: () async {
                final updated = await Navigator.of(context).push<Map<String, dynamic>>(MaterialPageRoute(builder: (_) => RoomFormScreen(room: r)));
                if (updated != null) setState(() => _roomsVersion++);
              },
            ),
            const SizedBox(height: 10),
          ],
        ]),
      );

  Widget _budgetStep() => ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 110), children: [
        Glass(
          strong: true,
          padding: const EdgeInsets.all(20),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(context.t('budget'), style: Theme.of(context).textTheme.titleMedium),
            Text(context.t('budgetHint'), style: const TextStyle(color: AppColors.muted)),
            const SizedBox(height: 14),
            NumberField(controller: _budget, label: context.t('budget'), suffix: context.t('dzd'), decimal: false),
            const SizedBox(height: 12),
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final v in [100000, 200000, 300000, 500000])
                ActionChip(label: Text(formatMoney(v, context.read<Session>().locale)), onPressed: () => setState(() => _budget.text = '$v')),
            ]),
          ]),
        ),
        const SizedBox(height: 16),
        FilledButton(
          key: const Key('budget-next'),
          onPressed: () {
            if ((double.tryParse(_budget.text) ?? 0) >= 1000) setState(() => _step = 2);
          },
          child: Text(context.t('continue')),
        ),
      ]);

  Widget _storesStep() => AsyncView(
        load: () async => (await _api.get('/stores'))['data'] as List,
        builder: (context, stores, _) => ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 110), children: [
          SegmentedButton<String>(
            style: SegmentedButton.styleFrom(selectedBackgroundColor: AppColors.sage, selectedForegroundColor: Colors.white, backgroundColor: AppColors.glassStrong),
            segments: [
              ButtonSegment(value: 'all', label: Text(context.t('allStores'))),
              ButtonSegment(value: 'one', label: Text(context.t('oneStore'))),
              ButtonSegment(value: 'multi', label: Text(context.t('multiStores'))),
            ],
            selected: {_storeMode},
            showSelectedIcon: false,
            onSelectionChanged: (s) => setState(() {
              _storeMode = s.first;
              if (_storeMode == 'one' && _stores.length > 1) _stores.retainAll({_stores.first});
            }),
          ),
          const SizedBox(height: 12),
          if (_storeMode != 'all')
            for (final s in stores) ...[
              Glass(
                strong: true,
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                onTap: () => setState(() {
                  if (_storeMode == 'one') {
                    _stores..clear()..add(s['id']);
                  } else if (!_stores.remove(s['id'])) {
                    _stores.add(s['id']);
                  }
                }),
                child: Row(children: [
                  Icon(_stores.contains(s['id']) ? PhosphorIconsFill.checkCircle : PhosphorIconsRegular.circle, color: _stores.contains(s['id']) ? AppColors.sageDeep : AppColors.muted),
                  const SizedBox(width: 10),
                  Expanded(child: Text(s['store_name'], style: const TextStyle(fontWeight: FontWeight.w600))),
                  Text('${s['wilaya'] ?? ''} · ${s['products_count']} ${context.t('productsCount')}', style: const TextStyle(color: AppColors.muted, fontSize: 12)),
                ]),
              ),
              const SizedBox(height: 8),
            ],
          const SizedBox(height: 8),
          FilledButton.icon(
            key: const Key('generate'),
            onPressed: _storeMode != 'all' && _stores.isEmpty ? null : _generate,
            icon: const Icon(PhosphorIconsFill.sparkle),
            label: Text(context.t('generate')),
          ),
        ]),
      );

  Widget _resultStep() {
    if (_busy) {
      return Center(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          const CircularProgressIndicator(strokeWidth: 2.5, color: AppColors.sage),
          const SizedBox(height: 16),
          Text(context.t('generating'), style: const TextStyle(color: AppColors.muted)),
        ]),
      );
    }
    if (_error != null) {
      return EmptyState(icon: PhosphorIconsRegular.info, text: _error!['message'] ?? context.t('error'), action: context.t('retry'), onAction: () => setState(() => _step = 1));
    }
    final results = _results ?? [];
    return ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 110), children: [
      for (final d in results) ...[
        DesignCard(
          design: d,
          onOpen: () async {
            await Navigator.of(context).push(MaterialPageRoute(builder: (_) => RoomEditorScreen(designId: d['id'], title: d['name'])));
          },
          onSave: () async {
            await _api.put('/designs/${d['id']}', {'design_status': 'saved'});
            if (!mounted) return;
            showMessage(context, context.tr('designSaved'));
            widget.onSaved();
          },
        ),
        const SizedBox(height: 12),
      ],
    ]);
  }
}

class _RoomTile extends StatelessWidget {
  const _RoomTile({required this.room, required this.selected, required this.onTap, required this.onEdit});

  final Map<String, dynamic> room;
  final bool selected;
  final VoidCallback onTap;
  final VoidCallback onEdit;

  @override
  Widget build(BuildContext context) {
    final d = room['dimensions'];
    final look = room['appearance'] ?? {};
    Color c(String? hex, Color fallback) => hex == null ? fallback : Color(int.parse('FF${hex.substring(1)}', radix: 16));
    return Glass(
      strong: true,
      onTap: onTap,
      child: Row(children: [
        // Mini preview in the room's real colors.
        Container(
          width: 48,
          height: 48,
          decoration: BoxDecoration(color: c(look['floor_color'], const Color(0xFFC9A27A)), borderRadius: BorderRadius.circular(14),
              border: Border.all(color: c(look['wall_color'], const Color(0xFFEFE9E1)), width: 5)),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(room['name'], style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
            Text('${context.t(room['room_type'])} · ${(d['length'] as num).round()}×${(d['width'] as num).round()}×${(d['height'] as num).round()} ${context.t('cm')} · ${(room['openings'] as List).length} ${context.t('openings').toLowerCase()}',
                style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
          ]),
        ),
        IconButton(onPressed: onEdit, icon: const Icon(PhosphorIconsRegular.pencilSimple, size: 20)),
        if (selected) const Icon(PhosphorIconsFill.checkCircle),
      ]),
    );
  }
}

/// A design suggestion / saved design: thumbnails, total vs budget, per-store split.
class DesignCard extends StatelessWidget {
  const DesignCard({super.key, required this.design, required this.onOpen, this.onSave, this.onInquiry, this.onDelete});

  final Map<String, dynamic> design;
  final VoidCallback onOpen;
  final VoidCallback? onSave;
  final VoidCallback? onInquiry;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    final locale = context.watch<Session>().locale;
    final items = design['items'] as List;
    final over = design['over_budget'] == true;
    final used = (design['budget'] as num) > 0 ? ((design['total_price'] as num) / (design['budget'] as num)).clamp(0.0, 1.0) : 0.0;
    return Glass(
      strong: true,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text(design['name'], style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 16))),
          if (onDelete != null) IconButton(onPressed: onDelete, icon: const Icon(PhosphorIconsRegular.trash, size: 20, color: AppColors.muted)),
        ]),
        const SizedBox(height: 10),
        SizedBox(
          height: 58,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            itemCount: items.length,
            separatorBuilder: (_, _) => const SizedBox(width: 6),
            itemBuilder: (_, i) => ProductImage(items[i]['thumbnail_url'], size: 58, radius: 14, padding: 3),
          ),
        ),
        const SizedBox(height: 12),
        Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
          PriceText(design['total_price'], style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 21)),
          const SizedBox(width: 8),
          Text('/ ${formatMoney(design['budget'], locale)}', style: const TextStyle(color: AppColors.muted)),
          const Spacer(),
          Text('${items.length} ${context.t('items')}', style: const TextStyle(color: AppColors.muted)),
        ]),
        const SizedBox(height: 8),
        ClipRRect(
          borderRadius: BorderRadius.circular(4),
          child: LinearProgressIndicator(value: used, minHeight: 5, backgroundColor: AppColors.line, color: over ? AppColors.bad : AppColors.sage),
        ),
        const SizedBox(height: 6),
        Text(over ? context.t('overBudget') : '${context.t('remaining')}: ${formatMoney(design['remaining_budget'], locale)}',
            style: TextStyle(color: over ? AppColors.bad : AppColors.muted, fontSize: 12.5)),
        if ((design['by_store'] as List).length > 1) ...[
          const SizedBox(height: 8),
          Wrap(spacing: 6, runSpacing: 6, children: [
            for (final s in design['by_store'])
              StatusChip('${s['store_name']} · ${formatMoney(s['subtotal'], locale)}', color: AppColors.ink2),
          ]),
        ],
        const SizedBox(height: 14),
        Row(children: [
          Expanded(child: FilledButton.icon(key: Key('open3d-${design['id']}'), onPressed: onOpen, icon: const Icon(PhosphorIconsFill.cube, size: 18), label: Text(context.t('open3d')))),
          const SizedBox(width: 8),
          Tooltip(
            message: context.t('realPhoto'),
            child: OutlinedButton(
              key: Key('photo-${design['id']}'),
              style: OutlinedButton.styleFrom(minimumSize: const Size(50, 50), padding: EdgeInsets.zero),
              onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => RenderScreen(designId: design['id'], total: design['total_price']))),
              child: Semantics(label: context.t('realPhoto'), child: const Icon(PhosphorIconsFill.sparkle, size: 20, color: AppColors.orange)),
            ),
          ),
          if (onSave != null) ...[const SizedBox(width: 8), OutlinedButton(onPressed: onSave, child: Text(context.t('save')))],
          if (onInquiry != null) ...[const SizedBox(width: 8), OutlinedButton(onPressed: onInquiry, child: Text(context.t('sendInquiry')))],
        ]),
      ]),
    );
  }
}
