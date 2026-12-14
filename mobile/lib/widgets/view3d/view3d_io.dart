import 'dart:convert';

import 'package:material_ui/material_ui.dart';
import 'package:webview_flutter/webview_flutter.dart';

/// [onEvent] receives the page's events (ready, selected, changed, saved, error).
class View3D extends StatefulWidget {
  const View3D({super.key, required this.url, this.onEvent});

  final String url;
  final void Function(Map<String, dynamic> event)? onEvent;

  @override
  State<View3D> createState() => _View3DState();
}

class _View3DState extends State<View3D> {
  late final WebViewController _controller = WebViewController()
    ..setJavaScriptMode(JavaScriptMode.unrestricted)
    ..setBackgroundColor(const Color(0xFFEEF0F2))
    ..addJavaScriptChannel('FlutterBridge', onMessageReceived: (m) {
      try {
        widget.onEvent?.call(jsonDecode(m.message) as Map<String, dynamic>);
      } catch (_) {}
    })
    ..loadRequest(Uri.parse(widget.url));

  @override
  Widget build(BuildContext context) => WebViewWidget(controller: _controller);
}
