import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/config/app_config.dart';
import '../../core/config/siamblend_play.dart';
import '../../core/i18n/app_locale.dart';
import '../../core/i18n/customer_localizations.dart';
import '../../core/navigation/web_runtime.dart';
import '../../core/tenant/customer_tenant_host.dart';
import '../../core/tenant/mobile_bootstrap_controller.dart';
import '../../core/utils/formatters.dart';

final siamblendProvider = Provider<bool>((ref) {
  if (SiamblendPlay.active) return true;
  final config = ref.watch(appConfigProvider);
  final bootstrap = ref.watch(mobileBootstrapProvider).valueOrNull;
  final host = resolveCustomerTenantHost(
    configuredTenantHost: config.normalizedTenantHost,
    runtimeTenantHost: bootstrap?.tenantHost ?? '',
    runtimeCanonicalUrl: bootstrap?.canonicalUrl ?? '',
    apiBaseUrl: config.apiBaseUrl,
  );
  const hosts = {'siamblend.com', 'www.siamblend.com'};
  return hosts.contains(host) || hosts.contains(currentWebHost);
});

const siamblendSurface = Color(0xfff3f6fc);
const siamblendInk = Color(0xff082653);
const siamblendMuted = Color(0xff566b88);
const siamblendBlue = Color(0xff0b3f82);
const siamblendGold = Color(0xffffdf99);
const siamblendShadow = BoxShadow(
  color: Color(0x0c082653),
  offset: Offset(0, 5),
  blurRadius: 16,
);

TextStyle siamblendText(
  double size, {
  Color color = siamblendInk,
  FontWeight weight = FontWeight.w500,
  double height = 1.32,
}) {
  return TextStyle(
    fontFamily: 'Kanit',
    fontSize: size,
    color: color,
    fontWeight: weight,
    height: height,
    letterSpacing: 0,
  );
}

class SiamblendDrawDate extends StatelessWidget {
  const SiamblendDrawDate(this.drawAt, {super.key});
  final Object? drawAt;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final date = formatBangkokLocalizedShortDate(
      drawAt,
      localeTag(l10n.locale),
    );
    const color = Color(0xffdaeaff);
    return Row(
      children: [
        const Icon(Icons.calendar_month_outlined, color: color, size: 15),
        const SizedBox(width: 5),
        Flexible(
          child: Text(
            date == '-'
                ? l10n.countdownCurrentDrawFallback
                : l10n.resultDrawDate(date),
            style: siamblendText(14, color: color, weight: FontWeight.w400),
          ),
        ),
      ],
    );
  }
}

/// The navy backdrop follows the height of the form, even when text wraps.
/// Only the desktop search page shows its catalog beside the form.
class SiamblendLayout extends StatelessWidget {
  const SiamblendLayout({
    super.key,
    required this.toolbar,
    required this.hero,
    required this.side,
    this.belowHero,
    this.footer,
    this.search = false,
    this.selling = false,
    this.bottomPadding = 0,
  });

  final Widget toolbar;
  final Widget hero;
  final Widget side;
  final Widget? belowHero;
  final Widget? footer;
  final bool search;
  final bool selling;
  final double bottomPadding;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final wide = width >= 960;
    final inset = wide
        ? 32.0
        : width >= 680
        ? 26.0
        : width < 356
        ? 14.0
        : 18.0;
    final maxWidth = wide
        ? 1112.0
        : search
        ? 700.0
        : 760.0;
    final gutter = inset + (width - maxWidth).clamp(0.0, double.infinity) / 2;
    final barHeight = wide ? (selling ? 70.0 : 76.0) : (selling ? 62.0 : 67.0);
    final top = MediaQuery.paddingOf(context).top + barHeight;
    final extension = search || selling
        ? 0.0
        : wide
        ? 143.0
        : 118.0;
    final left = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Stack(
          clipBehavior: Clip.none,
          children: [
            Positioned(
              left: -gutter,
              width: width,
              top: -top,
              bottom: -extension,
              child: const IgnorePointer(
                child: CustomPaint(painter: _NavyPainter()),
              ),
            ),
            hero,
          ],
        ),
        if (belowHero != null) belowHero!,
      ],
    );
    return ColoredBox(
      color: siamblendSurface,
      child: SingleChildScrollView(
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        padding: EdgeInsets.fromLTRB(
          gutter,
          0,
          gutter,
          bottomPadding + MediaQuery.paddingOf(context).bottom,
        ),
        child: Stack(
          children: [
            Padding(
              padding: EdgeInsets.only(top: top),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (wide && search)
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(flex: 46, child: left),
                        const SizedBox(width: 30),
                        Expanded(
                          flex: 54,
                          child: Padding(
                            padding: const EdgeInsets.only(top: 21),
                            child: side,
                          ),
                        ),
                      ],
                    )
                  else ...[
                    left,
                    side,
                  ],
                  if (footer != null) footer!,
                ],
              ),
            ),
            Positioned(
              left: 0,
              right: 0,
              top: 0,
              height: top,
              child: SafeArea(
                bottom: false,
                left: false,
                right: false,
                child: DecoratedBox(
                  decoration: const BoxDecoration(
                    border: Border(
                      bottom: BorderSide(color: Color(0x26ffffff)),
                    ),
                  ),
                  child: toolbar,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _NavyPainter extends CustomPainter {
  const _NavyPainter();
  @override
  void paint(Canvas canvas, Size size) {
    final bounds = Offset.zero & size;
    canvas.save();
    canvas.clipRect(bounds);
    canvas.drawRect(
      bounds,
      Paint()
        ..shader = const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [
            Color(0xff104783),
            Color(0xff082c5a),
            Color(0xff051d43),
            Color(0xff041735),
          ],
          stops: [0, .32, .65, 1],
        ).createShader(bounds),
    );
    canvas.translate(size.width - 15, 145);
    final stroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = .7;
    for (final rotation in [.48, 1.12]) {
      canvas.save();
      canvas.rotate(rotation);
      for (var i = 1; i <= 33; i++) {
        stroke.color = const Color(
          0xffedcf8d,
        ).withValues(alpha: .14 * (1 - i / 34));
        canvas.drawOval(
          Rect.fromCenter(
            center: Offset.zero,
            width: i * 15.0,
            height: i * 23.0,
          ),
          stroke,
        );
      }
      canvas.restore();
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(_NavyPainter oldDelegate) => false;
}
