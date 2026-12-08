import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config/api_config.dart';
import '../theme/app_theme.dart';
import '../services/api_client.dart';
import '../services/api_exception.dart';
import '../services/auth_controller.dart';
import '../widgets/checkout_account.dart';
import '../services/shared_api_client.dart';
import '../widgets/common.dart';
import 'payment_webview_page.dart';
import 'public_information_page.dart';

typedef ServiceData = Map<String, dynamic>;

List<ServiceData> _items(Object? value) =>
    (value as List<dynamic>? ?? []).cast<ServiceData>();

num _money(Object? value) => num.tryParse('$value') ?? 0;

String _date(DateTime value) =>
    '${value.year}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

class ServiceBookingPage extends StatelessWidget {
  const ServiceBookingPage({
    required this.service,
    this.auth,
    this.client,
    super.key,
  });

  final String service;
  final AuthController? auth;
  final ApiClient? client;
  static const _keys = {
    'Ride sharing': 'ride-sharing',
    'Hourly service': 'hourly',
    'Tours & activities': 'tours',
    'Activities': 'activities',
    'Driver services': 'driver-services',
  };

  static bool open(
    BuildContext context,
    String service, {
    AuthController? auth,
  }) {
    if (!_keys.containsKey(service)) return false;
    Navigator.push<void>(
      context,
      MaterialPageRoute(
        builder: (_) => ServiceBookingPage(service: service, auth: auth),
      ),
    );
    return true;
  }

  @override
  Widget build(BuildContext context) => _ServiceSelection(
    title: service,
    service: _keys[service]!,
    auth: auth,
    client: client ?? sharedApiClient,
  );
}

class _ServiceSelection extends StatefulWidget {
  const _ServiceSelection({
    required this.title,
    required this.service,
    required this.auth,
    required this.client,
  });

  final String title;
  final String service;
  final AuthController? auth;
  final ApiClient client;

  @override
  State<_ServiceSelection> createState() => _ServiceSelectionState();
}

class _ServiceSelectionState extends State<_ServiceSelection> {
  late Future<ServiceData> _catalog = _load();
  Future<ServiceData>? _schedules;
  String _search = '';
  String _sort = 'Recommended';
  int? _pickup;
  int? _dropoff;
  DateTime? _travelDate;

  Future<ServiceData> _load({Map<String, String>? query}) async {
    final response = await widget.client.get(
      '/customer/services/${widget.service}',
      query: query,
    );
    return response['data'] as ServiceData;
  }

  void _open(ServiceData item, {String? phone, ServiceData? route}) {
    Navigator.push<void>(
      context,
      MaterialPageRoute(
        builder: (_) => _ServiceCheckout(
          service: widget.service,
          auth: widget.auth,
          client: widget.client,
          item: item,
          initialDate: _travelDate,
          contactPhone: phone,
          route: route,
        ),
      ),
    );
  }

  Future<void> _chooseDate() async {
    final today = DateTime.now();
    final date = await showDatePicker(
      context: context,
      firstDate: today,
      lastDate: today.add(const Duration(days: 365)),
      initialDate: _travelDate ?? today,
    );
    if (!mounted || date == null) return;
    setState(() {
      _travelDate = date;
      _schedules = null;
    });
  }

  IconData get _icon => switch (widget.service) {
    'hourly' => Icons.schedule_outlined,
    'tours' => Icons.explore_outlined,
    'activities' => Icons.surfing_outlined,
    'driver-services' => Icons.person_pin_circle_outlined,
    _ => Icons.airport_shuttle_outlined,
  };

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: Colors.white,
    appBar: AppBar(title: Text(widget.title)),
    body: FutureBuilder<ServiceData>(
      future: _catalog,
      builder: (context, snapshot) {
        if (snapshot.hasError) {
          return BookingBody(
            children: [
              const BookingNotice(
                'Could not load services. Check your connection and try again.',
                error: true,
              ),
              OutlinedButton.icon(
                onPressed: () => setState(() {
                  _catalog = _load();
                }),
                icon: const Icon(Icons.refresh),
                label: const Text('Retry'),
              ),
            ],
          );
        }
        if (!snapshot.hasData) {
          return const Center(child: CircularProgressIndicator());
        }
        final data = snapshot.data!;
        if (widget.service == 'ride-sharing') {
          return _rideSearch(_items(data['locations']));
        }
        final allItems = _items(data['items']);
        final items = allItems
            .where(
              (item) =>
                  '${item['title']} ${item['description'] ?? ''} ${item['destinations'] ?? ''}'
                      .toLowerCase()
                      .contains(_search.trim().toLowerCase()),
            )
            .toList();
        switch (_sort) {
          case 'Lowest price':
            items.sort(
              (a, b) => _money(
                a['price_per_pax'],
              ).compareTo(_money(b['price_per_pax'])),
            );
          case 'Highest price':
            items.sort(
              (a, b) => _money(
                b['price_per_pax'],
              ).compareTo(_money(a['price_per_pax'])),
            );
          case 'Shortest duration':
            items.sort(
              (a, b) => _money(
                a['duration_hours'],
              ).compareTo(_money(b['duration_hours'])),
            );
        }
        return BookingBody(
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    widget.service == 'hourly'
                        ? 'Choose your car'
                        : widget.service == 'driver-services'
                        ? 'Choose a driver service'
                        : 'Choose your experience',
                    style: Theme.of(context).textTheme.headlineMedium,
                  ),
                ),
                if (widget.service == 'tours' && allItems.length > 1)
                  PopupMenuButton<String>(
                    tooltip: 'Sort packages',
                    icon: const Icon(Icons.sort_rounded),
                    initialValue: _sort,
                    onSelected: (value) => setState(() => _sort = value),
                    itemBuilder: (_) => [
                      for (final option in [
                        'Recommended',
                        'Lowest price',
                        'Highest price',
                        'Shortest duration',
                      ])
                        PopupMenuItem(value: option, child: Text(option)),
                    ],
                  ),
              ],
            ),
            if (allItems.length > 6)
              TextField(
                decoration: const InputDecoration(
                  labelText: 'Search services',
                  prefixIcon: Icon(Icons.search_rounded),
                ),
                onChanged: (value) => setState(() => _search = value),
              ),
            if (items.isEmpty) ...[
              Text(
                allItems.isEmpty
                    ? 'More journeys coming soon'
                    : 'No matching services',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const Text('Try another service or come back later.'),
              OutlinedButton(
                onPressed: () => Navigator.maybePop(context),
                child: const Text('Explore other services'),
              ),
            ],
            Column(
              spacing: 12,
              children: [
                for (final item in items)
                  _serviceCard(item, phone: data['contact_phone'] as String?),
              ],
            ),
            if (widget.service == 'tours')
              OutlinedButton.icon(
                onPressed: () => Navigator.push<void>(
                  context,
                  MaterialPageRoute(
                    builder: (_) => ServiceBookingPage(
                      service: 'Activities',
                      auth: widget.auth,
                      client: widget.client,
                    ),
                  ),
                ),
                icon: const Icon(Icons.surfing_outlined),
                label: const Text('Browse activities instead'),
              ),
          ],
        );
      },
    ),
  );

  Widget _serviceCard(ServiceData item, {String? phone}) {
    final price = _money(item['price_per_pax'] ?? item['price_per_hour']);
    final image = item['image_url'] as String?;
    final capacity = item['max_pax'] ?? item['passenger_capacity'];
    final details = [
      if (capacity != null) 'Up to $capacity guests',
      if (item['duration_hours'] != null) '${item['duration_hours']} hours',
    ].join(' · ');
    Widget fallback() => widget.service == 'hourly'
        ? Image.asset(
            'assets/images/sedan.png',
            fit: BoxFit.contain,
            semanticLabel: 'Vehicle illustration',
          )
        : Icon(_icon, size: 28, color: AppColors.primary);
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => _open(item, phone: phone),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 14,
            children: [
              SizedBox(
                width: 64,
                height: 64,
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: image == null
                      ? fallback()
                      : Image.network(
                          Uri.parse(
                            '${ApiConfig.webBaseUrl}/',
                          ).resolve(image).toString(),
                          fit: widget.service == 'hourly'
                              ? BoxFit.contain
                              : BoxFit.cover,
                          errorBuilder: (_, _, _) => fallback(),
                        ),
                ),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 6,
                  children: [
                    Text(
                      item['title'] as String,
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    if (details.isNotEmpty)
                      Text(
                        details,
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
                    if (price > 0)
                      Wrap(
                        spacing: 4,
                        children: [
                          DefaultTextStyle.merge(
                            style: const TextStyle(
                              color: AppColors.primaryDark,
                              fontWeight: FontWeight.w700,
                            ),
                            child: DisplayAmount(price),
                          ),
                          Text(
                            widget.service == 'hourly' ? '/ hour' : '/ guest',
                            style: Theme.of(context).textTheme.bodyMedium,
                          ),
                        ],
                      )
                    else
                      const Text(
                        'Get a quote',
                        style: TextStyle(
                          color: AppColors.primaryDark,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                  ],
                ),
              ),
              const Icon(
                Icons.chevron_right_rounded,
                size: 20,
                color: AppColors.muted,
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _rideSearch(List<ServiceData> locations) => BookingBody(
    children: [
      Text(
        'Find a shared ride',
        style: Theme.of(context).textTheme.headlineMedium,
      ),
      BookingSection(
        title: 'Route & date',
        icon: Icons.route_outlined,
        children: [
          DropdownButtonFormField<int>(
            initialValue: _pickup,
            isExpanded: true,
            decoration: const InputDecoration(
              labelText: 'Pick-up point',
              prefixIcon: Icon(Icons.trip_origin_rounded),
            ),
            items: [
              for (final location in locations)
                DropdownMenuItem(
                  value: location['id'] as int,
                  child: Text(location['name'] as String),
                ),
            ],
            onChanged: (value) => setState(() {
              _pickup = value;
              if (_dropoff == value) _dropoff = null;
              _schedules = null;
            }),
          ),
          DropdownButtonFormField<int>(
            key: ValueKey('dropoff:$_pickup'),
            initialValue: _dropoff,
            isExpanded: true,
            decoration: const InputDecoration(
              labelText: 'Drop-off point',
              prefixIcon: Icon(Icons.location_on_outlined),
            ),
            items: [
              for (final location in locations)
                DropdownMenuItem(
                  value: location['id'] as int,
                  enabled: location['id'] != _pickup,
                  child: Text(location['name'] as String),
                ),
            ],
            onChanged: (value) => setState(() {
              _dropoff = value;
              _schedules = null;
            }),
          ),
          BookingPicker(
            label: 'Travel date',
            icon: Icons.calendar_today_outlined,
            value: _travelDate == null ? null : formatDisplayDate(_travelDate!),
            onTap: _chooseDate,
          ),
          ElevatedButton.icon(
            onPressed:
                _pickup == null ||
                    _dropoff == null ||
                    _pickup == _dropoff ||
                    _travelDate == null
                ? null
                : () => setState(() {
                    _schedules = _load(
                      query: {
                        'pickup_location_id': '$_pickup',
                        'dropoff_location_id': '$_dropoff',
                        'date': _date(_travelDate!),
                      },
                    );
                  }),
            icon: const Icon(Icons.search_rounded),
            label: const Text('Find schedules'),
          ),
          if (locations.isEmpty)
            const BookingNotice(
              'No shared routes are available right now. You can still book a private airport transfer.',
            ),
        ],
      ),

      if (_schedules != null)
        FutureBuilder<ServiceData>(
          future: _schedules,
          builder: (context, snapshot) {
            if (snapshot.hasError) {
              return const BookingNotice(
                'Could not load schedules. Check your connection and search again.',
                error: true,
              );
            }
            if (!snapshot.hasData) return const LinearProgressIndicator();
            final departures = [
              for (final route in _items(snapshot.data!['routes']))
                for (final schedule in _items(route['schedules']))
                  (route, schedule),
            ];
            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 16,
              children: [
                Text(
                  'Available departures',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                if (departures.isEmpty)
                  const BookingNotice(
                    'No departures on this route for your date. Try another date or route.',
                  ),
                for (final (route, schedule) in departures)
                  BookingSection(
                    title:
                        '${schedule['specific_departure_time'] ?? 'Scheduled departure'} · ${route['name']}',
                    subtitle: '${schedule['quota']} seats available',
                    icon: Icons.airport_shuttle_outlined,
                    children: [
                      BookingPriceRow(
                        label: 'Per passenger',
                        amount: _money(schedule['price']),
                        emphasized: true,
                      ),
                      OutlinedButton(
                        onPressed: (schedule['quota'] as int? ?? 0) < 1
                            ? null
                            : () => _open(
                                schedule,
                                route: {
                                  'rs_route_id': route['id'],
                                  'rs_schedule_id': schedule['id'],
                                  'pickup_location_id': _pickup,
                                  'dropoff_location_id': _dropoff,
                                  'route_name': route['name'],
                                },
                              ),
                        child: Text(
                          (schedule['quota'] as int? ?? 0) < 1
                              ? 'Sold out'
                              : 'Choose departure',
                        ),
                      ),
                    ],
                  ),
              ],
            );
          },
        ),
    ],
  );
}

class _ServiceCheckout extends StatefulWidget {
  const _ServiceCheckout({
    required this.service,
    required this.auth,
    required this.client,
    required this.item,
    this.contactPhone,
    this.initialDate,
    this.route,
  });

  final String service;
  final AuthController? auth;
  final ApiClient client;
  final ServiceData item;
  final DateTime? initialDate;
  final String? contactPhone;
  final ServiceData? route;

  @override
  State<_ServiceCheckout> createState() => _ServiceCheckoutState();
}

class _ServiceCheckoutState extends State<_ServiceCheckout> {
  final _form = GlobalKey<FormState>();
  final _bookingKey = ApiClient.newBookingKey();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _notes = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  bool _createAccount = false;
  final _voucher = TextEditingController();
  final _pickup = TextEditingController();
  final _dropoff = TextEditingController();
  late DateTime? _bookingDate = widget.initialDate;
  TimeOfDay? _time;
  late int _pax = (widget.item['min_pax'] as int?) ?? 1;
  int _hours = 4;
  bool _busy = false;
  bool _agreed = false;
  String? _message;
  ServiceData? _booking;
  ServiceData? _quote;

  bool get _ride => widget.route != null;
  bool get _hourly => widget.service == 'hourly';
  bool get _inquiry => _hourly || widget.service == 'tours';
  String get _path => '/customer/services/${widget.service}';
  String get _bookingPath => _ride ? _path : '$_path/${widget.item['slug']}';

  @override
  void initState() {
    super.initState();
    final customer = widget.auth?.customer;
    if (customer == null) return;
    _name.text = customer.name;
    _email.text = customer.email;
    _phone.text = customer.phone ?? '';
  }

  @override
  void dispose() {
    for (final controller in [
      _password,
      _confirmation,
      _name,
      _email,
      _phone,
      _notes,
      _voucher,
      _pickup,
      _dropoff,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _chooseDate() async {
    final today = DateTime.now();
    final date = await showDatePicker(
      context: context,
      firstDate: today,
      lastDate: today.add(const Duration(days: 365)),
      initialDate: _bookingDate ?? today,
    );
    if (!mounted || date == null) return;
    setState(() {
      _bookingDate = date;
      _quote = null;
    });
  }

  ServiceData _payload() => {
    if (widget.route != null) ...{
      for (final entry in widget.route!.entries)
        if (entry.key != 'route_name') entry.key: entry.value,
    },
    if (_ride) ...{
      'date': _date(_bookingDate!),
      'email': _email.text.trim(),
      'passengers': _pax,
      'pickup_detail': _pickup.text.trim(),
      'dropoff_detail': _dropoff.text.trim(),
    } else ...{
      'booking_date': _date(_bookingDate!),
      'customer_email': _email.text.trim(),
      'pax': _pax,
      'voucher_code': _voucher.text.trim(),
    },
    'customer_name': _name.text.trim(),
    'customer_phone': _phone.text.trim(),
    'notes': _notes.text.trim(),
  };

  Future<void> _submit() async {
    if (!validateBookingForm(_form) ||
        _bookingDate == null ||
        (_hourly && _time == null)) {
      return;
    }
    if (!_inquiry && (_ride || _quote != null) && !_agreed) return;
    setState(() {
      _busy = true;
      _message = null;
    });
    try {
      if (_inquiry) {
        await _whatsApp();
        return;
      }
      final payload = _payload();
      if (!_ride && _quote == null) {
        final response = await widget.client.post(
          '$_bookingPath/quote',
          payload,
        );
        if (mounted) setState(() => _quote = response['data'] as ServiceData);
        if (mounted) FocusScope.of(context).unfocus();
        return;
      }
      final auth = widget.auth;
      if (_createAccount && auth != null && !auth.isSignedIn) {
        await auth.register(
          name: _name.text.trim(),
          email: _email.text.trim(),
          phone: _phone.text.trim(),
          password: _password.text,
          passwordConfirmation: _confirmation.text,
        );
      }
      final response = await widget.client.post('$_bookingPath/book', {
        ...payload,
        'expected_total': _ride
            ? _money(widget.item['price']) * _pax
            : _quote!['total_amount'],
        if (!_ride) 'expected_dp': _quote!['dp_amount'],
      }, _bookingKey);
      if (!mounted) return;
      setState(() => _booking = response['data'] as ServiceData);
      final url = _booking!['payment_url'] as String?;
      if (url != null) await _pay(url);
    } on ApiException catch (error) {
      if (mounted) {
        setState(() {
          _quote = null;
          _message = error.message;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(
          () => _message =
              'Could not complete your request. Check your connection and try again.',
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _whatsApp() async {
    final title = widget.item['title'];
    final message = [
      'Hello Siwride, I would like to request $title.',
      'Date: ${_date(_bookingDate!)}',
      'Passengers: $_pax',
      if (_hourly) ...[
        'Time: ${_time!.format(context)}',
        'Duration: $_hours hours',
        'Pick-up: ${_pickup.text.trim()}',
      ],
      'Name: ${_name.text.trim()}',
      if (_phone.text.trim().isNotEmpty) 'Phone: ${_phone.text.trim()}',
      if (_notes.text.trim().isNotEmpty) 'Notes: ${_notes.text.trim()}',
    ].join('\n');
    final phone = (widget.contactPhone ?? '').replaceAll(RegExp(r'\D'), '');
    final international = phone.startsWith('0')
        ? '62${phone.substring(1)}'
        : phone;
    try {
      if (international.isNotEmpty &&
          await launchUrl(
            Uri.https('wa.me', '/$international', {'text': message}),
            mode: LaunchMode.externalApplication,
          )) {
        if (mounted) {
          setState(
            () => _message =
                'Send the request in WhatsApp and wait for Siwride to confirm.',
          );
        }
        return;
      }
    } on PlatformException {
      // The message can still be copied when WhatsApp is unavailable.
    }
    await Clipboard.setData(ClipboardData(text: message));
    if (mounted) {
      setState(
        () => _message = 'WhatsApp is unavailable. Your request was copied.',
      );
    }
  }

  Future<void> _pay(String url) async {
    await Navigator.push<void>(
      context,
      MaterialPageRoute(builder: (_) => PaymentWebViewPage(paymentUrl: url)),
    );
    if (mounted) await _refreshStatus();
  }

  Future<void> _continuePayment() async {
    final booking = _booking!;
    final existing = booking['payment_url'] as String?;
    if (existing != null) {
      await _pay(existing);
      return;
    }

    setState(() => _busy = true);
    try {
      final code = booking['booking_code'];
      final endpoint = _ride
          ? '/customer/bookings/$code/retry-native'
          : '$_path/$code/retry';
      final response = await widget.client.post(endpoint, {
        'email': _email.text.trim(),
      });
      if (!mounted) return;
      final url = (response['data'] as ServiceData)['payment_url'] as String;
      await _pay(url);
    } on ApiException catch (error) {
      if (mounted) setState(() => _message = error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _refreshStatus() async {
    final code = _booking!['booking_code'];
    try {
      final response = await widget.client.post('$_path/$code/status', {
        'email': _email.text.trim(),
      });
      if (mounted) {
        setState(() {
          _booking = {..._booking!, ...response['data'] as ServiceData};
          _message = null;
        });
      }
    } on ApiException catch (error) {
      if (mounted) setState(() => _message = error.message);
    }
  }

  Widget _field(
    TextEditingController controller,
    String label, {
    bool required = false,
  }) {
    final email = controller == _email;
    final phone = controller == _phone;
    final notes = controller == _notes;
    return TextFormField(
      controller: controller,
      enabled: !_busy && _quote == null,
      readOnly: email && (widget.auth?.isSignedIn ?? false),
      keyboardType: email
          ? TextInputType.emailAddress
          : phone
          ? TextInputType.phone
          : notes
          ? TextInputType.multiline
          : TextInputType.text,
      textCapitalization: email || phone || controller == _voucher
          ? TextCapitalization.none
          : TextCapitalization.sentences,
      textInputAction: notes ? TextInputAction.newline : TextInputAction.next,
      minLines: notes ? 3 : 1,
      maxLines: notes ? 4 : 1,
      autofillHints: email
          ? const [AutofillHints.email]
          : phone
          ? const [AutofillHints.telephoneNumber]
          : controller == _name
          ? const [AutofillHints.name]
          : null,
      decoration: InputDecoration(
        labelText: label,
        alignLabelWithHint: notes,
        hintText: phone
            ? 'Include country code, e.g. +62'
            : notes
            ? 'Anything we should know about your trip?'
            : null,
        prefixIcon: notes
            ? null
            : Icon(
                email
                    ? Icons.mail_outline
                    : phone
                    ? Icons.phone_outlined
                    : controller == _name
                    ? Icons.person_outline
                    : controller == _voucher
                    ? Icons.local_offer_outlined
                    : Icons.location_on_outlined,
              ),
      ),
      validator: (value) {
        final text = (value ?? '').trim();
        if (required && text.isEmpty) {
          return 'Enter your ${label.toLowerCase()}.';
        }
        if (email &&
            text.isNotEmpty &&
            !RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(text)) {
          return 'Enter a valid email address.';
        }
        return null;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final booking = _booking;
    final quote = _quote;
    final maxPax =
        (widget.item['max_pax'] ??
                widget.item['passenger_capacity'] ??
                widget.item['quota'] ??
                50)
            as int;
    final title =
        widget.item['title'] as String? ??
        widget.route?['route_name'] as String? ??
        'Ride sharing';
    final finalStep = _ride || quote != null;
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(title: Text(quote != null ? 'Review booking' : title)),
      bottomNavigationBar: booking != null
          ? null
          : BookingAction(
              label: _inquiry
                  ? 'Send request on WhatsApp'
                  : finalStep
                  ? (_ride ? 'Book and pay' : 'Book and pay deposit')
                  : 'Review price',
              onPressed: !_inquiry && finalStep && !_agreed ? null : _submit,
              busy: _busy,
              summary: quote != null
                  ? BookingPriceRow(
                      label: 'Pay today',
                      amount: _money(quote['dp_amount']),
                      emphasized: true,
                    )
                  : _ride
                  ? BookingPriceRow(
                      label: 'Total · $_pax guests',
                      amount: _money(widget.item['price']) * _pax,
                      emphasized: true,
                    )
                  : null,
              hint: _inquiry ? 'Final price confirmed on WhatsApp.' : null,
            ),
      body: Form(
        key: _form,
        child: BookingBody(
          key: ValueKey(
            booking != null
                ? 'booked'
                : quote != null
                ? 'review'
                : 'details',
          ),
          children: [
            if (_message != null) BookingNotice(_message!, error: !_inquiry),
            if (booking != null) ...[
              Text(
                booking['payment_status'] == 'paid'
                    ? 'Payment received'
                    : 'Booking received',
                style: Theme.of(context).textTheme.headlineMedium,
              ),
              SelectableText(
                '${booking['booking_code']}',
                style: Theme.of(context).textTheme.headlineMedium,
              ),
              Text('Payment: ${booking['payment_status'] ?? 'pending'}'),
              if (booking['payment_status'] == 'pending' &&
                  booking['status'] != 'cancelled')
                ElevatedButton(
                  onPressed: _busy ? null : _continuePayment,
                  child: const Text('Open payment'),
                ),
              OutlinedButton.icon(
                onPressed: _busy ? null : _refreshStatus,
                icon: const Icon(Icons.refresh),
                label: const Text('Refresh status'),
              ),
            ] else if (quote != null) ...[
              Text(title, style: Theme.of(context).textTheme.headlineMedium),
              Text('${formatDisplayDate(_bookingDate!)} · $_pax guests'),
              Text(
                '${_name.text}\n${_email.text}',
                style: Theme.of(context).textTheme.bodyLarge,
              ),
              BookingSection(
                title: 'Price summary',
                children: [
                  BookingPriceRow(
                    label: 'Total',
                    amount: _money(quote['total_amount']),
                  ),
                  if (_money(quote['discount_amount']) > 0)
                    BookingPriceRow(
                      label: 'Discount applied',
                      amount: -_money(quote['discount_amount']),
                    ),
                  BookingPriceRow(
                    label: 'Deposit today',
                    amount: _money(quote['dp_amount']),
                    emphasized: true,
                  ),
                  BookingPriceRow(
                    label: 'Pay later',
                    amount: _money(quote['remaining_cash']),
                  ),
                ],
              ),
              TextButton.icon(
                onPressed: _busy
                    ? null
                    : () => setState(() {
                        _quote = null;
                        _agreed = false;
                      }),
                icon: const Icon(Icons.edit_outlined),
                label: const Text('Edit booking details'),
              ),
              _terms(),
            ] else ...[
              BookingSection(
                title: 'Your trip',
                children: [
                  if (_ride)
                    Text(
                      '${formatDisplayDate(_bookingDate!)} · ${widget.item['specific_departure_time'] ?? ''}',
                    )
                  else if (_hourly)
                    BookingFieldPair(
                      first: _dateField(),
                      second: BookingPicker(
                        label: 'Pick-up time',
                        icon: Icons.schedule_outlined,
                        value: _time?.format(context),
                        validator: (_) =>
                            _time == null ? 'Choose a pick-up time.' : null,
                        onTap: _busy
                            ? null
                            : () async {
                                final time = await showTimePicker(
                                  context: context,
                                  initialTime: _time ?? TimeOfDay.now(),
                                );
                                if (mounted && time != null) {
                                  setState(() => _time = time);
                                }
                              },
                      ),
                    )
                  else
                    _dateField(),
                  if (_hourly)
                    DropdownButtonFormField<int>(
                      initialValue: _hours,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Duration',
                        prefixIcon: Icon(Icons.timelapse_rounded),
                      ),
                      items: [
                        for (final hours in [2, 3, 4, 5, 6, 8, 10, 12])
                          DropdownMenuItem(
                            value: hours,
                            child: Text('$hours hours'),
                          ),
                      ],
                      onChanged: _busy
                          ? null
                          : (value) => setState(() => _hours = value ?? 4),
                    ),
                  if (_hourly)
                    _field(_pickup, 'Pick-up details', required: true),
                  BookingQuantity(
                    value: _pax,
                    min: widget.item['min_pax'] as int? ?? 1,
                    max: maxPax,
                    enabled: !_busy,
                    onChanged: (value) => setState(() => _pax = value),
                  ),
                ],
              ),
              BookingSection(
                title: 'Contact details',
                children: [
                  _field(_name, 'Full name', required: true),
                  if (!_inquiry) _field(_email, 'Email', required: true),
                  _field(_phone, 'WhatsApp number'),
                ],
              ),
              ExpansionTile(
                tilePadding: EdgeInsets.zero,
                maintainState: true,
                title: const Text('Add a note or special request'),
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: 8, bottom: 16),
                    child: Column(
                      spacing: 16,
                      children: [
                        if (_ride) ...[
                          _field(_pickup, 'Pick-up details'),
                          _field(_dropoff, 'Drop-off details'),
                        ],
                        _field(_notes, 'Notes (optional)'),
                        if (!_inquiry && !_ride)
                          _field(_voucher, 'Voucher code (optional)'),
                      ],
                    ),
                  ),
                ],
              ),
              if (!_inquiry)
                CheckoutAccount(
                  auth: widget.auth,
                  password: _password,
                  confirmation: _confirmation,
                  enabled: !_busy,
                  selected: _createAccount,
                  onChanged: (value) => _createAccount = value,
                ),
              if (_hourly && widget.item['price_per_hour'] != null)
                BookingPriceRow(
                  label: 'Estimate · $_hours hours',
                  amount: _money(widget.item['price_per_hour']) * _hours,
                  emphasized: true,
                ),
              if (_ride) _terms(),
              if (_inquiry)
                const Text(
                  'Your request opens WhatsApp. Our team will confirm availability and price.',
                  style: TextStyle(
                    color: AppColors.muted,
                    fontSize: 12,
                    height: 1.5,
                  ),
                ),
              if (widget.item['description'] != null ||
                  widget.item['meeting_point'] != null ||
                  _items(widget.item['itinerary']).isNotEmpty ||
                  widget.item['includes'] is List ||
                  widget.item['excludes'] is List)
                ExpansionTile(
                  tilePadding: EdgeInsets.zero,
                  title: const Text('About this service'),
                  children: [
                    if (widget.item['description']
                        case final String description)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 12),
                        child: Text(description),
                      ),
                    if (widget.item['meeting_point'] case final String point
                        when point.isNotEmpty)
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: const Text('Meeting point'),
                        subtitle: Text(point),
                      ),
                    for (final stop in _items(widget.item['itinerary']))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(
                          '${stop['time'] ?? ''} ${stop['activity'] ?? ''}'
                              .trim(),
                        ),
                        subtitle: Text(stop['location'] as String? ?? ''),
                      ),
                    for (final (key, label) in [
                      ('includes', 'Included'),
                      ('excludes', 'Not included'),
                    ])
                      if (widget.item[key] is List &&
                          (widget.item[key] as List).isNotEmpty)
                        ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: Text(label),
                          subtitle: Text(
                            (widget.item[key] as List).join(' · '),
                          ),
                        ),
                  ],
                ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _dateField() => BookingPicker(
    label: 'Travel date',
    icon: Icons.calendar_today_outlined,
    value: _bookingDate == null ? null : formatDisplayDate(_bookingDate!),
    onTap: _busy ? null : _chooseDate,
    validator: (_) => _bookingDate == null ? 'Choose your travel date.' : null,
  );

  Widget _terms() => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      CheckboxListTile(
        contentPadding: EdgeInsets.zero,
        controlAffinity: ListTileControlAffinity.leading,
        value: _agreed,
        onChanged: _busy
            ? null
            : (value) => setState(() => _agreed = value ?? false),
        title: const Text(
          'I accept the booking and cancellation terms.',
          style: TextStyle(fontSize: 13, height: 1.4),
        ),
      ),
      Align(
        alignment: Alignment.centerLeft,
        child: TextButton(
          onPressed: () => Navigator.push<void>(
            context,
            MaterialPageRoute(
              builder: (_) => const PublicInformationPage(document: 'Terms'),
            ),
          ),
          child: const Text('Read terms'),
        ),
      ),
    ],
  );
}
