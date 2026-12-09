import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'receive_api.dart';
import 'receive_data.dart';
import 'widgets/receive_widgets.dart';

/// Bóng hộp thoại C03: 0 24 32 rgba(16,41,31,.32).
const _dialogShadow = BoxShadow(
  color: Color(0x5210291F),
  offset: Offset(0, 24),
  blurRadius: 32,
);

/// Trang trong suốt của `/nhan-hang/:id/xac-nhan`: hộp xác nhận nổi trên màn C02.
Page<void> confirmReceiptPage(GoRouterState state) =>
    CustomTransitionPage<void>(
      key: state.pageKey,
      opaque: false,
      barrierDismissible: true,
      barrierColor: AppColors.scrim,
      barrierLabel: 'Đóng',
      transitionDuration: const Duration(milliseconds: 180),
      reverseTransitionDuration: const Duration(milliseconds: 140),
      child: ConfirmReceiptDialog(id: state.pathParameters['id']!),
      transitionsBuilder: (context, animation, _, child) {
        final curved = CurvedAnimation(
          parent: animation,
          curve: Curves.easeOutCubic,
        );
        return FadeTransition(
          opacity: curved,
          child: ScaleTransition(
            scale: Tween(begin: 0.96, end: 1.0).animate(curved),
            child: child,
          ),
        );
      },
    );

/// C03 Xác nhận đã nhận hàng: gửi `POST /receipts/{id}/receive` với số đã kiểm ở C02.
/// Điện thoại: hộp giữa rộng 346, biểu tượng trên tiêu đề. Tablet: hộp 500, biểu tượng bên trái.
class ConfirmReceiptDialog extends StatefulWidget {
  const ConfirmReceiptDialog({super.key, required this.id});

  /// Id phiếu trên đường dẫn.
  final String id;

  @override
  State<ConfirmReceiptDialog> createState() => _ConfirmReceiptDialogState();
}

class _ConfirmReceiptDialogState extends State<ConfirmReceiptDialog> {
  late final int? _id = int.tryParse(widget.id);
  final _checks = ReceiptChecks.instance;

  /// Tạo khi bấm Cập nhật lần đầu, giữ tới khi thành công để gửi lại khi mất mạng.
  String? _idempotencyKey;
  bool _sending = false;
  String? _error;
  Object? _loadError;

  /// Tự tải phiếu và thấy phiếu không còn chờ nhận.
  bool _notWaiting = false;

  /// Bản kiểm đang hiện; giữ lại để hộp không trống lúc đóng sau khi nhận xong.
  ReceiptCheck? _last;

  @override
  void initState() {
    super.initState();
    // Mở thẳng đường dẫn: màn C02 bên dưới cũng đang tải, tải luôn ở đây để hộp có dữ liệu.
    if (_id != null && _checks.of(_id) == null) _load();
  }

  Future<void> _load() async {
    try {
      final r = await fetchReceipt(_id!);
      if (!mounted) return;
      if (r.state == ReceiptState.needsReceive) {
        _checks.attach(r);
      } else {
        _checks.discard(r.id);
      }
      setState(() {
        _loadError = null;
        _notWaiting = r.state != ReceiptState.needsReceive;
      });
    } catch (e) {
      if (mounted) setState(() => _loadError = e);
    }
  }

  void _close() => goBack(context, '/nhan-hang/${widget.id}');

  Future<void> _confirm(ReceiptCheck c) async {
    final key = _idempotencyKey ??= ApiClient.newIdempotencyKey();
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final r = await receiveReceipt(
        c.receipt,
        c.payload(),
        idempotencyKey: key,
      );
      _idempotencyKey = null;
      _checks.discard(r.id);
      _refreshBadges();
      if (!mounted) {
        receiptsChanged();
        return;
      }
      showToast(
        context,
        r.shortLinesCount > 0
            ? 'Đã cập nhật nhận hàng ${r.code}. Tồn kho đã tăng, phần thiếu chờ đầu mối xác nhận.'
            : 'Đã cập nhật nhận hàng ${r.code}. Tồn kho của sạp đã tăng.',
      );
      context.go(
        r.state == ReceiptState.needsBaoPrice
            ? '/nhan-hang/${r.id}/gia-bao'
            : '/nhan-hang',
      );
      // Báo danh sách tải lại sau khi đổi trang: lúc đó C02 đã đóng, không tải lại
      // rồi tạo lại bản kiểm của phiếu vừa nhận.
      WidgetsBinding.instance.addPostFrameCallback((_) => receiptsChanged());
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isNetwork) {
        // Giữ mã cũ: bấm lại sẽ gửi đúng lệnh này, máy chủ không nhận hai lần.
        setState(() => _error = e.message);
        return;
      }
      _idempotencyKey = null;
      switch (e.code) {
        case 'DEFAULT_PRICE_REQUIRED':
          c.priceErrorLineId = (e.meta['line_id'] as num?)?.toInt();
          c.touch();
          showToast(context, e.message);
          _close();
        case 'RECEIPT_LINES_INCOMPLETE':
          showToast(context, e.message);
          receiptsChanged();
          _close();
        default:
          if (e.isConflict || e.status == 410) {
            // Phiếu đã nhận ở máy khác, đầu mối vừa sửa hoặc hủy phiếu: tải lại C02.
            showToast(context, e.message);
            receiptsChanged();
            _close();
          } else {
            setState(() => _error = e.message);
          }
      }
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _refreshBadges() async {
    try {
      await AppSession.instance.refreshBadges();
    } on Exception {
      // Số trên nút Nhận hàng sẽ đúng lại ở lần tải sau.
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: _checks,
      builder: (context, _) {
        final c = (_id == null ? null : _checks.of(_id)) ?? _last;
        if (c == null) return _frame(context, _placeholder(context));
        _last = c;
        return ListenableBuilder(
          listenable: c,
          builder: (context, _) => _frame(context, _content(context, c)),
        );
      },
    );
  }

  /// Chưa có bản kiểm: đang tải, lỗi tải, hoặc phiếu không còn chờ nhận.
  List<Widget> _placeholder(BuildContext context) {
    final tablet = isTablet(context);
    final (String title, String message) = switch (_loadError) {
      _ when _id == null => (
        'Không tìm thấy phiếu',
        'Phiếu này không có trong danh sách phiếu nhập của sạp.',
      ),
      final Object e => ('Không tải được phiếu', errorText(e)),
      null when _notWaiting => (
        'Phiếu đã cập nhật',
        'Phiếu không còn chờ nhận hàng nên không cập nhật lại được.',
      ),
      null => ('', ''),
    };
    if (title.isEmpty) {
      return const [
        SizedBox(height: 24),
        Center(child: AppSpinner(size: 28)),
        SizedBox(height: 24),
      ];
    }
    return [
      _header(tablet, title, message),
      SizedBox(height: tablet ? 16 : 14),
      AppButton(
        label: 'Đóng',
        variant: ButtonVariant.secondary,
        onPressed: _close,
      ),
    ];
  }

  List<Widget> _content(BuildContext context, ReceiptCheck c) {
    final tablet = isTablet(context);
    final pending = c.pending;
    if (pending.isNotEmpty) {
      return [
        _header(
          tablet,
          'Còn dòng chưa kiểm',
          'Tích Đủ hoặc nhập số thực nhận cho ${pending.map((l) => l.line.productName).join(', ')} '
              'rồi mới cập nhật. Hàng không về thì nhập 0.',
        ),
        SizedBox(height: tablet ? 16 : 14),
        AppButton(label: 'Kiểm tiếp', onPressed: _close),
      ];
    }
    return [
      _header(
        tablet,
        'Cập nhật đã nhận hàng?',
        'Tồn kho của sạp tăng ngay theo số thực nhận. Sau khi cập nhật, sạp không sửa lại số nhận trên phiếu được.',
      ),
      SizedBox(height: tablet ? 16 : 14),
      KeyValueBox(rows: _rows(c, tablet), labelMaxWidth: tablet ? 200 : 96),
      if (_error != null) ...[
        SizedBox(height: tablet ? 14 : 12),
        Callout(_error!, tone: CalloutTone.danger),
      ],
      SizedBox(height: tablet ? 16 : 14),
      Row(
        children: [
          Expanded(
            child: AppButton(
              label: 'Hủy',
              variant: ButtonVariant.secondary,
              onPressed: _sending ? null : _close,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: AppButton(
              label: _error != null ? 'Thử lại' : 'Cập nhật',
              loading: _sending,
              onPressed: () => _confirm(c),
            ),
          ),
        ],
      ),
    ];
  }

  Widget _header(bool tablet, String titleText, String messageText) {
    final title = Text(
      titleText,
      style: AppText.s(
        tablet ? 19 : 18.5,
        w: AppText.semibold,
        lh: tablet ? 24.5 : 24,
      ),
    );
    final message = Text(
      messageText,
      style: AppText.s(15, c: AppColors.textLabel, lh: 22.5),
    );
    const icon = _AlertCircle();
    if (tablet) {
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          icon,
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [title, const SizedBox(height: 4), message],
            ),
          ),
        ],
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Align(alignment: Alignment.centerLeft, child: icon),
        const SizedBox(height: 14),
        title,
        const SizedBox(height: 5.5),
        message,
      ],
    );
  }

  Widget _frame(BuildContext context, List<Widget> children) {
    final tablet = isTablet(context);
    return SafeArea(
      child: Center(
        child: Padding(
          padding: EdgeInsets.all(tablet ? 24 : 22),
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: tablet ? 500 : 346),
            child: DecoratedBox(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(
                  tablet ? AppRadius.dialog : 20,
                ),
                boxShadow: const [_dialogShadow],
              ),
              child: Material(
                color: Colors.white,
                borderRadius: BorderRadius.circular(
                  tablet ? AppRadius.dialog : 20,
                ),
                clipBehavior: Clip.antiAlias,
                child: SingleChildScrollView(
                  padding: tablet
                      ? const EdgeInsets.all(22)
                      : const EdgeInsets.fromLTRB(18, 20, 18, 18),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: children,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  List<(String, String)> _rows(ReceiptCheck c, bool tablet) {
    final short = c.short;
    String unit(LineCheck l) => l.line.unit;
    return [
      ('Dòng đủ', '${c.full.length} dòng'),
      (
        'Dòng thiếu',
        short.isEmpty
            ? 'Không có'
            : short
                  .map(
                    (l) => l.received == 0
                        ? '${l.line.productName}, không về (0 trên ${qty(l.line.expectedQty)} ${unit(l)})'
                        : tablet
                        ? '${l.line.productName}, nhận ${qty(l.received!)} trên ${qty(l.line.expectedQty)} ${unit(l)}'
                        : '${l.line.productName}, ${qty(l.received!)} trên ${qty(l.line.expectedQty)} ${unit(l)}',
                  )
                  .join('\n'),
      ),
      (
        'Sau khi cập nhật',
        short.isEmpty
            ? (tablet
                  ? 'Phiếu chuyển sang chờ nhập giá báo'
                  : 'Chờ nhập giá báo')
            : (tablet
                  ? 'Phiếu chờ đầu mối xác nhận phần thiếu'
                  : 'Chờ đầu mối xác nhận phần thiếu'),
      ),
    ];
  }
}

/// Vòng vàng 48 có dấu cảnh báo (màu nhãn "warn").
class _AlertCircle extends StatelessWidget {
  const _AlertCircle();

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = StatusTag.colors(TagTone.warn);
    return Container(
      width: 48,
      height: 48,
      decoration: BoxDecoration(color: bg, shape: BoxShape.circle),
      alignment: Alignment.center,
      child: AppIcon(AppIcons.alert, size: 22, color: fg),
    );
  }
}
