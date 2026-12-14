import 'package:flutter/foundation.dart';

/// Server address. Set with `--dart-define=API_HOST=https://api.example.com`.
/// Defaults: the page's own origin on web, the host machine from the Android
/// emulator, localhost elsewhere.
class Config {
  static const _host = String.fromEnvironment('API_HOST');

  static String get host {
    if (_host.isNotEmpty) return _host;
    if (kIsWeb) return Uri.base.origin;
    if (defaultTargetPlatform == TargetPlatform.android) return 'http://10.0.2.2:8000';
    return 'http://localhost:8000';
  }

  static String get api => '$host/api/v1';

  /// The interactive 3D room (three.js page served by the backend).
  static String roomViewer({required int designId, required String token, required String lang}) =>
      '$host/viewer/#design=$designId&token=${Uri.encodeComponent(token)}&lang=$lang';

  /// Orbit preview of a single product model.
  static String modelViewer(String modelUrl, {String? lang}) =>
      '$host/viewer/model.html#src=${Uri.encodeComponent(modelUrl)}&lang=${lang ?? 'ar'}';
}
