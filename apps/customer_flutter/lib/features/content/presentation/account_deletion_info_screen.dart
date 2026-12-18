import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/config/siamblend_play.dart';
import '../../../core/i18n/customer_localizations.dart';
import '../../../core/navigation/customer_link_launcher.dart';
import '../../../core/tenant/mobile_bootstrap_controller.dart';
import '../../../shared/widgets/app_shell.dart';
import '../../../shared/widgets/customer_page_body.dart';

/// Public web entry point. The request itself still requires normal auth,
/// PIN and OTP on /profile/account-deletion; this page never deletes data.
class AccountDeletionInfoScreen extends ConsumerStatefulWidget {
  const AccountDeletionInfoScreen({super.key});

  @override
  ConsumerState<AccountDeletionInfoScreen> createState() =>
      _AccountDeletionInfoScreenState();
}

class _AccountDeletionInfoScreenState
    extends ConsumerState<AccountDeletionInfoScreen> {
  bool _launchFailed = false;

  Future<void> _openContact(Uri uri) async {
    final opened = await ref
        .read(customerLinkLauncherProvider)
        .openExternal(uri);
    if (mounted) setState(() => _launchFailed = !opened);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final bootstrap = ref.watch(mobileBootstrapProvider);
    final data = bootstrap.valueOrNull;
    final siteName = data?.siteName ?? l10n.contentTermsSiteFallback;
    final email = SiamblendPlay.active
        ? 'th.ganphanit@gmail.com'
        : data?.supportEmail ?? '';
    final emailUri = customerEmailUri(email);
    final phoneUri = SiamblendPlay.active
        ? null
        : customerPhoneUri(data?.supportPhone ?? '');
    final supportUri = SiamblendPlay.active
        ? null
        : customerHttpsUri(data?.supportUrl ?? '');

    return AppShell(
      title: l10n.accountDeletionTitle,
      currentPath: '/account-deletion',
      backPath: '/',
      showBottomNavigation: false,
      compactHeader: true,
      heroMinHeight: customerReferenceCompactHeroHeight,
      heroSheetOverlap: 0,
      heroContentTopGap: 0,
      heroContent: const SizedBox.shrink(),
      child: ListView(
        children: [
          CustomerPageBody(
            maxWidth: 720,
            bottom: 32,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  siteName,
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: 16),
                Text(l10n.accountDeletionPublicIntro(siteName)),
                const SizedBox(height: 20),
                Text(
                  l10n.accountDeletionRequestTitle,
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 12),
                Text(l10n.accountDeletionPublicSteps),
                const SizedBox(height: 12),
                const SizedBox(height: 16),
                FilledButton.icon(
                  key: const ValueKey('public-account-deletion-request'),
                  onPressed: () => context.go('/profile/account-deletion'),
                  icon: const Icon(Icons.person_remove_outlined),
                  label: Text(l10n.accountDeletionPublicOpenRequest),
                ),
                TextButton(
                  onPressed: () => context.push('/privacy'),
                  child: Text(l10n.contentPrivacyTitle),
                ),
                const Divider(height: 32),
                Text(
                  l10n.accountDeletionContactSupport,
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 12),
                Text(l10n.accountDeletionPublicHelp),
                const SizedBox(height: 12),
                if (bootstrap.isLoading)
                  const LinearProgressIndicator()
                else if (emailUri == null &&
                    phoneUri == null &&
                    supportUri == null)
                  Text(l10n.accountDeletionPublicNoContact),
                if (emailUri != null)
                  OutlinedButton.icon(
                    onPressed: () => _openContact(emailUri),
                    icon: const Icon(Icons.email_outlined),
                    label: Text(
                      l10n.accountDeletionContactSupportWithEmail(email),
                    ),
                  ),
                if (phoneUri != null)
                  OutlinedButton.icon(
                    onPressed: () => _openContact(phoneUri),
                    icon: const Icon(Icons.phone_outlined),
                    label: Text(
                      l10n.accountDeletionContactSupportWithPhone(
                        data!.supportPhone,
                      ),
                    ),
                  ),
                if (supportUri != null)
                  OutlinedButton.icon(
                    onPressed: () => _openContact(supportUri),
                    icon: const Icon(Icons.support_agent_outlined),
                    label: Text(l10n.accountDeletionContactSupportOnline),
                  ),
                if (_launchFailed) Text(l10n.accountDeletionLaunchFailed),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
