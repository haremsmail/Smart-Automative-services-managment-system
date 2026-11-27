import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';
import '../../widgets/language_picker.dart';

import '../../core/api_client.dart';
import '../../core/location.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../state/session.dart';
import '../../widgets/location_map.dart';
import '../../widgets/ui.dart';
import '../repair/repair_requests_screen.dart';
import 'change_password_screen.dart';
import 'edit_profile_screen.dart';

/// 👤 پرۆفایل: زانیاری، 📍 شوێن، پاسوۆرد، دەرچوون
class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  bool _locating = false;

  Future<void> _saveLocation() async {
    setState(() => _locating = true);
    try {
      final p = await LocationService.current();
      if (!mounted) return;
      final c = await context.read<ApiService>().updateLocation(p.latitude, p.longitude);
      if (!mounted) return;
      context.read<Session>().updateCustomer(c);
      showMessage(context, tr('📍 شوێنەکەت پاشەکەوتکرا'));
    } on LocationException catch (e) {
      if (mounted) showMessage(context, e.message, error: true);
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e);
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  Future<void> _logout() async {
    final ok = await confirmDialog(context, tr('دەرچوون'), tr('دڵنیایت دەتەوێت دەربچیت؟'), confirm: tr('دەرچوون'), danger: true);
    if (ok && mounted) await context.read<Session>().logout();
  }

  void _push(Widget screen) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));

  @override
  Widget build(BuildContext context) {
    final c = context.watch<Session>().customer;
    if (c == null) return const LoadingView();

    return Scaffold(
      appBar: AppBar(title: Text(tr('پرۆفایل'))),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        // سەرەوە
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Row(children: [
              CircleAvatar(
                radius: 32,
                backgroundColor: AppTheme.primary,
                child: Text(c.fullName.isEmpty ? '?' : c.fullName.characters.first, style: const TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w800)),
              ),
              const SizedBox(width: 16),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(c.fullName, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                  Text(c.phone, textDirection: TextDirection.ltr, style: TextStyle(color: Theme.of(context).colorScheme.outline)),
                ]),
              ),
              IconButton.filledTonal(onPressed: () => _push(const EditProfileScreen()), icon: const Icon(Icons.edit_outlined), tooltip: tr('دەستکاری')),
            ]),
          ),
        ),
        const SizedBox(height: 14),

        Card(
          child: Column(children: [
            ListTile(leading: const Icon(Icons.alternate_email), title: Text(tr('ئیمەیڵ')), subtitle: Text(c.email ?? '—')),
            ListTile(leading: Icon(Icons.chat_outlined), title: Text(tr('واتسئاپ')), subtitle: Text(c.whatsapp ?? '—', textDirection: TextDirection.ltr)),
            ListTile(leading: Icon(Icons.home_outlined), title: Text(tr('ناونیشان')), subtitle: Text(c.address ?? '—')),
          ]),
        ),
        SizedBox(height: 20),

        // 📍 شوێن
        SectionTitle(tr('📍 شوێنی من'), trailing: TextButton.icon(
          onPressed: _locating ? null : _saveLocation,
          icon: _locating ? SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)) : Icon(Icons.my_location, size: 18),
          label: Text(c.location == null ? tr('دیاریکردن') : tr('نوێکردنەوە')),
        )),
        if (c.location != null)
          LocationMap(latitude: c.location!.latitude, longitude: c.location!.longitude, height: 160, markerColor: AppTheme.primary)
        else
          Card(child: ListTile(leading: Icon(Icons.location_off_outlined), title: Text(tr('هێشتا شوێنت دیاری نەکردووە')), subtitle: Text(tr('یارمەتی گەراج دەدات زووتر بتدۆزێتەوە')))),
        const SizedBox(height: 20),

        Card(
          child: Column(children: [
            ListTile(leading: const Icon(Icons.car_crash_outlined), title: Text(tr('داواکارییەکانی چاککردنەوە')), trailing: const Icon(Icons.chevron_right), onTap: () => _push(const RepairRequestsScreen())),
            ListTile(leading: const Icon(Icons.lock_outline), title: Text(tr('گۆڕینی پاسوۆرد')), trailing: const Icon(Icons.chevron_right), onTap: () => _push(const ChangePasswordScreen())),
            // 🌍 زمان
            ListTile(
              leading: const Icon(Icons.language),
              title: Text(tr('زمان')),
              subtitle: Text(I18n.current.nativeName),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => showLanguagePicker(context),
            ),
          ]),
        ),
        const SizedBox(height: 20),
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(foregroundColor: AppTheme.danger, side: const BorderSide(color: AppTheme.danger)),
          onPressed: _logout,
          icon: const Icon(Icons.logout),
          label: Text(tr('دەرچوون')),
        ),
        const SizedBox(height: 12),
        Text(tr('AutoMaster · وەشانی 1.0'), textAlign: TextAlign.center, style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
      ]),
    );
  }
}
