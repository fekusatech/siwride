import 'dart:convert';
import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'api_client.dart';
import 'api_exception.dart';
import 'shared_api_client.dart';

class ChatService {
  ChatService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    required String account,
  }) : _client = client ?? sharedApiClient,
       _storage = storage ?? const FlutterSecureStorage(),
       _key = 'siwride_chat_$account';

  final ApiClient _client;
  final FlutterSecureStorage _storage;
  final String _key;
  late String _visitor;
  Map<String, dynamic>? _pending;
  String? get pendingBody => _pending?['body'] as String?;

  static const _prefix = '/customer/chat';

  Future<String?> restore() async {
    final stored = await _storage.read(key: '${_key}_visitor');
    if (stored != null && RegExp(r'^[A-Za-z0-9_-]{43}$').hasMatch(stored)) {
      _visitor = stored;
    } else {
      final random = Random.secure();
      _visitor = base64Url
          .encode(List.generate(32, (_) => random.nextInt(256)))
          .replaceAll('=', '');
      await discardPending();
      await remember(null);
      await _storage.write(key: '${_key}_visitor', value: _visitor);
    }
    final pending = await _storage.read(key: '${_key}_pending');
    _pending = pending == null
        ? null
        : jsonDecode(pending) as Map<String, dynamic>;
    return _storage.read(key: '${_key}_conversation');
  }

  Future<void> remember(String? id) => id == null
      ? _storage.delete(key: '${_key}_conversation')
      : _storage.write(key: '${_key}_conversation', value: id);

  Future<Map<String, dynamic>> config(String locale) =>
      _get('/config', query: {'locale': locale});

  Future<Map<String, dynamic>> history(String search, int page) =>
      _get('/conversations', query: {'q': search, 'page': '$page'});

  Future<Map<String, dynamic>> poll(String id, int after) =>
      _get('/conversations/$id', query: {'after': '$after'});

  Future<void> discardPending() async {
    await _storage.delete(key: '${_key}_pending');
    _pending = null;
  }

  Future<Map<String, dynamic>> send(
    String? id,
    String body,
    String locale,
  ) async {
    if (pendingBody != body) {
      _pending = {
        'key': ApiClient.newBookingKey(),
        'conversation_id': ?id,
        'new_conversation': id == null,
        'body': body,
        'page': 'app/chat',
        'locale_hint': locale,
      };
    }
    final payload = Map<String, dynamic>.of(_pending!);
    await _storage.write(key: '${_key}_pending', value: jsonEncode(payload));
    final key = payload.remove('key') as String;
    try {
      final response = await _client.postChat(
        '$_prefix/messages',
        payload,
        _visitor,
        requestKey: key,
      );
      final conversationId = response['conversation']['id'] as String;
      await remember(conversationId);
      await discardPending();
      return response;
    } on ApiException catch (error) {
      if (error.statusCode == 404 || error.statusCode == 422) {
        await discardPending();
      }
      rethrow;
    }
  }

  Future<Map<String, dynamic>> post(
    String path, [
    Map<String, dynamic> body = const {},
  ]) => _client.postChat('$_prefix$path', body, _visitor);

  Future<Map<String, dynamic>> _get(
    String path, {
    Map<String, String>? query,
  }) => _client.get(
    '$_prefix$path',
    query: query,
    headers: {'X-Chat-Visitor': _visitor},
  );
}
