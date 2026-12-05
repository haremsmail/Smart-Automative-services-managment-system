import 'package:material_ui/material_ui.dart';
import '../../core/i18n.dart';
import '../../widgets/language_picker.dart';

import '../../core/theme.dart';

/// سەرەوەی شاشەکانی چوونەژوورەوە: لۆگۆ و ناونیشان بە باکگراوندی شین
class AuthHeader extends StatelessWidget {
  final String title;
  final String subtitle;
  const AuthHeader({super.key, required this.title, required this.subtitle});

  @override
  Widget build(BuildContext context) => Container(
        width: double.infinity,
        padding: EdgeInsets.fromLTRB(24, MediaQuery.paddingOf(context).top + 12, 24, 40),
        decoration: BoxDecoration(
          gradient: LinearGradient(colors: [Color(0xFF1D4ED8), Color(0xFF4F46E5)], begin: Alignment.topRight, end: Alignment.bottomLeft),
          borderRadius: BorderRadius.vertical(bottom: Radius.circular(32)),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          // 🌍 دوگمەی زمان لە گۆشەی سەرەوە
          const Align(alignment: AlignmentDirectional.topEnd, child: LanguageButton(color: Colors.white)),
          Container(
            width: 56,
            height: 56,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: .18), borderRadius: BorderRadius.circular(16)),
            child: Text('AM', style: TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w900)),
          ),
          SizedBox(height: 20),
          Text(title, style: TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w800)),
          SizedBox(height: 6),
          Text(subtitle, style: TextStyle(color: Colors.white.withValues(alpha: .85), fontSize: 14)),
        ]),
      );
}

/// خانەی پاسوۆرد بە دوگمەی 👁️ بۆ پیشاندان/شاردنەوە
class PasswordField extends StatefulWidget {
  final TextEditingController controller;
  final String label;
  final String? errorText;
  final String? Function(String?)? validator;
  final TextInputAction action;
  const PasswordField({super.key, required this.controller, this.label = 'پاسوۆرد', this.errorText, this.validator, this.action = TextInputAction.next});

  @override
  State<PasswordField> createState() => _PasswordFieldState();
}

class _PasswordFieldState extends State<PasswordField> {
  bool _hidden = true;

  @override
  Widget build(BuildContext context) => TextFormField(
        controller: widget.controller,
        obscureText: _hidden,
        enableSuggestions: false,
        autocorrect: false,
        textInputAction: widget.action,
        textDirection: TextDirection.ltr,
        validator: widget.validator,
        decoration: InputDecoration(
          labelText: tr(widget.label),
          errorText: widget.errorText,
          prefixIcon: const Icon(Icons.lock_outline),
          suffixIcon: IconButton(
            tooltip: _hidden ? tr('پیشاندان') : tr('شاردنەوە'),
            icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined),
            onPressed: () => setState(() => _hidden = !_hidden),
          ),
        ),
      );
}

/// پشکنینی ژمارەی تەلەفۆن لە مۆبایلدا (هەمان یاسای سێرڤەر)
String? validatePhone(String? v) {
  final digits = (v ?? '').replaceAll(RegExp(r'\D'), '');
  if (digits.isEmpty) return tr('ژمارەی تەلەفۆن بنووسە.');
  if (digits.length < 7) return tr('ژمارەی تەلەفۆن کورتە.');
  return null;
}

Color get brandColor => AppTheme.primary;
