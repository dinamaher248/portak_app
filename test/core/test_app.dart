import 'package:flutter/material.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/core/theme/theme.dart';

Widget testApp(Widget child, {String language = 'ar'}) => MaterialApp(
      theme: AppTheme.lightTheme(),
      locale: Locale(language),
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      home: Scaffold(body: child),
    );
