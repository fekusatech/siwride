import 'dart:async';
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
      final reply = Completer<void>();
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
                'ai_enabled': true,
                'admin_online': true,
                'quick_questions': {
                  'en': ['Price?'],
                  'id': ['Harga?'],
                },
              }),
              200,
            );
          }
          if (request.method == 'POST') {
            expect(jsonDecode(request.body)['body'], 'Price?');
            await reply.future;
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
      expect(find.text('SIWRIDE team online'), findsOneWidget);
      expect(find.byType(SiwiAvatar), findsOneWidget);
      expect(find.text('Where are you headed in Bali?'), findsOneWidget);
      expect(find.byIcon(Icons.north_east), findsOneWidget);
      await tester.tap(find.text('Price?'));
      await tester.pump();
      final dots = find.descendant(
        of: find.bySemanticsLabel('Siwi is typing'),
        matching: find.byIcon(Icons.circle),
      );
      expect(dots, findsNWidgets(3));
      expect(find.byType(LinearProgressIndicator), findsNothing);
      await tester.pump(const Duration(milliseconds: 240));
      expect(
        tester.getCenter(dots.first).dy,
        lessThan(tester.getCenter(dots.last).dy),
      );
      reply.complete();
      await tester.pumpAndSettle();
      expect(dots, findsNothing);
      expect(find.text('SIWRIDE team online'), findsOneWidget);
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

  testWidgets(
    'presence polling slows after return to AI and pauses in background',
    (tester) async {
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
      expect(find.text('SIWRIDE team offline'), findsOneWidget);
      expect(
        tester.getCenter(find.text('SIWRIDE team offline')).dy,
        greaterThan(tester.getBottomLeft(find.byType(TextField)).dy),
      );
      await tester.tap(find.text('Talk to our team'));
      await tester.pumpAndSettle();
      expect(calls.any((path) => path.endsWith('/handover')), isTrue);
      expect(find.text('Waiting for the SIWRIDE team'), findsOneWidget);
      await tester.pump(const Duration(seconds: 3));
      await tester.pumpAndSettle();
      expect(find.text('Connected with Ayu'), findsOneWidget);
      expect(find.text('SIWRIDE team online'), findsOneWidget);
      await tester.pump(const Duration(seconds: 3));
      await tester.pumpAndSettle();
      expect(find.text('SIWRIDE team offline'), findsOneWidget);
      expect(find.text('Talk to our team'), findsOneWidget);
      expect(polls, 2);
      await tester.pump(const Duration(seconds: 6));
      expect(polls, 2);
      await tester.pump(const Duration(seconds: 6));
      await tester.pumpAndSettle();
      expect(polls, 3);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      await tester.pump(const Duration(seconds: 15));
      expect(polls, 3);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(polls, 4);
    },
  );

  test(
    'timeout survives restart and retries once under the same visitor and key',
    () async {
      FlutterSecureStorage.setMockInitialValues({});
      final requests = <http.Request>[];
      final client = ApiClient(
        httpClient: MockClient((request) async {
          requests.add(request);
          if (requests.length == 1) throw TimeoutException('offline');
          return http.Response(
            '{"conversation":{"id":"abc"},"messages":[]}',
            200,
          );
        }),
      );
      final first = ChatService(client: client, account: 'guest');
      await first.restore();
      await expectLater(
        first.send(null, 'Halo', 'id'),
        throwsA(isA<TimeoutException>()),
      );
      final account = ChatService(client: client, account: '1');
      expect(await account.restore(), isNull);
      expect(account.pendingBody, isNull);
      final reopened = ChatService(client: client, account: 'guest');
      expect(await reopened.restore(), isNull);
      expect(reopened.pendingBody, 'Halo');
      await reopened.send(null, 'Halo', 'en');
      expect(requests.first.headers['Idempotency-Key'], isNotEmpty);
      expect(requests.last.headers, requests.first.headers);
      expect(requests.last.body, requests.first.body);
      expect(await reopened.restore(), 'abc');
      expect(reopened.pendingBody, isNull);
      await reopened.send('abc', 'Halo', 'id');
      expect(
        requests.last.headers['Idempotency-Key'],
        isNot(requests.first.headers['Idempotency-Key']),
      );
    },
  );

  testWidgets('Indonesian quick questions open native booking', (tester) async {
    tester.binding.platformDispatcher.localeTestValue = const Locale('id');
    addTearDown(tester.binding.platformDispatcher.clearLocaleTestValue);
    FlutterSecureStorage.setMockInitialValues({});
    final client = ApiClient(
      httpClient: MockClient((request) async {
        if (request.url.path.endsWith('/config')) {
          expect(request.url.queryParameters['locale'], 'id');
          return http.Response(
            '{"enabled":true,"quick_questions":{"id":["Harga?"]}}',
            200,
          );
        }
        if (request.url.path.endsWith('/link-click')) {
          return http.Response('{}', 200);
        }
        expect(jsonDecode(request.body)['locale_hint'], 'id');
        return http.Response(
          jsonEncode({
            'conversation': {'id': 'abc', 'status': 'ai'},
            'messages': [
              {
                'id': 2,
                'role': 'ai',
                'body': 'Siap',
                'links': [
                  {
                    'url':
                        'https://siwride.com/booking/airport-transfer?pickup=Airport&dropoff=Kuta&pickup_lat=-8&pickup_lng=115&dropoff_lat=-8.5&dropoff_lng=115.2&passengers=18&c=abc&chat_signature=test',
                    'label': 'Pesan perjalanan ini',
                  },
                ],
              },
            ],
          }),
          200,
        );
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
    await tester.tap(find.text('Harga?'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pesan perjalanan ini'));
    await tester.pumpAndSettle();
    expect(
      tester
          .widget<BookingPage>(find.byType(BookingPage))
          .prefill!
          .queryParameters['c'],
      'abc',
    );
    expect(find.text('Kuta'), findsOneWidget);
    expect(find.text('18'), findsOneWidget);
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

  testWidgets('searches history and reads a closed web conversation', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    final client = ApiClient(
      httpClient: MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/config')) {
          return http.Response('{"enabled":true}', 200);
        }
        if (path.endsWith('/conversations')) {
          final search = request.url.queryParameters['q'];
          return http.Response(
            jsonEncode({
              'more': false,
              'items': [
                if (search == 'Sanur')
                  {
                    'id': 'old',
                    'title': 'Sanur Beach',
                    'channel': 'web',
                    'group': 'older',
                    'date': '2026-01-01',
                    'closed': true,
                  },
              ],
            }),
            200,
          );
        }
        expect(path, endsWith('/conversations/old'));
        return http.Response(
          '{"conversation":{"id":"old","status":"closed","read_only":true},"messages":[{"id":1,"role":"visitor","body":"My old message"}]}',
          200,
        );
      }),
    );
    await tester.pumpWidget(
      MaterialApp(
        home: ChatPage(
          auth: AuthController(),
          service: ChatService(client: client, account: '1'),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpAndSettle();
    expect(find.byTooltip('Close chat'), findsOneWidget);
    expect(
      tester.getTopLeft(find.text('New chat')).dy,
      greaterThan(tester.getBottomLeft(find.text('Siwi')).dy),
    );
    await tester.tap(find.text('History'));
    await tester.pumpAndSettle();
    expect(find.text('No conversations found.'), findsOneWidget);
    await tester.enterText(find.byType(TextField).last, 'Sanur');
    await tester.tap(find.byTooltip('Search'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sanur Beach'));
    await tester.pumpAndSettle();
    expect(find.text('My old message'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    await tester.tap(find.text('New chat'));
    await tester.pumpAndSettle();
    expect(find.byType(TextField), findsOneWidget);
  });
}
