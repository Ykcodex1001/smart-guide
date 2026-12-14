import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';

/// Purchase inquiry for a design: one inquiry per store is created by the API.
Future<void> showInquirySheet(BuildContext context, int designId) async {
  final message = TextEditingController();
  await showModalBottomSheet(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (sheet) => Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(sheet).viewInsets.bottom),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Glass(
          strong: true,
          radius: 26,
          padding: const EdgeInsets.all(20),
          child: _InquiryForm(designId: designId, message: message),
        ),
      ),
    ),
  );
}

class _InquiryForm extends StatefulWidget {
  const _InquiryForm({required this.designId, required this.message});

  final int designId;
  final TextEditingController message;

  @override
  State<_InquiryForm> createState() => _InquiryFormState();
}

class _InquiryFormState extends State<_InquiryForm> {
  bool _busy = false;

  Future<void> _send() async {
    setState(() => _busy = true);
    try {
      final res = await context.read<Session>().api.post('/inquiries', {'design_id': widget.designId, 'message': widget.message.text.trim()});
      if (!mounted) return;
      Navigator.of(context).pop();
      final count = (res['data'] as List).length;
      showMessage(context, '${context.tr('inquirySent')} ($count)');
    } catch (e) {
      if (mounted) showMessage(context, errorText(context, e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Center(child: Container(width: 40, height: 4, decoration: BoxDecoration(color: AppColors.line, borderRadius: BorderRadius.circular(4)))),
        const SizedBox(height: 16),
        Text(context.t('sendInquiry'), style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 12),
        TextField(controller: widget.message, maxLines: 3, decoration: InputDecoration(hintText: context.t('inquiryMessage'))),
        const SizedBox(height: 16),
        FilledButton(
          key: const Key('inquiry-send'),
          onPressed: _busy ? null : _send,
          child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(context.t('sendInquiry')),
        ),
      ]);
}
