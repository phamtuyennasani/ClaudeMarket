import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/payment_method.dart';
import '../../data/session.dart';
import '../../data/transfer_qr.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../../widgets/payment_proofs.dart';
import '../../widgets/transfer_qr.dart';
import 'customers_api.dart';
import 'customers_data.dart';

/// E03 Thu nợ: ngăn trượt dưới (điện thoại) hoặc hộp giữa 760 có bàn phím số (tablet).
/// Truyền [edit] để sửa số tiền một lần thu trong ca đang mở (`PUT /collections/{id}`);
/// kèm [onReverse] thì hộp có thêm nút "Đảo lần thu này" (đóng hộp rồi gọi [onReverse]).
/// Thu mới đã lên máy chủ thì mở tiếp hộp "Đã ghi lần thu" để thêm ảnh chứng minh thanh toán.
/// Trả về kết quả đã lưu (khách với nợ mới), hoặc null nếu hủy.
Future<CollectionResult?> showCollectDebt(
  BuildContext context,
  WholesaleCustomer customer, {
  DebtCollection? edit,
  VoidCallback? onReverse,
}) async {
  final key = GlobalKey<_CollectBodyState>();
  final saving = ValueNotifier(false);
  final tablet = isTablet(context);
  var reverse = false;
  final result = await showAppModal<CollectionResult>(
    context,
    title: edit == null ? 'Thu nợ' : 'Sửa lần thu',
    subtitle: customer.name,
    tabletWidth: 760,
    builder: (ctx) => _CollectBody(
      key: key,
      customer: customer,
      edit: edit,
      saving: saving,
      onReverse: edit != null && edit.canReverse && onReverse != null
          ? () {
              reverse = true;
              Navigator.of(ctx).pop();
            }
          : null,
    ),
    footer: (ctx) => ValueListenableBuilder<bool>(
      valueListenable: saving,
      builder: (ctx, busy, _) => ModalFooter(
        actions: [
          AppButton(
            label: 'Hủy',
            variant: ButtonVariant.secondary,
            onPressed: busy ? null : () => Navigator.of(ctx).pop(),
          ),
          AppButton(
            label: edit == null ? 'Lưu lần thu' : 'Lưu thay đổi',
            icon: tablet ? AppIcons.check : null,
            loading: busy,
            onPressed: () => key.currentState?.submit(),
          ),
        ],
      ),
    ),
  );
  if (reverse) onReverse?.call();
  final saved = result?.collection;
  if (edit == null && result != null && saved != null && context.mounted) {
    await _showCollected(context, customer, result, saved);
  }
  return result;
}

/// Hộp "Đã ghi lần thu" sau khi thu mới: thêm được ảnh chứng minh thanh toán. Thu bằng chuyển
/// khoản thì giờ lần thu đã có mã thật nên hiện mã QR có mã đó và chờ tiền về.
Future<void> _showCollected(
  BuildContext context,
  WholesaleCustomer customer,
  CollectionResult result,
  DebtCollection saved,
) async {
  const title = 'Đã ghi lần thu';
  final target = TransferTarget.collection(saved.id);
  final code = saved.code;
  final subtitle = code == null ? customer.name : '$code, ${customer.name}';
  final proofs = PaymentProofsBlock(target: target, saved: saved.proofs);
  final hasBank =
      ProviderScope.containerOf(
        context,
        listen: false,
      ).read(sessionProvider).bank !=
      null;
  if (saved.method == SalePaymentMethod.transfer && code != null && hasBank) {
    await showTransferWait(
      context,
      title: title,
      subtitle: subtitle,
      target: target,
      code: code,
      amount: saved.amount,
      extra: proofs,
    );
    return;
  }
  await showAppModal<void>(
    context,
    title: title,
    subtitle: subtitle,
    tabletWidth: 520,
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SummaryBox(
          lines: [
            SummaryLine('Số tiền thu', money(saved.amount), emphasis: true),
            SummaryLine('Hình thức trả', saved.method.label),
            SummaryLine('Nợ còn lại', money(result.customer.debt)),
          ],
        ),
        const SizedBox(height: 12),
        proofs,
      ],
    ),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          key: const Key('collected-close'),
          label: 'Xong',
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    ),
  );
}

class _CollectBody extends ConsumerStatefulWidget {
  const _CollectBody({
    super.key,
    required this.customer,
    required this.saving,
    this.edit,
    this.onReverse,
  });
  final WholesaleCustomer customer;
  final DebtCollection? edit;
  final ValueNotifier<bool> saving;

  /// Bỏ hẳn lần thu đang sửa (đảo thu nợ).
  final VoidCallback? onReverse;

  @override
  ConsumerState<_CollectBody> createState() => _CollectBodyState();
}

class _CollectBodyState extends ConsumerState<_CollectBody> {
  late final _amount = TextEditingController(
    text: widget.edit == null ? '' : number(widget.edit!.amount),
  );
  late final _note = TextEditingController(text: widget.edit?.note);
  bool _showEmptyError = false;

  /// Khách trả nợ bằng tiền mặt hay chuyển khoản; sửa lần thu thì lấy hình thức cũ.
  late SalePaymentMethod _method =
      widget.edit?.method ?? SalePaymentMethod.cash;

  /// Lỗi máy chủ trả về (vượt nợ, lần thu đã đảo, mất mạng...), hiện dưới ô số tiền.
  String? _serverError;

  /// Nợ tối đa máy chủ báo lại khi nợ đã đổi ở máy khác (`COLLECTION_EXCEEDS_DEBT`).
  int? _serverMax;

  /// Mã chống ghi hai lần khi sửa lần thu: tạo khi bấm lưu, giữ tới khi thành công.
  /// Thu mới thì mã nằm trong giao dịch của hàng chờ gửi.
  String? _idempotencyKey;

  /// Nợ tối đa được thu: khi sửa thì cộng lại số của lần thu đang sửa.
  int get _maxDebt =>
      _serverMax ??
      widget.customer.debt + (widget.edit == null ? 0 : widget.edit!.amount);
  int get _value => parseMoney(_amount.text);
  bool get _tooMuch => _value > _maxDebt;
  bool get _saving => widget.saving.value;

  /// Thu mới bằng chuyển khoản: nhắc mã QR hiện sau khi lưu. Sửa lần thu thì không (khách
  /// đã chuyển số cũ).
  bool get _transferHint =>
      widget.edit == null && _method == SalePaymentMethod.transfer;

  /// Lần thu đang sửa là chuyển khoản có mã (và vựa có tài khoản nhận tiền): cho mở lại mã QR.
  DebtCollection? get _qrOfEdit {
    final e = widget.edit;
    if (e == null ||
        e.method != SalePaymentMethod.transfer ||
        e.code == null ||
        e.saleId != null ||
        ref.watch(sessionProvider.select((s) => s.bank)) == null) {
      return null;
    }
    return e;
  }

  @override
  void dispose() {
    _amount.dispose();
    _note.dispose();
    super.dispose();
  }

  void _set(int value) {
    final text = value == 0 ? '' : number(value);
    _amount.value = TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
    _onEdited();
  }

  void _onEdited() => setState(() {
    _showEmptyError = false;
    _serverError = null;
  });

  void _onKey(String key) {
    if (_saving) return;
    final digits = _amount.text.replaceAll(RegExp(r'[^0-9]'), '');
    final next = switch (key) {
      'del' => digits.isEmpty ? '' : digits.substring(0, digits.length - 1),
      '000' => digits.isEmpty ? '' : '${digits}000',
      _ => digits == '0' ? key : '$digits$key',
    };
    if (next.length > 12) return;
    _set(next.isEmpty ? 0 : int.parse(next));
  }

  Future<void> submit() async {
    if (_saving) return;
    final value = _value;
    if (value <= 0) {
      setState(() => _showEmptyError = true);
      return;
    }
    if (_tooMuch) {
      setState(() {});
      return;
    }
    widget.saving.value = true;
    setState(() => _serverError = null);
    final actions = ref.read(customerActionsProvider);
    try {
      final edit = widget.edit;
      final note = _note.text.trim();
      final result = edit == null
          ? await actions.collectDebt(
              widget.customer,
              value,
              method: _method,
              note: note,
            )
          : await actions.editCollection(
              edit.id,
              value,
              idempotencyKey: _idempotencyKey ??= ApiClient.newIdempotencyKey(),
              method: _method,
              // Không đổi thì không gửi, máy chủ giữ ghi chú cũ.
              note: note == (edit.note ?? '') ? null : note,
            );
      if (!mounted) return;
      Navigator.of(context).pop(result);
    } on ApiException catch (e) {
      if (!mounted) return;
      widget.saving.value = false;
      // Nợ hoặc lần thu đã đổi ở máy khác: tải lại sổ và danh sách phía sau.
      if (isStaleLedgerError(e)) actions.ledgerChanged();
      if (e.code == 'IDEMPOTENCY_KEY_REUSED') {
        // Lần bấm trước (mất phản hồi) đã lưu với số khác: đóng hộp, xem lại sổ.
        showToast(
          context,
          'Lần thu trước đã được lưu. Xem lại sổ nợ rồi làm tiếp.',
        );
        Navigator.of(context).pop();
        return;
      }
      setState(() {
        _serverError = e.message;
        if (e.code == 'COLLECTION_EXCEEDS_DEBT') {
          _serverMax =
              e.meta.integerOrNull('max_amount') ??
              e.meta.integerOrNull('debt_balance');
        }
      });
    } catch (e) {
      if (!mounted) return;
      widget.saving.value = false;
      setState(() => _serverError = errorText(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final value = _value;
    final error = _tooMuch || _showEmptyError || _serverError != null;
    final hint =
        _serverError ??
        (_tooMuch
            ? 'Không thu quá số nợ hiện tại (${money(_maxDebt)})'
            : _showEmptyError
            ? 'Nhập số tiền thu'
            : 'Không thu quá số nợ hiện tại');

    final presets = <(String, int)>[
      ('Thu hết ${money(_maxDebt)}', _maxDebt),
      for (final v in const [5000000, 3000000, 1000000])
        if (v < _maxDebt) (money(v), v),
    ];

    final form = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        SummaryBox(
          lines: [
            SummaryLine(
              widget.edit == null ? 'Nợ hiện tại' : 'Nợ trước lần thu này',
              money(_maxDebt),
              emphasis: true,
            ),
          ],
        ),
        const SizedBox(height: 12),
        const FieldLabel('Hình thức trả'),
        SegmentedTabs<SalePaymentMethod>(
          options: SalePaymentMethod.values,
          selected: _method,
          labelOf: (m) => m.label,
          onChanged: (m) {
            if (!_saving) setState(() => _method = m);
          },
        ),
        const SizedBox(height: 11),
        const FieldLabel('Số tiền thu'),
        AppTextField(
          controller: _amount,
          height: tablet ? 60 : 58,
          fontSize: tablet ? 26 : 24,
          fontWeight: AppText.semibold,
          textAlign: TextAlign.right,
          keyboardType: TextInputType.number,
          inputFormatters: [MoneyInputFormatter()],
          forceFocusStyle: !error,
          error: error,
          onChanged: (_) => _onEdited(),
          onSubmitted: (_) => submit(),
        ),
        FieldHint(hint, error: error),
        const SizedBox(height: 12.5),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final (label, v) in presets)
              ChoiceChipButton(
                label: label,
                height: 44,
                selected: value == v,
                onTap: () => _set(v),
              ),
          ],
        ),
        const SizedBox(height: 12),
        const FieldLabel('Ghi chú thu nợ'),
        NoteField(
          key: const Key('collect-note'),
          controller: _note,
          hint: 'Ai trả, không bắt buộc',
          enabled: !_saving,
        ),
        const SizedBox(height: 12),
        if (_transferHint) ...[
          const TransferQrHint(saveLabel: 'Lưu lần thu', document: 'mã thu nợ'),
          const SizedBox(height: 12),
        ],
        // Sửa lần thu chuyển khoản: mở lại mã QR của lần thu (khách chưa quét kịp).
        if (_qrOfEdit case final e?) ...[
          Align(
            alignment: Alignment.centerLeft,
            child: AppButton(
              key: const Key('collect-show-qr'),
              label: 'Hiện mã QR của lần thu này',
              variant: ButtonVariant.secondary,
              height: 40,
              fontSize: 14.5,
              padding: const EdgeInsets.symmetric(horizontal: 14),
              onPressed: _saving
                  ? null
                  : () => showTransferWait(
                      context,
                      title: 'Mã QR chuyển khoản',
                      subtitle: '${e.code}, ${widget.customer.name}',
                      target: TransferTarget.collection(e.id),
                      code: e.code!,
                      amount: e.amount,
                    ),
            ),
          ),
          const SizedBox(height: 12),
        ],
        SummaryBox(
          lines: [
            SummaryLine(
              'Nợ còn lại sau khi thu',
              money((_maxDebt - value).clamp(0, _maxDebt)),
              emphasis: true,
            ),
          ],
        ),
      ],
    );

    const note =
        'Lần thu ghi vào ca đang mở. Trong ca thì sửa được; sau khi chốt ca, muốn bỏ phải đảo thu nợ.';
    final reverse = widget.onReverse == null
        ? null
        : Align(
            alignment: Alignment.centerLeft,
            child: AppButton(
              label: 'Đảo lần thu này',
              icon: AppIcons.undo,
              variant: ButtonVariant.ghost,
              height: 40,
              padding: EdgeInsets.zero,
              onPressed: _saving ? null : widget.onReverse,
            ),
          );

    if (!tablet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          form,
          const SizedBox(height: 11.5),
          Text(
            note,
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19.5),
          ),
          ?reverse,
        ],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(width: 446, child: form),
            const SizedBox(width: 20),
            Expanded(child: NumberPad(onKey: _onKey, keyHeight: 54, gap: 8)),
          ],
        ),
        const SizedBox(height: 13),
        Text(note, style: AppText.s(13, c: AppColors.textSecondary, lh: 19)),
        ?reverse,
      ],
    );
  }
}
