import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';

/// ➕ زیادکردن / ✏️ دەستکاریکردنی ئۆتۆمبێل.
/// هەمان یاساکانی ماڵپەڕ: VIN ی ١٧ پیتی، کیلۆمەتر کەم نابێتەوە (سێرڤەر دەیپشکنێت).
class VehicleFormScreen extends StatefulWidget {
  final Vehicle? vehicle;
  const VehicleFormScreen({super.key, this.vehicle});

  @override
  State<VehicleFormScreen> createState() => _VehicleFormScreenState();
}

class _VehicleFormScreenState extends State<VehicleFormScreen> {
  final _form = GlobalKey<FormState>();
  late final _plate = TextEditingController(text: widget.vehicle?.plateNumber);
  late final _make = TextEditingController(text: widget.vehicle?.make);
  late final _model = TextEditingController(text: widget.vehicle?.model);
  late final _year = TextEditingController(text: widget.vehicle?.year?.toString());
  late final _color = TextEditingController(text: widget.vehicle?.color);
  late final _vin = TextEditingController(text: widget.vehicle?.vin);
  late final _mileage = TextEditingController(text: widget.vehicle?.currentMileage.toString());
  late String? _engine = widget.vehicle?.engineType;
  late String? _transmission = widget.vehicle?.transmission;
  bool _busy = false;
  Map<String, String> _errors = {};

  static Map<String, String> get _engines => {'petrol': tr('بەنزین'), 'diesel': tr('گاز (دیزڵ)'), 'hybrid': tr('هایبرید'), 'electric': tr('کارەبایی'), 'lpg': tr('غاز (LPG)')};
  static Map<String, String> get _transmissions => {'automatic': tr('ئۆتۆماتیک'), 'manual': tr('گێڕی دەستی'), 'cvt': 'CVT'};
  static const _makes = ['Toyota', 'Hyundai', 'Kia', 'Nissan', 'Chevrolet', 'Ford', 'Mercedes-Benz', 'BMW', 'Lexus', 'Mitsubishi', 'Honda'];

  bool get _isEdit => widget.vehicle != null;

  @override
  void dispose() {
    for (final c in [_plate, _make, _model, _year, _color, _vin, _mileage]) {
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

    final data = {
      'plate_number': _plate.text.trim(),
      'make': _make.text.trim(),
      'model': _model.text.trim(),
      'year': int.tryParse(_year.text),
      'color': _color.text.trim().isEmpty ? null : _color.text.trim(),
      'vin': _vin.text.trim().isEmpty ? null : _vin.text.trim().toUpperCase(),
      'current_mileage': int.tryParse(_mileage.text),
      'engine_type': _engine,
      'transmission': _transmission,
    };

    try {
      final api = context.read<ApiService>();
      final v = _isEdit ? await api.updateVehicle(widget.vehicle!.id, data) : await api.addVehicle(data);
      if (!mounted) return;
      showMessage(context, _isEdit ? tr('ئۆتۆمبێل نوێکرایەوە ✅') : tr('ئۆتۆمبێل زیادکرا ✅'));
      Navigator.pop(context, v);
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
        appBar: AppBar(title: Text(_isEdit ? tr('دەستکاری ئۆتۆمبێل') : tr('ئۆتۆمبێلی نوێ'))),
        body: Form(
          key: _form,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            TextFormField(
              controller: _plate,
              validator: (v) => (v ?? '').trim().isEmpty ? tr('ژمارەی تابلۆ بنووسە.') : null,
              decoration: InputDecoration(labelText: tr('ژمارەی تابلۆ *'), hintText: '22 أ 45871', prefixIcon: const Icon(Icons.pin_outlined), errorText: _errors['plate_number']),
            ),
            const SizedBox(height: 14),
            Row(children: [
              Expanded(
                child: TextFormField(
                  controller: _make,
                  textDirection: TextDirection.ltr,
                  validator: (v) => (v ?? '').trim().isEmpty ? tr('جۆر بنووسە.') : null,
                  decoration: InputDecoration(
                    labelText: tr('جۆر *'),
                    hintText: 'Toyota',
                    errorText: _errors['make'],
                    suffixIcon: PopupMenuButton<String>(
                      tooltip: tr('هەڵبژاردن'),
                      icon: const Icon(Icons.arrow_drop_down),
                      onSelected: (m) => setState(() => _make.text = m),
                      itemBuilder: (_) => _makes.map((m) => PopupMenuItem(value: m, child: Text(m))).toList(),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: TextFormField(
                  controller: _model,
                  textDirection: TextDirection.ltr,
                  validator: (v) => (v ?? '').trim().isEmpty ? tr('مۆدێل بنووسە.') : null,
                  decoration: InputDecoration(labelText: tr('مۆدێل *'), hintText: 'Camry', errorText: _errors['model']),
                ),
              ),
            ]),
            const SizedBox(height: 14),
            Row(children: [
              Expanded(
                child: TextFormField(
                  controller: _year,
                  keyboardType: TextInputType.number,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(4)],
                  decoration: InputDecoration(labelText: tr('ساڵ'), errorText: _errors['year']),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(child: TextFormField(controller: _color, decoration: InputDecoration(labelText: tr('ڕەنگ'), errorText: _errors['color']))),
            ]),
            const SizedBox(height: 14),
            TextFormField(
              controller: _mileage,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              decoration: InputDecoration(
                labelText: tr('کیلۆمەتری ئێستا'),
                suffixText: tr('کم'),
                prefixIcon: const Icon(Icons.speed),
                helperText: _isEdit ? tr('کیلۆمەتر ناتوانێت کەم بێتەوە') : null,
                errorText: _errors['current_mileage'],
              ),
            ),
            const SizedBox(height: 14),
            Row(children: [
              Expanded(
                child: DropdownButtonFormField<String>(
                  initialValue: _engine,
                  decoration: InputDecoration(labelText: tr('سووتەمەنی')),
                  items: _engines.entries.map((e) => DropdownMenuItem(value: e.key, child: Text(e.value))).toList(),
                  onChanged: (v) => setState(() => _engine = v),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: DropdownButtonFormField<String>(
                  initialValue: _transmission,
                  decoration: InputDecoration(labelText: tr('گێڕ')),
                  items: _transmissions.entries.map((e) => DropdownMenuItem(value: e.key, child: Text(e.value))).toList(),
                  onChanged: (v) => setState(() => _transmission = v),
                ),
              ),
            ]),
            const SizedBox(height: 14),
            TextFormField(
              controller: _vin,
              textDirection: TextDirection.ltr,
              textCapitalization: TextCapitalization.characters,
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp('[A-Za-z0-9]')), LengthLimitingTextInputFormatter(17)],
              validator: (v) {
                final s = (v ?? '').trim().toUpperCase();
                if (s.isEmpty) return null;
                if (s.length != 17) return tr('VIN دەبێت ڕێک ١٧ پیت بێت.');
                if (RegExp('[IOQ]').hasMatch(s)) return tr('VIN پیتی I و O و Q ی تێدا نابێت.');
                return null;
              },
              decoration: InputDecoration(labelText: tr('VIN (ژمارەی شاسی، ئارەزوومەندانە)'), helperText: tr('١٧ پیت'), errorText: _errors['vin']),
            ),
            const SizedBox(height: 28),
            FilledButton(
              onPressed: _busy ? null : _save,
              child: _busy ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white)) : Text(tr('پاشەکەوتکردن')),
            ),
          ]),
        ),
      );
}
