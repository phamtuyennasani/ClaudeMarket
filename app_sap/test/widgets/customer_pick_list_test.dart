import 'dart:convert';

import 'package:app_sap/core/theme.dart';
import 'package:app_sap/widgets/filters.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Danh sách chọn khách trong bộ lọc (Đơn hàng, Báo cáo): khách sỉ tải theo trang,
/// cuộn gần tới cuối thì tự tải trang sau.

/// Một trang `GET /customers` có [count] khách tên "Khách" kèm số.
http.Response _customersPage(int page, {int lastPage = 2, int count = 30}) =>
    http.Response(
      jsonEncode({
        'data': [
          for (var i = 0; i < count; i++)
            {
              'id': page * 100 + i,
              'name': 'Khách ${page * 100 + i}',
              'initials': 'K',
              'phone': null,
            },
        ],
        'meta': {
          'current_page': page,
          'last_page': lastPage,
          'per_page': count,
          'total': count * lastPage,
        },
      }),
      200,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );

int _pageCalls(int page) => FakeApi.calls
    .where(
      (c) => RegExp('^GET /customers\\?.*[?&]page=$page(&|\$)').hasMatch(c),
    )
    .length;

Future<void> _pump(WidgetTester tester) async {
  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: FakeApi.container,
      child: MaterialApp(
        theme: buildAppTheme(),
        home: Scaffold(
          body: SizedBox(
            height: 420,
            child: CustomerPickList(selected: const {}, onTap: (_) {}),
          ),
        ),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

Future<void> _scrollToEnd(WidgetTester tester) async {
  await tester.drag(find.byType(ListView), const Offset(0, -6000));
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

void main() {
  setUpAppTests();

  testWidgets('cuộn tới cuối thì tự tải trang khách sau', (tester) async {
    FakeApi.overrides['GET /customers'] = (req) =>
        _customersPage(int.parse(req.url.queryParameters['page'] ?? '1'));
    await _pump(tester);

    expect(find.text('Khách lẻ'), findsOneWidget);
    expect(find.text('Khách 100'), findsOneWidget);
    expect(_pageCalls(2), 0);

    await _scrollToEnd(tester);
    expect(_pageCalls(2), 1);

    await _scrollToEnd(tester);
    expect(find.text('Khách 229'), findsOneWidget);
    expect(_pageCalls(2), 1);
    expect(_pageCalls(3), 0);
    await unmountApp(tester);
  });

  testWidgets('tải trang sau lỗi: hiện "Thử lại", bấm thì tải tiếp', (
    tester,
  ) async {
    var offline = true;
    FakeApi.overrides['GET /customers'] = (req) {
      final page = int.parse(req.url.queryParameters['page'] ?? '1');
      if (page > 1 && offline) throw http.ClientException('offline');
      return _customersPage(page);
    };
    await _pump(tester);

    await _scrollToEnd(tester);
    await _scrollToEnd(tester);
    expect(_pageCalls(2), 1);
    expect(find.text('Thử lại'), findsOneWidget);

    offline = false;
    await tester.tap(find.text('Thử lại'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    expect(_pageCalls(2), 2);
    await _scrollToEnd(tester);
    expect(find.text('Khách 229'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets(
    'gõ tìm: hỏi máy chủ sau khi ngừng gõ, giữ danh sách cũ trong lúc chờ',
    (tester) async {
      FakeApi.overrides['GET /customers'] = (req) => _customersPage(
        req.url.queryParameters['q'] == 'ut' ? 7 : 1,
        lastPage: req.url.queryParameters['q'] == 'ut' ? 7 : 1,
        count: 3,
      );
      await _pump(tester);
      expect(find.text('Khách 100'), findsOneWidget);

      await tester.enterText(find.byType(TextField), 'ut');
      await tester.pump(const Duration(milliseconds: 100));
      // Chưa hết nhịp chờ: chưa hỏi máy chủ, danh sách cũ còn nguyên.
      expect(FakeApi.calls.where((c) => c.contains('q=ut')), isEmpty);
      expect(find.text('Khách 100'), findsOneWidget);

      await tester.pump(const Duration(milliseconds: 300));
      await tester.pump(const Duration(milliseconds: 300));
      expect(FakeApi.calls.where((c) => c.contains('q=ut')), hasLength(1));
      expect(find.text('Khách 700'), findsOneWidget);
      expect(find.text('Khách 100'), findsNothing);
      await unmountApp(tester);
    },
  );
}
