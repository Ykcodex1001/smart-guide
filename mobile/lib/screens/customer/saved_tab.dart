import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../widgets/glass.dart';
import 'design_wizard.dart';
import 'inquiry_sheet.dart';
import 'room_editor_screen.dart';

class SavedTab extends StatefulWidget {
  const SavedTab({super.key});

  @override
  State<SavedTab> createState() => _SavedTabState();
}

class _SavedTabState extends State<SavedTab> {
  int _version = 0;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return SafeArea(
      bottom: false,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(padding: const EdgeInsets.fromLTRB(16, 12, 16, 8), child: Text(context.t('saved'), style: Theme.of(context).textTheme.headlineMedium)),
        Expanded(
          child: AsyncView(
            key: ValueKey(_version),
            load: () async => (await api.get('/designs'))['data'] as List,
            builder: (context, designs, reload) => designs.isEmpty
                ? EmptyState(icon: PhosphorIconsRegular.bookmarkSimple, text: context.t('noDesigns'))
                : RefreshIndicator(
                    onRefresh: () async => reload(),
                    child: ListView.separated(
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 110),
                      itemCount: designs.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 12),
                      itemBuilder: (context, i) {
                        final d = designs[i];
                        return DesignCard(
                          design: d,
                          onOpen: () async {
                            await Navigator.of(context).push(MaterialPageRoute(builder: (_) => RoomEditorScreen(designId: d['id'], title: d['name'])));
                            setState(() => _version++);
                          },
                          onInquiry: () => showInquirySheet(context, d['id']),
                          onDelete: () async {
                            await api.delete('/designs/${d['id']}');
                            setState(() => _version++);
                          },
                        );
                      },
                    ),
                  ),
          ),
        ),
      ]),
    );
  }
}
