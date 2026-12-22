import 'package:flutter/material.dart';

import '../services/auth_controller.dart';

import '../models/booking.dart';
import '../models/vehicle_category.dart';
import '../theme/app_theme.dart';
import '../widgets/common.dart';
import 'checkout_page.dart';

class VehiclePage extends StatefulWidget {
  const VehiclePage({
    required this.draft,
    required this.vehicles,
    this.auth,
    this.initialVehicleId,
    super.key,
  });

  final BookingDraft draft;
  final AuthController? auth;
  final int? initialVehicleId;
  final List<VehicleCategory> vehicles;

  @override
  State<VehiclePage> createState() => _VehiclePageState();
}

class _VehiclePageState extends State<VehiclePage> {
  late int _selectedIndex = widget.vehicles
      .indexWhere((vehicle) => vehicle.id == widget.initialVehicleId)
      .clamp(0, widget.vehicles.length);

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: Colors.white,
    appBar: AppBar(title: const Text('Airport transfer')),
    bottomNavigationBar: widget.vehicles.isEmpty
        ? null
        : BookingAction(
            buttonKey: const Key('continueToCheckoutButton'),
            label: 'Continue',
            summary: BookingPriceRow(
              label: widget.draft.isRoundTrip
                  ? 'Vehicle · round trip'
                  : 'Vehicle · one way',
              amount:
                  widget.vehicles[_selectedIndex].displayPrice *
                  (widget.draft.isRoundTrip ? 2 : 1),
              emphasized: true,
            ),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => CheckoutPage(
                  auth: widget.auth,
                  draft: widget.draft,
                  vehicle: widget.vehicles[_selectedIndex],
                ),
              ),
            ),
          ),
    body: BookingBody(
      children: [
        const StepHeader(current: 2, title: 'Choose a vehicle'),
        ExpansionTile(
          tilePadding: EdgeInsets.zero,
          title: const Text('Your route'),
          subtitle: Text(
            '${formatDisplayDate(widget.draft.date)} · ${widget.draft.time} · ${widget.draft.passengers} guests',
          ),
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Text(
                '${widget.draft.pickupAddress}\nTo: ${widget.draft.dropoffAddress}',
              ),
            ),
            if (widget.draft.isRoundTrip)
              const Text('Round trip · prices below are per journey'),
          ],
        ),
        if (widget.vehicles.isEmpty)
          const BookingNotice(
            'No vehicles are available for this trip. Go back and try another route or date.',
          ),
        for (var index = 0; index < widget.vehicles.length; index++)
          _VehicleCard(
            vehicle: widget.vehicles[index],
            selected: _selectedIndex == index,
            onTap: () => setState(() => _selectedIndex = index),
          ),
      ],
    ),
  );
}

class _VehicleCard extends StatelessWidget {
  const _VehicleCard({
    required this.vehicle,
    required this.selected,
    required this.onTap,
  });

  final VehicleCategory vehicle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: selected,
    label:
        '${vehicle.title}, ${formatRupiah(vehicle.displayPrice)} per journey',
    child: Material(
      color: selected ? const Color(0xFFFEF2F2) : Colors.white,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: BorderSide(
          color: selected ? AppColors.primary : AppColors.border,
          width: selected ? 1.5 : 1,
        ),
      ),
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 12,
            children: [
              SizedBox(
                width: 64,
                height: 64,
                child: vehicle.imageUrl == null
                    ? Image.asset(
                        'assets/images/sedan.png',
                        fit: BoxFit.contain,
                      )
                    : Image.network(
                        vehicle.imageUrl!,
                        fit: BoxFit.contain,
                        errorBuilder: (_, _, _) => Image.asset(
                          'assets/images/sedan.png',
                          fit: BoxFit.contain,
                        ),
                      ),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 8,
                  children: [
                    Text(
                      vehicle.title,
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    Text(
                      vehicle.examples,
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                    Wrap(
                      spacing: 12,
                      runSpacing: 8,
                      children: [
                        _Meta(
                          icon: Icons.person_outline,
                          label: '${vehicle.passengerCapacity ?? '-'} guests',
                        ),
                        _Meta(
                          icon: Icons.luggage_outlined,
                          label: '${vehicle.luggageCapacity ?? '-'} bags',
                        ),
                      ],
                    ),
                    Text(
                      formatRupiah(vehicle.displayPrice),
                      style: const TextStyle(
                        color: AppColors.primaryDark,
                        fontSize: 18,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ),
              Icon(
                selected
                    ? Icons.check_circle_rounded
                    : Icons.radio_button_unchecked,
                size: 20,
                color: selected ? AppColors.primary : AppColors.muted,
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class _Meta extends StatelessWidget {
  const _Meta({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: AppColors.muted),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            label,
            style: TextStyle(
              color: AppColors.muted,
              fontSize: 12,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
      ],
    );
  }
}
