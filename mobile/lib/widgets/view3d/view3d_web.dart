import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'package:material_ui/material_ui.dart';
import 'package:web/web.dart' as web;

class View3D extends StatefulWidget {
  const View3D({super.key, required this.url, this.onEvent});

  final String url;
  final void Function(Map<String, dynamic> event)? onEvent;

  @override
  State<View3D> createState() => _View3DState();
}

class _View3DState extends State<View3D> {
  late final JSFunction _listener = ((web.MessageEvent e) {
    final data = e.data;
    if (data == null || !data.isA<JSObject>()) return;
    final obj = data as JSObject;
    if (obj.getProperty<JSAny?>('source'.toJS)?.dartify() != 'smartroom') return;
    final map = (obj.dartify() as Map).map((k, v) => MapEntry(k.toString(), v));
    widget.onEvent?.call(map);
  }).toJS;

  @override
  void initState() {
    super.initState();
    web.window.addEventListener('message', _listener);
  }

  @override
  void dispose() {
    web.window.removeEventListener('message', _listener);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => HtmlElementView.fromTagName(
        tagName: 'iframe',
        onElementCreated: (element) {
          final frame = element as web.HTMLIFrameElement;
          frame.src = widget.url;
          frame.style.border = 'none';
          frame.style.width = '100%';
          frame.style.height = '100%';
          frame.allow = 'fullscreen';
        },
      );
}
