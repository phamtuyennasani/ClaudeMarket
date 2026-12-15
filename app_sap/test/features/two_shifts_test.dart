import 'dart:convert';

import 'package:app_sap/core/format.dart';
import 'package:app_sap/data/shift_name.dart';
import 'package:app_sap/features/more/more_api.dart';
import 'package:app_sap/features/more/more_data.dart';
import 'package:app_sap/features/more/routes.dart';
import 'package:app_sap/features/orders/order_list_screen.dart';
import 'package:app_sap/features/orders/routes.dart';
import 'package:app_sap/features/shift/routes.dart';
import 'package:app_sap/widgets/buttons.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

// Vựa bán 2 ca mỗi ngày: ca sáng, ca tối cùng ngày làm việc. Các bài khác dùng tệp mẫu không có
// `slot` (máy chủ cũ, vựa 1 ca), nên tên ca cũ "Ca 08/12" đã được thử ở đó.

final _routes = <RouteBase>[...shiftRoutes, ...orderRoutes, ...moreRoutes];

const _closeKey = 'POST /shifts/current/close';

http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

String _path(GoRouter r) => r.routerDelegate.currentConfiguration.uri.path;

/// Ca [shift] của tệp mẫu thành ca sáng hoặc ca tối, chốt được từ [due].
Map<String, dynamic> _slot(Object? shift, String slot, DateTime due) => {
  ...shift! as Map<String, dynamic>,
  'slot': slot,
  // Như máy chủ: giờ Việt Nam kèm +07:00.
  'due_at': '${due.toIso8601String().substring(0, 19)}+07:00',
};

/// Ca đang mở là ca sáng 08/12, chốt được từ [due].
void _morning(DateTime due) {
  final me = FakeApi.fixture('GET/me');
  me['shift'] = _slot(me['shift'], 'morning', due);
  FakeApi.session.signInForTest(me);
  FakeApi.overrides['GET /me'] = (_) => _json(me);
  FakeApi.overrides['GET /shifts/current'] = (_) {
    final body = FakeApi.fixture('GET/shifts/current');
    body['data'] = _slot(body['data'], 'morning', due);
    return _json(body);
  };
  FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) {
    final body = FakeApi.fixture('GET/shifts/current/count-sheet');
    body['shift'] = _slot(body['shift'], 'morning', due);
    body['next_shift'] = {'work_date': '2026-12-08', 'slot': 'night'};
    return _json(body);
  };
}

Future<void> _closeAndConfirm(WidgetTester tester) async {
  await tester.tap(find.text('Chốt ca').last);
  await _settle(tester);
  await tester.tap(find.text('Chốt ca').last);
  await _settle(tester);
}

Map<String, dynamic> _column(
  int id,
  String day,
  String slot,
  int revenue, {
  bool open = false,
  int spent = 0,
}) => {
  'id': id,
  'work_date': day,
  'slot': slot,
  'status': open ? 'open' : 'closed',
  'revenue': revenue,
  'spent': spent,
};

StallReport _report(List<Map<String, dynamic>> shifts) => StallReport.fromJson({
  ...FakeApi.fixture('GET/reports/summary@range=7d'),
  'revenue_by_shift': shifts,
});

void main() {
  setUpAppTests();

  final past = DateTime.now().subtract(const Duration(hours: 1));

  test('tên ca: ca cả ngày giữ chữ cũ, ca sáng và ca tối ghi rõ', () {
    final day = DateTime(2026, 12, 8);
    final full = ShiftName(day);
    final night = ShiftName(day, ShiftSlot.night);
    expect(
      [full.title, full.short, full.shortInline, full.cell, full.withYear],
      ['Ca ngày 08/12', 'Ca 08/12', 'ca 08/12', '08/12', 'Ca 08/12/2026'],
    );
    expect(
      [night.title, night.short, night.shortInline, night.cell, night.withYear],
      [
        'Ca tối 08/12',
        'Ca tối 08/12',
        'ca tối 08/12',
        'Tối 08/12',
        'Ca tối 08/12/2026',
      ],
    );
    expect(ShiftSlot.fromCode(null), ShiftSlot.full);
    expect(night, isNot(ShiftName(day, ShiftSlot.morning)));
  });

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    testWidgets('$name: các màn có ca sáng mở không lỗi', (tester) async {
      _morning(DateTime.now().add(const Duration(hours: 3)));
      setScreenSize(tester, size);
      final errors = captureFlutterErrors();
      for (final path in ['/ca', '/ca/chot', '/don', '/them', '/bao-cao']) {
        await pumpApp(tester, path, routes: _routes);
        await tester.pump(const Duration(seconds: 1));
        await unmountApp(tester);
      }
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    });
  }

  testWidgets('màn Ca: chưa tới giờ thì nút ghi giờ được chốt, vẫn vào đếm', (
    tester,
  ) async {
    final due = DateTime.now().add(const Duration(hours: 3));
    _morning(due);
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ca', routes: _routes);

    expect(find.text('Ca sáng 08/12'), findsOneWidget);
    expect(find.textContaining('Chốt được từ ${time(due)}'), findsOneWidget);
    expect(find.textContaining('sáng mai'), findsNothing);
    await tester.tap(find.widgetWithText(AppButton, 'Chốt ca từ ${time(due)}'));
    await _settle(tester);
    expect(_path(router), '/ca/chot');
    expect(find.text('Chốt ca sáng 08/12'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('màn Ca: tới giờ thì nút trở lại "Chốt ca"', (tester) async {
    _morning(past);
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca', routes: _routes);

    expect(find.widgetWithText(AppButton, 'Chốt ca'), findsOneWidget);
    expect(find.textContaining('Đã tới lúc chốt ca này.'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('chốt ca sáng: gửi shift_id, ghi đúng ca tối sẽ mở', (
    tester,
  ) async {
    _morning(past);
    FakeApi.overrides[_closeKey] = (_) {
      final body = FakeApi.fixture('POST/shifts/current/close');
      body['closed'] = _slot(body['closed'], 'morning', past);
      body['current'] = {
        ..._slot(body['current'], 'night', past),
        'work_date': '2026-12-08',
      };
      return _json(body);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca/chot', routes: _routes);

    await tester.tap(find.text('Chốt ca').last);
    await _settle(tester);
    expect(find.text('Chốt ca sáng 08/12?'), findsOneWidget);
    expect(find.textContaining('Ca tối 08/12 tự mở ngay.'), findsOneWidget);
    await tester.tap(find.text('Chốt ca').last);
    await _settle(tester);

    expect((FakeApi.bodies[_closeKey]! as Map)['shift_id'], 4);
    expect(find.textContaining('Đã chốt ca sáng 08/12'), findsOneWidget);
    expect(find.textContaining('Ca tối 08/12 đã mở.'), findsOneWidget);
    expect(FakeApi.sessionState.shiftName!.slot, ShiftSlot.night);
    await unmountApp(tester);
  });

  testWidgets('ca đã chốt ở máy khác: báo, về màn Ca, lấy lại ca đang mở', (
    tester,
  ) async {
    _morning(past);
    FakeApi.overrides[_closeKey] = (_) => _json({
      'message': 'Ca này đã được chốt ở máy khác.',
      'code': 'SHIFT_ALREADY_CLOSED',
      'meta': {'current_shift_id': 5},
    }, 409);
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ca/chot', routes: _routes);
    FakeApi.calls.clear();
    await _closeAndConfirm(tester);

    expect(_path(router), '/ca');
    expect(
      find.textContaining('Ca sáng 08/12 đã được chốt ở máy khác.'),
      findsOneWidget,
    );
    expect(FakeApi.calls, contains('GET /me'));
    await unmountApp(tester);
  });

  testWidgets('tải lại bảng đếm mà ca đã đổi: không mang số đếm sang ca mới', (
    tester,
  ) async {
    _morning(past);
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ca/chot', routes: _routes);

    // Có đơn mới nên máy chủ bắt đếm lại; tải lại bảng thì ca sáng đã chốt ở máy khác.
    FakeApi.overrides[_closeKey] = (_) => _json({
      'message': 'Số trên sổ đã đổi.',
      'code': 'STOCK_CHANGED',
      'meta': {'lots': <Object>[]},
    }, 409);
    FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) {
      final body = FakeApi.fixture('GET/shifts/current/count-sheet');
      body['shift'] = {..._slot(body['shift'], 'night', past), 'id': 5};
      return _json(body);
    };
    await _closeAndConfirm(tester);

    expect(_path(router), '/ca');
    expect(
      find.textContaining('Ca sáng 08/12 đã được chốt ở máy khác.'),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets('Đơn hàng: sáu ca gần nhất, chọn được ca sáng và ca tối', (
    tester,
  ) async {
    _morning(past);
    FakeApi.overrides['GET /periods'] = (_) {
      final body = FakeApi.fixture('GET/periods@limit=3');
      final rows = (body['shifts'] as List).cast<Map<String, dynamic>>();
      body['shifts'] = [
        {...rows[0], 'slot': 'morning'},
        {...rows[1], 'slot': 'night'},
        {...rows[1], 'id': 30, 'slot': 'morning'},
        {...rows[2], 'slot': 'full'},
      ];
      return _json(body);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don', routes: _routes);
    expect(find.text('Ca sáng 08/12, đang mở'), findsOneWidget);

    await tester.tap(find.text('Ca sáng 08/12, đang mở'));
    await _settle(tester);
    expect(FakeApi.calls, contains('GET /periods?limit=6'));
    expect(find.text('Ca tối 07/12'), findsOneWidget);
    expect(find.text('Ca sáng 07/12'), findsOneWidget);
    expect(find.text('Ca 05/12'), findsOneWidget);
    await tester.tap(find.text('Ca sáng 07/12'));
    await _settle(tester);
    expect(find.text('Ca sáng 07/12/2026, 2 đơn'), findsOneWidget);
    expect(FakeApi.calls.any((c) => c.contains('shift_id=30')), isTrue);
    await unmountApp(tester);
  });

  test('đường dẫn Đơn hàng nhận loại ca, thiếu thì là ca cả ngày', () {
    String? name(String q) =>
        salesQueryFromUri(Uri.parse('/don?$q'))?.period.shift?.short;
    expect(name('ca=3&ngay=2026-12-07&loai=night'), 'Ca tối 07/12');
    expect(name('ca=3&ngay=2026-12-07'), 'Ca 07/12');
  });

  test('Báo cáo nhiều ngày: gộp hai ca của một ngày thành một cột', () {
    final r = _report([
      _column(1, '2026-12-07', 'full', 5000000, spent: 100000),
      _column(2, '2026-12-08', 'morning', 9000000, spent: 200000),
      _column(3, '2026-12-08', 'night', 3000000, open: true, spent: 50000),
    ]);
    expect(r.barUnit, 'ngày');
    expect(r.bars.map((b) => b.date), ['07/12', '08/12']);
    expect(r.bars.map((b) => b.revenue), [5000000, 12000000]);
    expect(r.bars.map((b) => b.spent), [100000, 250000]);
    expect(r.bars.map((b) => b.open), [false, true]);
    // Cột gộp từ 10 triệu trở lên: một số lẻ.
    expect(r.bars.last.value, '12,0');
  });

  test('Báo cáo một ngày: ca sáng và ca tối đứng riêng để so', () {
    final r = _report([
      _column(2, '2026-12-08', 'morning', 9000000),
      _column(3, '2026-12-08', 'night', 3000000),
    ]);
    expect(r.barUnit, 'ca');
    expect(r.bars.map((b) => b.date), ['Ca sáng', 'Ca tối']);
  });

  test('Báo cáo vựa 1 ca: mỗi ca một cột như cũ', () {
    final r = StallReport.fromJson(
      FakeApi.fixture('GET/reports/summary@range=7d'),
    );
    expect(r.barUnit, 'ca');
    expect(r.bars.map((b) => b.date), ['05/12', '07/12', '08/12']);
  });
}
