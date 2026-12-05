import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../state/session.dart';
import '../../widgets/ui.dart';
import 'auth_header.dart';

/// 📝 تۆمارکردنی کڕیار.
///
/// ئەگەر کڕیار پێشتر لە گەراج تۆمارکرابێت، سێرڤەر داوای ژمارەی تابلۆ دەکات
/// (پاراستن: کەس ناتوانێت بە ژمارەی خەڵکی تر هەژمار دروست بکات).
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
  final _plate = TextEditingController();
  bool _busy = false;
  bool _needsPlate = false;
  Map<String, String> _errors = {};

  @override
  void dispose() {
    for (final c in [_name, _phone, _email, _password, _confirm, _plate]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = {};
    });

    try {
      await context.read<Session>().register(
            fullName: _name.text.trim(),
            phone: _phone.text.trim(),
            password: _password.text,
            email: _email.text.trim(),
            plateNumber: _plate.text.trim(),
          );
      if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _errors = e.fieldErrors;
        // سێرڤەر داوای تابلۆی کرد ← خانەکە پیشان بدە
        if (e.fieldErrors.containsKey('plate_number')) _needsPlate = true;
      });
      if (e.fieldErrors.isEmpty) showMessage(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        body: SingleChildScrollView(
          child: Column(children: [
            Stack(children: [
              AuthHeader(title: tr('هەژماری نوێ ✨'), subtitle: tr('تەنها ٣٠ چرکە. ئۆتۆمبێلەکانت و مێژووی چاککردنەوەیان لە یەک شوێن')),
              PositionedDirectional(
                top: MediaQuery.paddingOf(context).top + 4,
                end: 8,
                child: IconButton(onPressed: () => Navigator.pop(context), icon: const Icon(Icons.close, color: Colors.white)),
              ),
            ]),
            Padding(
              padding: const EdgeInsets.all(24),
              child: Form(
                key: _form,
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  TextFormField(
                    controller: _name,
                    textInputAction: TextInputAction.next,
                    validator: (v) => (v ?? '').trim().length < 2 ? tr('ناوی تەواو بنووسە.') : null,
                    decoration: InputDecoration(labelText: tr('ناوی تەواو'), prefixIcon: const Icon(Icons.person_outline), errorText: _errors['full_name']),
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _phone,
                    keyboardType: TextInputType.phone,
                    textDirection: TextDirection.ltr,
                    textInputAction: TextInputAction.next,
                    validator: validatePhone,
                    decoration: InputDecoration(labelText: tr('ژمارەی تەلەفۆن'), hintText: '0750 123 4567', prefixIcon: const Icon(Icons.phone_outlined), errorText: _errors['phone']),
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    textDirection: TextDirection.ltr,
                    textInputAction: TextInputAction.next,
                    decoration: InputDecoration(labelText: tr('ئیمەیڵ (ئارەزوومەندانە)'), prefixIcon: const Icon(Icons.alternate_email), errorText: _errors['email']),
                  ),
                  const SizedBox(height: 16),
                  PasswordField(
                    controller: _password,
                    errorText: _errors['password'],
                    validator: (v) => (v ?? '').length < 8 ? tr('پاسوۆرد دەبێت لانیکەم ٨ پیت بێت.') : null,
                  ),
                  const SizedBox(height: 16),
                  PasswordField(
                    controller: _confirm,
                    label: tr('دووبارەکردنەوەی پاسوۆرد'),
                    action: _needsPlate ? TextInputAction.next : TextInputAction.done,
                    validator: (v) => v != _password.text ? tr('پاسوۆردەکان وەک یەک نین.') : null,
                  ),

                  // 🔐 پشتڕاستکردنەوەی خاوەندارێتی، تەنها ئەگەر سێرڤەر داوای بکات
                  AnimatedSize(
                    duration: const Duration(milliseconds: 250),
                    child: _needsPlate
                        ? Padding(
                            padding: const EdgeInsets.only(top: 16),
                            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                              Container(
                                padding: const EdgeInsets.all(12),
                                decoration: BoxDecoration(color: Colors.amber.withValues(alpha: .15), borderRadius: BorderRadius.circular(14)),
                                child: Text(tr('🔐 ئەم ژمارەیە پێشتر لە گەراج تۆمارکراوە. بۆ پاراستنی زانیارییەکانت، ژمارەی تابلۆی یەکێک لە ئۆتۆمبێلەکانت بنووسە.')),
                              ),
                              const SizedBox(height: 12),
                              TextFormField(
                                controller: _plate,
                                validator: (v) => _needsPlate && (v ?? '').trim().isEmpty ? tr('ژمارەی تابلۆ بنووسە.') : null,
                                decoration: InputDecoration(labelText: tr('ژمارەی تابلۆ'), hintText: '22 أ 45871', prefixIcon: const Icon(Icons.directions_car_outlined), errorText: _errors['plate_number'] == null ? null : tr('تابلۆکە نەگونجا.')),
                              ),
                            ]),
                          )
                        : const SizedBox.shrink(),
                  ),

                  const SizedBox(height: 28),
                  FilledButton(
                    onPressed: _busy ? null : _submit,
                    child: _busy
                        ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                        : Text(tr('دروستکردنی هەژمار')),
                  ),
                ]),
              ),
            ),
          ]),
        ),
      );
}
