import 'package:flutter/material.dart';

import '../services/auth_controller.dart';

import '../models/booking.dart';
import '../models/location_suggestion.dart';
import '../models/vehicle_category.dart';
import '../services/customer_api_service.dart';
import 'service_booking_page.dart';
import '../theme/app_theme.dart';
import '../widgets/common.dart';
import '../widgets/location_field.dart';
import 'vehicle_page.dart';

class BookingPage extends StatefulWidget {
  const BookingPage({super.key, this.initialService, this.auth, this.prefill});

  final Uri? prefill;

  static bool canPrefill(Uri uri) {
    final fields = uri.queryParameters;
    for (final side in ['pickup', 'dropoff']) {
      final label = fields[side];
      final lat = double.tryParse(fields['${side}_lat'] ?? '');
      final lng = double.tryParse(fields['${side}_lng'] ?? '');
      if (label == null ||
          label.isEmpty ||
          lat == null ||
          lng == null ||
          !lat.isFinite ||
          !lng.isFinite ||
          lat.abs() > 90 ||
          lng.abs() > 180) {
        return false;
      }
    }
    return true;
  }

  final String? initialService;
  final AuthController? auth;

  @override
  State<BookingPage> createState() => _BookingPageState();
}

class _BookingPageState extends State<BookingPage> {
  final _formKey = GlobalKey<FormState>();
  final _api = CustomerApiService();
  final _pickupController = TextEditingController(
    text: 'Ngurah Rai International Airport (DPS)',
  );
  final _dropoffController = TextEditingController();
  late final String? _service;
  bool _isRoundTrip = false;
  int _passengers = 2;
  bool _isLoading = false;

  LocationSuggestion? _pickup;
  LocationSuggestion? _dropoff;
  DateTime? _date;
  TimeOfDay? _time;
  DateTime? _returnDate;
  TimeOfDay? _returnTime;

  @override
  void initState() {
    super.initState();
    _service = widget.initialService;
    // Ngurah Rai International Airport (DPS), matches the default text above.
    _pickup = const LocationSuggestion(
      name: 'Ngurah Rai International Airport (DPS)',
      address: 'Jl. Airport Ngurah Rai, Tuban, Badung, Bali',
      latitude: -8.7488,
      longitude: 115.1670,
    );
    final prefill = widget.prefill;
    if (prefill != null && BookingPage.canPrefill(prefill)) {
      final fields = prefill.queryParameters;
      LocationSuggestion location(String side) => LocationSuggestion(
        name: fields[side]!,
        address: fields[side]!,
        latitude: double.parse(fields['${side}_lat']!),
        longitude: double.parse(fields['${side}_lng']!),
      );
      _pickup = location('pickup');
      _dropoff = location('dropoff');
      _pickupController.text = _pickup!.displayText;
      _dropoffController.text = _dropoff!.displayText;
      _isRoundTrip = fields['trip_type'] == 'round_trip';
      _passengers = (int.tryParse(fields['passengers'] ?? '') ?? 2).clamp(
        1,
        50,
      );
      _date = _prefillDate(fields['date']);
      _returnDate = _prefillDate(fields['return_date']);
      if (_date != null && _returnDate?.isBefore(_date!) == true) {
        _returnDate = null;
      }
      _time = _prefillTime(fields['time']);
      _returnTime = _prefillTime(fields['return_time']);
    }
  }

  DateTime? _prefillDate(String? value) {
    final date = DateTime.tryParse(value ?? '');
    final today = DateUtils.dateOnly(DateTime.now());
    if (date == null ||
        date.isBefore(today) ||
        date.isAfter(today.add(const Duration(days: 365)))) {
      return null;
    }
    return date;
  }

  TimeOfDay? _prefillTime(String? value) {
    final parts = value?.split(':');
    if (parts == null || parts.length != 2) return null;
    final hour = int.tryParse(parts[0]);
    final minute = int.tryParse(parts[1]);
    if (hour == null ||
        minute == null ||
        hour < 0 ||
        hour > 23 ||
        minute < 0 ||
        minute > 59) {
      return null;
    }
    return TimeOfDay(hour: hour, minute: minute);
  }

  @override
  void dispose() {
    _pickupController.dispose();
    _dropoffController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_service == null) return _chooseService();
    return Scaffold(
      appBar: AppBar(title: const Text('Airport transfer')),
      backgroundColor: Colors.white,
      bottomNavigationBar: BookingAction(
        buttonKey: const Key('findRideButton'),
        label: 'See vehicles & prices',
        onPressed: _continue,
        busy: _isLoading,
      ),
      body: Form(
        key: _formKey,
        child: BookingBody(
          children: [
            const StepHeader(current: 1, title: 'Where are you going?'),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 16,
              children: [
                LocationField(
                  api: _api,
                  controller: _pickupController,
                  label: 'Pick-up location',
                  icon: Icons.trip_origin_rounded,
                  initialSelection: _pickup,
                  onSelected: (suggestion) => _pickup = suggestion,
                  validator: (_) =>
                      _pickup == null ? 'Choose a pick-up from the list' : null,
                ),
                LocationField(
                  api: _api,
                  controller: _dropoffController,
                  initialSelection: _dropoff,
                  label: 'Drop-off location',
                  icon: Icons.location_on_outlined,
                  onSelected: (suggestion) => _dropoff = suggestion,
                  validator: (_) => _dropoff == null
                      ? 'Choose a drop-off from the list'
                      : null,
                ),
                BookingFieldPair(
                  first: BookingPicker(
                    label: 'Date',
                    icon: Icons.calendar_today_outlined,
                    value: _date == null ? null : formatDisplayDate(_date!),
                    onTap: _isLoading ? null : _pickDate,
                    validator: (_) =>
                        _date == null ? 'Choose your departure date.' : null,
                  ),
                  second: BookingPicker(
                    label: 'Time',
                    icon: Icons.schedule_outlined,
                    value: _time == null ? null : formatTimeOfDay(_time!),
                    onTap: _isLoading ? null : _pickTime,
                    validator: (_) =>
                        _time == null ? 'Choose your departure time.' : null,
                  ),
                ),
                const Text(
                  'Pick-up must be at least 30 minutes from now.',
                  style: TextStyle(color: AppColors.muted, fontSize: 12),
                ),
                BookingQuantity(
                  max: 50,
                  value: _passengers,
                  enabled: !_isLoading,
                  onChanged: (value) => setState(() => _passengers = value),
                ),
                SwitchListTile.adaptive(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Add a return trip'),
                  value: _isRoundTrip,
                  onChanged: _isLoading
                      ? null
                      : (value) => setState(() => _isRoundTrip = value),
                ),
                if (_isRoundTrip)
                  BookingFieldPair(
                    first: BookingPicker(
                      label: 'Return date',
                      icon: Icons.calendar_today_outlined,
                      value: _returnDate == null
                          ? null
                          : formatDisplayDate(_returnDate!),
                      onTap: _isLoading ? null : _pickReturnDate,
                      validator: (_) => _returnDate == null
                          ? 'Choose your return date.'
                          : null,
                    ),
                    second: BookingPicker(
                      label: 'Return time',
                      icon: Icons.schedule_outlined,
                      value: _returnTime == null
                          ? null
                          : formatTimeOfDay(_returnTime!),
                      onTap: _isLoading ? null : _pickReturnTime,
                      validator: (_) => _returnTime == null
                          ? 'Choose your return time.'
                          : null,
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _chooseService() => Scaffold(
    appBar: AppBar(title: const Text('Book a service')),
    backgroundColor: Colors.white,
    body: BookingBody(
      children: [
        Text(
          'What do you need?',
          style: Theme.of(context).textTheme.headlineMedium,
        ),
        Column(
          children: [
            for (final (service, description, icon) in const [
              (
                'Airport transfer',
                'Private ride to or from the airport',
                Icons.flight_land_rounded,
              ),
              (
                'Ride sharing',
                'Shared shuttle · pay per seat',
                Icons.airport_shuttle_outlined,
              ),
              (
                'Hourly service',
                'A car and driver by the hour',
                Icons.schedule_outlined,
              ),
              (
                'Tours & activities',
                'Day trips around Bali',
                Icons.explore_outlined,
              ),
              ('Activities', 'Book an experience', Icons.surfing_outlined),
              (
                'Driver services',
                'Book a professional driver',
                Icons.person_pin_circle_outlined,
              ),
            ]) ...[
              ListTile(
                contentPadding: const EdgeInsets.symmetric(vertical: 8),
                leading: Icon(icon, color: AppColors.primary),
                title: Text(
                  service,
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                subtitle: Text(description),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () {
                  if (service == 'Airport transfer') {
                    Navigator.of(context).push(
                      MaterialPageRoute<void>(
                        builder: (_) => BookingPage(
                          initialService: service,
                          auth: widget.auth,
                        ),
                      ),
                    );
                    return;
                  }
                  ServiceBookingPage.open(context, service, auth: widget.auth);
                },
              ),
              const Divider(),
            ],
          ],
        ),
      ],
    ),
  );

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _date ?? now,
      firstDate: now,
      lastDate: now.add(const Duration(days: 365)),
    );
    if (picked != null) {
      setState(() {
        _date = picked;
        if (_returnDate != null && _returnDate!.isBefore(picked)) {
          _returnDate = null;
          _returnTime = null;
        }
      });
    }
  }

  Future<void> _pickTime() async {
    final picked = await showTimePicker(
      context: context,
      initialTime: _time ?? TimeOfDay.now(),
    );
    if (picked != null) {
      setState(() => _time = picked);
    }
  }

  Future<void> _pickReturnDate() async {
    final earliest = _date ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _returnDate ?? earliest,
      firstDate: earliest,
      lastDate: earliest.add(const Duration(days: 365)),
    );
    if (picked != null) {
      setState(() => _returnDate = picked);
    }
  }

  Future<void> _pickReturnTime() async {
    final picked = await showTimePicker(
      context: context,
      initialTime: _returnTime ?? TimeOfDay.now(),
    );
    if (picked != null) {
      setState(() => _returnTime = picked);
    }
  }

  DateTime _dateTime(DateTime date, TimeOfDay time) {
    return DateTime(date.year, date.month, date.day, time.hour, time.minute);
  }

  bool _isPickupTooSoon(DateTime date, TimeOfDay time) {
    final now = DateTime.now();
    final leadTime = DateTime(
      now.year,
      now.month,
      now.day,
      now.hour,
      now.minute,
    ).add(const Duration(minutes: 30));
    final remainder = leadTime.minute % 5;
    final earliest = leadTime.add(Duration(minutes: (5 - remainder) % 5));
    return _dateTime(date, time).isBefore(earliest);
  }

  Future<void> _continue() async {
    if (!validateBookingForm(_formKey) || _date == null || _time == null) {
      return;
    }
    if (_isRoundTrip && (_returnDate == null || _returnTime == null)) return;
    if (_isPickupTooSoon(_date!, _time!)) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Please choose a pick-up time at least 30 minutes from now.',
          ),
        ),
      );
      return;
    }
    if (_isRoundTrip &&
        _dateTime(_returnDate!, _returnTime!).isBefore(DateTime.now())) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Please choose a return time that has not passed yet.'),
        ),
      );
      return;
    }

    if (_isRoundTrip) {
      final departure = _dateTime(_date!, _time!);
      final returnAt = _dateTime(_returnDate!, _returnTime!);
      final sameDay = DateUtils.isSameDay(_date, _returnDate);
      final minimum = departure.add(const Duration(hours: 3));
      final endOfDay = DateTime(
        departure.year,
        departure.month,
        departure.day,
        23,
        59,
      );
      final earliest = minimum.isAfter(endOfDay) ? endOfDay : minimum;
      if (returnAt.isBefore(departure) ||
          (sameDay && returnAt.isBefore(earliest))) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Choose a later return time.')),
        );
        return;
      }
    }

    final pickup = _pickup!;
    final dropoff = _dropoff!;

    setState(() => _isLoading = true);
    try {
      final catalogFuture = _api.fetchCatalog();
      final estimateFuture = _api.estimatePrice(
        pickupLatitude: pickup.latitude,
        pickupLongitude: pickup.longitude,
        dropoffLatitude: dropoff.latitude,
        dropoffLongitude: dropoff.longitude,
        passengers: _passengers,
      );
      final catalog = await catalogFuture;
      final estimate = await estimateFuture;
      if (!mounted) {
        return;
      }

      final vehicles = <VehicleCategory>[];
      for (final vehicle in catalog.vehicles) {
        final match = estimate.prices.where(
          (price) => price.vehicleCategoryId == vehicle.id,
        );
        if (match.isNotEmpty) {
          vehicles.add(vehicle.withEstimatedPrice(match.first.estimatedPrice));
        }
      }

      if (vehicles.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('No vehicles are available for this trip.'),
          ),
        );
        return;
      }

      await Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => VehiclePage(
            auth: widget.auth,
            draft: BookingDraft(
              service: _service ?? 'Airport transfer',
              pickupAddress: pickup.displayText,
              pickupLatitude: pickup.latitude,
              pickupLongitude: pickup.longitude,
              dropoffAddress: dropoff.displayText,
              dropoffLatitude: dropoff.latitude,
              dropoffLongitude: dropoff.longitude,
              date: _date!,
              time: formatTimeOfDay(_time!),
              passengers: _passengers,
              isRoundTrip: _isRoundTrip,
              chatConversationId: widget.prefill?.queryParameters['c'],
              chatSignature: widget.prefill?.queryParameters['chat_signature'],
              returnDate: _returnDate,
              returnTime: _returnTime == null
                  ? null
                  : formatTimeOfDay(_returnTime!),
            ),
            vehicles: vehicles,
            initialVehicleId: int.tryParse(
              widget.prefill?.queryParameters['vehicle_category_id'] ?? '',
            ),
          ),
        ),
      );
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) {
        setState(() => _isLoading = false);
      }
    }
  }
}
