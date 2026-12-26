import 'package:flutter/material.dart';

import '../services/auth_controller.dart';

import '../models/booking.dart';
import '../models/booking_draft_request.dart';
import '../models/vehicle_category.dart';
import '../services/api_client.dart';
import '../services/api_exception.dart';
import '../widgets/checkout_account.dart';
import '../services/customer_api_service.dart';
import '../theme/app_theme.dart';
import '../widgets/common.dart';
import 'public_information_page.dart';
import 'success_page.dart';

class CheckoutPage extends StatefulWidget {
  const CheckoutPage({
    required this.draft,
    required this.vehicle,
    this.auth,
    super.key,
  });

  final BookingDraft draft;
  final AuthController? auth;
  final VehicleCategory vehicle;

  @override
  State<CheckoutPage> createState() => _CheckoutPageState();
}

final _emailPattern = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');

class _CheckoutPageState extends State<CheckoutPage> {
  final _formKey = GlobalKey<FormState>();
  final _bookingKey = ApiClient.newBookingKey();
  final _api = CustomerApiService();
  final _nameController = TextEditingController();
  final _emailController = TextEditingController();
  final _phoneController = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  bool _createAccount = false;

  late final _catalog = _api.fetchCatalog();
  final _selectedExtras = <String, num>{};
  final _extraLabels = <String, String>{};

  num get _total =>
      (widget.vehicle.displayPrice +
              _selectedExtras.values.fold<num>(0, (sum, price) => sum + price))
          .round() *
      (widget.draft.isRoundTrip ? 2 : 1);

  bool _termsAccepted = false;
  bool _isSubmitting = false;

  @override
  void initState() {
    super.initState();
    final customer = widget.auth?.customer;
    if (customer == null) return;
    _nameController.text = customer.name;
    _emailController.text = customer.email;
    _phoneController.text = customer.phone ?? '';
  }

  @override
  void dispose() {
    _nameController.dispose();
    _emailController.dispose();
    _phoneController.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final multiplier = widget.draft.isRoundTrip ? 2 : 1;
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(title: const Text('Checkout')),
      bottomNavigationBar: BookingAction(
        buttonKey: const Key('confirmBookingButton'),
        label: 'Confirm booking',
        busy: _isSubmitting,
        onPressed: _termsAccepted ? _submit : null,
        summary: BookingPriceRow(
          label: 'Total${widget.draft.isRoundTrip ? ' · round trip' : ''}',
          amount: _total,
          emphasized: true,
        ),
        hint: 'Secure payment follows confirmation.',
      ),
      body: Form(
        key: _formKey,
        child: BookingBody(
          children: [
            const StepHeader(current: 3, title: 'Who’s travelling?'),
            BookingSection(
              title: 'Contact details',
              children: [
                TextFormField(
                  controller: _nameController,
                  enabled: !_isSubmitting,
                  autofillHints: const [AutofillHints.name],
                  textInputAction: TextInputAction.next,
                  textCapitalization: TextCapitalization.words,
                  decoration: const InputDecoration(
                    labelText: 'Full name',
                    prefixIcon: Icon(Icons.person_outline),
                  ),
                  validator: (value) => value == null || value.trim().length < 3
                      ? 'Enter your full name'
                      : null,
                ),
                TextFormField(
                  controller: _emailController,
                  enabled: !_isSubmitting,
                  readOnly: widget.auth?.isSignedIn ?? false,
                  autofillHints: const [AutofillHints.email],
                  textInputAction: TextInputAction.next,
                  keyboardType: TextInputType.emailAddress,
                  decoration: const InputDecoration(
                    labelText: 'Email',
                    prefixIcon: Icon(Icons.email_outlined),
                  ),
                  validator: (value) =>
                      value == null || !_emailPattern.hasMatch(value.trim())
                      ? 'Enter a valid email'
                      : null,
                ),
                TextFormField(
                  controller: _phoneController,
                  enabled: !_isSubmitting,
                  autofillHints: const [AutofillHints.telephoneNumber],
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(
                    labelText: 'WhatsApp number (optional)',
                    hintText: 'Include country code, e.g. +62',
                    prefixIcon: Icon(Icons.phone_outlined),
                  ),
                ),
                CheckoutAccount(
                  auth: widget.auth,
                  password: _password,
                  confirmation: _confirmation,
                  enabled: !_isSubmitting,
                  onChanged: (value) => _createAccount = value,
                ),
              ],
            ),
            FutureBuilder<CustomerCatalog>(
              future: _catalog,
              builder: (context, snapshot) {
                if (snapshot.connectionState != ConnectionState.done) {
                  return const SizedBox.shrink();
                }
                if (snapshot.hasError) {
                  return const Text(
                    'Optional extras are unavailable right now.',
                    style: TextStyle(color: AppColors.muted, fontSize: 12),
                  );
                }
                final extras = snapshot.data?.extras ?? const [];
                if (extras.isEmpty) return const SizedBox.shrink();
                return ExpansionTile(
                  tilePadding: EdgeInsets.zero,
                  maintainState: true,
                  title: const Text('Extras (optional)'),
                  children: [
                    for (final extra in extras)
                      CheckboxListTile(
                        contentPadding: const EdgeInsets.symmetric(
                          horizontal: 8,
                        ),
                        controlAffinity: ListTileControlAffinity.leading,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                          side: const BorderSide(color: AppColors.border),
                        ),
                        title: Text(extra['label'] as String),
                        subtitle: Text(
                          formatRupiah(num.tryParse('${extra['price']}') ?? 0),
                        ),
                        value: _selectedExtras.containsKey(extra['id']),
                        onChanged: _isSubmitting
                            ? null
                            : (selected) => setState(() {
                                final id = extra['id'] as String;
                                if (selected == true) {
                                  _selectedExtras[id] =
                                      num.tryParse('${extra['price']}') ?? 0;
                                  _extraLabels[id] = extra['label'] as String;
                                } else {
                                  _selectedExtras.remove(id);
                                  _extraLabels.remove(id);
                                }
                              }),
                      ),
                  ],
                );
              },
            ),
            ExpansionTile(
              tilePadding: EdgeInsets.zero,
              title: const Text('Trip & price details'),
              subtitle: Text(
                '${formatDisplayDate(widget.draft.date)} · ${widget.draft.time} · ${widget.draft.passengers} guests',
              ),
              children: [
                _SummaryCard(draft: widget.draft, vehicle: widget.vehicle),
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 16),
                  child: Column(
                    spacing: 12,
                    children: [
                      BookingPriceRow(
                        label: widget.vehicle.title,
                        amount: widget.vehicle.displayPrice * multiplier,
                      ),
                      for (final entry in _selectedExtras.entries)
                        BookingPriceRow(
                          label: _extraLabels[entry.key] ?? 'Extra',
                          amount: entry.value * multiplier,
                        ),
                      BookingPriceRow(
                        label: 'Total',
                        amount: _total,
                        emphasized: true,
                      ),
                    ],
                  ),
                ),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                CheckboxListTile(
                  value: _termsAccepted,
                  contentPadding: EdgeInsets.zero,
                  controlAffinity: ListTileControlAffinity.leading,
                  title: const Text(
                    'I agree to the booking and cancellation terms.',
                    style: TextStyle(fontSize: 13, height: 1.4),
                  ),
                  onChanged: _isSubmitting
                      ? null
                      : (value) =>
                            setState(() => _termsAccepted = value ?? false),
                ),
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton(
                    onPressed: () => Navigator.push<void>(
                      context,
                      MaterialPageRoute(
                        builder: (_) =>
                            const PublicInformationPage(document: 'Terms'),
                      ),
                    ),
                    child: const Text('Read terms'),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _submit() async {
    if (!validateBookingForm(_formKey)) {
      return;
    }

    final draft = widget.draft;
    setState(() => _isSubmitting = true);
    try {
      final auth = widget.auth;
      if (_createAccount && auth != null && !auth.isSignedIn) {
        await auth.register(
          name: _nameController.text.trim(),
          email: _emailController.text.trim(),
          phone: _phoneController.text.trim(),
          password: _password.text,
          passwordConfirmation: _confirmation.text,
        );
      }
      final created = await _api.createBooking(
        BookingDraftRequest(
          customerName: _nameController.text.trim(),
          email: _emailController.text.trim(),
          customerPhone: _phoneController.text.trim().isEmpty
              ? null
              : _phoneController.text.trim(),
          pickupAddress: draft.pickupAddress,
          pickupLatitude: draft.pickupLatitude,
          pickupLongitude: draft.pickupLongitude,
          dropoffAddress: draft.dropoffAddress,
          dropoffLatitude: draft.dropoffLatitude,
          dropoffLongitude: draft.dropoffLongitude,
          date: formatApiDate(draft.date),
          time: draft.time,
          passengers: draft.passengers,
          vehicleCategoryId: widget.vehicle.id,
          tripType: draft.tripType,
          chatConversationId: draft.chatConversationId,
          chatSignature: draft.chatSignature,
          returnDate: draft.returnDate == null
              ? null
              : formatApiDate(draft.returnDate!),
          returnTime: draft.returnTime,
          extraIds: _selectedExtras.keys.toList(),
          expectedTotal: _total,
        ),
        bookingKey: _bookingKey,
      );

      if (!mounted) {
        return;
      }
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => SuccessPage(
            booking: created.booking,
            email: _emailController.text.trim(),
          ),
        ),
      );
    } on ApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Something went wrong. Please try again.'),
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _isSubmitting = false);
      }
    }
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.draft, required this.vehicle});

  final BookingDraft draft;
  final VehicleCategory vehicle;

  @override
  Widget build(BuildContext context) => BookingSection(
    title: 'Your journey',
    subtitle: draft.service,
    icon: Icons.route_outlined,
    children: [
      Text(draft.pickupAddress, style: Theme.of(context).textTheme.titleMedium),
      const Align(
        alignment: Alignment.centerLeft,
        child: Icon(Icons.south_rounded, size: 18, color: AppColors.muted),
      ),
      Text(
        draft.dropoffAddress,
        style: Theme.of(context).textTheme.titleMedium,
      ),
      const Divider(),
      Wrap(
        spacing: 16,
        runSpacing: 12,
        children: [
          _summaryMeta(
            Icons.calendar_today_outlined,
            formatDisplayDate(draft.date),
          ),
          _summaryMeta(Icons.schedule_outlined, draft.time),
          _summaryMeta(Icons.directions_car_outlined, vehicle.title),
          _summaryMeta(Icons.people_outline, '${draft.passengers} guests'),
        ],
      ),
      if (draft.isRoundTrip && draft.returnDate != null)
        BookingNotice(
          'Return: ${formatDisplayDate(draft.returnDate!)} · ${draft.returnTime ?? ''}',
        ),
    ],
  );

  Widget _summaryMeta(IconData icon, String label) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: 6,
    children: [
      Icon(icon, color: AppColors.muted, size: 16),
      Flexible(
        child: Text(
          label,
          style: const TextStyle(color: AppColors.muted, fontSize: 13),
        ),
      ),
    ],
  );
}
