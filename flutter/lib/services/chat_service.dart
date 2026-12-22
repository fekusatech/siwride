import 'dart:convert';
import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'api_client.dart';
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
      await remember(null);
      await _storage.write(key: '${_key}_visitor', value: _visitor);
    }
    return _storage.read(key: '${_key}_conversation');
  }

  Future<void> remember(String? id) => id == null
      ? _storage.delete(key: '${_key}_conversation')
      : _storage.write(key: '${_key}_conversation', value: id);

  Future<Map<String, dynamic>> config() => _get('/config');

  Future<Map<String, dynamic>> poll(String id, int after) =>
      _get('/conversations/$id', query: {'after': '$after'});

  Future<Map<String, dynamic>> send(String? id, String body, String locale) =>
      post('/messages', {
        'conversation_id': ?id,
        'body': body,
        'page': 'app/chat',
        'locale_hint': locale,
      });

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
