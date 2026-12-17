import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/i18n/customer_localizations.dart';

class LotteryDigitInputStyle {
  const LotteryDigitInputStyle({
    this.fillColor,
    this.filledDigitColor,
    this.filledDigitBorder,
    this.emptyHint,
    this.fontSize,
    this.minHeight,
    this.textColor,
    this.hintColor,
    this.focusedBorderColor,
    this.enabledBorderColor,
    this.shadowColor,
    this.borderRadius = 16,
    this.spacing = 6,
    this.verticalPadding = 12,
    this.borderWidth = 1,
    this.shadowBlurRadius = 0,
    this.shadowOffset = Offset.zero,
    this.maxDigitWidth,
    this.fontWeight = FontWeight.w900,
  });

  final Color? fillColor;
  final Color? filledDigitColor;
  final Color? filledDigitBorder;
  final String? emptyHint;
  final double? fontSize;
  final double? minHeight;
  final Color? textColor;
  final Color? hintColor;
  final Color? focusedBorderColor;
  final Color? enabledBorderColor;
  final Color? shadowColor;
  final double borderRadius;
  final double spacing;
  final double verticalPadding;
  final double borderWidth;
  final double shadowBlurRadius;
  final Offset shadowOffset;
  final double? maxDigitWidth;
  final FontWeight fontWeight;
}

class LotteryDigitInputRow extends StatelessWidget {
  const LotteryDigitInputRow({
    required this.controllers,
    super.key,
    this.style = const LotteryDigitInputStyle(),
    this.onSubmitted,
    this.onTap,
    this.readOnly = false,
  }) : assert(controllers.length == 6, 'Lottery number requires 6 digits');

  final List<TextEditingController> controllers;
  final LotteryDigitInputStyle style;
  final VoidCallback? onSubmitted;
  final VoidCallback? onTap;
  final bool readOnly;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colorScheme = theme.colorScheme;
    final fillColor = style.fillColor ?? colorScheme.surface;
    final focusedBorderColor = style.focusedBorderColor ?? colorScheme.primary;
    final enabledBorderSide = style.enabledBorderColor == null
        ? BorderSide.none
        : BorderSide(
            color: style.enabledBorderColor!,
            width: style.borderWidth,
          );
    final hintColor =
        style.hintColor ?? colorScheme.onSurface.withValues(alpha: 0.28);
    final textColor = style.textColor ?? colorScheme.onSurface;

    Widget fieldForIndex(int index) {
      final controller = controllers[index];
      final styled = style.filledDigitColor != null;
      Widget input() {
        final filled = controller.text.isNotEmpty;
        final side = filled && style.filledDigitBorder != null
            ? BorderSide(color: style.filledDigitBorder!, width: 2)
            : enabledBorderSide;
        return TextField(
          controller: controller,
          readOnly: readOnly,
          showCursor: !readOnly,
          enableInteractiveSelection: !readOnly,
          textAlign: TextAlign.center,
          keyboardType: TextInputType.number,
          textInputAction: styled || index == controllers.length - 1
              ? TextInputAction.search
              : TextInputAction.next,
          inputFormatters: [
            FilteringTextInputFormatter.digitsOnly,
            LengthLimitingTextInputFormatter(1),
          ],
          textAlignVertical: styled ? TextAlignVertical.center : null,
          style: theme.textTheme.titleLarge?.copyWith(
            fontSize: style.fontSize,
            height: styled ? 1.15 : null,
            color: textColor,
            fontWeight: style.fontWeight,
          ),
          decoration: InputDecoration(
            hintText: style.emptyHint ?? '${index + 1}',
            isDense: styled,
            constraints: style.minHeight == null
                ? null
                : BoxConstraints(minHeight: style.minHeight!),
            hintStyle: TextStyle(
              color: hintColor,
              fontWeight: style.fontWeight,
            ),
            contentPadding: EdgeInsets.symmetric(
              vertical: style.verticalPadding,
            ),
            filled: true,
            fillColor: filled ? style.filledDigitColor ?? fillColor : fillColor,
            border: _border(style.borderRadius, side),
            enabledBorder: _border(style.borderRadius, side),
            focusedBorder: _border(
              style.borderRadius,
              BorderSide(color: focusedBorderColor, width: 2),
            ),
          ),
          onChanged: (_) {
            if (readOnly) return;
            if (controllers[index].text.isNotEmpty &&
                index < controllers.length - 1) {
              FocusScope.of(context).nextFocus();
            }
          },
          onTap: onTap,
          onSubmitted: (_) {
            if (readOnly) return;
            if (styled || index == controllers.length - 1) onSubmitted?.call();
          },
        );
      }

      final field = styled
          ? Semantics(
              label: context.l10n.lotteryDigitPosition(index + 1),
              child: ValueListenableBuilder<TextEditingValue>(
                valueListenable: controller,
                builder: (context, _, _) => input(),
              ),
            )
          : input();
      if (style.shadowColor == null || style.shadowBlurRadius <= 0) {
        return field;
      }

      return DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(style.borderRadius),
          boxShadow: [
            BoxShadow(
              color: style.shadowColor!,
              blurRadius: style.shadowBlurRadius,
              offset: style.shadowOffset,
            ),
          ],
        ),
        child: field,
      );
    }

    return LayoutBuilder(
      builder: (context, constraints) {
        final maxDigitWidth = style.maxDigitWidth;
        if (maxDigitWidth != null && constraints.hasBoundedWidth) {
          final totalGaps = style.spacing * (controllers.length - 1);
          final rawWidth =
              ((constraints.maxWidth - totalGaps) / controllers.length).clamp(
                0.0,
                maxDigitWidth,
              );
          return Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              for (var index = 0; index < controllers.length; index++)
                SizedBox(
                  width: rawWidth.toDouble(),
                  child: fieldForIndex(index),
                ),
            ],
          );
        }

        return Row(
          children: [
            for (var index = 0; index < controllers.length; index++) ...[
              Expanded(child: fieldForIndex(index)),
              if (index < controllers.length - 1)
                SizedBox(width: style.spacing),
            ],
          ],
        );
      },
    );
  }
}

OutlineInputBorder _border(double radius, BorderSide side) {
  return OutlineInputBorder(
    borderRadius: BorderRadius.circular(radius),
    borderSide: side,
  );
}
