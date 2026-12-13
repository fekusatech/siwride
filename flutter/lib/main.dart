import 'package:flutter/material.dart';

import 'pages/password_reset_page.dart';
import 'pages/splash_page.dart';
import 'theme/app_theme.dart';

void main() {
  runApp(const SiwrideApp());
}

class SiwrideApp extends StatelessWidget {
  const SiwrideApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Siwride Customer',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light,
      // Only a light theme is designed today; pin it explicitly so the app
      // doesn't partially invert under the system dark-mode setting.
      themeMode: ThemeMode.light,
      home: const SplashPage(),
      onGenerateRoute: (settings) {
        final uri = Uri.tryParse(settings.name ?? '');
        if (uri?.path != '/customer/reset-password' ||
            uri?.queryParameters['token'] == null ||
            uri?.queryParameters['email'] == null) {
          return null;
        }
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => PasswordResetPage(initialLink: uri.toString()),
        );
      },
    );
  }
}
