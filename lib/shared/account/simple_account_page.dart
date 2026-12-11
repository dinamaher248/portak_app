import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../core/l10n/l10n.dart';
import '../../core/l10n/locale_cubit.dart';
import '../../core/theme/theme.dart';
import '../auth/auth.dart';

/// Account tab of the drivers and broker builds: who is signed in, the
/// language, sign out. Read only; editing needs the server (OPEN).
class SimpleAccountPage extends StatelessWidget {
  const SimpleAccountPage({super.key});

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final session = SessionScope.of(context);
    final isArabic = Localizations.localeOf(context).languageCode == 'ar';
    final locales = context.read<LocaleCubit>();
    return Scaffold(
      key: const Key('simple_account_page'),
      appBar: AppBar(title: Text(l10n.accTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(l10n.accName),
                subtitle:
                    Text(session.displayName, key: const Key('profile_name')),
              ),
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(l10n.accContact),
                subtitle: Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text(
                    session.identifier.display,
                    key: const Key('profile_identifier'),
                    textAlign: TextAlign.start,
                  ),
                ),
              ),
              const SizedBox(height: AppSpacing.betweenCards),
              Text(l10n.accLanguage, style: AppTextStyles.sectionTitle),
              const SizedBox(height: AppSpacing.sm),
              SegmentedButton<bool>(
                key: const Key('settings_language'),
                segments: [
                  ButtonSegment(value: true, label: Text(l10n.accLangAr)),
                  ButtonSegment(value: false, label: Text(l10n.accLangEn)),
                ],
                selected: {isArabic},
                onSelectionChanged: (s) {
                  if (s.first != isArabic) locales.toggle();
                },
              ),
              const SizedBox(height: AppSpacing.section),
              OutlinedButton(
                key: const Key('account_sign_out'),
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(AppSizes.button),
                ),
                onPressed: () => context.read<AuthCubit>().signOut(),
                child: Text(l10n.accSignOut),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
