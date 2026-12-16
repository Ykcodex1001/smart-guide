import 'dart:async';

import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/config.dart';
import '../../core/icons.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';

/// Lets the user point the app at a server (local computer or hosted) and
/// checks it answers before saving.
Future<void> showServerSheet(BuildContext context) => showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => const _ServerSheet(),
    );

class _ServerSheet extends StatefulWidget {
  const _ServerSheet();

  @override
  State<_ServerSheet> createState() => _ServerSheetState();
}

class _ServerSheetState extends State<_ServerSheet> {
  late final _host = TextEditingController(text: Config.host);
  bool _busy = false;
  String? _error;

  Future<void> _save() async {
    final host = Config.normalize(_host.text);
    setState(() { _busy = true; _error = null; });
    try {
      final res = await http.get(Uri.parse('$host/api/v1/categories'), headers: {'Accept': 'application/json'}).timeout(const Duration(seconds: 8));
      if (res.statusCode != 200) throw Exception('HTTP ${res.statusCode}');
      if (!mounted) return;
      await context.read<Session>().setServer(host);
      if (mounted) Navigator.of(context).pop();
    } catch (_) {
      if (mounted) setState(() => _error = context.t('serverUnreachable'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.fromLTRB(12, 12, 12, 12 + MediaQuery.of(context).viewInsets.bottom),
        child: Glass(
          strong: true,
          color: Colors.white,
          radius: 32,
          padding: const EdgeInsets.fromLTRB(20, 20, 20, 16),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              const Icon(PhosphorIconsRegular.globeSimple, color: AppColors.sageDeep),
              const SizedBox(width: 8),
              Text(context.t('server'), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w500)),
            ]),
            const SizedBox(height: 6),
            Text(context.t('serverHelp'), style: const TextStyle(color: AppColors.muted, fontSize: 13, height: 1.5)),
            const SizedBox(height: 14),
            TextField(
              key: const Key('server-field'),
              controller: _host,
              keyboardType: TextInputType.url,
              textDirection: TextDirection.ltr,
              autocorrect: false,
              decoration: InputDecoration(hintText: 'http://192.168.1.20:8000', errorText: _error),
              onSubmitted: (_) => _save(),
            ),
            const SizedBox(height: 14),
            ActionButton(label: context.t('save'), busy: _busy, onPressed: _save),
            TextButton(
              onPressed: () async {
                await context.read<Session>().setServer(null);
                if (context.mounted) Navigator.of(context).pop();
              },
              child: Text(context.t('serverDefault')),
            ),
          ]),
        ),
      );
}
