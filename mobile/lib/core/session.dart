import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'config.dart';

/// Signed-in user, token and language; persisted between launches.
class Session extends ChangeNotifier {
  final Api api = Api();
  Map<String, dynamic>? user;
  String locale = 'ar';
  bool ready = false;
  bool onboarded = false;

  bool get signedIn => api.token != null && user != null;
  bool get isMerchant => user?['role'] == 'merchant';
  String? get token => api.token;

  Future<void> restore() async {
    final prefs = await SharedPreferences.getInstance();
    Config.custom = prefs.getString('server');
    locale = prefs.getString('locale') ?? 'ar';
    onboarded = prefs.getBool('onboarded') ?? false;
    api.locale = locale;
    api.token = prefs.getString('token');
    if (api.token != null) {
      try {
        user = (await api.get('/auth/me'))['data'];
      } catch (_) {
        api.token = null;
        await prefs.remove('token');
      }
    }
    ready = true;
    notifyListeners();
  }

  Future<void> _signedIn(Map<String, dynamic> res) async {
    api.token = res['token'];
    user = res['user'];
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('token', api.token!);
    notifyListeners();
  }

  /// Use another server (e.g. the shop's computer or a hosted one).
  Future<void> setServer(String? host) async {
    final prefs = await SharedPreferences.getInstance();
    Config.custom = (host == null || host.isEmpty) ? null : Config.normalize(host);
    if (Config.custom == null) {
      await prefs.remove('server');
    } else {
      await prefs.setString('server', Config.custom!);
    }
    notifyListeners();
  }

  Future<void> login(String login, String password) async =>
      _signedIn(await api.post('/auth/login', {'login': login, 'password': password, 'device_name': 'mobile'}));

  Future<void> register(Map<String, dynamic> data) async =>
      _signedIn(await api.post('/auth/register', {...data, 'locale': locale, 'device_name': 'mobile'}));

  Future<void> refreshUser() async {
    user = (await api.get('/auth/me'))['data'];
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await api.post('/auth/logout');
    } catch (_) {}
    api.token = null;
    user = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('token');
    notifyListeners();
  }

  Future<void> setLocale(String value) async {
    locale = value;
    api.locale = value;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('locale', value);
    notifyListeners();
  }

  Future<void> finishOnboarding() async {
    onboarded = true;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('onboarded', true);
    notifyListeners();
  }
}
