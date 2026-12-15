import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../core/paged.dart';
import '../../../core/theme.dart';
import '../../../data/order_draft.dart';
import '../../../data/session.dart' show formatPhone;
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/customer_avatar.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_more.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../../customers/add_customer_sheet.dart';
import '../sell_api.dart';
import '../sell_data.dart';

const kCustomerPickerTitle = 'Chọn khách';
const kCustomerPickerSubtitle = 'Khách lẻ phải trả đủ. Khách sỉ được ghi nợ.';

/// A04 Chọn khách: ngăn dưới trên điện thoại, hộp giữa 620 có nút "Đóng" trên tablet.
Future<void> showCustomerPicker(BuildContext context) {
  final tablet = isTablet(context);
  return showAppModal<void>(
    context,
    title: kCustomerPickerTitle,
    subtitle: kCustomerPickerSubtitle,
    tabletWidth: 620,
    builder: (context) =>
        CustomerPickerBody(onPicked: () => Navigator.of(context).pop()),
    footer: tablet
        ? (context) => ModalFooter(
            actions: [
              AppButton(
                label: 'Đóng',
                variant: ButtonVariant.secondary,
                onPressed: () => Navigator.of(context).pop(),
              ),
            ],
          )
        : null,
  );
}

/// Ô tìm khách, dòng "Khách lẻ", các khách sỉ (`GET /customers?filter=all`, tải theo trang)
/// và nút "Thêm khách sỉ". Bấm một dòng thì đặt khách cho đơn đang tạo rồi gọi [onPicked].
/// "Thêm khách sỉ" mở hộp Thêm khách ngay trên màn này; thêm xong thì khách mới được đặt luôn
/// cho đơn đang tạo, không phải tìm và chọn lại.
///
/// Cuộn gần tới cuối thì tải trang sau ([sellCustomersProvider]). Tìm tại chỗ trên các trang
/// đã tải (tên không dấu, số điện thoại); vựa còn khách chưa tải về thì tìm thêm trên máy chủ
/// bằng `q` sau khi ngừng gõ 300 ms, kết quả đó cũng tải theo trang.
///
/// Đặt trong một khung cuộn dọc (thân hộp thoại của `showAppModal`, hoặc màn Chọn khách).
class CustomerPickerBody extends ConsumerStatefulWidget {
  const CustomerPickerBody({super.key, required this.onPicked});
  final VoidCallback onPicked;

  @override
  ConsumerState<CustomerPickerBody> createState() => _CustomerPickerBodyState();
}

class _CustomerPickerBodyState extends ConsumerState<CustomerPickerBody> {
  final _search = TextEditingController();

  /// Từ đang hỏi máy chủ (chỉ khi danh sách chưa tải hết); rỗng là không hỏi.
  String _asked = '';
  Timer? _debounce;

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _onSearch(String _) {
    setState(() {});
    _debounce?.cancel();
    final all = ref.read(sellCustomersProvider('')).data;
    if (!(all?.hasMore ?? false)) return;
    _debounce = Timer(const Duration(milliseconds: 300), () {
      if (mounted) setState(() => _asked = _search.text.trim());
    });
  }

  void _pick(DraftCustomer c) {
    ref.read(orderDraftProvider.notifier).setCustomer(c);
    widget.onPicked();
  }

  Future<void> _addCustomer() async {
    final added = await showAddCustomer(context);
    if (added == null || !mounted) return;
    ref
        .read(orderDraftProvider.notifier)
        .setCustomer(
          DraftCustomer(
            id: added.id,
            name: added.name,
            initials: added.initials,
            phone: added.phone,
            debt: added.debt,
            imageUrl: added.imageUrl,
          ),
        );
    showToast(
      context,
      added.isLocal
          ? 'Mất mạng: đã ghi khách ${added.name} trên máy và chọn cho đơn này. Có mạng app tự gửi.'
          : 'Đã thêm khách ${added.name} và chọn cho đơn này',
    );
    widget.onPicked();
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final selectedId = ref.watch(
      orderDraftProvider.select((d) => d.customer.id),
    );
    final text = _search.text.trim();
    final all = ref.watch(sellCustomersProvider(''));
    // Kết quả tìm trên máy chủ cho đúng chữ đang gõ; chưa về (hoặc lỗi) thì giữ kết quả lọc tại chỗ.
    final remote = _asked.isNotEmpty && _asked == text
        ? ref.watch(sellCustomersProvider(_asked))
        : null;
    final found = remote?.data?.customers;

    final q = foldVietnamese(text);
    final digits = text.replaceAll(RegExp(r'[^0-9]'), '');
    bool match(DraftCustomer c) =>
        foldVietnamese(c.name).contains(q) ||
        (digits.isNotEmpty &&
            (c.phone ?? '').replaceAll(RegExp(r'[^0-9]'), '').contains(digits));
    final loaded = all.data?.customers ?? const <DraftCustomer>[];
    final matches = q.isEmpty
        ? [DraftCustomer.retail, ...loaded]
        : [
            if (match(DraftCustomer.retail)) DraftCustomer.retail,
            ...?found,
            if (found == null) ...loaded.where(match),
          ];

    // Danh sách đang hiện tới cuối: mọi khách (không tìm) hoặc kết quả tìm của máy chủ.
    // Đang lọc tại chỗ thì không có trang sau để tải.
    final String? pagedQuery = q.isEmpty ? '' : (found != null ? _asked : null);
    final paged = pagedQuery == null ? null : (found != null ? remote : all);
    void loadMore() {
      if (pagedQuery == null) return;
      ref.read(sellCustomersProvider(pagedQuery).notifier).loadMore();
    }

    final search = SearchField(
      controller: _search,
      hint: 'Tìm tên hoặc số điện thoại',
      onChanged: _onSearch,
    );
    final addButton = AppButton(
      label: 'Thêm khách sỉ',
      icon: AppIcons.plus,
      variant: ButtonVariant.secondary,
      expand: !tablet,
      onPressed: _addCustomer,
    );

    return _LoadMoreInScrollable(
      enabled: paged != null && _canLoadMore(paged),
      onLoadMore: loadMore,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (tablet)
            Row(
              children: [
                Expanded(child: search),
                const SizedBox(width: 10),
                addButton,
              ],
            )
          else
            search,
          SizedBox(height: tablet ? 14 : 12),
          if (matches.isEmpty && !all.isFirstLoad && all.error == null)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 18),
              child: Text(
                'Không thấy khách nào khớp “$text”.',
                textAlign: TextAlign.center,
                style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
              ),
            ),
          for (var i = 0; i < matches.length; i++) ...[
            if (i > 0) const SizedBox(height: 8),
            _CustomerRow(
              customer: matches[i],
              selected: matches[i].id == selectedId,
              tablet: tablet,
              onTap: () => _pick(matches[i]),
            ),
          ],
          if (all.isFirstLoad)
            for (var i = 0; i < 3; i++) ...[
              const SizedBox(height: 8),
              Skeleton(height: tablet ? 62 : 60, radius: AppRadius.lg),
            ],
          if (all.error case final error?)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: LoadErrorView(
                error: error,
                onRetry: ref.read(sellCustomersProvider('').notifier).load,
              ),
            ),
          if (paged != null)
            LoadMoreFooter.paged(
              state: paged,
              onRetry: loadMore,
              padding: const EdgeInsets.only(top: 12),
            ),
          if (!tablet) ...[const SizedBox(height: 12), addButton],
        ],
      ),
    );
  }
}

/// Cùng điều kiện với `LoadMoreOnScroll.paged`: còn trang sau, không đang tải, và lần tải
/// trang sau gần nhất không lỗi (lỗi thì chờ người dùng bấm "Thử lại").
bool _canLoadMore(Paged<CustomerPage> state) =>
    (state.data?.hasMore ?? false) &&
    !state.loading &&
    !state.loadingMore &&
    state.moreError == null;

/// Việc của `LoadMoreOnScroll`, nhưng cho khung cuộn bọc NGOÀI [child]: gọi [onLoadMore] khi
/// khung cuộn đó còn dưới 400 điểm là tới cuối, và cả khi các trang đã tải chưa đủ cao để cuộn.
///
/// Thân hộp "Chọn khách" nằm sẵn trong khung cuộn của `showAppModal`, không bọc khung đó
/// bằng `LoadMoreOnScroll` từ bên trong được (báo cuộn chỉ đi lên các lớp bọc ngoài).
class _LoadMoreInScrollable extends StatefulWidget {
  const _LoadMoreInScrollable({
    required this.enabled,
    required this.onLoadMore,
    required this.child,
  });

  final bool enabled;
  final VoidCallback onLoadMore;
  final Widget child;

  @override
  State<_LoadMoreInScrollable> createState() => _LoadMoreInScrollableState();
}

class _LoadMoreInScrollableState extends State<_LoadMoreInScrollable> {
  static const _threshold = 400.0;

  ScrollPosition? _position;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final position = Scrollable.maybeOf(context, axis: Axis.vertical)?.position;
    if (position == _position) return;
    _position?.removeListener(_check);
    _position = position?..addListener(_check);
  }

  @override
  void dispose() {
    _position?.removeListener(_check);
    super.dispose();
  }

  void _check() {
    final position = _position;
    if (!mounted ||
        !widget.enabled ||
        position == null ||
        !position.hasContentDimensions ||
        position.extentAfter >= _threshold) {
      return;
    }
    // Báo cuộn có thể tới giữa lúc dựng khung: đợi xong mới đổi dữ liệu.
    final onLoadMore = widget.onLoadMore;
    scheduleMicrotask(onLoadMore);
  }

  @override
  Widget build(BuildContext context) {
    // Danh sách vừa dài thêm (hoặc vừa tải xong trang đầu) mà vẫn gần cuối: xét lại sau khi
    // bố cục xong, như `ScrollMetricsNotification` của `LoadMoreOnScroll`.
    if (widget.enabled) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _check());
    }
    return widget.child;
  }
}

class _CustomerRow extends StatelessWidget {
  const _CustomerRow({
    required this.customer,
    required this.selected,
    required this.tablet,
    required this.onTap,
  });

  final DraftCustomer customer;
  final bool selected;
  final bool tablet;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = customer;
    final hasDebt = c.debt > 0;
    return AppCard(
      onTap: onTap,
      radius: AppRadius.lg,
      selected: selected,
      color: selected ? AppColors.primaryTint : AppColors.surface,
      padding: EdgeInsets.symmetric(horizontal: tablet ? 14 : 12),
      child: SizedBox(
        height: tablet ? 62 : 60,
        child: Row(
          children: [
            CustomerAvatar(initials: customerInitials(c), url: c.imageUrl),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    c.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                  ),
                  Text(
                    c.isRetail
                        ? 'Không ghi tên, trả đủ khi mua'
                        : formatPhone(c.phone ?? ''),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(
                      tablet ? 13 : 12.5,
                      c: AppColors.textSecondary,
                      lh: tablet ? 17 : 16.5,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 10),
            Text(
              hasDebt ? '${tablet ? 'Nợ ' : ''}${money(c.debt)}' : 'Không nợ',
              style: AppText.s(
                tablet ? 15 : 14,
                w: AppText.semibold,
                c: hasDebt ? AppColors.text : AppColors.textSecondary,
                lh: tablet ? 22 : 20.5,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
