import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import 'customers_api.dart';
import 'customers_data.dart';
import 'widgets/customer_widgets.dart';

/// E04 Đảo thu nợ: hộp giữa màn (điện thoại 346, tablet 500), bắt buộc nhập lý do.
/// Gửi `POST /collections/{id}/reverse`. Trả về kết quả (khách với nợ mới), hoặc null nếu hủy.
///
/// [openShiftId]: ca đang mở, để nói rõ vì sao lần thu này chỉ đảo được.
Future<CollectionResult?> showReverseCollection(
  BuildContext context,
  WholesaleCustomer customer,
  DebtCollection collection, {
  int? openShiftId,
}) {
  return showDialog<CollectionResult>(
    context: context,
    barrierColor: AppColors.scrim,
    builder: (_) => _ReverseDialog(
      customer: customer,
      collection: collection,
      openShiftId: openShiftId,
    ),
  );
}

class _ReverseDialog extends ConsumerStatefulWidget {
  const _ReverseDialog({
    required this.customer,
    required this.collection,
    this.openShiftId,
  });
  final WholesaleCustomer customer;
  final DebtCollection collection;
  final int? openShiftId;

  @override
  ConsumerState<_ReverseDialog> createState() => _ReverseDialogState();
}

class _ReverseDialogState extends ConsumerState<_ReverseDialog> {
  final _reason = TextEditingController();

  /// Lỗi dưới ô lý do: chưa nhập, hoặc lỗi máy chủ trả về.
  String? _error;
  bool _saving = false;

  /// Mã chống ghi hai lần: tạo khi bấm đảo, giữ tới khi thành công.
  String? _idempotencyKey;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_saving) return;
    if (_reason.text.trim().isEmpty) {
      setState(() => _error = 'Nhập lý do đảo để lưu lịch sử');
      return;
    }
    final key = _idempotencyKey ??= ApiClient.newIdempotencyKey();
    setState(() {
      _saving = true;
      _error = null;
    });
    final actions = ref.read(customerActionsProvider);
    try {
      final result = await actions.reverseCollection(
        widget.collection.id,
        _reason.text,
        idempotencyKey: key,
      );
      if (!mounted) return;
      Navigator.of(context).pop(result);
    } on ApiException catch (e) {
      if (!mounted) return;
      // Lần thu đã đảo ở máy khác: tải lại sổ phía sau.
      if (isStaleLedgerError(e)) actions.ledgerChanged();
      setState(() {
        _saving = false;
        _error = e.fieldError('reason') ?? e.message;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = errorText(e);
      });
    }
  }

  /// Câu giải thích: lần thu của ca đã chốt, hoặc sinh từ tiền dư của đơn, chỉ đảo được.
  String get _why {
    final c = widget.collection;
    const tail = 'Bút toán đảo ghi vào ca đang mở và có lưu lịch sử.';
    if (c.saleId != null) {
      return 'Lần thu này sinh ra từ tiền dư lúc thanh toán đơn nên không sửa được, chỉ đảo. $tail';
    }
    if (widget.openShiftId != null && c.shiftId != widget.openShiftId) {
      return 'Lần thu này thuộc ca đã chốt nên không sửa được, chỉ đảo. $tail';
    }
    return 'Đảo là bỏ hẳn lần thu này, nợ của khách tăng lại. $tail';
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final amount = widget.collection.amount;
    final (warnBg, warnFg) = StatusTag.colors(TagTone.warn);

    final icon = Container(
      width: 48,
      height: 48,
      decoration: BoxDecoration(color: warnBg, shape: BoxShape.circle),
      alignment: Alignment.center,
      child: AppIcon(AppIcons.undo, size: 22, color: warnFg),
    );
    final title = Text(
      'Đảo lần thu nợ ngày ${dayMonth(widget.collection.createdAt)}?',
      style: AppText.s(
        tablet ? 19 : 18.5,
        w: AppText.semibold,
        lh: tablet ? 24.5 : 24,
      ),
    );
    final message = Text(
      _why,
      style: AppText.s(15, c: AppColors.textLabel, lh: 22.5),
    );

    final body = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (tablet)
          Row(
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
          )
        else ...[
          Align(alignment: Alignment.centerLeft, child: icon),
          const SizedBox(height: 14),
          title,
          const SizedBox(height: 5.5),
          message,
        ],
        SizedBox(height: tablet ? 16 : 14.5),
        SummaryBox(
          lines: [
            SummaryLine('Số tiền đã thu', money(amount)),
            SummaryLine(
              tablet ? 'Nợ của khách sau khi đảo' : 'Nợ sau khi đảo',
              money(widget.customer.debt + amount),
            ),
          ],
        ),
        SizedBox(height: tablet ? 15.5 : 13.5),
        const FieldLabel('Lý do'),
        AppTextField(
          controller: _reason,
          height: 48,
          hint: tablet
              ? 'Ví dụ: ghi nhầm khách, nhập sai số tiền'
              : 'Ví dụ: ghi nhầm khách',
          error: _error != null,
          enabled: !_saving,
          textInputAction: TextInputAction.done,
          onChanged: (_) {
            if (_error != null) setState(() => _error = null);
          },
          onSubmitted: (_) => _submit(),
        ),
        if (_error != null) FieldHint(_error!, error: true),
        SizedBox(height: tablet ? 16 : 14),
        Row(
          children: [
            Expanded(
              child: AppButton(
                label: 'Hủy',
                variant: ButtonVariant.secondary,
                onPressed: _saving ? null : () => Navigator.of(context).pop(),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: AppButton(
                label: 'Đảo thu nợ',
                loading: _saving,
                onPressed: _submit,
              ),
            ),
          ],
        ),
      ],
    );

    final radius = tablet ? AppRadius.dialog : kPhoneDialogRadius;
    return Dialog(
      backgroundColor: Colors.transparent,
      elevation: 0,
      insetPadding: EdgeInsets.symmetric(
        horizontal: tablet ? 40 : 22,
        vertical: 24,
      ),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: tablet ? 500 : 346),
        child: Container(
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(radius),
            boxShadow: const [
              BoxShadow(
                color: kDialogShadow,
                offset: Offset(0, 24),
                blurRadius: 32,
              ),
            ],
          ),
          clipBehavior: Clip.antiAlias,
          child: SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(
              tablet ? 22 : 18,
              tablet ? 22 : 20,
              tablet ? 22 : 18,
              tablet ? 22 : 18,
            ),
            child: body,
          ),
        ),
      ),
    );
  }
}
