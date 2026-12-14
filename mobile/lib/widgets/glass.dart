import 'dart:ui';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/l10n.dart';
import '../core/theme.dart';

/// Soft background behind glass surfaces.
class AppBackground extends StatelessWidget {
  const AppBackground({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFFF6F3EE), Color(0xFFEDEFF2), Color(0xFFE6EBEF)],
        ),
      ),
      child: Stack(children: [
        const Positioned(top: -120, right: -80, child: _Blob(color: Color(0x33B98252), size: 320)),
        const Positioned(bottom: -140, left: -100, child: _Blob(color: Color(0x2A8FA9B8), size: 360)),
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

/// Frosted glass surface.
class Glass extends StatelessWidget {
  const Glass({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.radius = AppTheme.radius, this.strong = false, this.onTap, this.label});

  final Widget child;
  final EdgeInsetsGeometry padding;
  final double radius;
  final bool strong;
  final VoidCallback? onTap;

  /// Accessibility label for icon-only cards (e.g. a back button).
  final String? label;

  @override
  Widget build(BuildContext context) {
    final r = BorderRadius.circular(radius);
    return ClipRRect(
      borderRadius: r,
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: 18, sigmaY: 18),
        child: Material(
          color: strong ? AppColors.glassStrong : AppColors.glass,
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
    );
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.action, this.onAction});

  final String text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(4, 18, 4, 10),
        child: Row(children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.titleMedium)),
          if (action != null) TextButton(onPressed: onAction, child: Text(action!, style: const TextStyle(color: AppColors.wood))),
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
        ? const ColoredBox(color: Color(0xFFF1F1F2), child: Center(child: Icon(Icons.chair_outlined, color: AppColors.muted)))
        : Image.network(url!, fit: fit, errorBuilder: (_, _, _) => const ColoredBox(color: Color(0xFFF1F1F2), child: Center(child: Icon(Icons.image_not_supported_outlined, color: AppColors.muted))));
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
        decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(999)),
        child: Text(label, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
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
              decoration: BoxDecoration(color: AppColors.glassStrong, borderRadius: BorderRadius.circular(24), border: Border.all(color: AppColors.glassBorder)),
              child: Icon(icon, size: 32, color: AppColors.muted),
            ),
            const SizedBox(height: 14),
            Text(text, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted)),
            if (action != null) ...[const SizedBox(height: 14), FilledButton(onPressed: onAction, child: Text(action!))],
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
            return const Center(child: CircularProgressIndicator(strokeWidth: 2.5, color: AppColors.ink));
          }
          if (snap.hasError) {
            return EmptyState(icon: Icons.wifi_off_rounded, text: '${snap.error}', action: context.t('retry'), onAction: _reload);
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
  Widget build(BuildContext context) => Text(
        formatMoney(value, Localizations.localeOf(context).languageCode),
        style: style ?? const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
      );
}
