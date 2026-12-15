import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import '../../widgets/view3d/view3d.dart';
import 'inquiry_sheet.dart';
import 'render_screen.dart';

/// Full-screen interactive 3D room (walk, move, rotate, replace, delete, add).
class RoomEditorScreen extends StatefulWidget {
  const RoomEditorScreen({
    super.key,
    required this.designId,
    required this.title,
  });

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
      // The buttons sit in the bottom bar so messages appear above them, not on top.
      extendBody: true,
      body: View3D(
        url: Config.roomViewer(
          designId: widget.designId,
          token: session.token!,
          lang: session.locale,
        ),
        onEvent: (e) {
          if (e['type'] == 'saved') setState(() => _saved = true);
        },
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          // Leaves room for the editor's own "+" button on the other side.
          padding: const EdgeInsetsDirectional.fromSTEB(12, 0, 90, 22),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Glass(
                strong: true,
                radius: 16,
                padding: const EdgeInsets.all(10),
                label: MaterialLocalizations.of(context).backButtonTooltip,
                onTap: () => Navigator.of(context).pop(_saved),
                child: const Icon(PhosphorIconsRegular.arrowLeft),
              ),
              const SizedBox(width: 8),
              Glass(
                strong: true,
                radius: 16,
                padding: const EdgeInsets.all(10),
                label: context.t('realPhoto'),
                onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => RenderScreen(designId: widget.designId))),
                child: const Icon(PhosphorIconsFill.sparkle, color: AppColors.orange),
              ),
              const SizedBox(width: 8),
              Flexible(
                child: Glass(
                  strong: true,
                  radius: 16,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 10,
                  ),
                  onTap: () => showInquirySheet(context, widget.designId),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(
                        PhosphorIconsRegular.shoppingBagOpen,
                        size: 20,
                        color: AppColors.ink,
                      ),
                      const SizedBox(width: 6),
                      Flexible(
                        child: Text(
                          context.t('sendInquiry'),
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontWeight: FontWeight.w600),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
