import 'dart:async';
import 'dart:convert';
import 'dart:ui' show PointerDeviceKind;

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:siwride_customer/pages/booking_page.dart';
import 'package:siwride_customer/pages/checkout_page.dart';
import 'package:siwride_customer/pages/service_booking_page.dart';
import 'package:siwride_customer/pages/vehicle_page.dart';
import 'package:siwride_customer/pages/success_page.dart';
import 'package:siwride_customer/models/booking.dart';
import 'package:siwride_customer/models/vehicle_category.dart';
import 'package:siwride_customer/services/api_client.dart';
import 'package:siwride_customer/services/auth_controller.dart';
import 'package:siwride_customer/services/customer_api_service.dart';
import 'package:siwride_customer/models/location_suggestion.dart';
import 'package:siwride_customer/widgets/checkout_account.dart';
import 'package:siwride_customer/widgets/location_field.dart';
import 'package:siwride_customer/theme/app_theme.dart';
import 'package:siwride_customer/widgets/common.dart';

const item = <String, dynamic>{
  'id': 1,
  'slug': 'bali-day',
  'title': 'Bali day out',
  'description': 'A relaxed day exploring Bali with your own driver.',
  'price_per_pax': 150000,
  'price_per_hour': 100000,
  'min_pax': 2,
  'max_pax': 4,
  'passenger_capacity': 4,
};

http.Response response(Map<String, dynamic> data) =>
    http.Response(jsonEncode({'data': data}), 200);

Future<void> showPage(
  WidgetTester tester,
  Widget page, {
  double width = 360,
  double scale = 1,
}) async {
  tester.view.physicalSize = Size(width, 900);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light,
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(
          context,
        ).copyWith(textScaler: TextScaler.linear(scale)),
        child: child!,
      ),
      home: page,
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> chooseToday(WidgetTester tester, String label) async {
  final field = find.widgetWithText(TextFormField, label);
  await tester.ensureVisible(field);
  await tester.tap(field);
  await tester.pumpAndSettle();
  await tester.tap(find.text('OK'));
  await tester.pumpAndSettle();
}

Future<void> fillContact(WidgetTester tester) async {
  await tester.enterText(
    find.widgetWithText(TextFormField, 'Full name'),
    'Bali Guest',
  );
  await tester.enterText(
    find.widgetWithText(TextFormField, 'Email'),
    'guest@example.com',
  );
}

void main() {
  testWidgets('passenger count sits between buttons and respects limits', (
    tester,
  ) async {
    var passengers = 1;
    await showPage(
      tester,
      Scaffold(
        body: StatefulBuilder(
          builder: (context, setState) => BookingQuantity(
            value: passengers,
            max: 2,
            onChanged: (value) => setState(() => passengers = value),
          ),
        ),
      ),
      width: 320,
      scale: 1.5,
    );
    final decrease = find.byWidgetPredicate(
      (widget) =>
          widget is IconButton && widget.tooltip == 'Decrease passengers',
    );
    final increase = find.byWidgetPredicate(
      (widget) =>
          widget is IconButton && widget.tooltip == 'Increase passengers',
    );
    final count = find.text('1');
    expect(
      tester.getRect(decrease).right,
      lessThan(tester.getRect(count).left),
    );
    expect(
      tester.getRect(count).right,
      lessThan(tester.getRect(increase).left),
    );
    expect(tester.widget<IconButton>(decrease).onPressed, isNull);
    await tester.tap(increase);
    await tester.pump();
    expect(passengers, 2);
    expect(find.widgetWithText(BookingQuantity, '2'), findsOneWidget);
    expect(tester.widget<IconButton>(increase).onPressed, isNull);
    await tester.tap(decrease);
    await tester.pump();
    expect(passengers, 1);
    expect(find.widgetWithText(BookingQuantity, '1'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  for (final service in [
    'Hourly service',
    'Tours & activities',
    'Activities',
    'Driver services',
  ]) {
    testWidgets(
      '$service has spaced sections and works with large text on a small screen',
      (tester) async {
        final client = ApiClient(
          httpClient: MockClient(
            (_) async => response({
              'items': [item],
            }),
          ),
        );
        addTearDown(client.close);
        await showPage(
          tester,
          ServiceBookingPage(service: service, client: client),
          width: 320,
          scale: 1.5,
        );
        await tester.ensureVisible(find.text('Bali day out'));
        await tester.tap(find.text('Bali day out'));
        await tester.pumpAndSettle();
        expect(find.text('Your trip'), findsOneWidget);
        expect(find.text('Contact details'), findsOneWidget);
        final name = find.widgetWithText(TextFormField, 'Full name');
        final phone = find.widgetWithText(TextFormField, 'WhatsApp number');
        final previous =
            service == 'Hourly service' || service == 'Tours & activities'
            ? name
            : find.widgetWithText(TextFormField, 'Email');
        expect(
          tester.getRect(phone).top - tester.getRect(previous).bottom,
          greaterThanOrEqualTo(16),
        );
        expect(find.widgetWithText(BookingQuantity, '2'), findsOneWidget);
        await tester.ensureVisible(find.byTooltip('Increase passengers'));
        await tester.tap(find.byTooltip('Increase passengers'));
        await tester.pump();
        expect(find.widgetWithText(BookingQuantity, '3'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }

  testWidgets(
    'activity quote validates, preserves edits and requires consent only for booking',
    (tester) async {
      var quotes = 0;
      var bookings = 0;
      final client = ApiClient(
        httpClient: MockClient((request) async {
          if (request.url.path.endsWith('/quote')) {
            quotes++;
            final payload = jsonDecode(request.body) as Map<String, dynamic>;
            expect(payload['customer_email'], 'guest@example.com');
            expect(payload['pax'], 2);
            return response({
              'total_amount': 300000,
              'dp_amount': 100000,
              'remaining_cash': 200000,
              'discount_amount': 0,
            });
          }
          if (request.url.path.endsWith('/book')) {
            bookings++;
            final payload = jsonDecode(request.body) as Map<String, dynamic>;
            expect(payload['expected_total'], 300000);
            expect(payload['expected_dp'], 100000);
            expect(request.headers['Idempotency-Key'], isNotEmpty);
            return response({
              'booking_code': 'ACT-TEST',
              'payment_status': 'pending',
            });
          }
          return response({
            'items': [item],
          });
        }),
      );
      addTearDown(client.close);
      await showPage(
        tester,
        ServiceBookingPage(service: 'Activities', client: client),
      );
      await tester.tap(find.text('Bali day out'));
      await tester.pumpAndSettle();
      final review = find.widgetWithText(ElevatedButton, 'Review price');
      expect(tester.widget<ElevatedButton>(review).onPressed, isNotNull);
      await tester.tap(review);
      await tester.pumpAndSettle();
      expect(find.text('Choose your travel date.'), findsOneWidget);
      expect(quotes, 0);
      await chooseToday(tester, 'Travel date');
      await fillContact(tester);
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Email'),
        'invalid-email',
      );
      await tester.tap(review);
      await tester.pumpAndSettle();
      expect(find.text('Enter a valid email address.'), findsOneWidget);
      expect(quotes, 0);
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Email'),
        'guest@example.com',
      );
      await tester.tap(review);
      await tester.pumpAndSettle();
      expect(quotes, 1);
      expect(find.text('Deposit today'), findsOneWidget);
      expect(find.byType(TextFormField), findsNothing);
      expect(
        tester
            .widget<ElevatedButton>(
              find.widgetWithText(ElevatedButton, 'Book and pay deposit'),
            )
            .onPressed,
        isNull,
      );
      await tester.ensureVisible(find.text('Edit booking details'));
      await tester.tap(find.text('Edit booking details'));
      await tester.pumpAndSettle();
      expect(
        tester
            .widget<TextFormField>(find.widgetWithText(TextFormField, 'Email'))
            .controller!
            .text,
        'guest@example.com',
      );
      await tester.tap(find.widgetWithText(ElevatedButton, 'Review price'));
      await tester.pumpAndSettle();
      expect(quotes, 2);
      final consent = find.byType(CheckboxListTile);
      await tester.ensureVisible(consent);
      await tester.tap(consent);
      await tester.pump();
      await tester.tap(
        find.widgetWithText(ElevatedButton, 'Book and pay deposit'),
      );
      await tester.pumpAndSettle();
      expect(bookings, 1);
      expect(find.text('ACT-TEST'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('ride sharing searches departures and updates passenger total', (
    tester,
  ) async {
    var searched = false;
    final client = ApiClient(
      httpClient: MockClient((request) async {
        if (request.url.queryParameters.containsKey('date')) {
          searched = true;
          expect(request.url.queryParameters['pickup_location_id'], '1');
          expect(request.url.queryParameters['dropoff_location_id'], '2');
          return response({
            'routes': [
              {
                'id': 1,
                'name': 'Airport to Ubud',
                'schedules': [
                  {
                    'id': 2,
                    'specific_departure_time': '10:00',
                    'price': 100000,
                    'quota': 4,
                  },
                ],
              },
            ],
          });
        }
        return response({
          'locations': [
            {'id': 1, 'name': 'Airport'},
            {'id': 2, 'name': 'Ubud'},
          ],
        });
      }),
    );
    addTearDown(client.close);
    await showPage(
      tester,
      ServiceBookingPage(service: 'Ride sharing', client: client),
    );
    for (final (label, location) in [
      ('Pick-up point', 'Airport'),
      ('Drop-off point', 'Ubud'),
    ]) {
      final field = find.widgetWithText(DropdownButtonFormField<int>, label);
      await tester.ensureVisible(field);
      await tester.tap(field);
      await tester.pumpAndSettle();
      await tester.tap(find.text(location).last);
      await tester.pumpAndSettle();
    }
    await chooseToday(tester, 'Travel date');
    await tester.ensureVisible(find.text('Find schedules'));
    await tester.tap(find.text('Find schedules'));
    await tester.pumpAndSettle();
    expect(searched, isTrue);
    await tester.ensureVisible(find.text('Choose departure'));
    await tester.tap(find.text('Choose departure'));
    await tester.pumpAndSettle();
    expect(find.text('Airport to Ubud'), findsAtLeastNWidgets(1));
    await tester.ensureVisible(find.byTooltip('Increase passengers'));
    await tester.tap(find.byTooltip('Increase passengers'));
    await tester.pump();
    expect(find.widgetWithText(BookingQuantity, '2'), findsOneWidget);
    expect(find.text('Rp 200.000'), findsAtLeastNWidgets(1));
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'airport form validates off-screen fields and shows return fields',
    (tester) async {
      await showPage(tester, const BookingPage(), width: 320, scale: 1.5);
      expect(find.text('What do you need?'), findsOneWidget);
      await tester.tap(find.text('Airport transfer'));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('findRideButton')));
      await tester.pumpAndSettle();
      expect(find.text('Choose a drop-off from the list'), findsOneWidget);
      expect(find.text('Choose your departure date.'), findsOneWidget);
      await tester.ensureVisible(find.text('Add a return trip'));
      await tester.tap(find.text('Add a return trip'));
      await tester.pumpAndSettle();
      expect(find.widgetWithText(TextFormField, 'Return date'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  final draft = BookingDraft(
    service: 'Airport transfer',
    pickupAddress: 'Ngurah Rai International Airport',
    pickupLatitude: -8.7,
    pickupLongitude: 115.1,
    dropoffAddress: 'A hotel in central Ubud, Bali',
    dropoffLatitude: -8.5,
    dropoffLongitude: 115.2,
    date: DateTime(2027, 1, 1),
    time: '10:00',
    passengers: 2,
    isRoundTrip: false,
  );
  const vehicle = VehicleCategory(
    id: 1,
    title: 'Comfortable family vehicle with extra luggage space',
    examples: 'Toyota Avanza or similar',
    passengerCapacity: 4,
    luggageCapacity: 3,
    basePrice: 250000,
    pricePerKm: 5000,
  );

  testWidgets(
    'vehicle selection and checkout fit a narrow viewport with large text',
    (tester) async {
      await showPage(
        tester,
        VehiclePage(draft: draft, vehicles: const [vehicle]),
        width: 320,
        scale: 1.5,
      );
      expect(tester.takeException(), isNull);
      await tester.tap(find.byKey(const Key('continueToCheckoutButton')));
      await tester.pumpAndSettle();
      await tester.pump(const Duration(seconds: 16));
      await tester.pumpAndSettle();
      expect(find.byType(CheckoutPage), findsOneWidget);
      expect(find.text('Trip & price details'), findsOneWidget);
      expect(find.text('Rp 250.000'), findsAtLeastNWidgets(1));
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('empty catalogs and failed requests offer useful feedback', (
    tester,
  ) async {
    var failed = true;
    final client = ApiClient(
      httpClient: MockClient(
        (_) async =>
            failed ? http.Response('{}', 503) : response({'items': []}),
      ),
    );
    addTearDown(client.close);
    await showPage(
      tester,
      ServiceBookingPage(service: 'Activities', client: client),
    );
    expect(find.text('Retry'), findsOneWidget);
    failed = false;
    await tester.tap(find.text('Retry'));
    await tester.pumpAndSettle();
    expect(find.text('More journeys coming soon'), findsOneWidget);
    expect(find.text('Explore other services'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  testWidgets(
    'optional account fields have spacing and validate before submit',
    (tester) async {
      final auth = AuthController();
      final password = TextEditingController();
      final confirmation = TextEditingController();
      final form = GlobalKey<FormState>();
      addTearDown(auth.dispose);
      addTearDown(password.dispose);
      addTearDown(confirmation.dispose);
      var createAccount = false;
      await showPage(
        tester,
        Scaffold(
          body: Form(
            key: form,
            child: BookingBody(
              children: [
                BookingSection(
                  title: 'Save your details',
                  children: [
                    CheckoutAccount(
                      auth: auth,
                      password: password,
                      confirmation: confirmation,
                      enabled: true,
                      onChanged: (value) => createAccount = value,
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
        width: 320,
        scale: 1.5,
      );
      await tester.tap(find.byType(CheckboxListTile));
      await tester.pumpAndSettle();
      expect(createAccount, isTrue);
      final passwordField = find.widgetWithText(TextFormField, 'Password');
      final confirmationField = find.widgetWithText(
        TextFormField,
        'Confirm password',
      );
      expect(
        tester.getRect(confirmationField).top -
            tester.getRect(passwordField).bottom,
        greaterThanOrEqualTo(16),
      );
      expect(form.currentState!.validate(), isFalse);
      await tester.pump();
      expect(find.text('Use at least 8 characters.'), findsAtLeastNWidgets(1));
      await tester.enterText(passwordField, 'safe-password');
      await tester.enterText(confirmationField, 'different-password');
      expect(form.currentState!.validate(), isFalse);
      await tester.pump();
      expect(find.text('Passwords do not match.'), findsOneWidget);
      await tester.enterText(confirmationField, 'safe-password');
      expect(form.currentState!.validate(), isTrue);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'location search ignores stale results and explains empty or failed searches',
    (tester) async {
      final oldResponse = Completer<http.Response>();
      final controller = TextEditingController();
      LocationSuggestion? selection;
      final client = ApiClient(
        httpClient: MockClient((request) async {
          final query = request.url.queryParameters['q'];
          if (query == 'old') return oldResponse.future;
          if (query == 'missing') return response({'suggestions': []});
          if (query == 'offline') return http.Response('{}', 503);
          return response({
            'suggestions': [
              {
                'name': 'Ubud hotel',
                'address': 'Ubud, Bali',
                'lat': -8.5,
                'lng': 115.2,
              },
            ],
          });
        }),
      );
      addTearDown(controller.dispose);
      addTearDown(client.close);
      await showPage(
        tester,
        Scaffold(
          body: BookingBody(
            children: [
              BookingSection(
                title: 'Your route',
                children: [
                  LocationField(
                    api: CustomerApiService(client: client),
                    label: 'Destination',
                    icon: Icons.location_on_outlined,
                    controller: controller,
                    onSelected: (value) => selection = value,
                  ),
                ],
              ),
            ],
          ),
        ),
      );
      final field = find.byType(TextFormField);
      await tester.enterText(field, 'old');
      await tester.pump(const Duration(milliseconds: 400));
      await tester.enterText(field, 'Ubud');
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      oldResponse.complete(
        response({
          'suggestions': [
            {'name': 'Old location', 'lat': 0, 'lng': 0},
          ],
        }),
      );
      await tester.pumpAndSettle();
      expect(find.text('Old location'), findsNothing);
      await tester.tap(find.text('Ubud hotel'));
      await tester.pumpAndSettle();
      expect(selection?.name, 'Ubud hotel');
      await tester.enterText(field, 'missing');
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      expect(selection, isNull);
      expect(
        find.text('No locations found. Try a nearby landmark.'),
        findsOneWidget,
      );
      await tester.enterText(field, 'offline');
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      expect(
        find.text('Search unavailable. Check your connection and try again.'),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets('booking confirmation scrolls and distinguishes paid status', (
    tester,
  ) async {
    final booking = Booking.fromJson({
      'booking_code': 'SIW-2027-LONG-REFERENCE',
      'status': 'confirmed',
      'payment_status': 'paid',
      'pickup_address': 'Ngurah Rai International Airport, Bali',
      'dropoff_address': 'A hotel in central Ubud, Bali',
      'date': '2027-01-01',
      'time': '10:00',
      'passengers': 4,
      'price': 250000,
    });
    await showPage(
      tester,
      SuccessPage(booking: booking, email: 'guest@example.com'),
      width: 320,
      scale: 1.5,
    );
    expect(find.text('Payment received!'), findsOneWidget);
    expect(find.text('SIW-2027-LONG-REFERENCE'), findsOneWidget);
    await tester.ensureVisible(find.text('Contact support'));
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'desktop booking content stays readable instead of stretching across the screen',
    (tester) async {
      await showPage(
        tester,
        const BookingPage(initialService: 'Airport transfer'),
        width: 1440,
      );
      final pickup = find.widgetWithText(TextFormField, 'Pick-up location');
      expect(tester.getSize(pickup).width, lessThanOrEqualTo(600));
      expect(tester.getRect(pickup).center.dx, 720);
      final dropoff = find.widgetWithText(TextFormField, 'Drop-off location');
      expect(tester.getRect(dropoff).top - tester.getRect(pickup).bottom, 16);
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'airport essentials fit on a phone without service chips or extra cards',
    (tester) async {
      await showPage(
        tester,
        const BookingPage(initialService: 'Airport transfer'),
        width: 390,
      );
      expect(find.byType(ChoiceChip), findsNothing);
      expect(find.byType(BookingSection), findsNothing);
      expect(
        find.widgetWithText(TextFormField, 'Drop-off location').hitTestable(),
        findsOneWidget,
      );
      expect(
        find.widgetWithText(TextFormField, 'Date').hitTestable(),
        findsOneWidget,
      );
      expect(
        find.widgetWithText(TextFormField, 'Time').hitTestable(),
        findsOneWidget,
      );
      expect(
        find.byTooltip('Increase passengers').hitTestable(),
        findsOneWidget,
      );
      expect(
        find.byKey(const Key('findRideButton')).hitTestable(),
        findsOneWidget,
      );
      expect(find.widgetWithText(TextFormField, 'Return date'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'activity details hide optional fields and long package text until opened',
    (tester) async {
      final client = ApiClient(
        httpClient: MockClient(
          (_) async => response({
            'items': [item],
          }),
        ),
      );
      addTearDown(client.close);
      await showPage(
        tester,
        ServiceBookingPage(service: 'Activities', client: client),
        width: 390,
      );
      expect(find.text('Search services'), findsNothing);
      await tester.tap(find.text('Bali day out'));
      await tester.pumpAndSettle();
      expect(find.byType(TextFormField), findsNWidgets(4));
      expect(find.text(item['description'] as String), findsNothing);
      expect(
        find.widgetWithText(TextFormField, 'Notes (optional)'),
        findsNothing,
      );
      await tester.ensureVisible(find.text('Add a note or special request'));
      await tester.tap(find.text('Add a note or special request'));
      await tester.pumpAndSettle();
      expect(
        find.widgetWithText(TextFormField, 'Notes (optional)'),
        findsOneWidget,
      );
      expect(
        find.widgetWithText(TextFormField, 'Voucher code (optional)'),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'mouse can select both location suggestions without losing them on pointer down',
    (tester) async {
      final pickup = TextEditingController();
      final dropoff = TextEditingController();
      final selections = <String, LocationSuggestion?>{};
      final client = ApiClient(
        httpClient: MockClient(
          (_) async => response({
            'suggestions': [
              {
                'name': 'Ubud hotel',
                'address': 'Ubud, Bali',
                'lat': -8.5,
                'lng': 115.2,
              },
            ],
          }),
        ),
      );
      addTearDown(pickup.dispose);
      addTearDown(dropoff.dispose);
      addTearDown(client.close);
      await showPage(
        tester,
        Scaffold(
          body: BookingBody(
            children: [
              for (final (label, controller) in [
                ('Pick-up location', pickup),
                ('Drop-off location', dropoff),
              ])
                LocationField(
                  api: CustomerApiService(client: client),
                  label: label,
                  icon: Icons.location_on_outlined,
                  controller: controller,
                  onSelected: (value) => selections[label] = value,
                ),
              OutlinedButton(onPressed: () {}, child: const Text('Outside')),
            ],
          ),
        ),
        width: 640,
      );
      for (final (label, controller) in [
        ('Pick-up location', pickup),
        ('Drop-off location', dropoff),
      ]) {
        await tester.enterText(
          find.widgetWithText(TextFormField, label),
          'Ubud',
        );
        await tester.pump(const Duration(milliseconds: 400));
        await tester.pumpAndSettle();
        final suggestion = find.widgetWithText(ListTile, 'Ubud hotel');
        final click = await tester.startGesture(
          tester.getCenter(suggestion),
          kind: PointerDeviceKind.mouse,
        );
        await tester.pump();
        expect(suggestion, findsOneWidget);
        await click.up();
        await tester.pumpAndSettle();
        expect(controller.text, 'Ubud hotel');
        expect(selections[label]?.latitude, -8.5);
        expect(selections[label]?.longitude, 115.2);
        expect(suggestion, findsNothing);
      }
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Drop-off location'),
        'Ubud again',
      );
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      expect(selections['Drop-off location'], isNull);
      final outside = await tester.startGesture(
        tester.getCenter(find.text('Outside')),
        kind: PointerDeviceKind.mouse,
      );
      await outside.up();
      await tester.pumpAndSettle();
      expect(find.widgetWithText(ListTile, 'Ubud hotel'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );
}
