import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:siwride_customer/pages/chat_page.dart';
import 'package:siwride_customer/pages/booking_page.dart';
import 'package:siwride_customer/services/api_client.dart';
import 'package:siwride_customer/services/auth_controller.dart';
import 'package:siwride_customer/services/chat_service.dart';

void main() {
  testWidgets(
    'guest chat sends secure visitor token and restores conversation',
    (tester) async {
      FlutterSecureStorage.setMockInitialValues({});
      String? visitor;
      final requests = <String>[];
      final client = ApiClient(
        httpClient: MockClient((request) async {
          requests.add(request.url.path);
          visitor ??= request.headers['X-Chat-Visitor'];
          expect(request.headers['X-Chat-Visitor'], visitor);
          expect(visitor, matches(RegExp(r'^[A-Za-z0-9_-]{43}$')));
          final path = request.url.path;
          if (path.endsWith('/config')) {
            return http.Response(
              jsonEncode({
                'enabled': true,
                'welcome': 'Welcome',
                'admin_online': true,
                'quick_questions': ['Price?'],
              }),
              200,
            );
          }
          if (request.method == 'POST') {
            expect(jsonDecode(request.body)['body'], 'Price?');
          }
          return http.Response(
            jsonEncode({
              'conversation': {'id': 'chat-1', 'status': 'ai'},
              'messages': [
                {
                  'id': 1,
                  'role': 'ai',
                  'body': '<script>safe text</script>',
                  'can_rate': true,
                  'links': [
                    {'url': 'https://evil.test', 'label': 'Unsafe'},
                  ],
                },
              ],
            }),
            200,
          );
        }),
      );
      Widget page() => MaterialApp(
        home: ChatPage(
          auth: AuthController(),
          service: ChatService(client: client, account: 'guest'),
        ),
      );
      await tester.pumpWidget(page());
      await tester.pumpAndSettle();
      expect(find.text('Team online'), findsOneWidget);
      await tester.tap(find.text('Price?'));
      await tester.pumpAndSettle();
      expect(find.text('Team online'), findsOneWidget);
      expect(find.text('<script>safe text</script>'), findsOneWidget);
      expect(find.text('Unsafe'), findsNothing);
      expect(find.text('https://evil.test'), findsOneWidget);
      await tester.pumpWidget(const SizedBox());
      await tester.pumpAndSettle();
      await tester.pumpWidget(page());
      await tester.pumpAndSettle();
      expect(requests.last, endsWith('/conversations/chat-1'));
      expect(find.text('<script>safe text</script>'), findsOneWidget);
    },
  );

  testWidgets('presence updates on handover and stops after return to AI', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    final calls = <String>[];
    var polls = 0;
    final client = ApiClient(
      httpClient: MockClient((request) async {
        final path = request.url.path;
        calls.add(path);
        Map<String, dynamic> payload;
        if (path.endsWith('/config')) {
          payload = {
            'enabled': true,
            'admin_online': false,
            'welcome': 'Hello',
          };
        } else {
          final status = path.endsWith('/handover')
              ? 'waiting_human'
              : request.method == 'POST'
              ? 'ai'
              : ++polls == 1
              ? 'human'
              : 'ai';
          payload = {
            'conversation': {
              'id': 'conversation-1',
              'status': status,
              'admin_online': status == 'human',
              if (status == 'human') 'assigned_admin_name': 'Ayu',
            },
            'messages': [],
          };
        }
        return http.Response(jsonEncode(payload), 200);
      }),
    );
    await tester.pumpWidget(
      MaterialApp(
        home: ChatPage(
          auth: AuthController(),
          service: ChatService(client: client, account: 'guest'),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Team offline'), findsOneWidget);
    await tester.tap(find.text('Talk to our team'));
    await tester.pumpAndSettle();
    expect(calls.any((path) => path.endsWith('/handover')), isTrue);
    expect(find.text('Waiting for Siwride team'), findsOneWidget);
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();
    expect(find.text('Connected with Ayu'), findsOneWidget);
    expect(find.text('Team online'), findsOneWidget);
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();
    expect(find.text('Team offline'), findsOneWidget);
    expect(find.text('Talk to our team'), findsOneWidget);
    expect(polls, 2);
    await tester.pump(const Duration(seconds: 6));
    expect(polls, 2);
  });

  test('native booking link requires mapped coordinates', () {
    expect(
      BookingPage.canPrefill(
        Uri.parse(
          'https://siwride.com/booking/airport-transfer?pickup=A&dropoff=B&pickup_lat=-8&pickup_lng=115&dropoff_lat=-8.5&dropoff_lng=115.2',
        ),
      ),
      isTrue,
    );
    expect(
      BookingPage.canPrefill(
        Uri.parse(
          'https://siwride.com/booking/airport-transfer?pickup=A&dropoff=B',
        ),
      ),
      isFalse,
    );
  });
}
