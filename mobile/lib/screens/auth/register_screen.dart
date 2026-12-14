import 'package:material_ui/material_ui.dart';
import '../../core/icons.dart';
import 'package:provider/provider.dart';

import '../../core/api.dart';
import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  String _role = 'customer';
  bool _busy = false;
  Map<String, String> _errors = {};

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() { _busy = true; _errors = {}; });
    try {
      await context.read<Session>().register({
        'full_name': _name.text.trim(),
        'phone': _phone.text.trim(),
        if (_email.text.trim().isNotEmpty) 'email': _email.text.trim(),
        'password': _password.text,
        'password_confirmation': _confirm.text,
        'role': _role,
      });
      if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    } on ApiException catch (e) {
      setState(() => _errors = e.fieldErrors.isEmpty ? {'_': e.message} : e.fieldErrors);
    } catch (_) {
      setState(() => _errors = {'_': context.tr('error')});
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _roleCard(String role, IconData icon) {
    final selected = _role == role;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _role = role),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(vertical: 16),
          decoration: BoxDecoration(
            color: selected ? AppColors.ink : AppColors.glassStrong,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: selected ? AppColors.ink : AppColors.line),
          ),
          child: Column(children: [
            Icon(icon, color: selected ? Colors.white : AppColors.ink),
            const SizedBox(height: 6),
            Text(context.t(role), style: TextStyle(color: selected ? Colors.white : AppColors.ink, fontWeight: FontWeight.w600)),
          ]),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      extendBodyBehindAppBar: true,
      appBar: AppBar(title: Text(context.t('register'))),
      body: AppBackground(
        child: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(20),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 440),
                child: Form(
                  key: _form,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    Text(context.t('iAm'), style: const TextStyle(color: AppColors.muted)),
                    const SizedBox(height: 8),
                    Row(children: [_roleCard('customer', PhosphorIconsRegular.house), const SizedBox(width: 10), _roleCard('merchant', PhosphorIconsRegular.storefront)]),
                    const SizedBox(height: 16),
                    Glass(
                      padding: const EdgeInsets.all(18),
                      child: Column(children: [
                        TextFormField(controller: _name, decoration: InputDecoration(labelText: context.t('fullName'), errorText: _errors['full_name']),
                            validator: (v) => (v ?? '').trim().isEmpty ? context.tr('required') : null),
                        const SizedBox(height: 12),
                        TextFormField(controller: _phone, keyboardType: TextInputType.phone, decoration: InputDecoration(labelText: context.t('phone'), errorText: _errors['phone']),
                            validator: (v) => (v ?? '').trim().length < 9 ? context.tr('required') : null),
                        const SizedBox(height: 12),
                        TextFormField(controller: _email, keyboardType: TextInputType.emailAddress, decoration: InputDecoration(labelText: context.t('email'), errorText: _errors['email'])),
                        const SizedBox(height: 12),
                        TextFormField(controller: _password, obscureText: true, decoration: InputDecoration(labelText: context.t('password'), errorText: _errors['password']),
                            validator: (v) => (v ?? '').length < 8 ? context.tr('required') : null),
                        const SizedBox(height: 12),
                        TextFormField(controller: _confirm, obscureText: true, decoration: InputDecoration(labelText: context.t('confirmPassword')),
                            validator: (v) => v != _password.text ? context.tr('required') : null),
                      ]),
                    ),
                    if (_errors['_'] != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_errors['_']!, style: const TextStyle(color: AppColors.bad))),
                    const SizedBox(height: 18),
                    FilledButton(
                      key: const Key('register-submit'),
                      onPressed: _busy ? null : _submit,
                      child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : Text(context.t('register')),
                    ),
                  ]),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
