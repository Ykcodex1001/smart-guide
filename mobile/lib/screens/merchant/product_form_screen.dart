import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';

/// Create or edit a product: name, category, price (DZD), real dimensions (cm), images, stock.
class ProductFormScreen extends StatefulWidget {
  const ProductFormScreen({super.key, this.product});

  final Map<String, dynamic>? product;

  @override
  State<ProductFormScreen> createState() => _ProductFormScreenState();
}

class _ProductFormScreenState extends State<ProductFormScreen> {
  final _form = GlobalKey<FormState>();
  late final p = widget.product;
  late final _name = TextEditingController(text: p?['name'] ?? '');
  late final _description = TextEditingController(text: p?['description'] ?? '');
  late final _price = TextEditingController(text: p == null ? '' : '${(p!['price'] as num).round()}');
  late final _length = TextEditingController(text: _dim('length'));
  late final _width = TextEditingController(text: _dim('width'));
  late final _height = TextEditingController(text: _dim('height'));
  late final _stock = TextEditingController(text: p?['stock_quantity']?.toString() ?? '');
  late int? _categoryId = p?['category_id'];
  late bool _showStock = p?['show_stock'] ?? false;
  List<UploadFile> _images = [];
  bool _busy = false;
  String? _error;

  String _dim(String k) => p == null ? '' : '${(p!['dimensions'][k] as num).round()}';

  Future<void> _save() async {
    if (!_form.currentState!.validate() || _categoryId == null) {
      if (_categoryId == null) setState(() => _error = '${context.tr('category')}: ${context.tr('required')}');
      return;
    }
    setState(() { _busy = true; _error = null; });
    final api = context.read<Session>().api;
    final fields = {
      'name': _name.text.trim(),
      'category_id': _categoryId,
      'description': _description.text.trim(),
      'price': _price.text,
      'length': _length.text,
      'width': _width.text,
      'height': _height.text,
      'show_stock': _showStock,
      if (_stock.text.isNotEmpty) 'stock_quantity': _stock.text,
    };
    try {
      final res = p == null
          ? await api.multipart('/merchant/products', fields: fields, files: {'images[]': _images})
          : await api.multipart('/merchant/products/${p!['id']}', fields: fields, files: {'images[]': _images}, method: 'PUT');
      if (mounted) Navigator.of(context).pop(res['data']);
    } on ApiException catch (e) {
      setState(() => _error = e.fieldErrors.values.isNotEmpty ? e.fieldErrors.values.first : e.message);
    } catch (e) {
      setState(() => _error = errorText(context, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      appBar: AppBar(title: Text(context.t(p == null ? 'addProduct' : 'editProduct'))),
      body: AppBackground(
        child: Form(
          key: _form,
          child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 40), children: [
            Glass(
              strong: true,
              child: Column(children: [
                TextFormField(controller: _name, decoration: InputDecoration(labelText: context.t('productName')),
                    validator: (v) => (v ?? '').trim().isEmpty ? context.tr('required') : null),
                const SizedBox(height: 12),
                AsyncView(
                  load: () async {
                    final cats = (await api.get('/categories'))['data'] as List;
                    return [for (final c in cats) ...(c['children'] as List).map((ch) => {...ch, 'parent': c['name']})];
                  },
                  builder: (context, cats, _) => DropdownButtonFormField<int>(
                    initialValue: _categoryId,
                    decoration: InputDecoration(labelText: context.t('category')),
                    items: [for (final c in cats) DropdownMenuItem(value: c['id'] as int, child: Text('${c['parent']} › ${c['name']}'))],
                    onChanged: (v) => setState(() => _categoryId = v),
                  ),
                ),
                const SizedBox(height: 12),
                NumberField(controller: _price, label: context.t('price'), suffix: context.t('dzd'), decimal: false),
                const SizedBox(height: 12),
                TextFormField(controller: _description, maxLines: 3, decoration: InputDecoration(labelText: context.t('description'))),
              ]),
            ),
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
            SectionTitle(context.t('images')),
            Glass(
              strong: true,
              child: Row(children: [
                OutlinedButton.icon(
                  onPressed: () async {
                    final picked = await MediaPicker.images();
                    setState(() => _images = [..._images, ...picked].take(10).toList());
                  },
                  icon: const Icon(PhosphorIconsRegular.imageSquare),
                  label: Text(context.t('addPhotos')),
                ),
                const SizedBox(width: 10),
                Text(_images.isEmpty ? '' : '${_images.length} ${context.t('photosSelected')}', style: const TextStyle(color: AppColors.muted)),
              ]),
            ),
            SectionTitle(context.t('stock')),
            Glass(
              strong: true,
              child: Column(children: [
                NumberField(controller: _stock, label: context.t('stock'), required: false, decimal: false),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  value: _showStock,
                  onChanged: (v) => setState(() => _showStock = v),
                  title: Text(context.t('showStock')),
                ),
              ]),
            ),
            if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: AppColors.bad))),
            const SizedBox(height: 18),
            FilledButton(
              key: const Key('product-save'),
              onPressed: _busy ? null : _save,
              child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(context.t('save')),
            ),
          ]),
        ),
      ),
    );
  }
}
