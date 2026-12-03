import 'package:automaster_customer/core/api_client.dart';
import 'package:automaster_customer/core/i18n.dart';
import 'package:automaster_customer/core/token_storage.dart';
import 'package:automaster_customer/data/api_service.dart';
import 'package:automaster_customer/screens/auth/auth_header.dart';
import 'package:automaster_customer/screens/auth/login_screen.dart';
import 'package:automaster_customer/state/session.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

void main() {
  Widget app(Widget child) {
    final tokens = TokenStorage();
    final api = ApiService(ApiClient(tokens));
    return MultiProvider(
      providers: [
        Provider.value(value: api),
        ChangeNotifierProvider(create: (_) => I18n()), // 🌍 دوگمەی زمان لە شاشەی چوونەژوورەوە پێویستی پێیەتی
        ChangeNotifierProvider(create: (_) => Session(tokens, api)),
      ],
      child: MaterialApp(home: Directionality(textDirection: TextDirection.rtl, child: child)),
    );
  }

  testWidgets('شاشەی چوونەژوورەوە: خانەکان و پشکنینی بەتاڵ', (tester) async {
    await tester.pumpWidget(app(const LoginScreen()));
    await tester.pumpAndSettle();

    expect(find.text('ژمارەی تەلەفۆن'), findsOneWidget);
    expect(find.text('چوونەژوورەوە'), findsOneWidget);

    // بەبێ پڕکردنەوە ← هەڵەی کوردی، بەبێ ناردن بۆ سێرڤەر
    await tester.tap(find.text('چوونەژوورەوە'));
    await tester.pump();
    expect(find.text('ژمارەی تەلەفۆن بنووسە.'), findsOneWidget);
    expect(find.text('پاسوۆرد بنووسە.'), findsOneWidget);
  });

  test('پشکنینی ژمارەی تەلەفۆن', () {
    expect(validatePhone(''), isNotNull);
    expect(validatePhone('075'), isNotNull);
    expect(validatePhone('0750 111 2233'), isNull);
    expect(validatePhone('+964 750 111 2233'), isNull);
  });

  test('ApiException هەڵەی خانەکان دەپارێزێت', () {
    final e = ApiException('هەڵە', statusCode: 422, fieldErrors: {'phone': 'ژمارە هەڵەیە'});
    expect(e.fieldErrors['phone'], 'ژمارە هەڵەیە');
    expect(e.isUnauthorized, isFalse);
  });
}
