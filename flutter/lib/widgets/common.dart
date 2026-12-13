import 'package:flutter/material.dart';

import '../services/shared_api_client.dart';

import '../theme/app_theme.dart';

class SectionHeading extends StatelessWidget {
  const SectionHeading({
    required this.title,
    super.key,
    this.subtitle,
    this.action,
  });

  final String title;
  final String? subtitle;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(title, style: Theme.of(context).textTheme.titleLarge),
              if (subtitle != null) ...[
                const SizedBox(height: 5),
                Text(subtitle!, style: Theme.of(context).textTheme.bodyMedium),
              ],
            ],
          ),
        ),
        ?action,
      ],
    );
  }
}

class StepHeader extends StatelessWidget {
  const StepHeader({
    required this.current,
    required this.title,
    this.subtitle,
    this.steps = const ['Journey', 'Vehicle', 'Checkout'],
    super.key,
  });

  final int current;
  final String title;
  final String? subtitle;
  final List<String> steps;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: 8,
    children: [
      Text(
        'Step $current of ${steps.length} · ${steps[current - 1]}',
        style: const TextStyle(color: AppColors.muted, fontSize: 12),
      ),
      Text(title, style: Theme.of(context).textTheme.headlineMedium),
      if (subtitle != null)
        Text(subtitle!, style: Theme.of(context).textTheme.bodyMedium),
    ],
  );
}

class BookingBody extends StatelessWidget {
  const BookingBody({required this.children, super.key});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => SafeArea(
    top: false,
    bottom: false,
    child: Align(
      alignment: Alignment.topCenter,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 640),
        child: SingleChildScrollView(
          keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 24,
            children: children,
          ),
        ),
      ),
    ),
  );
}

class BookingSection extends StatelessWidget {
  const BookingSection({
    required this.title,
    required this.children,
    this.subtitle,
    this.icon,
    super.key,
  });

  final String title;
  final String? subtitle;
  final IconData? icon;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Material(
    color: Colors.transparent,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 16,
      children: [
        Text(
          title,
          style: Theme.of(
            context,
          ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
        ),
        if (subtitle != null)
          Text(subtitle!, style: Theme.of(context).textTheme.bodyMedium),
        ...children,
      ],
    ),
  );
}

class BookingFieldPair extends StatelessWidget {
  const BookingFieldPair({
    required this.first,
    required this.second,
    super.key,
  });
  final Widget first;
  final Widget second;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      if (constraints.maxWidth < 340 ||
          MediaQuery.textScalerOf(context).scale(14) > 18) {
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 16,
          children: [first, second],
        );
      }
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 12,
        children: [
          Expanded(child: first),
          Expanded(child: second),
        ],
      );
    },
  );
}

class BookingAction extends StatelessWidget {
  const BookingAction({
    required this.label,
    required this.onPressed,
    this.busy = false,
    this.summary,
    this.hint,
    this.buttonKey,
    super.key,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool busy;
  final Widget? summary;
  final String? hint;
  final Key? buttonKey;

  @override
  Widget build(BuildContext context) => Container(
    decoration: const BoxDecoration(
      color: Colors.white,
      border: Border(top: BorderSide(color: AppColors.border)),
    ),
    child: SafeArea(
      top: false,
      child: Align(
        heightFactor: 1,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                ?summary,
                ElevatedButton.icon(
                  key: buttonKey,
                  onPressed: busy ? null : onPressed,
                  icon: busy
                      ? const SizedBox.square(
                          dimension: 18,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.arrow_forward_rounded, size: 20),
                  iconAlignment: IconAlignment.end,
                  label: Text(busy ? 'Please wait…' : label),
                ),
                if (hint != null)
                  Text(
                    hint!,
                    textAlign: TextAlign.center,
                    style: Theme.of(
                      context,
                    ).textTheme.bodyMedium?.copyWith(fontSize: 12),
                  ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

class BookingPicker extends StatelessWidget {
  const BookingPicker({
    required this.label,
    required this.icon,
    required this.value,
    required this.onTap,
    this.validator,
    super.key,
  });

  final String label;
  final IconData icon;
  final String? value;
  final VoidCallback? onTap;
  final FormFieldValidator<String>? validator;

  @override
  Widget build(BuildContext context) => TextFormField(
    key: ValueKey('$label:$value'),
    initialValue: value,
    readOnly: true,
    enabled: onTap != null,
    onTap: onTap,
    validator: validator,
    decoration: InputDecoration(
      labelText: label,
      hintText: 'Select',
      prefixIcon: Icon(icon, size: 20),
    ),
  );
}

class BookingQuantity extends StatelessWidget {
  const BookingQuantity({
    required this.value,
    required this.onChanged,
    this.min = 1,
    this.max = 10,
    this.enabled = true,
    super.key,
  });

  final int value;
  final int min;
  final int max;
  final bool enabled;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) => Row(
    spacing: 8,
    children: [
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            Text('Passengers', style: Theme.of(context).textTheme.titleMedium),
            Text(
              '$min–$max guests',
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ],
        ),
      ),
      IconButton.outlined(
        tooltip: 'Decrease passengers',
        onPressed: enabled && value > min ? () => onChanged(value - 1) : null,
        icon: const Icon(Icons.remove_rounded),
        constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
      ),
      SizedBox(
        width: 32,
        child: Semantics(
          label: 'Passengers',
          value: '$value',
          liveRegion: true,
          excludeSemantics: true,
          child: Text(
            '$value',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ),
      ),
      IconButton.outlined(
        tooltip: 'Increase passengers',
        onPressed: enabled && value < max ? () => onChanged(value + 1) : null,
        icon: const Icon(Icons.add_rounded),
        constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
      ),
    ],
  );
}

class BookingNotice extends StatelessWidget {
  const BookingNotice(this.message, {this.error = false, super.key});
  final String message;
  final bool error;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: error ? const Color(0xFFFEF2F2) : AppColors.surface,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 12,
        children: [
          Icon(
            error ? Icons.error_outline : Icons.info_outline,
            size: 20,
            color: error ? AppColors.primary : AppColors.muted,
          ),
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                color: error ? AppColors.primaryDark : AppColors.muted,
                fontSize: 13,
                height: 1.5,
              ),
            ),
          ),
        ],
      ),
    ),
  );
}

class BookingPriceRow extends StatelessWidget {
  const BookingPriceRow({
    required this.label,
    required this.amount,
    this.emphasized = false,
    super.key,
  });
  final String label;
  final num amount;
  final bool emphasized;

  @override
  Widget build(BuildContext context) => DefaultTextStyle.merge(
    style: TextStyle(
      color: emphasized ? AppColors.ink : AppColors.muted,
      fontSize: emphasized ? 17 : 14,
      fontWeight: emphasized ? FontWeight.w700 : FontWeight.w400,
    ),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 16,
      children: [
        Expanded(child: Text(label)),
        Flexible(child: DisplayAmount(amount)),
      ],
    ),
  );
}

bool validateBookingForm(GlobalKey<FormState> key) {
  final invalid = key.currentState!.validateGranularly();
  if (invalid.isEmpty) return true;
  Scrollable.ensureVisible(
    invalid.first.context,
    alignment: 0.15,
    duration: const Duration(milliseconds: 250),
  );
  return false;
}

final displayCurrency = ValueNotifier('IDR');
num _displayRate = 1;

void setDisplayCurrency(String currency, num rate) {
  _displayRate = rate;
  sharedApiClient.displayCurrency = currency;
  displayCurrency.value = currency;
}

class DisplayAmount extends StatelessWidget {
  const DisplayAmount(this.amount, {super.key});

  final num amount;

  @override
  Widget build(BuildContext context) => ValueListenableBuilder(
    valueListenable: displayCurrency,
    builder: (_, currency, _) {
      final idr = formatRupiah(amount);
      return Text(
        currency == 'IDR'
            ? idr
            : '$currency ${(amount * _displayRate).toStringAsFixed(2)} · $idr',
      );
    },
  );
}

String formatRupiah(num value) {
  final digits = value.round().toString();
  final buffer = StringBuffer();
  for (var index = 0; index < digits.length; index++) {
    if (index > 0 && (digits.length - index) % 3 == 0) {
      buffer.write('.');
    }
    buffer.write(digits[index]);
  }
  return 'Rp ${buffer.toString()}';
}

const _monthNames = [
  'Jan',
  'Feb',
  'Mar',
  'Apr',
  'May',
  'Jun',
  'Jul',
  'Aug',
  'Sep',
  'Oct',
  'Nov',
  'Dec',
];

/// `12 Sep 2026`, for display.
String formatDisplayDate(DateTime date) {
  return '${date.day} ${_monthNames[date.month - 1]} ${date.year}';
}

/// `2026-09-12`, matches the Laravel `date` rule.
String formatApiDate(DateTime date) {
  final month = date.month.toString().padLeft(2, '0');
  final day = date.day.toString().padLeft(2, '0');
  return '${date.year}-$month-$day';
}

/// `10:30`, matches the Laravel `date_format:H:i` rule and is fine for display too.
String formatTimeOfDay(TimeOfDay time) {
  final hour = time.hour.toString().padLeft(2, '0');
  final minute = time.minute.toString().padLeft(2, '0');
  return '$hour:$minute';
}
