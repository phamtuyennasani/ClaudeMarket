// Mã hóa dữ liệu lưu trên máy (`EncryptedLocalStore`): bản xuống máy không đọc được, đọc lại
// đúng nguyên văn, bản lưu đời trước được mã hóa lại, và các trường hợp mất khóa, kho bảo mật lỗi.
import 'dart:convert';

import 'package:app_sap/api/token_store.dart';
import 'package:app_sap/data/offline/encrypted_store.dart';
import 'package:app_sap/data/offline/local_store.dart';
import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/data/session.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_api.dart';

const _key = 'offline.outbox.v1';
const _clear = '[{"customer_name":"Quán cơm Út Mười","amount":1000000}]';

/// Lần thu 1.000.000đ của Quán cơm Út Mười của Trần Thị Mai (mã 2), lưu lúc mất mạng.
OutboxOp _collection() => OutboxOp(
  id: newOutboxId(),
  kind: OutboxKind.collection,
  userId: 2,
  stallId: 1,
  createdAt: DateTime(2026, 12, 8, 14),
  path: '/customers/1/collections',
  body: const {'amount': 1000000, 'payment_method': 'cash'},
  info: const {'customer_name': 'Quán cơm Út Mười', 'amount': 1000000},
  debtDelta: const {1: -1000000},
);

void main() {
  late MemoryLocalStore disk;
  late MemoryDataKeyStore keys;
  late EncryptedLocalStore store;

  setUp(() {
    disk = MemoryLocalStore();
    keys = MemoryDataKeyStore();
    store = EncryptedLocalStore(disk, keys);
  });

  group('ghi và đọc', () {
    test('bản xuống máy đã mã hóa, đọc lại đúng nguyên văn', () async {
      await store.write(_key, _clear);

      final saved = disk.data[_key]!;
      expect(saved, startsWith(EncryptedLocalStore.prefix));
      expect(saved, isNot(contains('Út Mười')));
      expect(saved, isNot(contains('1000000')));
      expect(base64.decode(keys.value!), hasLength(32));
      expect(await store.read(_key), _clear);
    });

    test('máy khác mở cùng kho và cùng khóa thì đọc được', () async {
      await store.write(_key, _clear);
      expect(await EncryptedLocalStore(disk, keys).read(_key), _clear);
    });

    test('ghi hai lần cùng nội dung ra hai bản mã khác nhau', () async {
      await store.write(_key, _clear);
      final first = disk.data[_key];
      await store.write(_key, _clear);
      expect(disk.data[_key], isNot(first));
      expect(await store.read(_key), _clear);
    });

    test('ghi null là xóa, khóa chưa có thì đọc ra null', () async {
      await store.write(_key, _clear);
      await store.write(_key, null);
      expect(disk.data, isEmpty);
      expect(await store.read(_key), isNull);
    });

    test('hai lần ghi đầu tiên cùng lúc dùng chung một khóa mã hóa', () async {
      await Future.wait([
        store.write('offline.outbox.v1', 'a'),
        store.write('offline.snapshot.v1', 'b'),
      ]);
      final reopened = EncryptedLocalStore(disk, keys);
      expect(await reopened.read('offline.outbox.v1'), 'a');
      expect(await reopened.read('offline.snapshot.v1'), 'b');
    });
  });

  group('bản lưu của app đời trước (chưa mã hóa)', () {
    test('đọc được như cũ và được mã hóa lại ngay', () async {
      disk.data[_key] = _clear;

      expect(await store.read(_key), _clear);
      expect(disk.data[_key], startsWith(EncryptedLocalStore.prefix));
      expect(await store.read(_key), _clear);
    });

    test('kho bảo mật lỗi: vẫn đọc được, bản trên máy giữ nguyên', () async {
      disk.data[_key] = _clear;
      keys.failWrites = true;

      expect(await store.read(_key), _clear);
      expect(disk.data[_key], _clear);
    });

    test('lần ghi mới hơn không bị bản cũ đè lên', () async {
      disk.data[_key] = _clear;

      final reading = store.read(_key);
      final writing = store.write(_key, '[]');
      expect(await reading, _clear);
      await writing;

      expect(await store.read(_key), '[]');
    });
  });

  group('không giải mã được', () {
    test('bản mã bị sửa: trả nguyên văn bản mã, không phải JSON', () async {
      await store.write(_key, _clear);
      final saved = disk.data[_key]!;
      // Đổi một ký tự giữa bản mã (sau phần số dùng một lần).
      final at = EncryptedLocalStore.prefix.length + 24;
      final tampered = saved.replaceRange(
        at,
        at + 1,
        saved[at] == 'A' ? 'B' : 'A',
      );
      disk.data[_key] = tampered;

      expect(await store.read(_key), tampered);
    });

    test('bản mã của khóa này đặt sang khóa khác thì không đọc được', () async {
      await store.write(_key, _clear);
      disk.data['offline.snapshot.v1'] = disk.data[_key]!;

      expect(await store.read('offline.snapshot.v1'), disk.data[_key]);
    });

    test(
      'máy mất khóa: trả nguyên văn; chép bản đó sang khóa khác thì giữ nguyên văn',
      () async {
        await store.write(_key, _clear);
        final lost = disk.data[_key]!;
        keys.value = null;
        final reopened = EncryptedLocalStore(disk, keys);

        expect(await reopened.read(_key), lost);

        await reopened.write('offline.outbox.corrupt.1', lost);
        await reopened.write(_key, '[]');
        expect(disk.data['offline.outbox.corrupt.1'], lost);
        expect(keys.value, isNotNull);
        expect(await reopened.read(_key), '[]');
      },
    );

    test(
      'kho bảo mật lỗi lúc đọc: báo lỗi, kho đọc lại được thì đọc được',
      () async {
        await store.write(_key, _clear);
        final reopened = EncryptedLocalStore(disk, keys);
        keys.failReads = true;

        await expectLater(reopened.read(_key), throwsStateError);

        keys.failReads = false;
        expect(await reopened.read(_key), _clear);
      },
    );

    test('kho bảo mật không cất được khóa: không ghi gì xuống máy', () async {
      keys.failWrites = true;
      await expectLater(store.write(_key, _clear), throwsStateError);
      expect(disk.data, isEmpty);

      keys
        ..failWrites = false
        ..dropWrites = true;
      await expectLater(store.write(_key, _clear), throwsStateError);
      expect(disk.data, isEmpty);

      keys.dropWrites = false;
      await store.write(_key, _clear);
      expect(await store.read(_key), _clear);
    });
  });

  group('hàng chờ gửi trên kho mã hóa', () {
    ProviderContainer open() {
      final c = ProviderContainer(
        overrides: [
          tokenStoreProvider.overrideWithValue(MemoryTokenStore()),
          biometricsProvider.overrideWithValue(FakeBiometrics()),
          dataKeyStoreProvider.overrideWithValue(keys),
          localStoreProvider.overrideWithValue(EncryptedLocalStore(disk, keys)),
        ],
      );
      addTearDown(c.dispose);
      c.read(sessionProvider.notifier).signInForTest(FakeApi.fixture('GET/me'));
      return c;
    }

    setUp(FakeApi.install);
    tearDown(FakeApi.dispose);

    test('giao dịch xuống máy đã mã hóa, mở app lại vẫn còn', () async {
      final op = _collection();
      final first = open();
      await first.read(outboxProvider.notifier).ready;
      await first.read(outboxProvider.notifier).add(op);

      final saved = disk.data[OutboxNotifier.storeKey]!;
      expect(saved, startsWith(EncryptedLocalStore.prefix));
      expect(saved, isNot(contains('customers')));

      final second = open();
      await second.read(outboxProvider.notifier).ready;
      expect(second.read(outboxProvider).single.id, op.id);
    });

    test('hàng chờ của app đời trước được đọc và mã hóa lại', () async {
      final op = _collection();
      disk.data[OutboxNotifier.storeKey] = jsonEncode([op.toJson()]);

      final c = open();
      await c.read(outboxProvider.notifier).ready;

      expect(c.read(outboxProvider).single.id, op.id);
      expect(
        disk.data[OutboxNotifier.storeKey],
        startsWith(EncryptedLocalStore.prefix),
      );
    });

    test(
      'máy mất khóa: bản cũ được chép giữ lại, giao dịch mới vẫn lưu được',
      () async {
        final first = open();
        await first.read(outboxProvider.notifier).ready;
        await first.read(outboxProvider.notifier).add(_collection());
        final lost = disk.data[OutboxNotifier.storeKey]!;
        keys.value = null;

        final c = open();
        final outbox = c.read(outboxProvider.notifier);
        await outbox.ready;
        expect(c.read(outboxProvider), isEmpty);

        final next = _collection();
        await outbox.add(next);
        final copies = disk.data.entries.where(
          (e) => e.key.startsWith(OutboxNotifier.corruptKeyPrefix),
        );
        expect(copies.single.value, lost);
        expect(c.read(outboxProvider).single.id, next.id);
      },
    );

    test(
      'kho bảo mật lỗi lúc mở app: không ghi đè, kho đọc lại được thì còn đủ',
      () async {
        final old = _collection();
        final first = open();
        await first.read(outboxProvider.notifier).ready;
        await first.read(outboxProvider.notifier).add(old);
        final before = disk.data[OutboxNotifier.storeKey];
        keys.failReads = true;

        final c = open();
        final outbox = c.read(outboxProvider.notifier);
        await outbox.ready;
        expect(c.read(outboxProvider), isEmpty);

        final next = _collection();
        await expectLater(outbox.add(next), throwsStateError);
        expect(disk.data[OutboxNotifier.storeKey], before);

        keys.failReads = false;
        await outbox.add(next);
        expect(
          [for (final o in c.read(outboxProvider)) o.id],
          [old.id, next.id],
        );
      },
    );
  });
}
