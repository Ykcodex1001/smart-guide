import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/config.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import 'language_switch.dart';
import 'server_sheet.dart';
import 'register_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _login = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() { _busy = true; _error = null; });
    try {
      await context.read<Session>().login(_login.text.trim(), _password.text);
    } on ApiException catch (e) {
      setState(() => _error = e.fieldErrors['login'] ?? e.message);
    } catch (e) {
      setState(() => _error = context.tr('error'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    context.watch<Session>(); // refresh when the server address changes
    return Scaffold(
      body: AppBackground(
        child: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(20),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 440),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Row(children: [
                    IconButton(
                      key: const Key('server-button'),
                      tooltip: context.t('server'),
                      onPressed: () => showServerSheet(context),
                      icon: const Icon(PhosphorIconsRegular.globeSimple, color: AppColors.muted),
                    ),
                    const Spacer(),
                    const LanguageSwitch(),
                  ]),
                  const SizedBox(height: 28),
                  const _Logo(),
                  const SizedBox(height: 18),
                  Text(context.t('appName'), textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineMedium),
                  const SizedBox(height: 6),
                  Text(context.t('tagline'), textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted, height: 1.4)),
                  const SizedBox(height: 10),
                  // Which server the app talks to (tap to change: shop computer or hosted server).
                  Center(
                    child: TextButton.icon(
                      onPressed: () => showServerSheet(context),
                      icon: const Icon(PhosphorIconsRegular.globeSimple, size: 15),
                      label: Text('${context.t('server')}: ${Uri.parse(Config.host).authority}',
                          textDirection: TextDirection.ltr, style: const TextStyle(fontSize: 12.5, color: AppColors.muted)),
                    ),
                  ),
                  const SizedBox(height: 14),
                  Glass(
                    padding: const EdgeInsets.all(20),
                    child: Form(
                      key: _form,
                      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                        TextFormField(
                          controller: _login,
                          keyboardType: TextInputType.emailAddress,
                          decoration: InputDecoration(labelText: context.t('phoneOrEmail'), prefixIcon: const Icon(PhosphorIconsRegular.user)),
                          validator: (v) => (v ?? '').trim().isEmpty ? context.tr('required') : null,
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _password,
                          obscureText: true,
                          decoration: InputDecoration(labelText: context.t('password'), prefixIcon: const Icon(PhosphorIconsRegular.lockSimple)),
                          validator: (v) => (v ?? '').isEmpty ? context.tr('required') : null,
                          onFieldSubmitted: (_) => _submit(),
                        ),
                        if (_error != null) ...[
                          const SizedBox(height: 12),
                          Text(_error!, style: const TextStyle(color: AppColors.bad)),
                        ],
                        const SizedBox(height: 18),
                        FilledButton(
                          key: const Key('login-submit'),
                          onPressed: _busy ? null : _submit,
                          child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(context.t('login')),
                        ),
                      ]),
                    ),
                  ),
                  const SizedBox(height: 16),
                  Wrap(alignment: WrapAlignment.center, crossAxisAlignment: WrapCrossAlignment.center, children: [
                    Text(context.t('noAccount'), style: const TextStyle(color: AppColors.muted)),
                    TextButton(
                      onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const RegisterScreen())),
                      child: Text(context.t('register'), style: const TextStyle(color: AppColors.wood, fontWeight: FontWeight.w500)),
                    ),
                  ]),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Logo extends StatelessWidget {
  const _Logo();

  @override
  Widget build(BuildContext context) => Center(
        child: Container(
          width: 76,
          height: 76,
          decoration: const BoxDecoration(
            shape: BoxShape.circle,
            gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF8A9875), AppColors.sageDeep]),
            boxShadow: [BoxShadow(color: Color(0x405E6B4D), blurRadius: 24, offset: Offset(0, 12))],
          ),
          child: const Icon(PhosphorIconsFill.cube, color: Colors.white, size: 36),
        ),
      );
}
