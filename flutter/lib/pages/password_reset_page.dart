import 'package:flutter/material.dart';

import '../services/api_exception.dart';
import '../services/shared_api_client.dart';

class PasswordResetPage extends StatefulWidget {
  const PasswordResetPage({this.initialEmail, this.initialLink, super.key});

  final String? initialEmail;
  final String? initialLink;

  @override
  State<PasswordResetPage> createState() => _PasswordResetPageState();
}

class _PasswordResetPageState extends State<PasswordResetPage> {
  late final _email = TextEditingController(text: widget.initialEmail);
  late final _link = TextEditingController(text: widget.initialLink);
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  final _form = GlobalKey<FormState>();
  late bool _resetting = widget.initialLink != null;
  bool _busy = false;
  bool _done = false;
  String? _message;

  @override
  void dispose() {
    for (final field in [_email, _link, _password, _confirmation]) {
      field.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      if (_resetting) {
        final uri = Uri.parse(_link.text.trim());
        await sharedApiClient.post('/customer/auth/reset-password', {
          'token': uri.queryParameters['token'],
          'email': uri.queryParameters['email'],
          'password': _password.text,
          'password_confirmation': _confirmation.text,
        });
        if (mounted) {
          setState(() {
            _done = true;
            _message =
                'Password updated. You can sign in with your new password.';
          });
        }
      } else {
        await sharedApiClient.post('/customer/auth/forgot-password', {
          'email': _email.text.trim(),
        });
        if (mounted) {
          setState(() {
            _resetting = true;
            _message = 'If an account matches that email, a reset link will be sent. Paste it below to finish in the app.';
          });
        }
      }
    } on ApiException catch (error) {
      if (mounted) setState(() => _message = error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Reset password')),
    body: Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (_message != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 16),
              child: Text(_message!),
            ),
          if (!_done) ...[
            if (!_resetting)
              TextFormField(
                controller: _email,
                decoration: const InputDecoration(labelText: 'Email'),
                keyboardType: TextInputType.emailAddress,
                validator: (value) =>
                    (value ?? '').contains('@') ? null : 'Enter a valid email.',
              ),
            if (_resetting) ...[
              if (widget.initialLink == null)
                TextFormField(
                  controller: _link,
                  decoration: const InputDecoration(
                    labelText: 'Reset link from your email',
                  ),
                  validator: (value) {
                    final query = Uri.tryParse(value?.trim() ?? '')
                        ?.queryParameters;
                    return query?['token'] == null || query?['email'] == null
                        ? 'Paste the full reset link.'
                        : null;
                  },
                ),
              TextFormField(
                controller: _password,
                decoration: const InputDecoration(labelText: 'New password'),
                obscureText: true,
                validator: (value) => (value?.length ?? 0) < 8
                    ? 'Use at least 8 characters.'
                    : null,
              ),
              TextFormField(
                controller: _confirmation,
                decoration: const InputDecoration(
                  labelText: 'Confirm new password',
                ),
                obscureText: true,
                validator: (value) =>
                    value == _password.text ? null : 'Passwords do not match.',
              ),
            ],
            const SizedBox(height: 16),
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: Text(
                _busy
                    ? 'Please wait…'
                    : _resetting
                    ? 'Update password'
                    : 'Send reset link',
              ),
            ),
            TextButton(
              onPressed: _busy
                  ? null
                  : () => setState(() => _resetting = !_resetting),
              child: Text(
                _resetting ? 'Request another link' : 'I already have a link',
              ),
            ),
          ],
        ],
      ),
    ),
  );
}
