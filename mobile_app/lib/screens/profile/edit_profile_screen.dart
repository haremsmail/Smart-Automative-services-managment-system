import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../data/api_service.dart';
import '../../state/session.dart';
import '../../widgets/ui.dart';

/// ✏️ گۆڕینی زانیارییەکانی پرۆفایل
class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({super.key});

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _form = GlobalKey<FormState>();
  late final _c = context.read<Session>().customer!;
  late final _name = TextEditingController(text: _c.fullName);
  late final _email = TextEditingController(text: _c.email);
  late final _whatsapp = TextEditingController(text: _c.whatsapp);
  late final _address = TextEditingController(text: _c.address);
  bool _busy = false;
  Map<String, String> _errors = {};

  @override
  void dispose() {
    for (final c in [_name, _email, _whatsapp, _address]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = {};
    });
    try {
      final updated = await context.read<ApiService>().updateProfile(
            fullName: _name.text.trim(),
            email: _email.text.trim().isEmpty ? null : _email.text.trim(),
            whatsapp: _whatsapp.text.trim().isEmpty ? null : _whatsapp.text.trim(),
            address: _address.text.trim().isEmpty ? null : _address.text.trim(),
          );
      if (!mounted) return;
      context.read<Session>().updateCustomer(updated);
      showMessage(context, tr('پرۆفایل نوێکرایەوە ✅'));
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
        appBar: AppBar(title: Text(tr('دەستکاری پرۆفایل'))),
        body: Form(
          key: _form,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            TextFormField(
              controller: _name,
              validator: (v) => (v ?? '').trim().length < 2 ? tr('ناوی تەواو بنووسە.') : null,
              decoration: InputDecoration(labelText: tr('ناوی تەواو'), prefixIcon: const Icon(Icons.person_outline), errorText: _errors['full_name']),
            ),
            const SizedBox(height: 14),
            TextFormField(controller: _email, keyboardType: TextInputType.emailAddress, textDirection: TextDirection.ltr, decoration: InputDecoration(labelText: tr('ئیمەیڵ'), prefixIcon: const Icon(Icons.alternate_email), errorText: _errors['email'])),
            const SizedBox(height: 14),
            TextFormField(controller: _whatsapp, keyboardType: TextInputType.phone, textDirection: TextDirection.ltr, decoration: InputDecoration(labelText: tr('واتسئاپ'), prefixIcon: const Icon(Icons.chat_outlined), errorText: _errors['whatsapp'])),
            const SizedBox(height: 14),
            TextFormField(controller: _address, maxLines: 2, decoration: InputDecoration(labelText: tr('ناونیشان'), hintText: tr('شار، گەڕەک، شەقام'), prefixIcon: const Icon(Icons.home_outlined), errorText: _errors['address'])),
            const SizedBox(height: 8),
            Text(tr('📞 ژمارەی تەلەفۆن ناگۆڕدرێت، چونکە بۆ چوونەژوورەوە بەکاردێت. بۆ گۆڕینی، پەیوەندی بە گەراجەوە بکە.'), style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
            const SizedBox(height: 24),
            FilledButton(onPressed: _busy ? null : _save, child: _busy ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white)) : Text(tr('پاشەکەوتکردن'))),
          ]),
        ),
      );
}
