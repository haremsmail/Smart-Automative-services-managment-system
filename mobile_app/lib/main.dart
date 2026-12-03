import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'core/api_client.dart';
import 'core/i18n.dart';
import 'core/push.dart';
import 'core/theme.dart';
import 'core/token_storage.dart';
import 'data/api_service.dart';
import 'screens/auth/login_screen.dart';
import 'screens/home/home_shell.dart';
import 'state/session.dart';

/// 🚗 AutoMaster: ئەپی کڕیار
///
/// ڕێکخستن:  TokenStorage 🔐 ← ApiClient 🔌 ← ApiService ← Session 👤
/// هەموو شاشەکان بە Provider دەگەنە ApiService و Session.
Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // 🌍 زمانی هەڵگیراو پێش کردنەوەی یەکەم شاشە
  final i18n = I18n();
  await i18n.load();

  // 🔔 Firebase (ئاگادارکردنەوەی Push). ئەگەر ڕێکنەخرابێت، ئەپ هەر کار دەکات.
  await PushNotifications.instance.init();

  final tokens = TokenStorage();
  //auayan waku balgay chuna zhurauary kryaryar
  final api = ApiService(ApiClient(tokens));
  final session = Session(tokens, api)..restore();

  runApp(MultiProvider(
    //auayn bo auaya haman seesion app bakar bene
    providers: [
      Provider.value(value: api),
      ChangeNotifierProvider.value(value: i18n),
      ChangeNotifierProvider.value(value: session),
    ],
    child: const AutoMasterApp(),
  ));
}

class AutoMasterApp extends StatelessWidget {
  const AutoMasterApp({super.key});

  @override
  Widget build(BuildContext context) {
    // کاتێک زمان دەگۆڕێت ← هەموو ئەپ دووبارە دروست دەبێتەوە (ڕاست/چەپ + دەقەکان)
    final lang = context.watch<I18n>().lang;

    return MaterialApp(
        key: ValueKey(lang),
        title: 'AutoMaster',
        debugShowCheckedModeBanner: false,
        navigatorKey: PushNotifications.instance.navigatorKey, // 🔔 بۆ کردنەوەی شاشە لە ئاگادارکردنەوەوە
        scaffoldMessengerKey: PushNotifications.instance.messengerKey,
        theme: AppTheme.light(),
        darkTheme: AppTheme.dark(),
        themeMode: ThemeMode.system,

        // کوردی و عەرەبی ← ڕاست بۆ چەپ (RTL)، ئینگلیزی ← چەپ بۆ ڕاست (LTR)
        locale: lang.materialLocale,
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,

        home: const _AuthGate(),
      );
  }
}

/// 🚪 دەروازە: ئەگەر هاتووەتە ژوورەوە ← سەرەکی، ئەگەر نا ← چوونەژوورەوە
class _AuthGate extends StatelessWidget {
  const _AuthGate();

  @override
  Widget build(BuildContext context) {
    final status = context.watch<Session>().status;

    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 300),
      child: switch (status) {
        SessionStatus.loading => const _Splash(),
        SessionStatus.signedIn => const HomeShell(key: ValueKey('home')),
        SessionStatus.signedOut => const LoginScreen(key: ValueKey('login')),
      },
    );
  }
}

class _Splash extends StatelessWidget {
  const _Splash();

  @override
  Widget build(BuildContext context) => const Scaffold(
        backgroundColor: AppTheme.primary,
        body: Center(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text('AM', style: TextStyle(color: Colors.white, fontSize: 48, fontWeight: FontWeight.w900)),
            SizedBox(height: 8),
            Text('AutoMaster', style: TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w600)),
            SizedBox(height: 32),
            CircularProgressIndicator(color: Colors.white),
          ]),
        ),
      );
}
