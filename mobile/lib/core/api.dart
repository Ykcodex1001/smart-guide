import 'dart:convert';

import 'package:http/http.dart' as http;

import 'config.dart';

class ApiException implements Exception {
  ApiException(this.status, this.message, [this.body]);

  final int status;
  final String message;
  final Map<String, dynamic>? body;

  /// First validation message per field, if any.
  Map<String, String> get fieldErrors {
    final errors = body?['errors'];
    if (errors is! Map) return {};
    return errors.map((k, v) => MapEntry(k.toString(), (v is List && v.isNotEmpty) ? v.first.toString() : v.toString()));
  }

  @override
  String toString() => message;
}

/// A file to upload: from a path (mobile) or bytes (web).
class UploadFile {
  UploadFile({required this.name, this.path, this.bytes});

  final String name;
  final String? path;
  final List<int>? bytes;
}

/// Thin JSON client for the REST API (`/api/v1`).
class Api {
  Api({this.token, this.locale = 'ar'});

  String? token;
  String locale;

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        'Accept-Language': locale,
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final uri = Uri.parse('${Config.api}$path');
    if (query == null || query.isEmpty) return uri;
    final parts = <String>[];
    query.forEach((k, v) {
      if (v == null || v == '') return;
      if (v is List) {
        for (final item in v) {
          parts.add('${Uri.encodeQueryComponent('$k[]')}=${Uri.encodeQueryComponent('$item')}');
        }
      } else {
        parts.add('${Uri.encodeQueryComponent(k)}=${Uri.encodeQueryComponent('$v')}');
      }
    });
    return uri.replace(query: parts.join('&'));
  }

  Future<dynamic> get(String path, [Map<String, dynamic>? query]) async =>
      _decode(await http.get(_uri(path, query), headers: _headers));

  Future<dynamic> post(String path, [Object? body]) async => _decode(await http.post(
        _uri(path),
        headers: {..._headers, 'Content-Type': 'application/json'},
        body: jsonEncode(body ?? {}),
      ));

  Future<dynamic> put(String path, [Object? body]) async => _decode(await http.put(
        _uri(path),
        headers: {..._headers, 'Content-Type': 'application/json'},
        body: jsonEncode(body ?? {}),
      ));

  Future<dynamic> delete(String path) async => _decode(await http.delete(_uri(path), headers: _headers));

  /// Multipart request. `fields` values may be lists (sent as `key[]`).
  /// Use method 'PUT' to update with files (sent as POST + `_method=PUT`).
  Future<dynamic> multipart(String path, {Map<String, dynamic> fields = const {}, Map<String, List<UploadFile>> files = const {}, String method = 'POST'}) async {
    final request = http.MultipartRequest('POST', _uri(path))..headers.addAll(_headers);
    if (method != 'POST') request.fields['_method'] = method;
    fields.forEach((k, v) {
      if (v == null) return;
      if (v is List) {
        for (var i = 0; i < v.length; i++) {
          request.fields['$k[$i]'] = '${v[i] ?? ''}';
        }
      } else if (v is bool) {
        request.fields[k] = v ? '1' : '0';
      } else {
        request.fields[k] = '$v';
      }
    });
    for (final entry in files.entries) {
      final many = entry.value.length > 1 || entry.key.endsWith('[]');
      for (final f in entry.value) {
        final field = many && !entry.key.endsWith('[]') ? '${entry.key}[]' : entry.key;
        request.files.add(f.bytes != null
            ? http.MultipartFile.fromBytes(field, f.bytes!, filename: f.name)
            : await http.MultipartFile.fromPath(field, f.path!, filename: f.name));
      }
    }
    final streamed = await request.send();
    return _decode(await http.Response.fromStream(streamed));
  }

  dynamic _decode(http.Response res) {
    dynamic body;
    if (res.body.isNotEmpty) {
      try {
        body = jsonDecode(utf8.decode(res.bodyBytes));
      } catch (_) {
        body = null;
      }
    }
    if (res.statusCode >= 200 && res.statusCode < 300) return body;
    final map = body is Map<String, dynamic> ? body : null;
    throw ApiException(res.statusCode, map?['message']?.toString() ?? 'HTTP ${res.statusCode}', map);
  }
}
