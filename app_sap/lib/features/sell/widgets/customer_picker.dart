import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../data/order_draft.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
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

/// Ô tìm khách, dòng "Khách lẻ", các khách sỉ (`GET /customers?filter=all`) và nút "Thêm khách sỉ".
/// Bấm một dòng thì đặt khách cho [OrderDraft] rồi gọi [onPicked].
///
/// Tìm tại chỗ trên danh sách đã tải (tên không dấu, số điện thoại). Sạp có nhiều khách hơn
/// một trang thì tìm thêm trên máy chủ bằng `q`.
class CustomerPickerBody extends StatefulWidget {
  const CustomerPickerBody({super.key, required this.onPicked});
  final VoidCallback onPicked;

  @override
  State<CustomerPickerBody> createState() => _CustomerPickerBodyState();
}

class _CustomerPickerBodyState extends State<CustomerPickerBody> {
  final _search = TextEditingController();
  CustomerPage? _page;
  Object? _error;

  /// Kết quả tìm trên máy chủ cho [_remoteQuery] (chỉ khi danh sách chưa đủ).
  List<DraftCustomer>? _remote;
  String _remoteQuery = '';
  Timer? _debounce;
  int _seq = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    if (_error != null) setState(() => _error = null);
    try {
      final page = await fetchSellCustomers();
      if (!mounted) return;
      setState(() => _page = page);
    } on Object catch (e) {
      if (!mounted) return;
      setState(() => _error = e);
    }
  }

  void _onSearch(String _) {
    setState(() {});
    if (!(_page?.partial ?? false)) return;
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), _searchRemote);
  }

  Future<void> _searchRemote() async {
    final q = _search.text.trim();
    if (q.isEmpty) return;
    final seq = ++_seq;
    try {
      final page = await fetchSellCustomers(q: q);
      if (!mounted || seq != _seq) return;
      setState(() {
        _remote = page.customers;
        _remoteQuery = q;
      });
    } on Object {
      // Giữ kết quả lọc tại chỗ.
    }
  }

  List<DraftCustomer> get _matches {
    final text = _search.text.trim();
    final q = foldVietnamese(text);
    final digits = text.replaceAll(RegExp(r'[^0-9]'), '');
    bool match(DraftCustomer c) =>
        foldVietnamese(c.name).contains(q) ||
        (digits.isNotEmpty &&
            (c.phone ?? '').replaceAll(RegExp(r'[^0-9]'), '').contains(digits));
    final loaded = _page?.customers ?? const <DraftCustomer>[];
    if (q.isEmpty) return [DraftCustomer.retail, ...loaded];
    final remote = _remoteQuery == text ? _remote : null;
    return [
      if (match(DraftCustomer.retail)) DraftCustomer.retail,
      ...?remote,
      if (remote == null) ...loaded.where(match),
    ];
  }

  void _pick(DraftCustomer c) {
    OrderDraft.instance.setCustomer(c);
    widget.onPicked();
  }

  void _addCustomer() {
    final router = GoRouter.of(context);
    widget.onPicked();
    router.push('/khach/them');
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final selectedId = OrderDraft.instance.customer.id;
    final matches = _matches;
    final loading = _page == null && _error == null;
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

    return Column(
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
        if (matches.isEmpty && !loading && _error == null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 18),
            child: Text(
              'Không thấy khách nào khớp “${_search.text.trim()}”.',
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
        if (loading)
          for (var i = 0; i < 3; i++) ...[
            const SizedBox(height: 8),
            Skeleton(height: tablet ? 62 : 60, radius: AppRadius.lg),
          ],
        if (_error case final error?)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: LoadErrorView(error: error, onRetry: _load),
          ),
        if (!tablet) ...[const SizedBox(height: 12), addButton],
      ],
    );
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
      color: selected ? AppColors.primaryTint : Colors.white,
      padding: EdgeInsets.symmetric(horizontal: tablet ? 14 : 12),
      child: SizedBox(
        height: tablet ? 62 : 60,
        child: Row(
          children: [
            InitialsAvatar(customerInitials(c), size: 38),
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
