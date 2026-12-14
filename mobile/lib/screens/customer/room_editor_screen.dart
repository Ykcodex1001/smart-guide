import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../../widgets/view3d/view3d.dart';
import 'inquiry_sheet.dart';

/// Full-screen interactive 3D room (walk, move, rotate, replace, delete, add).
class RoomEditorScreen extends StatefulWidget {
  const RoomEditorScreen({super.key, required this.designId, required this.title});

  final int designId;
  final String title;

  @override
  State<RoomEditorScreen> createState() => _RoomEditorScreenState();
}

class _RoomEditorScreenState extends State<RoomEditorScreen> {
  bool _saved = false;

  @override
  Widget build(BuildContext context) {
    final session = context.read<Session>();
    return Scaffold(
      body: Stack(children: [
        Positioned.fill(
          child: View3D(
            url: Config.roomViewer(designId: widget.designId, token: session.token!, lang: session.locale),
            onEvent: (e) {
              if (e['type'] == 'saved') setState(() => _saved = true);
            },
          ),
        ),
        // Back and inquiry, floating at the bottom start so they never cover the editor's bars.
        PositionedDirectional(
          start: 12,
          bottom: 24,
          child: SafeArea(
            child: Row(children: [
              Glass(
                strong: true,
                radius: 16,
                padding: const EdgeInsets.all(10),
                onTap: () => Navigator.of(context).pop(_saved),
                child: const Icon(Icons.arrow_back_rounded),
              ),
              const SizedBox(width: 8),
              Glass(
                strong: true,
                radius: 16,
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                onTap: () => showInquirySheet(context, widget.designId),
                child: Row(children: [
                  const Icon(Icons.shopping_bag_outlined, size: 20, color: AppColors.ink),
                  const SizedBox(width: 6),
                  Text(context.t('sendInquiry'), style: const TextStyle(fontWeight: FontWeight.w600)),
                ]),
              ),
            ]),
          ),
        ),
      ]),
    );
  }
}
