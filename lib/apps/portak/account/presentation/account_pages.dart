import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/l10n/locale_cubit.dart';
import '../../../../core/theme/theme.dart';
import '../../../../shared/auth/auth.dart';
import '../../../../core/l10n/formatters.dart';
import '../../home/presentation/portak_drawer.dart' show PortakAvatar;
import '../domain/account.dart';

extension AccountLabels on AppLocalizations {
  String docKindLabel(DocumentKind k) {
    switch (k) {
      case DocumentKind.invoice:
        return accDocType_invoice;
      case DocumentKind.packingList:
        return accDocType_packingList;
      case DocumentKind.other:
        return accDocType_other;
    }
  }
}

Widget _page(String key, String title, List<Widget> children) {
  return Scaffold(
    key: Key(key),
    appBar: AppBar(title: Text(title)),
    body: Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 640),
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: children,
        ),
      ),
    ),
  );
}

/// The account tab of the Portak reference: the account block, the three
/// counters and the six destinations, with sign out as its own row.
class AccountPage extends StatelessWidget {
  const AccountPage({
    super.key,
    required this.session,
    required this.repository,
    required this.onSignOut,
    this.totalShipments,
    this.deliveredShipments,
    this.embedded = false,
  });

  /// True when the page is shown inside the shell's tab area rather than
  /// pushed on its own route.
  final bool embedded;

  final AuthSession session;
  final AccountRepository repository;
  final VoidCallback onSignOut;
  final int? totalShipments;
  final int? deliveredShipments;

  void _soon(BuildContext context) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(context.l10n.featureComingSoon)),
    );
  }

  void _open(BuildContext context, Widget page) {
    Navigator.of(context).push<void>(MaterialPageRoute(builder: (_) => page));
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final total = totalShipments;
    final delivered = deliveredShipments;
    return Scaffold(
      key: const Key('account_page'),
      backgroundColor: AppColors.pageBackground,
      body: ListView(
        padding: EdgeInsets.zero,
        children: [
          _AccountHeader(
            session: session,
            showBack: !embedded && Navigator.of(context).canPop(),
          ),
          if (total != null || delivered != null)
            Container(
              key: const Key('account_stats'),
              decoration: const BoxDecoration(
                color: AppColors.surface,
                border: Border(
                  bottom: BorderSide(color: Color(0xFFE4EAF1)),
                ),
              ),
              padding: const EdgeInsets.symmetric(vertical: 14),
              child: Row(
                children: [
                  if (total != null)
                    Expanded(
                      child: _Stat(
                        value: AppFormatters.number(total.toDouble()),
                        label: l10n.accStatShipments,
                        valueKey: const Key('account_stat_total'),
                      ),
                    ),
                  if (total != null && delivered != null)
                    const _StatDivider(),
                  if (delivered != null)
                    Expanded(
                      child: _Stat(
                        value: AppFormatters.number(delivered.toDouble()),
                        label: l10n.accStatDelivered,
                        valueKey: const Key('account_stat_delivered'),
                      ),
                    ),
                  // The design is a three-cell grid; with two real counters the
                  // empty third cell keeps the cells a third wide each so the
                  // band still reads as that grid.
                  const Expanded(child: SizedBox.shrink()),
                ],
              ),
            ),
          const SizedBox(height: 16),
          for (final row in <Widget>[
            _AccountRow(
              key: const Key('acc_profile'),
              icon: LucideIcons.user,
              tint: const Color(0xFF2F6FED),
              label: l10n.accProfile,
              onTap: () => _open(context, ProfilePage(session: session)),
            ),
            _AccountRow(
              key: const Key('acc_notifications'),
              icon: LucideIcons.bell,
              tint: const Color(0xFFD97706),
              label: l10n.accNotifications,
              onTap: () => _soon(context),
            ),
            _AccountRow(
              key: const Key('acc_security'),
              icon: LucideIcons.shieldCheck,
              tint: const Color(0xFF059669),
              label: l10n.accSecurity,
              onTap: () => _soon(context),
            ),
            _AccountRow(
              key: const Key('acc_payments'),
              icon: LucideIcons.creditCard,
              tint: const Color(0xFF7C3AED),
              label: l10n.accPaymentMethods,
              onTap: () => _soon(context),
            ),
            _AccountRow(
              key: const Key('acc_support'),
              icon: LucideIcons.lifeBuoy,
              tint: const Color(0xFF2F6FED),
              label: l10n.accSupport,
              onTap: () => _open(context, SupportPage(repository: repository)),
            ),
            _AccountRow(
              key: const Key('acc_sign_out'),
              icon: LucideIcons.logOut,
              tint: const Color(0xFFDC2626),
              label: l10n.accSignOut,
              danger: true,
              onTap: () {
                if (!embedded) Navigator.of(context).popUntil((r) => r.isFirst);
                onSignOut();
              },
            ),
          ])
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
              child: row,
            ),
          const SizedBox(height: 24),
        ],
      ),
    );
  }
}

class _AccountHeader extends StatelessWidget {
  const _AccountHeader({required this.session, required this.showBack});

  final bool showBack;

  final AuthSession session;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      width: double.infinity,
      decoration: const BoxDecoration(gradient: AppColors.headerGradient),
      padding: EdgeInsetsDirectional.fromSTEB(
        16,
        16 + MediaQuery.paddingOf(context).top,
        16,
        16,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PortakAvatar(size: 52),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  session.displayName,
                  key: const Key('account_name'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 18,
                    fontWeight: FontWeight.w800,
                    height: 1.5,
                    color: AppColors.surface,
                  ),
                ),
                Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text(
                    session.identifier.display,
                    key: const Key('account_identifier'),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.start,
                    style: const TextStyle(
                      fontFamily: AppFonts.primary,
                      fontSize: 12,
                      fontWeight: FontWeight.w400,
                      height: 1.5,
                      color: Color(0xB3FFFFFF),
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                // Wrap, not Row: the two chips have to fit beside the avatar
                // and the back control at the narrowest width.
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    _Chip(
                      key: const Key('account_chip_customer'),
                      label: l10n.accChipCustomer,
                    ),
                    _Chip(
                      key: const Key('account_chip_verified'),
                      label: l10n.accChipVerified,
                      strong: true,
                    ),
                  ],
                ),
              ],
            ),
          ),
          // The design reaches this screen from the bottom bar and draws no
          // back control; the app pushes it, so keep one at the far end.
          if (showBack) const BackButton(color: AppColors.surface),
        ],
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({super.key, required this.label, this.strong = false});

  final String label;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(
        color: strong ? const Color(0x3300A86B) : const Color(0x1AFFFFFF),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontFamily: AppFonts.primary,
          fontSize: 10,
          fontWeight: FontWeight.w700,
          height: 1.6,
          color: strong ? const Color(0xFF6EE7B7) : const Color(0xCCFFFFFF),
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({
    required this.value,
    required this.label,
    required this.valueKey,
  });

  final String value;
  final String label;
  final Key valueKey;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Text(
          value,
          key: valueKey,
          style: const TextStyle(
            fontFamily: AppFonts.primary,
            fontSize: 20,
            fontWeight: FontWeight.w800,
            height: 1.3,
            color: AppColors.navy,
          ),
        ),
        Text(
          label,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: const TextStyle(
            fontFamily: AppFonts.primary,
            fontSize: 12,
            fontWeight: FontWeight.w500,
            height: 1.5,
            color: AppColors.textSecondary,
          ),
        ),
      ],
    );
  }
}

class _StatDivider extends StatelessWidget {
  const _StatDivider();

  @override
  Widget build(BuildContext context) {
    return Container(width: 1, height: 34, color: const Color(0xFFE4EAF1));
  }
}

class _AccountRow extends StatelessWidget {
  const _AccountRow({
    super.key,
    required this.icon,
    required this.tint,
    required this.label,
    required this.onTap,
    this.danger = false,
  });

  final LucideIconData icon;
  final Color tint;
  final String label;
  final VoidCallback onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 15),
          child: Row(
            children: [
              Container(
                width: 38,
                height: 38,
                decoration: BoxDecoration(
                  color: tint.withValues(alpha: 0.12),
                  shape: BoxShape.circle,
                ),
                child: LucideIcon(icon, size: 16, color: tint),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    height: 1.4,
                    color: danger ? const Color(0xFFDC2626) : AppColors.navy,
                  ),
                ),
              ),
              const LucideIcon(
                LucideIcons.chevronRight,
                size: 18,
                color: Color(0xFF9AA9B8),
                flipForRtl: true,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Read-only: editing needs the server (OPEN).
class ProfilePage extends StatelessWidget {
  const ProfilePage({super.key, required this.session});

  final AuthSession session;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return _page('profile_page', l10n.accProfile, [
      ListTile(
        contentPadding: EdgeInsets.zero,
        title: Text(l10n.accName),
        subtitle: Text(session.displayName, key: const Key('profile_name')),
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
      Text(l10n.accProfileNote, style: AppTextStyles.bodySmall),
    ]);
  }
}

class SettingsPage extends StatelessWidget {
  const SettingsPage({super.key, required this.onSignOut});

  final VoidCallback onSignOut;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final isArabic = Localizations.localeOf(context).languageCode == 'ar';
    final locales = context.read<LocaleCubit>();
    return _page('settings_page', l10n.accSettings, [
      Text(l10n.accLanguage, style: AppTextStyles.sectionTitle),
      const SizedBox(height: AppSpacing.sm),
      SegmentedButton<bool>(
        key: const Key('settings_language'),
        segments: [
          ButtonSegment(
            value: true,
            label: Text(l10n.accLangAr),
          ),
          ButtonSegment(
            value: false,
            label: Text(l10n.accLangEn),
          ),
        ],
        selected: {isArabic},
        onSelectionChanged: (s) {
          if (s.first != isArabic) locales.toggle();
        },
      ),
      const SizedBox(height: AppSpacing.section),
      OutlinedButton(
        key: const Key('settings_sign_out'),
        style: OutlinedButton.styleFrom(
          minimumSize: const Size.fromHeight(AppSizes.button),
        ),
        onPressed: () {
          Navigator.of(context).popUntil((r) => r.isFirst);
          onSignOut();
        },
        child: Text(l10n.accSignOut),
      ),
    ]);
  }
}

class SupportPage extends StatefulWidget {
  const SupportPage({super.key, required this.repository});

  final AccountRepository repository;

  @override
  State<SupportPage> createState() => _SupportPageState();
}

class _SupportPageState extends State<SupportPage> {
  final TextEditingController _text = TextEditingController();
  List<SupportMessage>? _messages;
  SupportError? _error;
  bool _sent = false;
  bool _failed = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final m = await widget.repository.supportMessages();
      if (mounted) setState(() => _messages = m);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _send() async {
    setState(() {
      _busy = true;
      _error = null;
      _sent = false;
    });
    try {
      await widget.repository.sendSupport(_text.text);
      _text.clear();
      _sent = true;
    } on SupportException catch (e) {
      _error = e.error;
    }
    await _load();
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final messages = _messages;
    return _page('support_page', l10n.accSupport, [
      Text(l10n.accSupportIntro, style: AppTextStyles.bodySecondary),
      const SizedBox(height: AppSpacing.betweenCards),
      TextField(
        key: const Key('support_text'),
        controller: _text,
        maxLines: 4,
        decoration: InputDecoration(
          labelText: l10n.accSupportHint,
          errorText: switch (_error) {
            SupportError.empty => l10n.accSupportErrEmpty,
            SupportError.tooLong =>
              l10n.accSupportErrLong(SupportRules.maxMessageLength.toString()),
            null => null,
          },
        ),
      ),
      const SizedBox(height: AppSpacing.sm),
      ElevatedButton(
        key: const Key('support_send'),
        style: ElevatedButton.styleFrom(
          minimumSize: const Size.fromHeight(AppSizes.button),
        ),
        onPressed: _busy ? null : _send,
        child: Text(l10n.accSupportSend),
      ),
      if (_sent)
        Padding(
          padding: const EdgeInsets.only(top: AppSpacing.sm),
          child: Text(l10n.accSupportSent, key: const Key('support_sent')),
        ),
      const SizedBox(height: AppSpacing.section),
      Text(l10n.accSupportHistory, style: AppTextStyles.sectionTitle),
      const SizedBox(height: AppSpacing.sm),
      if (_failed)
        Text(l10n.accLoadFailed)
      else if (messages == null)
        const Center(child: CircularProgressIndicator())
      else if (messages.isEmpty)
        Text(l10n.accSupportEmpty, key: const Key('support_empty'))
      else
        for (final m in messages)
          Card(
            child: ListTile(key: Key('support_${m.id}'), title: Text(m.text)),
          ),
    ]);
  }
}

class DocumentsPage extends StatefulWidget {
  const DocumentsPage({super.key, required this.repository});

  final AccountRepository repository;

  @override
  State<DocumentsPage> createState() => _DocumentsPageState();
}

class _DocumentsPageState extends State<DocumentsPage> {
  List<CustomerDocument>? _docs;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    widget.repository.documents().then((d) {
      if (mounted) setState(() => _docs = d);
    }).catchError((_) {
      if (mounted) setState(() => _failed = true);
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final docs = _docs;
    return _page('documents_page', l10n.accDocuments, [
      if (_failed)
        Text(l10n.accLoadFailed)
      else if (docs == null)
        const Center(child: CircularProgressIndicator())
      else if (docs.isEmpty)
        Text(l10n.accDocsEmpty, key: const Key('docs_empty'))
      else
        for (final d in docs)
          Card(
            child: ListTile(
              key: Key('doc_${d.id}'),
              minTileHeight: AppSizes.input,
              leading: const LucideIcon(
                LucideIcons.fileCheck,
                size: 20,
                color: AppColors.navy,
              ),
              title: Directionality(
                textDirection: TextDirection.ltr,
                child: Text(d.name, textAlign: TextAlign.start),
              ),
              subtitle: Text('${l10n.docKindLabel(d.kind)} · ${d.shipmentRef}'),
            ),
          ),
      const SizedBox(height: AppSpacing.sm),
      Text(l10n.accDocsSample, style: AppTextStyles.bodySmall),
    ]);
  }
}
