import 'package:flutter/material.dart';

import '../icons/lucide_icon.dart';
import '../icons/lucide_icons.dart';
import '../theme/theme.dart';

/// One onboarding slide of the reference: a rounded icon tile, the brand
/// eyebrow, a large title and one paragraph.
class AppOnboardingSlide {
  const AppOnboardingSlide({
    required this.icon,
    required this.title,
    required this.body,
  });

  final LucideIconData icon;
  final String title;
  final String body;
}

/// The onboarding pager both the driver and the broker build open with.
/// Three slides on the app's gradient, then the caller's own screen.
class AppOnboardingPage extends StatefulWidget {
  const AppOnboardingPage({
    super.key,
    required this.slides,
    required this.gradient,
    required this.eyebrow,
    required this.logoAsset,
    required this.skipLabel,
    required this.nextLabel,
    required this.startLabel,
    required this.onDone,
  });

  final List<AppOnboardingSlide> slides;
  final Gradient gradient;
  final String eyebrow;
  final String logoAsset;
  final String skipLabel;
  final String nextLabel;
  final String startLabel;
  final VoidCallback onDone;

  @override
  State<AppOnboardingPage> createState() => _AppOnboardingPageState();
}

class _AppOnboardingPageState extends State<AppOnboardingPage> {
  final PageController _controller = PageController();
  int _index = 0;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _next() {
    if (_index >= widget.slides.length - 1) {
      widget.onDone();
      return;
    }
    _controller.nextPage(
      duration: const Duration(milliseconds: 220),
      curve: Curves.easeOut,
    );
  }

  @override
  Widget build(BuildContext context) {
    final last = _index == widget.slides.length - 1;
    return Scaffold(
      key: const Key('onboarding_page'),
      body: Container(
        decoration: BoxDecoration(gradient: widget.gradient),
        child: SafeArea(
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
                child: Row(
                  children: [
                    Container(
                      width: 44,
                      height: 44,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: AppColors.surface,
                        borderRadius: BorderRadius.circular(AppRadius.iconBox),
                      ),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(8),
                        child: Image.asset(
                          widget.logoAsset,
                          width: 30,
                          height: 30,
                          fit: BoxFit.contain,
                        ),
                      ),
                    ),
                    const Spacer(),
                    TextButton(
                      key: const Key('onboarding_skip'),
                      onPressed: widget.onDone,
                      style: TextButton.styleFrom(
                        foregroundColor: const Color(0x8CFFFFFF),
                        minimumSize: const Size(AppSizes.minTouch, 36),
                      ),
                      child: Text(widget.skipLabel),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: PageView.builder(
                  controller: _controller,
                  onPageChanged: (i) => setState(() => _index = i),
                  itemCount: widget.slides.length,
                  itemBuilder: (context, i) => _Slide(
                    slide: widget.slides[i],
                    eyebrow: widget.eyebrow,
                  ),
                ),
              ),
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  for (var i = 0; i < widget.slides.length; i++)
                    AnimatedContainer(
                      duration: const Duration(milliseconds: 180),
                      margin: const EdgeInsets.symmetric(horizontal: 3),
                      width: i == _index ? 20 : 6,
                      height: 6,
                      decoration: BoxDecoration(
                        color: i == _index
                            ? AppColors.teal
                            : const Color(0x33FFFFFF),
                        borderRadius: BorderRadius.circular(AppRadius.pill),
                      ),
                    ),
                ],
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(24, 18, 24, 20),
                child: SizedBox(
                  width: double.infinity,
                  child: ElevatedButton(
                    key: const Key('onboarding_next'),
                    onPressed: _next,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.teal,
                      foregroundColor: AppColors.navy,
                      minimumSize: const Size.fromHeight(52),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(last ? widget.startLabel : widget.nextLabel),
                        const SizedBox(width: 6),
                        const LucideIcon(
                          LucideIcons.chevronLeft,
                          size: 16,
                          color: AppColors.navy,
                          flipForRtl: true,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Slide extends StatelessWidget {
  const _Slide({required this.slide, required this.eyebrow});

  final AppOnboardingSlide slide;
  final String eyebrow;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 28),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 80,
            height: 80,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              // The design's icon tile: white 9% on the gradient, with a
              // white 12% hairline.
              color: const Color(0x17FFFFFF),
              border: Border.all(color: const Color(0x1FFFFFFF)),
              borderRadius: BorderRadius.circular(24),
            ),
            child: LucideIcon(slide.icon, size: 32, color: AppColors.teal),
          ),
          const SizedBox(height: 32),
          Text(
            eyebrow,
            textAlign: TextAlign.center,
            style: const TextStyle(
              fontFamily: AppFonts.mono,
              fontSize: 10,
              fontWeight: FontWeight.w700,
              letterSpacing: 1.4,
              color: AppColors.teal,
            ),
          ),
          const SizedBox(height: 12),
          Text(
            slide.title,
            textAlign: TextAlign.center,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 24,
              fontWeight: FontWeight.w800,
              height: 1.55,
              color: AppColors.surface,
            ),
          ),
          const SizedBox(height: 12),
          Text(
            slide.body,
            textAlign: TextAlign.center,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 14,
              fontWeight: FontWeight.w400,
              height: 1.8,
              color: Color(0x8CFFFFFF),
            ),
          ),
        ],
      ),
    );
  }
}
