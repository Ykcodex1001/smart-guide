// Hosts a three.js page (3D room editor or model preview): a WebView on
// Android / iOS, an iframe on the web build.
export 'view3d_io.dart' if (dart.library.js_interop) 'view3d_web.dart';
