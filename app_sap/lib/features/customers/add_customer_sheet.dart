import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/riverpod.dart';
import '../../data/offline/outbox.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'customers_api.dart';
import 'customers_data.dart';

/// E05 Thêm khách sỉ: ngăn trượt dưới (điện thoại) hoặc hộp giữa 600 (tablet).
/// Gửi `POST /customers`; truyền [edit] để sửa tên, điện thoại, ghi chú (`PATCH /customers/{id}`).
/// Hộp sửa còn có nút ngừng khách, hoặc mở lại khách đã ngừng (`is_active`).
///
/// Mất mạng thì khách mới được ghi trên máy với mã tạm ([WholesaleCustomer.isLocal]), có mạng
/// app tự gửi. [pending] là giao dịch thêm khách còn trên máy mà chưa tới máy chủ: hộp mở sẵn
/// tên, điện thoại, ghi chú của khách đó để sửa trước khi gửi (màn Chờ gửi).
/// Trả về khách vừa lưu, hoặc null nếu hủy.
Future<WholesaleCustomer?> showAddCustomer(
  BuildContext context, {
  WholesaleCustomer? edit,
  OutboxOp? pending,
}) {
  assert(edit == null || pending == null);
  final key = GlobalKey<_AddCustomerBodyState>();
  final saving = ValueNotifier(false);
  final tablet = isTablet(context);
  final adding = edit == null && pending == null;
  return showAppModal<WholesaleCustomer>(
    context,
    title: adding ? 'Thêm khách sỉ' : 'Sửa thông tin khách',
    subtitle: adding
        ? 'Khách của ${context.providers.read(sessionProvider).stallName}, được mua nợ'
        : edit?.name ?? pending!.customerName,
    tabletWidth: 600,
    builder: (_) => _AddCustomerBody(
      key: key,
      edit: edit,
      pending: pending,
      saving: saving,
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
            label: adding ? 'Thêm khách' : 'Lưu thay đổi',
            icon: tablet ? AppIcons.check : null,
            loading: busy,
            onPressed: () => key.currentState?.submit(),
          ),
        ],
      ),
    ),
  );
}

class _AddCustomerBody extends ConsumerStatefulWidget {
  const _AddCustomerBody({
    super.key,
    required this.saving,
    this.edit,
    this.pending,
  });
  final WholesaleCustomer? edit;

  /// Giao dịch thêm khách chưa tới máy chủ đang được sửa.
  final OutboxOp? pending;
  final ValueNotifier<bool> saving;

  @override
  ConsumerState<_AddCustomerBody> createState() => _AddCustomerBodyState();
}

class _AddCustomerBodyState extends ConsumerState<_AddCustomerBody> {
  /// Khách đang sửa: khách của máy chủ, hoặc khách của giao dịch thêm khách chưa gửi.
  late final WholesaleCustomer? _initial =
      widget.edit ??
      switch (widget.pending?.info.objOrNull('customer')) {
        final j? => WholesaleCustomer.fromJson(j),
        null => null,
      };
  late final _name = TextEditingController(text: _initial?.name ?? '');
  late final _phone = TextEditingController(text: _initial?.phoneLabel ?? '');
  late final _note = TextEditingController(text: _initial?.note ?? '');
  String? _nameError;
  String? _phoneError;
  String? _noteError;

  /// Lỗi không gắn với ô nào (mất mạng...).
  String? _formError;

  /// Mã chống ghi hai lần: tạo khi bấm thêm, giữ tới khi thành công.
  String? _idempotencyKey;

  /// Đang gửi lệnh ngừng hoặc mở lại khách.
  bool _toggling = false;

  /// Máy chủ từ chối ngừng hoặc mở lại (khách còn nợ, mất mạng).
  String? _activeError;

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    _note.dispose();
    super.dispose();
  }

  /// Ngừng khách (hỏi lại trước) hoặc mở lại khách đã ngừng: `PATCH /customers/{id}` chỉ với
  /// `is_active`, các ô đang sửa dở không gửi kèm. Xong thì đóng hộp, trả khách vừa lưu.
  Future<void> _setActive(WholesaleCustomer c, bool active) async {
    if (_toggling || widget.saving.value) return;
    if (!active) {
      final ok = await showConfirm(
        context,
        title: 'Ngừng khách ${c.name}?',
        message:
            'Khách sẽ không còn trong danh sách chọn khi bán. Sổ nợ và các đơn cũ '
            'vẫn giữ nguyên. Cần bán lại thì tìm khách ở tab Tất cả rồi mở lại.',
        confirmLabel: 'Ngừng khách',
        danger: true,
      );
      if (!ok || !mounted) return;
    }
    setState(() {
      _toggling = true;
      _activeError = null;
    });
    try {
      final saved = await ref
          .read(customerActionsProvider)
          .setCustomerActive(c.id, active);
      if (!mounted) return;
      Navigator.of(context).pop(saved);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _toggling = false;
        _activeError = errorText(e);
      });
    }
  }

  /// Nút ngừng hoặc mở lại khách ở cuối hộp sửa. Khách còn nợ thì chưa ngừng được.
  Widget _activeBlock(WholesaleCustomer c) {
    final owes = c.isActive && c.debt > 0;
    final hint = owes
        ? 'Khách còn nợ ${money(c.debt)}, thu hết nợ rồi mới ngừng được.'
        : c.isActive
        ? 'Khách ngừng thì không còn chọn được khi bán. Sổ nợ và đơn cũ vẫn giữ.'
        : 'Khách đang ngừng nên không chọn được khi bán.';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppButton(
          label: c.isActive ? 'Ngừng khách này' : 'Mở lại khách này',
          variant: c.isActive ? ButtonVariant.danger : ButtonVariant.secondary,
          expand: true,
          loading: _toggling,
          onPressed: owes ? null : () => _setActive(c, !c.isActive),
        ),
        FieldHint(_activeError ?? hint, error: _activeError != null),
      ],
    );
  }

  Future<void> submit() async {
    if (widget.saving.value || _toggling) return;
    final name = _name.text.trim();
    if (name.isEmpty) {
      setState(() {
        _nameError = 'Nhập tên khách';
        _formError = null;
      });
      return;
    }
    widget.saving.value = true;
    setState(() {
      _nameError = _phoneError = _noteError = _formError = null;
    });
    final actions = ref.read(customerActionsProvider);
    try {
      final edit = widget.edit;
      final pending = widget.pending;
      final saved = pending != null
          ? await actions.updatePendingCustomer(
              pending,
              name: name,
              phone: _phone.text,
              note: _note.text,
            )
          : edit == null
          ? await actions.createCustomer(
              name: name,
              phone: _phone.text,
              note: _note.text,
              idempotencyKey: _idempotencyKey ??= ApiClient.newIdempotencyKey(),
            )
          : await actions.updateCustomer(
              edit.id,
              name: name,
              phone: _phone.text,
              note: _note.text,
            );
      if (!mounted) return;
      Navigator.of(context).pop(saved);
    } on ApiException catch (e) {
      if (!mounted) return;
      widget.saving.value = false;
      setState(() {
        if (e.code == 'CUSTOMER_PHONE_TAKEN') {
          _phoneError = e.message;
        } else if (e.errors.isNotEmpty) {
          _nameError = e.fieldError('name');
          _phoneError = e.fieldError('phone');
          _noteError = e.fieldError('note');
          if (_nameError == null && _phoneError == null && _noteError == null) {
            _formError = e.message;
          }
        } else {
          _formError = e.message;
        }
      });
    } catch (e) {
      if (!mounted) return;
      widget.saving.value = false;
      setState(() => _formError = errorText(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);

    final nameField = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FieldLabel('Tên khách'),
        AppTextField(
          controller: _name,
          height: 48,
          hint: 'Ví dụ: Quán bún Cô Ba',
          error: _nameError != null,
          textInputAction: TextInputAction.next,
          onChanged: (_) {
            if (_nameError != null || _formError != null) {
              setState(() => _nameError = _formError = null);
            }
          },
        ),
        if (_nameError != null) FieldHint(_nameError!, error: true),
      ],
    );
    final phoneField = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FieldLabel('Điện thoại'),
        AppTextField(
          controller: _phone,
          height: 48,
          hint: 'Ví dụ: 0907 555 318',
          keyboardType: TextInputType.phone,
          inputFormatters: [_PhoneFormatter()],
          error: _phoneError != null,
          textInputAction: TextInputAction.next,
          onChanged: (_) {
            if (_phoneError != null || _formError != null) {
              setState(() => _phoneError = _formError = null);
            }
          },
        ),
        if (_phoneError != null) FieldHint(_phoneError!, error: true),
      ],
    );
    final noteField = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FieldLabel('Ghi chú'),
        AppTextField(
          controller: _note,
          height: 48,
          hint: 'Địa chỉ, người nhận hàng',
          error: _noteError != null,
          textInputAction: TextInputAction.done,
          onChanged: (_) {
            if (_noteError != null || _formError != null) {
              setState(() => _noteError = _formError = null);
            }
          },
          onSubmitted: (_) => submit(),
        ),
        if (_noteError != null) FieldHint(_noteError!, error: true),
        if (_formError != null) FieldHint(_formError!, error: true),
      ],
    );
    final callout = Callout(
      widget.pending != null
          ? 'Khách này thêm lúc mất mạng, chưa gửi lên máy chủ. Sửa xong app gửi bản mới; các đơn, lần thu đang chờ vẫn theo khách này.'
          : widget.edit == null
          ? 'Khách mới bắt đầu với nợ bằng 0. Khách đã có giao dịch thì chỉ ngừng, không xóa.'
          : 'Sửa tên, điện thoại hoặc ghi chú. Nợ và sổ nợ của khách giữ nguyên.',
    );
    final edit = widget.edit;
    final activeBlock = [
      if (edit != null) ...[const SizedBox(height: 14), _activeBlock(edit)],
    ];

    if (tablet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SizedBox(height: 1.5),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: nameField),
              const SizedBox(width: 14),
              Expanded(child: phoneField),
            ],
          ),
          const SizedBox(height: 13.5),
          noteField,
          const SizedBox(height: 14),
          callout,
          ...activeBlock,
        ],
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        nameField,
        const SizedBox(height: 11.5),
        phoneField,
        const SizedBox(height: 11.5),
        noteField,
        const SizedBox(height: 12),
        callout,
        ...activeBlock,
      ],
    );
  }
}

/// Gõ số điện thoại thành nhóm 4-3-3: "0907 555 318".
class _PhoneFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    var digits = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.length > 11) digits = digits.substring(0, 11);
    final b = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i == 4 || i == 7) b.write(' ');
      b.write(digits[i]);
    }
    final text = b.toString();
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}
