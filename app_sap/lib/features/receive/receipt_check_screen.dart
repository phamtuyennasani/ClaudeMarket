import '../../widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'receipt_media.dart';
import 'receive_api.dart';
import 'receive_data.dart';
import 'widgets/receive_widgets.dart';

/// Chữ cam đậm "Thiếu 20 kg so với phiếu" (#9A3412, cùng màu chữ nhãn cam).
Color get _shortText => AppColors.orangeText;

String _checkHint(int videoMaxMb) =>
    'Tích Đủ khi nhận đúng số trên phiếu. Dòng thiếu thì nhập số thực nhận, hàng không về thì nhập 0. '
    'Nhận nhiều hơn phiếu vẫn tính bằng số trên phiếu. Ảnh và video không bắt buộc, video tối đa $videoMaxMb MB.';

/// C02 Kiểm và nhận hàng (`/nhan-hang/:id`). Phiếu đã nhận thì hiện chỉ xem.
///
/// Phiếu lấy từ [receiptDetailProvider] (`GET /receipts/{id}`); số đã kiểm giữ trong
/// [receiptChecksProvider] để hộp xác nhận C03 dùng và để quay lại màn vẫn còn.
class ReceiptCheckScreen extends ConsumerStatefulWidget {
  const ReceiptCheckScreen({super.key, required this.id});

  /// Id phiếu trên đường dẫn.
  final String id;

  @override
  ConsumerState<ReceiptCheckScreen> createState() => _ReceiptCheckScreenState();
}

class _ReceiptCheckScreenState extends ConsumerState<ReceiptCheckScreen> {
  late final int? _id = int.tryParse(widget.id);

  /// Bản kiểm đang hiện. Giữ lại để màn không nháy sang chỉ xem trong nhịp đóng lại sau khi
  /// nhận hàng xong (lúc đó bản kiểm đã bỏ mà phiếu trên màn còn là bản chờ nhận).
  ReceiptCheck? _last;

  /// Ô nhập theo id dòng.
  final _received = <int, TextEditingController>{};
  final _prices = <int, TextEditingController>{};

  @override
  void initState() {
    super.initState();
    final id = _id;
    if (id == null) return;
    // Số đổi từ nơi khác (tích Đủ, bản mới của máy chủ) thì cập nhật chữ trong ô nhập.
    ref.listenManual(
      receiptChecksProvider.select((checks) => checks[id]),
      (_, check) => _syncControllers(check),
      fireImmediately: true,
    );
  }

  @override
  void dispose() {
    for (final c in [..._received.values, ..._prices.values]) {
      c.dispose();
    }
    super.dispose();
  }

  ReceiptChecksNotifier get _checks => ref.read(receiptChecksProvider.notifier);

  Future<void> _load() async {
    final id = _id;
    if (id != null) await ref.read(receiptDetailProvider(id).notifier).load();
  }

  static String _priceText(LineCheck l) =>
      l.price == null || l.price! <= 0 ? '' : number(l.price!);

  TextEditingController _receivedOf(LineCheck l) => _received.putIfAbsent(
    l.line.id,
    () => TextEditingController(text: qtyInput(l.received)),
  );

  TextEditingController _priceOf(LineCheck l) => _prices.putIfAbsent(
    l.line.id,
    () => TextEditingController(text: _priceText(l)),
  );

  /// Tạo ô nhập cho dòng mới và cập nhật chữ khi số đổi từ nơi khác (tích Đủ, máy chủ).
  void _syncControllers(ReceiptCheck? c) {
    if (c == null) return;
    for (final l in c.lines) {
      final rec = _receivedOf(l);
      if (parseQtyInput(rec.text) != l.received) {
        rec.text = qtyInput(l.received);
      }
      final price = _priceOf(l);
      if (parseMoney(price.text) != (l.price ?? 0)) {
        price.text = _priceText(l);
      }
    }
  }

  void _toggleFull(ReceiptCheck c, LineCheck l, bool full) => _checks
      .setReceived(c.receipt.id, l.line.id, full ? l.line.expectedQty : null);

  void _onReceived(ReceiptCheck c, LineCheck l, String text) =>
      _checks.setReceived(c.receipt.id, l.line.id, parseQtyInput(text));

  void _onPrice(ReceiptCheck c, LineCheck l, String text) {
    final p = parseMoney(text);
    _checks.setPrice(c.receipt.id, l.line.id, p > 0 ? p : null);
  }

  void _submit(ReceiptCheck c) {
    final pending = c.pending;
    if (pending.isNotEmpty) {
      showToast(
        context,
        'Còn ${pending.map((l) => l.line.productName).join(', ')} chưa kiểm. Tích Đủ hoặc nhập số thực nhận.',
        tone: ToastTone.warn,
      );
      return;
    }
    final noPrice = c.lines.where((l) => l.missingPrice).toList();
    if (noPrice.isNotEmpty) {
      _checks.setPriceError(c.receipt.id, noPrice.first.line.id);
      showToast(
        context,
        '${noPrice.map((l) => l.line.productName).join(', ')}: chưa có giá bán mặc định.',
        tone: ToastTone.warn,
      );
      return;
    }
    context.push('/nhan-hang/${c.receipt.id}/xac-nhan');
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    void back() => goBack(context, '/nhan-hang');
    final tabletActions = [
      TabletBackButton(onPressed: back),
      const SizedBox(width: 10),
      const ShiftChip(),
      const SizedBox(width: 10),
      const StaffChip(),
    ];
    final id = _id;
    final detail = id == null
        ? const ReceiptDetailState()
        : ref.watch(receiptDetailProvider(id));
    final r = detail.receipt;
    if (id != null) {
      // Phiếu đổi trên máy chủ (hộp xác nhận gặp lỗi 409, tệp tải lên bị từ chối): tải lại.
      // Nghe ở màn chứ không ở provider: màn đóng rồi thì thôi, không tải lại rồi tạo lại
      // bản kiểm của phiếu vừa nhận xong.
      ref.listen(receiptsRevisionProvider, (_, _) => _load());
    }

    if (id == null || r == null) {
      final Widget body;
      if (id == null) {
        body = const EmptyState(
          icon: AppIcons.truck,
          title: 'Không tìm thấy phiếu',
          message: 'Phiếu này không có trong danh sách phiếu nhập của sạp.',
        );
      } else if (detail.error case final error?) {
        body = LoadErrorView(error: error, onRetry: _load);
      } else {
        body = ListView(
          padding: EdgeInsets.fromLTRB(
            tablet ? 20 : 16,
            14,
            tablet ? 20 : 16,
            16,
          ),
          children: [
            for (var i = 0; i < 5; i++) ...[
              if (i > 0) const SizedBox(height: 10),
              const SkeletonListCard(),
            ],
          ],
        );
      }
      return AppPage(
        tab: NavTab.receive,
        title: 'Phiếu nhập hàng',
        onBack: back,
        tabletActions: tabletActions,
        background: tablet ? AppColors.bg : AppColors.surface,
        body: body,
      );
    }

    final current = ref.watch(
      receiptChecksProvider.select((checks) => checks[id]),
    );
    if (current != null) _last = current;
    final c = r.state == ReceiptState.needsReceive ? current ?? _last : null;
    if (c == null) return _readOnly(r, tablet, back, tabletActions);
    return AppPage(
      tab: NavTab.receive,
      title: 'Nhận hàng ${r.code}',
      subtitle: tablet
          ? 'Kiểm từng dòng rồi cập nhật một lần. Tồn kho tăng ngay khi cập nhật.'
          : 'Kiểm từng dòng rồi cập nhật một lần',
      onBack: back,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: tabletActions,
      phoneBottom: _PhoneSubmitBar(check: c, onSubmit: () => _submit(c)),
      body: tablet ? _tabletBody(c) : _phoneBody(c),
    );
  }

  // ---------------------------------------------------------------- Chỉ xem

  Widget _readOnly(
    Receipt r,
    bool tablet,
    VoidCallback back,
    List<Widget> tabletActions,
  ) {
    final baoButton = switch (r.state) {
      ReceiptState.needsBaoPrice => AppButton(
        label: 'Nhập giá báo',
        icon: AppIcons.edit,
        height: tablet ? 52 : 48,
        onPressed: () => context.push('/nhan-hang/${r.id}/gia-bao'),
      ),
      ReceiptState.done when r.isPricing => AppButton(
        label: 'Sửa giá báo',
        icon: AppIcons.edit,
        variant: ButtonVariant.secondary,
        height: tablet ? 52 : 48,
        onPressed: () => context.push('/nhan-hang/${r.id}/gia-bao'),
      ),
      _ => null,
    };
    final note = _readOnlyNote(r);
    final Widget body;
    if (tablet) {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Expanded(
            child: RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
                children: [
                  _tabletReadOnlyTable(r),
                  const SizedBox(height: 14),
                  note,
                ],
              ),
            ),
          ),
          if (baoButton != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
              child: Align(alignment: Alignment.centerRight, child: baoButton),
            ),
        ],
      );
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
          children: [
            for (var i = 0; i < r.lines.length; i++) ...[
              if (i > 0) const SizedBox(height: 10),
              _phoneReadOnlyCard(r.lines[i]),
            ],
            const SizedBox(height: 14),
            note,
          ],
        ),
      );
    }
    return AppPage(
      tab: NavTab.receive,
      title: 'Phiếu ${r.code}',
      subtitle: receiptSummaryLine(
        r,
        shiftDate: ref.watch(sessionProvider.select((s) => s.shiftDate)),
      ),
      onBack: back,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: tabletActions,
      phoneBottom: baoButton == null
          ? null
          : PhoneActionBar(children: [baoButton]),
      body: body,
    );
  }

  Widget _phoneReadOnlyCard(ReceiptLine l) {
    Widget kv(String label, String value) => Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: AppText.s(12, c: AppColors.textSecondary, lh: 17.5),
          ),
          const SizedBox(height: 2),
          Text(value, style: AppText.s(15, w: AppText.semibold, lh: 21)),
        ],
      ),
    );
    return AppCard(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: _nameBlock(l, lineSubtitle(l))),
              const SizedBox(width: 8),
              _lineStatusTag(l),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              kv('Thực nhận', '${qty(l.receivedQty ?? 0)} ${l.unit}'),
              kv(
                'Giá bán mặc định',
                l.defaultSalePrice == null
                    ? 'Chưa có'
                    : money(l.defaultSalePrice!),
              ),
              kv('Ảnh, video', _mediaText(l.media)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _tabletReadOnlyTable(Receipt r) {
    TextStyle cell() => AppText.s(15, lh: 22);
    return FlexTable(
      columns: const [
        TableCol('Sản phẩm', flex: 200),
        TableCol('Trên phiếu', flex: 130, align: TextAlign.right),
        TableCol('Thực nhận', flex: 130, align: TextAlign.right),
        TableCol('Giá bán mặc định', flex: 190, align: TextAlign.right),
        TableCol('Giá báo', flex: 190, align: TextAlign.right),
        TableCol('Tình trạng', flex: 208),
      ],
      rows: [
        for (final l in r.lines)
          FlexTableRow(
            minHeight: 63,
            cells: [
              _nameBlock(l, l.packaging.label),
              Text(qty(l.expectedQty), style: cell()),
              Text(qty(l.receivedQty ?? 0), style: cell()),
              Text(
                l.defaultSalePrice == null
                    ? 'Chưa có'
                    : money(l.defaultSalePrice!),
                style: cell(),
              ),
              Text(
                l.baoPrice == null ? 'Chưa có' : money(l.baoPrice!),
                style: cell(),
              ),
              _lineStatusTag(l),
            ],
          ),
      ],
    );
  }

  Widget _lineStatusTag(ReceiptLine l) {
    if (l.receivedQty == null) {
      return const StatusTag('Chưa nhận', tone: TagTone.neutral);
    }
    if (l.receivedQty == 0) {
      return const StatusTag('Không về', tone: TagTone.orange);
    }
    return l.isShort
        ? StatusTag('Thiếu ${qty(l.shortage)} ${l.unit}', tone: TagTone.orange)
        : const StatusTag('Đủ');
  }

  Widget _readOnlyNote(Receipt r) {
    final shortNote = r.isShort ? ' Phần thiếu chờ đầu mối xác nhận.' : '';
    switch (r.state) {
      case ReceiptState.needsBaoPrice:
        final due = r.baoPriceDueAt;
        return Callout(
          'Sạp đã cập nhật nhận hàng, không sửa lại số nhận được. '
          'Còn ${r.baoMissingCount} dòng chưa có giá báo'
          '${due == null ? '' : ', hạn hết ngày ${date(due)}'}.$shortNote',
          tone: r.baoPriceOverdue ? CalloutTone.danger : CalloutTone.warn,
        );
      case ReceiptState.done when !r.isCompleted:
        return Callout(
          'Sạp đã nhận hàng và nhập đủ giá báo. Giá báo còn sửa được tới khi đầu mối hoàn tất phiếu.$shortNote',
        );
      case ReceiptState.cancelled:
        return const Callout(
          'Đầu mối đã hủy phiếu này.',
          tone: CalloutTone.warn,
        );
      default:
        return const Callout(
          'Phiếu đã hoàn tất: sạp đã nhận hàng và đầu mối đã chốt giá báo. Không sửa được số trên phiếu.',
        );
    }
  }

  // ---------------------------------------------------------------- Điện thoại

  Widget _phoneBody(ReceiptCheck c) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        for (var i = 0; i < c.lines.length; i++) ...[
          if (i > 0) const SizedBox(height: 10),
          _phoneLineCard(c, c.lines[i]),
        ],
        const SizedBox(height: 14),
        Callout(_checkHint(ref.watch(videoMaxMbProvider))),
      ],
    );
  }

  Widget _phoneLineCard(ReceiptCheck c, LineCheck l) {
    Widget fieldLabel(String text) => Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Text(
        text,
        style: AppText.s(12, c: AppColors.textSecondary, lh: 17.5),
      ),
    );
    final priceWarn = l.missingPrice || c.priceErrorLineId == l.line.id;
    return AppCard(
      attention: l.isShort,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: _nameBlock(l.line, lineSubtitle(l.line))),
              const SizedBox(width: 8),
              _FullCheck(
                value: l.isFull,
                size: 28,
                onChanged: (v) => _toggleFull(c, l, v),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(
                flex: 96,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    fieldLabel('Thực nhận'),
                    CompactNumberField(
                      controller: _receivedOf(l),
                      hint: 'Nhập số',
                      warn: l.isShort,
                      decimal: true,
                      onChanged: (t) => _onReceived(c, l, t),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                flex: 132,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    fieldLabel('Giá bán mặc định'),
                    CompactNumberField(
                      controller: _priceOf(l),
                      hint: 'Nhập giá',
                      warn: priceWarn,
                      inputFormatters: [MoneyInputFormatter()],
                      onChanged: (t) => _onPrice(c, l, t),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              MediaButton(
                label: l.mediaLabel,
                busy: l.uploading > 0,
                onTap: () => showLineMediaSheet(context, c.receipt, l.line),
              ),
            ],
          ),
          if (l.isShort) ...[
            const SizedBox(height: 9.5),
            Text(
              _shortageText(l),
              style: AppText.s(
                12.5,
                w: AppText.semibold,
                c: _shortText,
                lh: 18,
              ),
            ),
          ],
        ],
      ),
    );
  }

  // ---------------------------------------------------------------- Tablet

  Widget _tabletBody(ReceiptCheck c) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _tabletTable(c),
                const SizedBox(height: 14),
                Callout(_checkHint(ref.watch(videoMaxMbProvider))),
              ],
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
          child: Row(
            children: [
              Expanded(child: _summaryText(c, tablet: true)),
              const SizedBox(width: 16),
              AppButton(
                label: 'Cập nhật đã nhận hàng',
                icon: AppIcons.check,
                height: 52,
                onPressed: () => _submit(c),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _tabletTable(ReceiptCheck c) {
    return FlexTable(
      columns: const [
        TableCol('Sản phẩm', flex: 466),
        TableCol('Trên phiếu', flex: 257, align: TextAlign.right),
        TableCol('Đủ', flex: 158),
        TableCol('Thực nhận', flex: 363),
        TableCol('Giá bán mặc định', flex: 451),
        TableCol('Ảnh, video', flex: 396),
      ],
      rows: [
        for (final l in c.lines)
          FlexTableRow(
            minHeight: 73,
            color: l.isShort
                ? AppColors.attentionRow
                : l.isPending
                ? AppColors.subtle
                : AppColors.surface,
            cells: [
              _nameBlock(l.line, l.line.packaging.label),
              Text(
                qty(l.line.expectedQty),
                style: AppText.s(15, w: AppText.semibold, lh: 22),
              ),
              AppCheckbox(
                value: l.isFull,
                size: 30,
                onChanged: (v) => _toggleFull(c, l, v),
              ),
              SizedBox(
                width: 100,
                child: CompactNumberField(
                  controller: _receivedOf(l),
                  hint: 'Nhập số',
                  warn: l.isShort,
                  decimal: true,
                  onChanged: (t) => _onReceived(c, l, t),
                ),
              ),
              SizedBox(
                width: 130,
                child: CompactNumberField(
                  controller: _priceOf(l),
                  hint: 'Nhập giá',
                  warn: l.missingPrice || c.priceErrorLineId == l.line.id,
                  inputFormatters: [MoneyInputFormatter()],
                  onChanged: (t) => _onPrice(c, l, t),
                ),
              ),
              MediaButton(
                label: l.mediaLabel,
                busy: l.uploading > 0,
                onTap: () => showLineMediaSheet(context, c.receipt, l.line),
              ),
            ],
          ),
      ],
    );
  }

  // ---------------------------------------------------------------- Dùng chung

  /// Ảnh sản phẩm, tên và dòng phụ ("Bịch 10 kg, trên phiếu 50").
  Widget _nameBlock(ReceiptLine l, String sub) => ThumbRow(
    name: l.productName,
    url: l.imageUrl,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          l.productName,
          style: AppText.s(15, w: AppText.semibold, lh: 19.5),
        ),
        Text(sub, style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5)),
      ],
    ),
  );
}

/// "2 ảnh, 1 video" hoặc "Không có".
String _mediaText(List<ReceiptMedia> media) {
  final photos = media.where((m) => !m.isVideo).length;
  final videos = media.length - photos;
  final parts = [
    if (photos > 0) '$photos ảnh',
    if (videos > 0) '$videos video',
  ];
  return parts.isEmpty ? 'Không có' : parts.join(', ');
}

String _shortageText(LineCheck l) => l.received == 0
    ? 'Hàng không về, thiếu ${qty(l.line.expectedQty)} ${l.line.unit} so với phiếu'
    : 'Thiếu ${qty(l.shortage)} ${l.line.unit} so với phiếu';

/// "Đã kiểm 5 trên 6 dòng. 4 đủ, 1 thiếu, còn Hành lá."
Widget _summaryText(ReceiptCheck c, {required bool tablet}) {
  final full = c.full.length;
  final short = c.short.length;
  final pending = c.pending;
  final parts = [
    if (full > 0) tablet ? '$full dòng đủ' : '$full đủ',
    if (short > 0) tablet ? '$short dòng thiếu' : '$short thiếu',
    if (pending.isNotEmpty)
      'còn ${pending.map((l) => l.line.productName).join(', ')}',
  ];
  final size = tablet ? 15.0 : 14.0;
  final lh = tablet ? 22.0 : 20.5;
  return Text.rich(
    TextSpan(
      children: [
        TextSpan(
          text: 'Đã kiểm ${c.checkedCount} trên ${c.lines.length} dòng.',
          style: AppText.s(size, w: AppText.semibold, lh: lh),
        ),
        if (parts.isNotEmpty)
          TextSpan(
            text: ' ${parts.join(', ')}.',
            style: AppText.s(size, c: AppColors.textSecondary, lh: lh),
          ),
      ],
    ),
    maxLines: 2,
    overflow: TextOverflow.ellipsis,
  );
}

/// Ô tích "Đủ" kèm chữ, bấm cả cụm.
class _FullCheck extends StatelessWidget {
  const _FullCheck({
    required this.value,
    required this.onChanged,
    this.size = 28,
  });
  final bool value;
  final ValueChanged<bool> onChanged;
  final double size;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => onChanged(!value),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          AppCheckbox(value: value, size: size, onChanged: onChanged),
          const SizedBox(width: 8),
          Text('Đủ', style: AppText.s(14.5, w: AppText.medium, lh: 21)),
        ],
      ),
    );
  }
}

/// Thanh dưới của C02 trên điện thoại: dòng tóm tắt và nút cập nhật.
class _PhoneSubmitBar extends StatelessWidget {
  const _PhoneSubmitBar({required this.check, required this.onSubmit});
  final ReceiptCheck check;
  final VoidCallback onSubmit;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 11.5, 16, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _summaryText(check, tablet: false),
              const SizedBox(height: 10.5),
              AppButton(
                label: 'Cập nhật đã nhận hàng',
                icon: AppIcons.check,
                height: 54,
                expand: true,
                onPressed: onSubmit,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
