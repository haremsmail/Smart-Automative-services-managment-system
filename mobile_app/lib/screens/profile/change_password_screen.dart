import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../data/api_service.dart';
import '../../widgets/ui.dart';
import '../auth/auth_header.dart';

/// 🔒 گۆڕینی پاسوۆرد. پاش گۆڕین، هەموو مۆبایلەکانی تر دەردەکرێن (لە سێرڤەرەوە).
class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _form = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  Map<String, String> _errors = {};

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = {};
    });
    try {
      await context.read<ApiService>().changePassword(_current.text, _next.text);
      if (!mounted) return;
      showMessage(context, tr('پاسوۆرد گۆڕدرا 🔒'));
      Navigator.pop(context);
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
        appBar: AppBar(title: Text(tr('گۆڕینی پاسوۆرد'))),
        body: Form(
          key: _form,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            PasswordField(controller: _current, label: tr('پاسوۆردی ئێستا'), errorText: _errors['current_password'], validator: (v) => (v ?? '').isEmpty ? tr('پاسوۆردی ئێستا بنووسە.') : null),
            const SizedBox(height: 14),
            PasswordField(controller: _next, label: tr('پاسوۆردی نوێ'), errorText: _errors['password'], validator: (v) => (v ?? '').length < 8 ? tr('لانیکەم ٨ پیت.') : null),
            const SizedBox(height: 14),
            PasswordField(controller: _confirm, label: tr('دووبارەکردنەوەی پاسوۆردی نوێ'), action: TextInputAction.done, validator: (v) => v != _next.text ? tr('پاسوۆردەکان وەک یەک نین.') : null),
            const SizedBox(height: 10),
            Text(tr('🔐 پاش گۆڕین، هەموو مۆبایلەکانی تر خۆکارانە دەردەکرێن.'), style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
            const SizedBox(height: 24),
            FilledButton(onPressed: _busy ? null : _save, child: _busy ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white)) : Text(tr('گۆڕین'))),
          ]),
        ),
      );
}
