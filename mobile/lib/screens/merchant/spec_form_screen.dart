import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/icons.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';

/// Questionnaire describing a piece of furniture for the 3D builder:
/// shape, counts, materials, colors, legs, handles. Prefilled with Claude's
/// reading when there is one; the merchant corrects it, the model is rebuilt.
/// Without photos it creates the model from the answers alone.
class SpecFormScreen extends StatefulWidget {
  const SpecFormScreen({
    super.key,
    required this.productId,
    required this.type,
    this.scanId,
    this.initial,
  });

  final int productId;

  /// Builder type (bed, sofa, wardrobe...), from the product's category.
  final String type;

  /// Existing photo -> 3D scan to correct; null creates a new one from the answers.
  final int? scanId;
  final Map<String, dynamic>? initial;

  @override
  State<SpecFormScreen> createState() => _SpecFormScreenState();
}

// --- labels (ar / fr / en) ----------------------------------------------------------------

const _labels = <String, List<String>>{
  // questions
  'title': ['أسئلة عن القطعة', 'Questions sur le meuble', 'About the piece'],
  'intro': [
    'أجب على هذه الأسئلة لنبني نموذجًا قريبًا من قطعتك الحقيقية. الأبعاد هي التي أدخلتها في المنتج.',
    'Répondez pour que le modèle ressemble à votre meuble. Les dimensions sont celles du produit.',
    'Answer these so the model looks like your piece. The dimensions are the product’s.',
  ],
  'fromAi': [
    'الأجوبة الحالية من قراءة الذكاء الاصطناعي للصور. صحّح ما ليس دقيقًا.',
    'Réponses lues par l’IA sur les photos. Corrigez ce qui ne va pas.',
    'Answers read by the AI from your photos. Fix anything wrong.',
  ],
  'shape': ['الشكل', 'Forme', 'Shape'],
  'main': ['الخامة الأساسية', 'Matière principale', 'Main material'],
  'second': [
    'الخامة الثانية (الإطار، الواجهة، القاعدة)',
    'Seconde matière (cadre, façade, piètement)',
    'Second material (frame, fronts, base)',
  ],
  'color': ['اللون', 'Couleur', 'Color'],
  'legs': ['الأرجل', 'Pieds', 'Legs'],
  'handles': ['المقابض', 'Poignées', 'Handles'],
  'build': ['أنشئ النموذج', 'Créer le modèle', 'Build the model'],
  'rebuild': [
    'أعد بناء النموذج',
    'Reconstruire le modèle',
    'Rebuild the model',
  ],
  // counts by type
  'count.sofa': [
    'عدد مساند الجلوس',
    'Nombre de coussins d’assise',
    'Seat cushions',
  ],
  'count.bed': [
    'عدد القنوات في رأس السرير',
    'Nombre de capitons verticaux',
    'Headboard channels',
  ],
  'count.wardrobe': ['عدد الأبواب', 'Nombre de portes', 'Doors'],
  'count.sideboard': ['عدد الأبواب', 'Nombre de portes', 'Doors'],
  'count.tv_unit': ['عدد الأبواب', 'Nombre de portes', 'Doors'],
  'count.dresser': [
    'عدد أعمدة الأدراج',
    'Colonnes de tiroirs',
    'Drawer columns',
  ],
  'count.shelf': ['عدد الخانات (أفقيًا)', 'Cases en largeur', 'Columns'],
  'rows.nightstand': ['عدد الأدراج', 'Nombre de tiroirs', 'Drawers'],
  'rows.dresser': ['صفوف الأدراج', 'Rangées de tiroirs', 'Drawer rows'],
  'rows.desk': ['عدد الأدراج', 'Nombre de tiroirs', 'Drawers'],
  'rows.vanity': ['عدد الأدراج', 'Nombre de tiroirs', 'Drawers'],
  'rows.shelf': ['عدد الرفوف', 'Nombre d’étagères', 'Shelves'],
  // shapes
  'boxy': [
    'مستقيم بمساند منفصلة',
    'Droit, coussins séparés',
    'Straight, separate cushions',
  ],
  'rounded': ['منحني ناعم', 'Arrondi, formes douces', 'Rounded, soft'],
  'panel': ['رأس سرير أملس', 'Tête de lit lisse', 'Plain headboard'],
  'channel': ['قنوات عمودية', 'Capitons verticaux', 'Vertical channels'],
  'cloud': ['منفوخ (نوع Cloud)', 'Matelassé bombé (Nuage)', 'Puffy (cloud)'],
  'rect': ['مستطيل', 'Rectangulaire', 'Rectangular'],
  'oval': ['بيضاوي', 'Ovale', 'Oval'],
  'round': ['دائري', 'Rond', 'Round'],
  'nesting': ['طاولتان متداخلتان', 'Gigognes', 'Nesting pair'],
  'fluted': ['واجهة مخددة (شرائح)', 'Façade cannelée', 'Fluted fronts'],
  'plain': ['واجهة ملساء', 'Façade lisse', 'Plain fronts'],
  // materials
  'boucle': ['بوكليه', 'Bouclette', 'Bouclé'],
  'linen': ['كتان', 'Lin', 'Linen'],
  'velvet': ['مخمل', 'Velours', 'Velvet'],
  'leather': ['جلد', 'Cuir', 'Leather'],
  'cotton': ['قطن', 'Coton', 'Cotton'],
  'oak': ['خشب البلوط', 'Chêne', 'Oak'],
  'light_oak': ['بلوط فاتح', 'Chêne clair', 'Light oak'],
  'walnut': ['خشب الجوز', 'Noyer', 'Walnut'],
  'lacquer': ['طلاء لامع', 'Laqué', 'Lacquer'],
  'marble': ['رخام', 'Marbre', 'Marble'],
  // legs
  'none': ['بدون', 'Aucun', 'None'],
  'wood_tapered': ['خشب مدبب', 'Bois fuselé', 'Tapered wood'],
  'wood_block': ['خشب مربع', 'Bois carré', 'Square wood'],
  'metal_black': ['معدن أسود', 'Métal noir', 'Black metal'],
  'metal_gold': ['معدن ذهبي', 'Métal doré', 'Gold metal'],
  'plinth': ['قاعدة كاملة', 'Socle', 'Plinth'],
  // handles
  'bar_black': ['شريط أسود', 'Barre noire', 'Black bar'],
  'bar_gold': ['شريط ذهبي', 'Barre dorée', 'Gold bar'],
  'bar_wood': ['شريط خشبي', 'Barre bois', 'Wood bar'],
  'knob_gold': ['زر ذهبي', 'Bouton doré', 'Gold knob'],
  'knob_black': ['زر أسود', 'Bouton noir', 'Black knob'],
};

String _l(BuildContext context, String key) {
  final i = switch (context.read<Session>().locale) {
    'fr' => 1,
    'en' => 2,
    _ => 0,
  };
  return _labels[key]?[i] ?? key;
}

const _shapes = {
  'sofa': ['boxy', 'rounded'],
  'armchair': ['boxy', 'rounded'],
  'bed': ['panel', 'channel', 'cloud'],
  'dining_table': ['rect', 'oval', 'round'],
  'coffee_table': ['rect', 'round', 'oval', 'nesting'],
  'sideboard': ['plain', 'fluted'],
  'tv_unit': ['plain', 'fluted'],
};
const _withHandles = {
  'wardrobe',
  'nightstand',
  'dresser',
  'sideboard',
  'tv_unit',
  'desk',
  'vanity',
};
const _withLegs = {
  'sofa',
  'armchair',
  'nightstand',
  'dresser',
  'sideboard',
  'tv_unit',
  'desk',
  'dining_table',
  'coffee_table',
};
const _materials = [
  'boucle',
  'linen',
  'velvet',
  'leather',
  'oak',
  'light_oak',
  'walnut',
  'lacquer',
  'marble',
];
const _palette = [
  '#f2f0ea',
  '#e8e0d2',
  '#d8c7a6',
  '#c4b6a0',
  '#a99a86',
  '#8e9098',
  '#5a5c61',
  '#2b2b2b',
  '#cdbeaa',
  '#b88150',
  '#7a5238',
  '#6b4a33',
  '#c8553d',
  '#d9a441',
  '#8a9a73',
  '#1e5c58',
  '#5b7fa6',
  '#e3c9c4',
];

class _SpecFormScreenState extends State<SpecFormScreen> {
  late final Map<String, dynamic> _spec = {
    'shape': (_shapes[widget.type] ?? const ['plain']).first,
    'count': switch (widget.type) {
      'sofa' => 3,
      'bed' => 7,
      'wardrobe' => 3,
      'sideboard' || 'tv_unit' => 3,
      'dresser' => 2,
      'shelf' => 3,
      _ => 1,
    },
    'rows': switch (widget.type) {
      'nightstand' => 2,
      'dresser' => 3,
      'desk' => 3,
      'vanity' => 3,
      'shelf' => 4,
      _ => 1,
    },
    'main_material': const {'sofa', 'armchair', 'bed'}.contains(widget.type)
        ? 'boucle'
        : 'oak',
    'main_color': '#e8e0d2',
    'secondary_material': 'oak',
    'secondary_color': '#b88150',
    'legs': _withLegs.contains(widget.type) ? 'wood_tapered' : 'none',
    'handles': _withHandles.contains(widget.type) ? 'bar_black' : 'none',
    ...?widget.initial?.map((k, v) => MapEntry(k, v)),
  };
  bool _busy = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    final api = context.read<Session>().api;
    final answers = {
      for (final k in [
        'shape',
        'count',
        'rows',
        'main_material',
        'main_color',
        'secondary_material',
        'secondary_color',
        'legs',
        'handles',
      ])
        k: _spec[k],
    };
    try {
      final res = widget.scanId == null
          ? await api.post('/merchant/products/${widget.productId}/scan', {
              'method': 'form',
              'spec': answers,
            })
          : await api.post('/merchant/scans/${widget.scanId}/spec', {
              'spec': answers,
            });
      if (mounted) Navigator.of(context).pop(res['data']);
    } on ApiException catch (e) {
      setState(
        () => _error = e.fieldErrors.values.isNotEmpty
            ? e.fieldErrors.values.first
            : e.message,
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = widget.type;
    final shapes = _shapes[t];
    final countLabel =
        _labels.containsKey('count.$t') &&
            !(t == 'bed' && _spec['shape'] != 'channel')
        ? 'count.$t'
        : null;
    final rowsLabel = _labels.containsKey('rows.$t') ? 'rows.$t' : null;
    return Scaffold(
      appBar: AppBar(title: Text(_l(context, 'title'))),
      body: AppBackground(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 40),
          children: [
            Glass(
              strong: true,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    widget.initial != null
                        ? PhosphorIconsFill.sparkle
                        : PhosphorIconsRegular.lightbulb,
                    size: 18,
                    color: AppColors.orange,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      _l(context, widget.initial != null ? 'fromAi' : 'intro'),
                      style: const TextStyle(
                        color: AppColors.ink2,
                        height: 1.5,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (shapes != null)
              _Question(
                title: _l(context, 'shape'),
                child: _Choices(
                  keys: shapes,
                  value: _spec['shape'],
                  onChanged: (v) => setState(() => _spec['shape'] = v),
                ),
              ),
            if (countLabel != null)
              _Question(
                title: _l(context, countLabel),
                child: _Counter(
                  key: const Key('spec-count'),
                  value: _spec['count'] as int,
                  max: 12,
                  onChanged: (v) => setState(() => _spec['count'] = v),
                ),
              ),
            if (rowsLabel != null)
              _Question(
                title: _l(context, rowsLabel),
                child: _Counter(
                  key: const Key('spec-rows'),
                  value: _spec['rows'] as int,
                  max: 8,
                  onChanged: (v) => setState(() => _spec['rows'] = v),
                ),
              ),
            _Question(
              title: _l(context, 'main'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _Choices(
                    keys: _materials,
                    value: _spec['main_material'],
                    onChanged: (v) =>
                        setState(() => _spec['main_material'] = v),
                  ),
                  if (!const {
                    'oak',
                    'light_oak',
                    'walnut',
                    'marble',
                  }.contains(_spec['main_material'])) ...[
                    const SizedBox(height: 12),
                    _Swatches(
                      value: _spec['main_color'],
                      onChanged: (v) => setState(() => _spec['main_color'] = v),
                    ),
                  ],
                ],
              ),
            ),
            _Question(
              title: _l(context, 'second'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _Choices(
                    keys: _materials,
                    value: _spec['secondary_material'],
                    onChanged: (v) =>
                        setState(() => _spec['secondary_material'] = v),
                  ),
                  if (!const {
                    'oak',
                    'light_oak',
                    'walnut',
                    'marble',
                  }.contains(_spec['secondary_material'])) ...[
                    const SizedBox(height: 12),
                    _Swatches(
                      value: _spec['secondary_color'],
                      onChanged: (v) =>
                          setState(() => _spec['secondary_color'] = v),
                    ),
                  ],
                ],
              ),
            ),
            if (_withLegs.contains(t))
              _Question(
                title: _l(context, 'legs'),
                child: _Choices(
                  keys: const [
                    'none',
                    'wood_tapered',
                    'wood_block',
                    'metal_black',
                    'metal_gold',
                    'plinth',
                  ],
                  value: _spec['legs'],
                  onChanged: (v) => setState(() => _spec['legs'] = v),
                ),
              ),
            if (_withHandles.contains(t))
              _Question(
                title: _l(context, 'handles'),
                child: _Choices(
                  keys: const [
                    'none',
                    'bar_black',
                    'bar_gold',
                    'bar_wood',
                    'knob_gold',
                    'knob_black',
                  ],
                  value: _spec['handles'],
                  onChanged: (v) => setState(() => _spec['handles'] = v),
                ),
              ),
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  _error!,
                  style: const TextStyle(color: AppColors.bad),
                ),
              ),
            const SizedBox(height: 20),
            ActionButton(
              key: const Key('spec-submit'),
              label: _l(context, widget.scanId == null ? 'build' : 'rebuild'),
              icon: PhosphorIconsRegular.cube,
              busy: _busy,
              onPressed: _submit,
            ),
          ],
        ),
      ),
    );
  }
}

class _Question extends StatelessWidget {
  const _Question({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 14),
    child: Glass(
      strong: true,
      radius: 24,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 15),
          ),
          const SizedBox(height: 10),
          child,
        ],
      ),
    ),
  );
}

class _Choices extends StatelessWidget {
  const _Choices({
    required this.keys,
    required this.value,
    required this.onChanged,
  });

  final List<String> keys;
  final String? value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 8,
    runSpacing: 8,
    children: [
      for (final k in keys)
        ChoiceChip(
          key: Key('choice-$k'),
          label: Text(_l(context, k)),
          selected: value == k,
          onSelected: (_) => onChanged(k),
        ),
    ],
  );
}

class _Counter extends StatelessWidget {
  const _Counter({
    super.key,
    required this.value,
    required this.max,
    required this.onChanged,
  });

  final int value, max;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      IconButton.filledTonal(
        tooltip: '−',
        onPressed: value > 1 ? () => onChanged(value - 1) : null,
        icon: const Icon(PhosphorIconsRegular.minus),
      ),
      SizedBox(
        width: 48,
        child: Text(
          '$value',
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w500),
        ),
      ),
      IconButton.filledTonal(
        tooltip: '+',
        onPressed: value < max ? () => onChanged(value + 1) : null,
        icon: const Icon(PhosphorIconsRegular.plus),
      ),
    ],
  );
}

class _Swatches extends StatelessWidget {
  const _Swatches({required this.value, required this.onChanged});

  final String? value;
  final ValueChanged<String> onChanged;

  static Color _c(String hex) =>
      Color(int.parse('ff${hex.substring(1)}', radix: 16));

  @override
  Widget build(BuildContext context) {
    final colors = [
      ..._palette,
      if (value != null && !_palette.contains(value)) value!,
    ];
    return Wrap(
      spacing: 10,
      runSpacing: 10,
      children: [
        for (final hex in colors)
          Semantics(
            button: true,
            selected: hex == value,
            label: hex,
            child: GestureDetector(
              onTap: () => onChanged(hex),
              child: Container(
                width: 32,
                height: 32,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: _c(hex),
                  border: Border.all(color: AppColors.line),
                  boxShadow: hex == value
                      ? const [
                          BoxShadow(color: Colors.white, spreadRadius: 2),
                          BoxShadow(color: AppColors.sage, spreadRadius: 4),
                        ]
                      : null,
                ),
              ),
            ),
          ),
      ],
    );
  }
}
