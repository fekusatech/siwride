import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../models/booking.dart';
import '../services/api_exception.dart';
import '../services/customer_api_service.dart';
import '../theme/app_theme.dart';
import '../widgets/common.dart';
import 'payment_webview_page.dart';

/// Same WhatsApp line used by `App\Services\WhatsAppService` on the backend
/// (see `database/seeders/SettingSeeder.php`: `company_phone`).
const _supportWhatsAppNumber = '6281138105600';

class SuccessPage extends StatefulWidget {
  const SuccessPage({required this.booking, required this.email, super.key});

  final Booking booking;
  final String email;

  @override
  State<SuccessPage> createState() => _SuccessPageState();
}

class _SuccessPageState extends State<SuccessPage> {
  late Booking _booking = widget.booking;

  Future<void> _contactSupport() async {
    final message = Uri.encodeComponent(
      'Hi SIWRIDE, I need help with my booking ${widget.booking.bookingCode}.',
    );
    final uri = Uri.parse(
      'https://wa.me/$_supportWhatsAppNumber?text=$message',
    );
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  Future<void> _payNow(String paymentUrl) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (_) => PaymentWebViewPage(paymentUrl: paymentUrl),
      ),
    );
    if (!mounted) return;
    try {
      final updated = await CustomerApiService().trackBooking(
        bookingCode: _booking.bookingCode,
        email: widget.email,
      );
      if (mounted) setState(() => _booking = updated);
    } on ApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final booking = _booking;
    final paymentUrl = booking.canPay ? booking.paymentUrl : null;
    final paid = booking.paymentStatus == 'paid';
    return Scaffold(
      backgroundColor: AppColors.surface,
      appBar: AppBar(title: const Text('Booking details')),
      bottomNavigationBar: paymentUrl == null
          ? null
          : BookingAction(
              buttonKey: const Key('payNowButton'),
              label: 'Continue to payment',
              onPressed: () => _payNow(paymentUrl),
              hint: 'Keep your booking reference for trip updates.',
            ),
      body: BookingBody(
        children: [
          Column(
            spacing: 16,
            children: [
              Container(
                padding: const EdgeInsets.all(20),
                decoration: const BoxDecoration(
                  color: AppColors.successBg,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.check_rounded,
                  size: 40,
                  color: AppColors.success,
                ),
              ),
              Text(
                paid ? 'Payment received!' : 'Booking received!',
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.headlineMedium,
              ),
              Text(
                paid
                    ? 'Your payment is recorded. Keep your reference for trip updates.'
                    : paymentUrl != null
                    ? 'Your booking has been created. Complete payment to continue.'
                    : 'Your booking has been created. Contact our team if you need help completing payment.',
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.bodyLarge,
              ),
            ],
          ),
          BookingSection(
            title: 'Your booking reference',
            subtitle: 'Save this code to track your booking.',
            icon: Icons.confirmation_number_outlined,
            children: [
              SelectableText(
                booking.bookingCode,
                style: const TextStyle(
                  color: AppColors.ink,
                  fontSize: 25,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1,
                ),
              ),
              const Divider(),
              BookingPriceRow(
                label: 'Booking total',
                amount: booking.price,
                emphasized: true,
              ),
              Text(
                'Payment: ${booking.paymentStatus}',
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ],
          ),
          BookingSection(
            title: 'Your journey',
            icon: Icons.route_outlined,
            children: [
              Text(
                booking.pickupAddress,
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const Align(
                alignment: Alignment.centerLeft,
                child: Icon(
                  Icons.south_rounded,
                  size: 18,
                  color: AppColors.muted,
                ),
              ),
              Text(
                booking.dropoffAddress,
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const Divider(),
              Text('${booking.date} · ${booking.time}'),
              Text(
                '${booking.passengers} guests${booking.vehicleTitle == null ? '' : ' · ${booking.vehicleTitle}'}',
              ),
            ],
          ),
          OutlinedButton(
            onPressed: () =>
                Navigator.of(context).popUntil((route) => route.isFirst),
            child: const Text('Back to home'),
          ),
          TextButton.icon(
            onPressed: _contactSupport,
            icon: const Icon(Icons.support_agent_outlined),
            label: const Text('Contact support'),
          ),
        ],
      ),
    );
  }
}
