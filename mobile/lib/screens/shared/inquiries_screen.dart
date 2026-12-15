import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/common.dart';
import '../../widgets/glass.dart';

/// Inquiries: what a customer sent, or what a merchant's store received.
class InquiriesList extends StatefulWidget {
  const InquiriesList({super.key, this.padding = const EdgeInsets.fromLTRB(16, 4, 16, 110)});

  final EdgeInsets padding;

  @override
  State<InquiriesList> createState() => _InquiriesListState();
}

class _InquiriesListState extends State<InquiriesList> {
  int _version = 0;

  @override
  Widget build(BuildContext context) {
    final session = context.read<Session>();
    return AsyncView(
      key: ValueKey(_version),
      load: () async => (await session.api.get('/inquiries'))['data'] as List,
      builder: (context, items, reload) => items.isEmpty
          ? EmptyState(icon: PhosphorIconsRegular.tray, text: context.t('noResults'))
          : ListView.separated(
              padding: widget.padding,
              itemCount: items.length,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (context, i) => _InquiryTile(
                inquiry: items[i],
                merchant: session.isMerchant,
                onChanged: () => setState(() => _version++),
              ),
            ),
    );
  }
}

class _InquiryTile extends StatelessWidget {
  const _InquiryTile({required this.inquiry, required this.merchant, required this.onChanged});

  final Map<String, dynamic> inquiry;
  final bool merchant;
  final VoidCallback onChanged;

  Future<void> _setStatus(BuildContext context, String status) async {
    try {
      await context.read<Session>().api.put('/inquiries/${inquiry['id']}', {'status': status});
      onChanged();
    } catch (e) {
      if (context.mounted) showMessage(context, errorText(context, e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final status = inquiry['status'] as String;
    final items = inquiry['items'] as List;
    final who = merchant ? inquiry['customer'] : inquiry['store'];
    return Glass(
      strong: true,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Text(merchant ? who['full_name'] : who['store_name'], style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 15)),
          ),
          StatusChip(context.t(status), color: inquiryStatusColor(status)),
        ]),
        const SizedBox(height: 4),
        Text('#${inquiry['id']} · ${items.length} ${context.t('items')}', style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
        const SizedBox(height: 10),
        for (final it in items)
          Padding(
            padding: const EdgeInsets.only(bottom: 6),
            child: Row(children: [
              SizedBox(width: 38, height: 38, child: NetImage(it['thumbnail_url'], radius: 10)),
              const SizedBox(width: 10),
              Expanded(child: Text('${it['name']}  ×${it['quantity']}', maxLines: 1, overflow: TextOverflow.ellipsis)),
              PriceText(it['subtotal'], style: const TextStyle(fontWeight: FontWeight.w500)),
            ]),
          ),
        const Divider(height: 18),
        Row(children: [
          Text(context.t('total'), style: const TextStyle(color: AppColors.muted)),
          const Spacer(),
          PriceText(inquiry['total_price'], style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 16)),
        ]),
        if ((inquiry['message'] ?? '').toString().isNotEmpty) ...[
          const SizedBox(height: 8),
          Text('“${inquiry['message']}”', style: const TextStyle(color: AppColors.ink2, fontStyle: FontStyle.italic)),
        ],
        const SizedBox(height: 12),
        Wrap(spacing: 8, runSpacing: 8, children: [
          if ((who['phone'] ?? '').toString().isNotEmpty)
            OutlinedButton.icon(onPressed: () => launchUrl(Uri(scheme: 'tel', path: who['phone'])), icon: const Icon(PhosphorIconsRegular.phone, size: 18), label: Text(context.t('call'))),
          if (merchant && status == 'pending') FilledButton(onPressed: () => _setStatus(context, 'contacted'), child: Text(context.t('markContacted'))),
          if (merchant && status != 'confirmed' && status != 'cancelled') OutlinedButton(onPressed: () => _setStatus(context, 'confirmed'), child: Text(context.t('confirm'))),
          if (status == 'pending' || status == 'contacted') TextButton(onPressed: () => _setStatus(context, 'cancelled'), child: Text(context.t('cancel'), style: const TextStyle(color: AppColors.bad))),
        ]),
      ]),
    );
  }
}
