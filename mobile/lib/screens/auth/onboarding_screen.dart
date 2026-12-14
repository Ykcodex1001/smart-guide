import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/l10n.dart';
import '../../core/session.dart';
import '../../core/theme.dart';
import '../../widgets/glass.dart';
import 'language_switch.dart';

class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({super.key});

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  final _pages = PageController();
  int _index = 0;

  static const _slides = [
    ('assets/images/room-aerial.jpg', 'onb1Title', 'onb1Body'),
    ('assets/images/onb-products.png', 'onb2Title', 'onb2Body'),
    ('assets/images/room-render.jpg', 'onb3Title', 'onb3Body'),
  ];

  @override
  Widget build(BuildContext context) {
    final last = _index == _slides.length - 1;
    return Scaffold(
      body: AppBackground(
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(children: [
              Row(children: [
                Text(context.t('appName'), style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 16)),
                const Spacer(),
                const LanguageSwitch(),
              ]),
              Expanded(
                child: PageView.builder(
                  controller: _pages,
                  itemCount: _slides.length,
                  onPageChanged: (i) => setState(() => _index = i),
                  itemBuilder: (context, i) {
                    final (image, title, body) = _slides[i];
                    return Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                      Flexible(
                        child: ConstrainedBox(
                          constraints: const BoxConstraints(maxHeight: 360, maxWidth: 420),
                          child: Glass(
                            radius: 36,
                            padding: const EdgeInsets.all(8),
                            child: ClipRRect(
                              borderRadius: BorderRadius.circular(30),
                              child: Image.asset(image, fit: image.endsWith('.png') ? BoxFit.contain : BoxFit.cover, width: double.infinity),
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(height: 32),
                      Text(context.t(title), textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineMedium),
                      const SizedBox(height: 12),
                      Text(context.t(body), textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted, fontSize: 16, height: 1.5)),
                    ]);
                  },
                ),
              ),
              Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                for (var i = 0; i < _slides.length; i++)
                  AnimatedContainer(
                    duration: const Duration(milliseconds: 200),
                    margin: const EdgeInsets.symmetric(horizontal: 3),
                    width: i == _index ? 22 : 7,
                    height: 7,
                    decoration: BoxDecoration(color: i == _index ? AppColors.orange : AppColors.line, borderRadius: BorderRadius.circular(4)),
                  ),
              ]),
              const SizedBox(height: 24),
              Row(children: [
                if (!last) TextButton(onPressed: () => context.read<Session>().finishOnboarding(), child: Text(context.t('skip'), style: const TextStyle(color: AppColors.muted))),
                const Spacer(),
                ActionButton(
                  label: context.t(last ? 'start' : 'next'),
                  onPressed: () => last
                      ? context.read<Session>().finishOnboarding()
                      : _pages.nextPage(duration: const Duration(milliseconds: 300), curve: Curves.easeOut),
                ),
              ]),
            ]),
          ),
        ),
      ),
    );
  }
}
