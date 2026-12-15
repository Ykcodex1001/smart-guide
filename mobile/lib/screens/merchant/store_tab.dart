import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';

/// Create or edit the merchant's store profile.
class StoreTab extends StatefulWidget {
  const StoreTab({super.key});

  @override
  State<StoreTab> createState() => _StoreTabState();
}

class _StoreTabState extends State<StoreTab> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _description = TextEditingController();
  final _address = TextEditingController();
  final _wilaya = TextEditingController();
  final _phone = TextEditingController();
  Map<String, dynamic>? _store;
  List<UploadFile> _logo = [], _cover = [];
  bool _loaded = false, _busy = false;
  String? _error;

  Api get _api => context.read<Session>().api;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      _store = (await _api.get('/merchant/store'))['data'];
      _name.text = _store!['store_name'] ?? '';
      _description.text = _store!['description'] ?? '';
      _address.text = _store!['address'] ?? '';
      _wilaya.text = _store!['wilaya'] ?? '';
      _phone.text = _store!['phone'] ?? '';
    } on ApiException catch (e) {
      if (e.status != 404) _error = e.message;
    }
    if (mounted) setState(() => _loaded = true);
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() { _busy = true; _error = null; });
    try {
      final fields = {
        'store_name': _name.text.trim(),
        'description': _description.text.trim(),
        'address': _address.text.trim(),
        'wilaya': _wilaya.text.trim(),
        'phone': _phone.text.trim(),
      };
      final files = {if (_logo.isNotEmpty) 'logo': _logo, if (_cover.isNotEmpty) 'cover_image': _cover};
      final res = await _api.multipart('/merchant/store', fields: fields, files: files, method: _store == null ? 'POST' : 'PUT');
      _store = res['data'];
      _logo = [];
      _cover = [];
      if (mounted) showMessage(context, context.tr('save'));
    } on ApiException catch (e) {
      setState(() => _error = e.fieldErrors.values.isNotEmpty ? e.fieldErrors.values.first : e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!_loaded) return const Center(child: CircularProgressIndicator(strokeWidth: 2.5, color: AppColors.sage));
    return SafeArea(
      bottom: false,
      child: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 110), children: [
          Text(context.t(_store == null ? 'createStore' : 'myStore'), style: Theme.of(context).textTheme.headlineMedium),
          const SizedBox(height: 14),
          if (_store?['cover_image'] != null) ...[NetImage(_store!['cover_image'], aspect: 2.4, radius: 20), const SizedBox(height: 12)],
          Glass(
            strong: true,
            child: Column(children: [
              TextFormField(key: const Key('store-name'), controller: _name, decoration: InputDecoration(labelText: context.t('storeName')),
                  validator: (v) => (v ?? '').trim().isEmpty ? context.tr('required') : null),
              const SizedBox(height: 12),
              TextFormField(controller: _description, maxLines: 2, decoration: InputDecoration(labelText: context.t('description'))),
              const SizedBox(height: 12),
              Row(children: [
                Expanded(child: TextFormField(controller: _wilaya, decoration: InputDecoration(labelText: context.t('wilaya')))),
                const SizedBox(width: 8),
                Expanded(child: TextFormField(controller: _phone, keyboardType: TextInputType.phone, decoration: InputDecoration(labelText: context.t('phone')))),
              ]),
              const SizedBox(height: 12),
              TextFormField(controller: _address, decoration: InputDecoration(labelText: context.t('address'))),
            ]),
          ),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () async { final f = await MediaPicker.images(); if (f.isNotEmpty) setState(() => _logo = [f.first]); },
                icon: Icon(_logo.isEmpty ? PhosphorIconsRegular.image : PhosphorIconsRegular.check),
                label: Text(context.t('logo')),
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () async { final f = await MediaPicker.images(); if (f.isNotEmpty) setState(() => _cover = [f.first]); },
                icon: Icon(_cover.isEmpty ? PhosphorIconsRegular.panorama : PhosphorIconsRegular.check),
                label: Text(context.t('cover')),
              ),
            ),
          ]),
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: AppColors.bad))),
          const SizedBox(height: 18),
          FilledButton(
            key: const Key('store-save'),
            onPressed: _busy ? null : _save,
            child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(context.t('save')),
          ),
        ]),
      ),
    );
  }
}
