import 'package:flutter/material.dart';

import '../services/auth_controller.dart';

class CheckoutAccount extends StatefulWidget {
  const CheckoutAccount({
    required this.auth,
    required this.password,
    required this.confirmation,
    required this.onChanged,
    required this.enabled,
    this.selected = false,
    super.key,
  });

  final AuthController? auth;
  final TextEditingController password;
  final TextEditingController confirmation;
  final ValueChanged<bool> onChanged;
  final bool enabled;
  final bool selected;

  @override
  State<CheckoutAccount> createState() => _CheckoutAccountState();
}

class _CheckoutAccountState extends State<CheckoutAccount> {
  late bool _create = widget.selected;

  @override
  Widget build(BuildContext context) {
    if (widget.auth == null || widget.auth!.isSignedIn) {
      return const SizedBox.shrink();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 16,
      children: [
        CheckboxListTile(
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
          title: const Text('Create an account (optional)'),
          value: _create,
          onChanged: widget.enabled
              ? (checked) {
                  setState(() => _create = checked ?? false);
                  widget.onChanged(_create);
                }
              : null,
        ),
        if (_create) ...[
          TextFormField(
            controller: widget.password,
            enabled: widget.enabled,
            obscureText: true,
            autofillHints: const [AutofillHints.newPassword],
            textInputAction: TextInputAction.next,
            decoration: const InputDecoration(
              labelText: 'Password',
              helperText: 'Use at least 8 characters.',
              prefixIcon: Icon(Icons.lock_outline),
            ),
            validator: (value) =>
                (value?.length ?? 0) < 8 ? 'Use at least 8 characters.' : null,
          ),
          TextFormField(
            controller: widget.confirmation,
            enabled: widget.enabled,
            obscureText: true,
            autofillHints: const [AutofillHints.newPassword],
            decoration: const InputDecoration(
              labelText: 'Confirm password',
              prefixIcon: Icon(Icons.lock_outline),
            ),
            validator: (value) => value == widget.password.text
                ? null
                : 'Passwords do not match.',
          ),
        ],
      ],
    );
  }
}
