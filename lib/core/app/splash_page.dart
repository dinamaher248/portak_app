import 'dart:async';

import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import 'app_config.dart';

/// Temporary splash: the build's own logo on the logo's own background, with
/// the app name under it. No new logo or identity is introduced here.
class SplashPage extends StatelessWidget {
  const SplashPage({super.key, required this.config});

  final AppConfig config;

  @override
  Widget build(BuildContext context) {
    final branding = config.branding;
    final background = branding.splashBackground;
    final dark =
        ThemeData.estimateBrightnessForColor(background) == Brightness.dark;
    final textColor = dark ? Colors.white : const Color(0xFF062451);

    return Scaffold(
      key: const Key('splash_page'),
      backgroundColor: background,
      body: SafeArea(
        child: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Image.asset(
                branding.logoAsset,
                key: const Key('splash_logo'),
                width: 160,
                height: 160,
                errorBuilder: (_, __, ___) => Icon(
                  Icons.local_shipping_outlined,
                  size: 96,
                  color: textColor,
                ),
              ),
              const SizedBox(height: 16),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 24),
                child: Text(
                  config.displayName(context.l10n),
                  textAlign: TextAlign.center,
                  style: Theme.of(context)
                      .textTheme
                      .titleLarge
                      ?.copyWith(color: textColor),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Shows [SplashPage] for [duration], then [child]. A zero duration skips
/// the splash and starts no timer.
class SplashGate extends StatefulWidget {
  const SplashGate({
    super.key,
    required this.config,
    required this.child,
    this.duration = const Duration(milliseconds: 1200),
  });

  final AppConfig config;
  final Widget child;
  final Duration duration;

  @override
  State<SplashGate> createState() => _SplashGateState();
}

class _SplashGateState extends State<SplashGate> {
  Timer? _timer;
  late bool _showSplash = widget.duration > Duration.zero;

  @override
  void initState() {
    super.initState();
    if (_showSplash) {
      _timer = Timer(widget.duration, () {
        if (mounted) setState(() => _showSplash = false);
      });
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return _showSplash ? SplashPage(config: widget.config) : widget.child;
  }
}
