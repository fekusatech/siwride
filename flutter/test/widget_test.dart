import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:siwride_customer/main.dart';
import 'package:siwride_customer/pages/chat_page.dart';
import 'package:siwride_customer/pages/service_booking_page.dart';
import 'package:siwride_customer/services/api_client.dart';
import 'package:siwride_customer/widgets/common.dart';

void main() {
  testWidgets('customer can open the booking form with a preset pick-up', (
    tester,
  ) async {
    await tester.pumpWidget(const SiwrideApp());
    // The splash screen shows an indeterminate CircularProgressIndicator,
    // which never lets pumpAndSettle() settle — pump past it manually
    // instead (its own init work is bounded to a few seconds at most).
    for (var i = 0; i < 10; i++) {
      await tester.pump(const Duration(seconds: 1));
    }

    expect(find.text('Your Bali ride,\nready when you are.'), findsOneWidget);
    expect(find.text('Airport transfer'), findsOneWidget);
    final launcher = tester.widget<FloatingActionButton>(
      find.byType(FloatingActionButton),
    );
    expect(launcher.child, isA<SiwiAvatar>());
    expect(launcher.tooltip, 'Open chat with Siwi');

    await tester.tap(find.byKey(const Key('bookRideButton')));
    await tester.pumpAndSettle();

    expect(find.text('Where are you going?'), findsOneWidget);
    expect(find.text('Ngurah Rai International Airport (DPS)'), findsOneWidget);
  });

  testWidgets('bottom navigation opens the booking tracker', (tester) async {
    await tester.pumpWidget(const SiwrideApp());
    // The splash screen shows an indeterminate CircularProgressIndicator,
    // which never lets pumpAndSettle() settle — pump past it manually
    // instead (its own init work is bounded to a few seconds at most).
    for (var i = 0; i < 10; i++) {
      await tester.pump(const Duration(seconds: 1));
    }

    await tester.tap(find.text('Trips'));
    await tester.pumpAndSettle();

    expect(find.text('Track a booking'), findsOneWidget);
    expect(find.byKey(const Key('bookingCodeField')), findsOneWidget);
    expect(find.byKey(const Key('trackingEmailField')), findsOneWidget);
  });

  testWidgets('customer opens a native activity booking form', (tester) async {
    final api = ApiClient(
      httpClient: MockClient((request) async {
        expect(request.url.path, endsWith('/customer/services/activities'));
        return http.Response(
          jsonEncode({
            'data': {
              'items': [
                {
                  'slug': 'snorkeling',
                  'title': 'Snorkeling',
                  'price_per_pax': '150000.00',
                  'min_pax': 2,
                  'max_pax': 8,
                },
              ],
            },
          }),
          200,
        );
      }),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: ServiceBookingPage(service: 'Activities', client: api),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Snorkeling'));
    await tester.pumpAndSettle();

    expect(find.widgetWithText(BookingQuantity, '2'), findsOneWidget);
    expect(find.widgetWithText(TextFormField, 'Email'), findsOneWidget);
  });
  testWidgets(
    'Book opens a service chooser without a second bottom navigation',
    (tester) async {
      await tester.pumpWidget(const SiwrideApp());
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(seconds: 1));
      }
      await tester.tap(find.text('Book'));
      await tester.pumpAndSettle();
      expect(find.text('What do you need?'), findsOneWidget);
      expect(find.byType(NavigationBar), findsNothing);
      expect(find.byType(TextFormField), findsNothing);
      await tester.tap(find.text('Airport transfer'));
      await tester.pumpAndSettle();
      expect(find.text('Where are you going?'), findsOneWidget);
      expect(find.byKey(const Key('findRideButton')), findsOneWidget);
      expect(find.byType(NavigationBar), findsNothing);
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(find.text('What do you need?'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
