import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/api_client.dart';
import '../core/format.dart';
import '../core/paged.dart';
import 'session.dart';
import 'shift_name.dart';

// Bộ lọc dùng chung cho màn Đơn hàng (B01, B05, B06) và Báo cáo (G01):
// khoảng thời gian, khách. Lệnh `GET /periods` và `GET /customers`,
// xem `backend/docs/api-app-sap.md`.

ApiClient get _api => ApiClient.instance;

/// Loại khoảng thời gian đang xem.
enum PeriodKind {
  /// Ca đang mở (mặc định của màn Đơn hàng).
  current,

  /// Một ca đã chốt.
  shift,

  /// 7 ngày gần nhất, tính cả hôm nay.
  days7,

  /// 30 ngày gần nhất, tính cả hôm nay.
  days30,

  /// Tháng dương lịch trước ("Tháng 11/2026").
  month,

  /// Khoảng ngày người dùng tự chọn.
  range,
}

/// Khoảng thời gian xem đơn hoặc báo cáo.
@immutable
class Period {
  const Period._(this.kind, {this.shiftId, this.shift, this.from, this.to});

  /// Ca đang mở.
  const Period.current() : this._(PeriodKind.current);

  /// Một ca đã chốt, [name] là tên của ca.
  const Period.shift(int id, ShiftName name)
    : this._(PeriodKind.shift, shiftId: id, shift: name);

  const Period.days7() : this._(PeriodKind.days7);
  const Period.days30() : this._(PeriodKind.days30);

  /// Tháng trước, từ ngày đầu tới ngày cuối tháng.
  const Period.month(DateTime from, DateTime to)
    : this._(PeriodKind.month, from: from, to: to);

  /// Khoảng ngày tự chọn, tính cả hai đầu.
  const Period.range(DateTime from, DateTime to)
    : this._(PeriodKind.range, from: from, to: to);

  final PeriodKind kind;
  final int? shiftId;

  /// Tên của ca ([PeriodKind.shift]).
  final ShiftName? shift;
  final DateTime? from;
  final DateTime? to;

  /// Đúng một ca (đang mở hoặc đã chốt).
  bool get isShift => kind == PeriodKind.current || kind == PeriodKind.shift;

  /// Tham số gửi kèm `GET /sales`, `GET /reports/summary`.
  Map<String, Object?> get query => switch (kind) {
    PeriodKind.current => {'range': 'shift'},
    PeriodKind.shift => {'shift_id': shiftId},
    PeriodKind.days7 => {'range': '7d'},
    PeriodKind.days30 => {'range': '30d'},
    PeriodKind.month ||
    PeriodKind.range => {'from': isoDate(from!), 'to': isoDate(to!)},
  };

  /// Nhãn ngắn trên nút lọc và nút chọn: "Ca 08/12, đang mở", "Ca 07/12",
  /// "7 ngày", "30 ngày", "Tháng 11/2026", "02/12 đến 08/12".
  /// [openShift] là tên của ca đang mở (từ phiên đăng nhập).
  String label({ShiftName? openShift, bool shortMonth = false}) =>
      switch (kind) {
        PeriodKind.current =>
          openShift == null ? 'Ca đang mở' : '${openShift.short}, đang mở',
        PeriodKind.shift => shift!.short,
        PeriodKind.days7 => '7 ngày',
        PeriodKind.days30 => '30 ngày',
        PeriodKind.month =>
          shortMonth ? 'Tháng ${from!.month}' : 'Tháng ${monthYear(from!)}',
        PeriodKind.range => rangeLabel(from!, to!),
      };

  /// Cụm trong câu: "trong ca này", "trong 7 ngày", "trong tháng 11/2026".
  String get phrase => switch (kind) {
    PeriodKind.current || PeriodKind.shift => 'trong ca này',
    PeriodKind.days7 => 'trong 7 ngày',
    PeriodKind.days30 => 'trong 30 ngày',
    PeriodKind.month => 'trong tháng ${monthYear(from!)}',
    PeriodKind.range => 'từ ${rangeLabel(from!, to!)}',
  };

  @override
  bool operator ==(Object other) =>
      other is Period &&
      other.kind == kind &&
      other.shiftId == shiftId &&
      other.from == from &&
      other.to == to;

  @override
  int get hashCode => Object.hash(kind, shiftId, from, to);
}

/// "2026-12-08" (ngày gửi lên API).
String isoDate(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-'
    '${d.month.toString().padLeft(2, '0')}-'
    '${d.day.toString().padLeft(2, '0')}';

/// "11/2026"
String monthYear(DateTime d) => '${d.month}/${d.year}';

/// "02/12 đến 08/12"; khác năm thì ghi đủ năm.
String rangeLabel(DateTime from, DateTime to) => from.year == to.year
    ? '${dayMonth(from)} đến ${dayMonth(to)}'
    : '${date(from)} đến ${date(to)}';

/// Khoảng đang xem theo máy chủ (`period` trong `GET /sales`, `GET /reports/summary`).
@immutable
class PeriodInfo {
  const PeriodInfo({
    required this.isShift,
    required this.from,
    required this.to,
    required this.shiftsCount,
  });

  factory PeriodInfo.fromJson(Json j) => PeriodInfo(
    isShift: j.strOrNull('kind') == 'shift',
    from: j.date('from'),
    to: j.date('to'),
    shiftsCount: j.integerOrNull('shifts_count') ?? 0,
  );

  final bool isShift;
  final DateTime from;
  final DateTime to;
  final int shiftsCount;

  /// "02/12 đến 08/12/2026, 7 ca"
  String get caption {
    final span = from == to
        ? date(to)
        : from.year == to.year
        ? '${dayMonth(from)} đến ${date(to)}'
        : '${date(from)} đến ${date(to)}';
    return '$span, $shiftsCount ca';
  }
}

/// Một ca trong hộp chọn thời gian (`shifts` của `GET /periods`).
@immutable
class PeriodShift {
  const PeriodShift({
    required this.id,
    required this.name,
    required this.isOpen,
    required this.openedAt,
    required this.closedAt,
    required this.closerName,
    required this.ordersCount,
    required this.revenue,
  });

  factory PeriodShift.fromJson(Json j) => PeriodShift(
    id: j.integer('id'),
    name: ShiftName.fromJson(j),
    isOpen: j.strOrNull('status') == 'open',
    openedAt: j.dateOrNull('opened_at'),
    closedAt: j.dateOrNull('closed_at'),
    closerName: j.objOrNull('closer')?.strOrNull('name'),
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    revenue: j.integerOrNull('revenue') ?? 0,
  );

  final int id;
  final ShiftName name;
  final bool isOpen;
  final DateTime? openedAt;
  final DateTime? closedAt;
  final String? closerName;
  final int ordersCount;
  final int revenue;

  Period get period => isOpen ? const Period.current() : Period.shift(id, name);

  /// "08/12/2026", "Ca sáng 08/12/2026": dòng ghi dưới các nút chọn.
  String get dateLabel =>
      name.slot.isFull ? date(name.workDate) : name.withYear;

  /// "Đang mở từ 06:12 hôm nay", "Chốt 08/12 06:12, Nguyễn Văn Hùng".
  String get note {
    if (isOpen) {
      final at = openedAt;
      return at == null ? 'Đang mở' : 'Đang mở từ ${time(at)} ${_dayWord(at)}';
    }
    final at = closedAt;
    final when = at == null ? 'Đã chốt' : 'Chốt ${dayMonth(at)} ${time(at)}';
    return closerName == null ? when : '$when, $closerName';
  }

  static String _dayWord(DateTime at) {
    final now = DateTime.now();
    return at.year == now.year && at.month == now.month && at.day == now.day
        ? 'hôm nay'
        : 'ngày ${dayMonth(at)}';
  }
}

/// Khoảng có sẵn (`presets` của `GET /periods`): 7 ngày, 30 ngày, tháng trước.
@immutable
class PeriodPreset {
  const PeriodPreset({
    required this.period,
    required this.title,
    required this.from,
    required this.to,
    required this.shiftsCount,
    required this.ordersCount,
    required this.revenue,
  });

  factory PeriodPreset.fromJson(Json j) {
    final from = j.date('from');
    final to = j.date('to');
    final key = j.str('key');
    return PeriodPreset(
      period: switch (key) {
        '7d' => const Period.days7(),
        '30d' => const Period.days30(),
        _ => Period.month(from, to),
      },
      title: j.strOrNull('label') ?? key,
      from: from,
      to: to,
      shiftsCount: j.integerOrNull('shifts_count') ?? 0,
      ordersCount: j.integerOrNull('orders_count') ?? 0,
      revenue: j.integerOrNull('revenue') ?? 0,
    );
  }

  final Period period;

  /// "7 ngày gần nhất", "Tháng 11/2026".
  final String title;
  final DateTime from;
  final DateTime to;
  final int shiftsCount;
  final int ordersCount;
  final int revenue;

  /// "02/12 đến 08/12/2026, 7 ca"
  String get caption => PeriodInfo(
    isShift: false,
    from: from,
    to: to,
    shiftsCount: shiftsCount,
  ).caption;
}

/// Các lựa chọn thời gian: `GET /periods`.
@immutable
class PeriodOptions {
  const PeriodOptions({required this.shifts, required this.presets});

  factory PeriodOptions.fromJson(Json j) => PeriodOptions(
    shifts: j.listOf('shifts', PeriodShift.fromJson),
    presets: j.listOf('presets', PeriodPreset.fromJson),
  );

  /// Ca đang mở trước, rồi các ca gần nhất.
  final List<PeriodShift> shifts;
  final List<PeriodPreset> presets;

  PeriodPreset? preset(PeriodKind kind) {
    for (final p in presets) {
      if (p.period.kind == kind) return p;
    }
    return null;
  }

  /// Dòng ghi dưới các nút chọn: "02/12 đến 08/12/2026, 7 ca, 300 đơn".
  String? captionFor(Period p) {
    for (final s in shifts) {
      if (s.period == p) {
        return '${s.dateLabel}, ${s.ordersCount} đơn';
      }
    }
    for (final pr in presets) {
      if (pr.period == p) return '${pr.caption}, ${pr.ordersCount} đơn';
    }
    return null;
  }
}

/// `GET /periods`: [limit] ca gần nhất và các khoảng có sẵn.
Future<PeriodOptions> fetchPeriods({int limit = 3}) async =>
    PeriodOptions.fromJson(
      await _api.get(ApiPaths.periods, query: {'limit': limit}),
    );

/// Lần tải `GET /periods` gần nhất cho các hộp chọn thời gian.
@immutable
class PeriodOptionsState {
  const PeriodOptionsState({this.options, this.error});

  final PeriodOptions? options;

  /// Lỗi của lần tải gần nhất; bản cũ ([options], nếu có) vẫn dùng được.
  final Object? error;

  /// Chưa có gì để hiện và lần tải gần nhất lỗi.
  bool get failed => options == null && error != null;
}

/// Các khoảng thời gian để chọn (các ca của ba ngày gần nhất, 7 ngày, 30 ngày...). Giữ lại giữa các lần
/// mở hộp để hộp hiện ngay bản cũ trong lúc tải lại; đổi tài khoản thì bỏ.
/// Hộp nào mở cũng gọi `load()` trước.
final periodOptionsProvider =
    NotifierProvider<PeriodOptionsNotifier, PeriodOptionsState>(
      PeriodOptionsNotifier.new,
    );

class PeriodOptionsNotifier extends Notifier<PeriodOptionsState> {
  int _ticket = 0;

  @override
  PeriodOptionsState build() {
    ref.watch(accountProvider);
    _ticket++;
    return const PeriodOptionsState();
  }

  /// Tải lại; lỗi giữ ở [PeriodOptionsState.error], bản cũ (nếu có) vẫn dùng được.
  Future<void> load() async {
    final ticket = ++_ticket;
    try {
      // Vựa 2 ca mỗi ngày thì lấy gấp đôi, vẫn đủ ba ngày gần nhất.
      final open = ref.read(sessionProvider).shift;
      final options = await fetchPeriods(
        limit: open == null || open.name.slot.isFull ? 3 : 6,
      );
      if (!ref.mounted || ticket != _ticket) return;
      state = PeriodOptionsState(options: options);
    } on Exception catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      state = PeriodOptionsState(options: state.options, error: e);
    }
  }
}

// ------------------------------------------------------------------ khách

/// Khách sỉ để chọn trong bộ lọc (dòng của `GET /customers`).
@immutable
class FilterCustomer {
  const FilterCustomer({
    required this.id,
    required this.name,
    required this.initials,
    this.phone,
  });

  factory FilterCustomer.fromJson(Json j) {
    final phone = j.strOrNull('phone');
    return FilterCustomer(
      id: j.integer('id'),
      name: j.str('name'),
      initials: j.strOrNull('initials') ?? '',
      phone: phone == null || phone.isEmpty ? null : phone,
    );
  }

  final int id;
  final String name;
  final String initials;
  final String? phone;

  @override
  bool operator ==(Object other) => other is FilterCustomer && other.id == id;

  @override
  int get hashCode => id.hashCode;
}

/// Khách sỉ để chọn trong bộ lọc, tải theo trang (`GET /customers`, mỗi trang 50 khách).
@immutable
class FilterCustomerPage implements PagedData<FilterCustomerPage> {
  const FilterCustomerPage({
    required this.customers,
    required this.page,
    required this.lastPage,
  });

  factory FilterCustomerPage.fromJson(Json j) {
    final meta = j.objOrNull('meta') ?? const {};
    return FilterCustomerPage(
      customers: j.listOf('data', FilterCustomer.fromJson),
      page: meta.integerOrNull('current_page') ?? 1,
      lastPage: meta.integerOrNull('last_page') ?? 1,
    );
  }

  /// Khách của các trang đã tải.
  final List<FilterCustomer> customers;

  @override
  final int page;
  final int lastPage;

  @override
  bool get hasMore => page < lastPage;

  @override
  FilterCustomerPage append(FilterCustomerPage next) {
    final seen = {for (final c in customers) c.id};
    return FilterCustomerPage(
      customers: [
        ...customers,
        ...next.customers.where((c) => !seen.contains(c.id)),
      ],
      page: next.page,
      lastPage: next.lastPage,
    );
  }
}

/// `GET /customers?filter=all&q=&page=`: khách sỉ của vựa, tìm tên không dấu
/// hoặc số điện thoại.
Future<FilterCustomerPage> fetchFilterCustomers({
  String query = '',
  int page = 1,
}) async {
  final res = await _api.get(
    ApiPaths.customers,
    query: {'filter': 'all', 'q': query.trim(), if (page > 1) 'page': page},
  );
  return FilterCustomerPage.fromJson(res);
}

/// Khách sỉ khớp một từ tìm (rỗng là mọi khách), cho danh sách chọn khách trong bộ lọc.
/// Sống theo danh sách đang mở; cuộn gần tới cuối thì tải trang sau.
final filterCustomersProvider = NotifierProvider.autoDispose
    .family<FilterCustomersNotifier, Paged<FilterCustomerPage>, String>(
      FilterCustomersNotifier.new,
    );

class FilterCustomersNotifier extends Notifier<Paged<FilterCustomerPage>>
    with PagedLoader<FilterCustomerPage> {
  FilterCustomersNotifier(this.query);

  /// Từ tìm (đã bỏ khoảng trắng hai đầu).
  final String query;

  @override
  Paged<FilterCustomerPage> build() => firstLoad();

  @override
  Future<FilterCustomerPage> fetchPage(int page) =>
      fetchFilterCustomers(query: query, page: page);
}

/// Bộ lọc khách của màn Đơn hàng: tất cả, khách lẻ, mọi khách sỉ, hoặc một khách sỉ.
@immutable
class CustomerFilter {
  const CustomerFilter._(this.kind, [this.customer]);

  const CustomerFilter.all() : this._(CustomerFilterKind.all);
  const CustomerFilter.retail() : this._(CustomerFilterKind.retail);
  const CustomerFilter.wholesale() : this._(CustomerFilterKind.wholesale);
  const CustomerFilter.one(FilterCustomer c)
    : this._(CustomerFilterKind.one, c);

  final CustomerFilterKind kind;
  final FilterCustomer? customer;

  bool get isAll => kind == CustomerFilterKind.all;

  /// Giá trị `customer` gửi kèm `GET /sales`.
  String? get queryValue => switch (kind) {
    CustomerFilterKind.all => null,
    CustomerFilterKind.retail => 'retail',
    CustomerFilterKind.wholesale => 'wholesale',
    CustomerFilterKind.one => '${customer!.id}',
  };

  /// "Tất cả khách", "Khách lẻ", "Khách sỉ", "Quán cơm Út Mười".
  String get label => switch (kind) {
    CustomerFilterKind.all => 'Tất cả khách',
    CustomerFilterKind.retail => 'Khách lẻ',
    CustomerFilterKind.wholesale => 'Khách sỉ',
    CustomerFilterKind.one => customer!.name,
  };

  /// "của Quán cơm Út Mười", "của khách lẻ".
  String get phrase => switch (kind) {
    CustomerFilterKind.all => '',
    CustomerFilterKind.retail => 'của khách lẻ',
    CustomerFilterKind.wholesale => 'của khách sỉ',
    CustomerFilterKind.one => 'của ${customer!.name}',
  };

  @override
  bool operator ==(Object other) =>
      other is CustomerFilter &&
      other.kind == kind &&
      other.customer == customer;

  @override
  int get hashCode => Object.hash(kind, customer);
}

enum CustomerFilterKind { all, retail, wholesale, one }
