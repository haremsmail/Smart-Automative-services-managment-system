import 'package:material_ui/material_ui.dart';
import '../../core/i18n.dart';

import '../appointments/appointments_screen.dart';
import '../profile/profile_screen.dart';
import '../vehicles/vehicles_screen.dart';
import 'dashboard_screen.dart';

/// 🏠 چوارچێوەی سەرەکی: ٤ بەش لە خوارەوە
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: IndexedStack(index: _index, children: [
          DashboardScreen(onOpenTab: (i) => setState(() => _index = i)),
          VehiclesScreen(),
          AppointmentsScreen(),
          ProfileScreen(),
        ]),
        bottomNavigationBar: NavigationBar(
          selectedIndex: _index,
          onDestinationSelected: (i) => setState(() => _index = i),
          destinations: [
            NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: tr('سەرەکی')),
            NavigationDestination(icon: Icon(Icons.directions_car_outlined), selectedIcon: Icon(Icons.directions_car), label: tr('ئۆتۆمبێلەکانم')),
            NavigationDestination(icon: Icon(Icons.event_outlined), selectedIcon: Icon(Icons.event), label: tr('نۆرەکان')),
            NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: tr('پرۆفایل')),
          ],
        ),
      );
}
