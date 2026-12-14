import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/l10n/locale_cubit.dart';
import '../../../../core/theme/theme.dart';
import '../../../../shared/auth/auth.dart';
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

/// Menu: profile, settings, support, documents.
class AccountPage extends StatelessWidget {
  const AccountPage({
    super.key,
    required this.session,
    required this.repository,
    required this.onSignOut,
  });

  final AuthSession session;
  final AccountRepository repository;
  final VoidCallback onSignOut;

  Widget _tile(BuildContext context, String key, String label, Widget page) {
    return Card(
      child: ListTile(
        key: Key(key),
        minTileHeight: AppSizes.input,
        title: Text(label),
        trailing: const LucideIcon(
          LucideIcons.chevronRight,
          size: 16,
          color: AppColors.textSecondary,
          flipForRtl: true,
        ),
        onTap: () => Navigator.of(context)
            .push<void>(MaterialPageRoute(builder: (_) => page)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return _page('account_page', l10n.accTitle, [
      _tile(context, 'acc_profile', l10n.accProfile,
          ProfilePage(session: session)),
      _tile(context, 'acc_settings', l10n.accSettings,
          SettingsPage(onSignOut: onSignOut)),
      _tile(context, 'acc_support', l10n.accSupport,
          SupportPage(repository: repository)),
      _tile(context, 'acc_documents', l10n.accDocuments,
          DocumentsPage(repository: repository)),
    ]);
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
