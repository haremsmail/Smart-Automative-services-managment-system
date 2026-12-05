import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../state/session.dart';
import '../../widgets/ui.dart';
import 'auth_header.dart';
import 'register_screen.dart';

/// 🔑 چوونەژوورەوە بە ژمارەی تەلەفۆن و پاسوۆرد
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  Map<String, String> _errors = {};

  @override
  void dispose() {
    _phone.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = {};
    });

    try {
      await context.read<Session>().login(_phone.text.trim(), _password.text);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _errors = e.fieldErrors);
      if (e.fieldErrors.isEmpty) showMessage(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        body: SingleChildScrollView(
          child: Column(children: [
            AuthHeader(title: tr('بەخێربێیتەوە 👋'), subtitle: tr('بچۆ ژوورەوە بۆ بەڕێوەبردنی ئۆتۆمبێلەکانت')),
            Padding(
              padding: const EdgeInsets.all(24),
              child: Form(
                key: _form,
                child: AutofillGroup(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    TextFormField(
                      controller: _phone,
                      keyboardType: TextInputType.phone,
                      textDirection: TextDirection.ltr,
                      textInputAction: TextInputAction.next,
                      autofillHints: const [AutofillHints.telephoneNumber],
                      validator: validatePhone,
                      decoration: InputDecoration(
                        labelText: tr('ژمارەی تەلەفۆن'),
                        hintText: '0750 123 4567',
                        prefixIcon: const Icon(Icons.phone_outlined),
                        errorText: _errors['phone'],
                      ),
                    ),
                    const SizedBox(height: 16),
                    PasswordField(
                      controller: _password,
                      action: TextInputAction.done,
                      errorText: _errors['password'],
                      validator: (v) => (v ?? '').isEmpty ? tr('پاسوۆرد بنووسە.') : null,
                    ),
                    const SizedBox(height: 28),
                    FilledButton(
                      onPressed: _busy ? null : _submit,
                      child: _busy
                          ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                          : Text(tr('چوونەژوورەوە')),
                    ),
                    const SizedBox(height: 20),
                    Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                      Text(tr('هەژمارت نییە؟')),
                      TextButton(
                        onPressed: _busy ? null : () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const RegisterScreen())),
                        child: Text(tr('تۆمارکردن'), style: TextStyle(fontWeight: FontWeight.w800)),
                      ),
                    ]),
                  ]),
                ),
              ),
            ),
          ]),
        ),
      );
}
