import 'dart:ui';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import '../core/icons.dart';

import '../core/api.dart';
import '../core/l10n.dart';
import '../core/theme.dart';

/// Warm cream background with soft light (bokeh), behind glass surfaces.
class AppBackground extends StatelessWidget {
  const AppBackground({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0xFFF7F3EC), AppColors.cream, Color(0xFFEDE7DC)],
        ),
      ),
      child: Stack(children: [
        const Positioned(top: -90, right: -70, child: _Blob(color: Color(0x2EDDE3D2), size: 300)),
        const Positioned(top: 170, left: -40, child: _Blob(color: Color(0x8CFFFFFF), size: 90)),
        const Positioned(top: 60, right: 40, child: _Blob(color: Color(0x73FFFFFF), size: 34)),
        const Positioned(bottom: -120, left: -90, child: _Blob(color: Color(0x24F6B26B), size: 320)),
        Positioned.fill(child: child),
      ]),
    );
  }
}

class _Blob extends StatelessWidget {
  const _Blob({required this.color, required this.size});

  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) => IgnorePointer(
        child: Container(width: size, height: size, decoration: BoxDecoration(shape: BoxShape.circle, color: color)),
      );
}

/// Soft white glass card.
class Glass extends StatelessWidget {
  const Glass({super.key, required this.child, this.padding = const EdgeInsets.all(18), this.radius = AppTheme.radius, this.strong = false, this.onTap, this.label, this.color, this.shadow = true});

  final Widget child;
  final EdgeInsetsGeometry padding;
  final double radius;
  final bool strong;
  final VoidCallback? onTap;
  final Color? color;
  final bool shadow;

  /// Accessibility label for icon-only cards (e.g. a back button).
  final String? label;

  @override
  Widget build(BuildContext context) {
    final r = BorderRadius.circular(radius);
    return DecoratedBox(
      decoration: BoxDecoration(borderRadius: r, boxShadow: shadow ? AppColors.shadow : null),
      child: ClipRRect(
        borderRadius: r,
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: 18, sigmaY: 18),
          child: Material(
            color: color ?? (strong ? AppColors.glassStrong : AppColors.glass),
            shape: RoundedRectangleBorder(borderRadius: r, side: const BorderSide(color: AppColors.glassBorder)),
            child: onTap == null
                ? Padding(padding: padding, child: child)
                : Semantics(
                    button: true,
                    label: label,
                    child: InkWell(onTap: onTap, borderRadius: r, child: Padding(padding: padding, child: child)),
                  ),
          ),
        ),
      ),
    );
  }
}

/// Main call to action: orange gradient pill.
class ActionButton extends StatelessWidget {
  const ActionButton({super.key, required this.label, required this.onPressed, this.icon, this.height = 54, this.busy = false});

  final String label;
  final VoidCallback? onPressed;
  final IconData? icon;
  final double height;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final enabled = onPressed != null && !busy;
    return Semantics(
      button: true,
      enabled: enabled,
      child: AnimatedOpacity(
        duration: const Duration(milliseconds: 150),
        opacity: enabled || busy ? 1 : 0.5,
        child: DecoratedBox(
          decoration: BoxDecoration(
            gradient: AppColors.actionGradient,
            borderRadius: BorderRadius.circular(height / 2),
            boxShadow: const [BoxShadow(color: Color(0x61F2994A), blurRadius: 24, offset: Offset(0, 12))],
          ),
          child: Material(
            type: MaterialType.transparency,
            child: InkWell(
              onTap: enabled ? onPressed : null,
              borderRadius: BorderRadius.circular(height / 2),
              child: SizedBox(
                height: height,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 22),
                  child: Row(mainAxisSize: MainAxisSize.min, mainAxisAlignment: MainAxisAlignment.center, children: [
                    if (busy)
                      const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.2, color: Colors.white))
                    else ...[
                      if (icon != null) ...[Icon(icon, color: Colors.white, size: 20), const SizedBox(width: 10)],
                      Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w500))),
                    ],
                  ]),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// 44px round icon button (white card or glass over images).
class RoundButton extends StatelessWidget {
  const RoundButton({super.key, required this.icon, required this.onTap, this.label, this.color = AppColors.ink, this.glass = false, this.background});

  final IconData icon;
  final VoidCallback? onTap;
  final String? label;
  final Color color;
  final bool glass;
  final Color? background;

  @override
  Widget build(BuildContext context) => Glass(
        radius: 22,
        padding: const EdgeInsets.all(11),
        strong: !glass,
        color: background ?? (glass ? const Color(0x99FFFFFF) : Colors.white),
        shadow: !glass,
        onTap: onTap,
        label: label,
        child: Icon(icon, size: 22, color: color),
      );
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.action, this.onAction});

  final String text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(4, 20, 4, 10),
        child: Row(children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.titleMedium)),
          if (action != null) TextButton(onPressed: onAction, child: Text(action!, style: const TextStyle(color: AppColors.sageDeep))),
        ]),
      );
}

class NetImage extends StatelessWidget {
  const NetImage(this.url, {super.key, this.fit = BoxFit.cover, this.radius = 14, this.aspect});

  final String? url;
  final BoxFit fit;
  final double radius;
  final double? aspect;

  @override
  Widget build(BuildContext context) {
    Widget img = url == null || url!.isEmpty
        ? const ColoredBox(color: Color(0xFFF7F3EC), child: Center(child: Icon(PhosphorIconsRegular.armchair, color: AppColors.muted)))
        : Image.network(url!, fit: fit, errorBuilder: (_, _, _) => const ColoredBox(color: Color(0xFFF7F3EC), child: Center(child: Icon(PhosphorIconsRegular.imageBroken, color: AppColors.muted))));
    if (aspect != null) img = AspectRatio(aspectRatio: aspect!, child: img);
    return ClipRRect(borderRadius: BorderRadius.circular(radius), child: img);
  }
}

class StatusChip extends StatelessWidget {
  const StatusChip(this.label, {super.key, this.color = AppColors.muted});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
        decoration: BoxDecoration(color: color.withValues(alpha: 0.14), borderRadius: BorderRadius.circular(10)),
        child: Text(label, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w500)),
      );
}

class EmptyState extends StatelessWidget {
  const EmptyState({super.key, required this.icon, required this.text, this.action, this.onAction});

  final IconData icon;
  final String text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Container(
              width: 72,
              height: 72,
              decoration: BoxDecoration(color: AppColors.sageSoft, borderRadius: BorderRadius.circular(26)),
              child: Icon(icon, size: 32, color: AppColors.sageDeep),
            ),
            const SizedBox(height: 14),
            Text(text, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted)),
            if (action != null) ...[const SizedBox(height: 16), ActionButton(onPressed: onAction, label: action!)],
          ]),
        ),
      );
}

/// Loads data and shows loading / error / content states.
class AsyncView<T> extends StatefulWidget {
  const AsyncView({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final Widget Function(BuildContext, T, VoidCallback reload) builder;

  @override
  State<AsyncView<T>> createState() => _AsyncViewState<T>();
}

class _AsyncViewState<T> extends State<AsyncView<T>> {
  late Future<T> _future = widget.load();

  void _reload() => setState(() => _future = widget.load());

  @override
  Widget build(BuildContext context) => FutureBuilder<T>(
        future: _future,
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator(strokeWidth: 2.5, color: AppColors.sage));
          }
          if (snap.hasError) {
            return EmptyState(icon: PhosphorIconsRegular.wifiSlash, text: '${snap.error}', action: context.t('retry'), onAction: _reload);
          }
          return widget.builder(context, snap.data as T, _reload);
        },
      );
}

void showMessage(BuildContext context, String text, {bool error = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(text), backgroundColor: error ? AppColors.bad : null));
}

String errorText(BuildContext context, Object e) => e is ApiException ? e.message : context.tr('error');

/// Numeric text field (cm, DZD...).
class NumberField extends StatelessWidget {
  const NumberField({super.key, required this.controller, required this.label, this.suffix, this.required = true, this.decimal = true});

  final TextEditingController controller;
  final String label;
  final String? suffix;
  final bool required;
  final bool decimal;

  @override
  Widget build(BuildContext context) => TextFormField(
        controller: controller,
        keyboardType: TextInputType.numberWithOptions(decimal: decimal),
        inputFormatters: [FilteringTextInputFormatter.allow(RegExp(decimal ? r'[0-9.]' : r'[0-9]'))],
        decoration: InputDecoration(labelText: label, suffixText: suffix),
        validator: (v) => required && (v == null || double.tryParse(v) == null) ? context.tr('required') : null,
      );
}

class PriceText extends StatelessWidget {
  const PriceText(this.value, {super.key, this.style});

  final num value;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final base = style ?? const TextStyle(fontWeight: FontWeight.w500, fontSize: 16);
    final locale = Localizations.localeOf(context).languageCode;
    final text = formatMoney(value, locale);
    // Small, muted currency like the design: "38 000 دج".
    final unit = L10n.tr(locale, 'dzd');
    final number = text.substring(0, text.length - unit.length).trim();
    return Text.rich(
      TextSpan(children: [
        TextSpan(text: number),
        if (unit.isNotEmpty) TextSpan(text: ' $unit', style: TextStyle(fontSize: (base.fontSize ?? 16) * 0.62, fontWeight: FontWeight.w400, color: AppColors.muted)),
      ]),
      style: base,
      textDirection: TextDirection.ltr,
      semanticsLabel: text,
    );
  }
}
