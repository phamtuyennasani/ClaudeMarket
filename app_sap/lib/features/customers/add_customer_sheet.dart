import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/riverpod.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/customer_avatar.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'customers_api.dart';
import 'customers_data.dart';
import 'widgets/customer_widgets.dart';

/// Ảnh khách chọn trên máy tối đa 5 MB, như máy chủ nhận (`POST /customers/{id}/image`).
const kCustomerPhotoMaxBytes = 5 * 1024 * 1024;

typedef PickPhoto = Future<XFile?> Function(ImageSource source);

/// Chụp hoặc chọn một ảnh khách, thu nhỏ còn cạnh dài 1600 điểm ảnh ngay trên máy.
/// Bài thử thay bằng ảnh giả ([CustomerPhotoPicker.debugSet]).
final customerPhotoPickerProvider =
    NotifierProvider<CustomerPhotoPicker, PickPhoto>(CustomerPhotoPicker.new);

class CustomerPhotoPicker extends Notifier<PickPhoto> {
  @override
  PickPhoto build() =>
      (source) => ImagePicker().pickImage(
        source: source,
        maxWidth: 1600,
        maxHeight: 1600,
        imageQuality: 85,
      );

  @visibleForTesting
  void debugSet(PickPhoto pick) => state = pick;
}

/// E05 Thêm khách sỉ: ngăn trượt dưới (điện thoại) hoặc hộp giữa 600 (tablet).
/// Gửi `POST /customers`; truyền [edit] để sửa tên, điện thoại, ghi chú (`PATCH /customers/{id}`).
///
/// Ô "Nợ ban đầu" (chỉ khi thêm khách): số khách đã nợ trước khi dùng app, bỏ trống là 0. Sửa
/// khách đã lên máy chủ thì không có ô này: nợ ban đầu sửa ở CRM khi khách chưa có giao dịch.
/// Hộp sửa còn có nút ngừng khách, hoặc mở lại khách đã ngừng (`is_active`).
///
/// Ô "Ảnh khách" (không bắt buộc): chụp hoặc chọn một ảnh, lưu khách xong thì app gửi ảnh
/// (`POST /customers/{id}/image`), bấm "Bỏ ảnh" thì gửi `DELETE`. Ảnh cần mạng nên mất mạng
/// thì chưa chọn được; khách đã lưu mà ảnh chưa gửi được thì hộp vẫn mở để thử lại hoặc bỏ ảnh.
///
/// Mất mạng thì khách mới được ghi trên máy với mã tạm ([WholesaleCustomer.isLocal]), có mạng
/// app tự gửi. [pending] là giao dịch thêm khách còn trên máy mà chưa tới máy chủ: hộp mở sẵn
/// tên, điện thoại, ghi chú, nợ ban đầu của khách đó để sửa trước khi gửi (màn Chờ gửi).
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
  late final _opening = TextEditingController(
    text: (_initial?.openingDebt ?? 0) > 0 ? number(_initial!.openingDebt) : '',
  );
  String? _nameError;
  String? _phoneError;
  String? _noteError;
  String? _openingError;

  /// Lỗi không gắn với ô nào (mất mạng...).
  String? _formError;

  /// Mã chống ghi hai lần: tạo khi bấm thêm, giữ tới khi thành công.
  String? _idempotencyKey;

  /// Đang gửi lệnh ngừng hoặc mở lại khách.
  bool _toggling = false;

  /// Máy chủ từ chối ngừng hoặc mở lại (khách còn nợ, mất mạng).
  String? _activeError;

  /// Ảnh vừa chụp hoặc chọn trên máy, chưa gửi.
  XFile? _photo;
  Uint8List? _photoBytes;

  /// Bấm "Bỏ ảnh" khi khách đang có ảnh trên máy chủ.
  bool _dropPhoto = false;

  /// Lỗi chọn ảnh, hoặc khách đã lưu mà ảnh chưa gửi được.
  String? _photoError;

  /// Khách đã thêm ở lần bấm trước mà ảnh chưa gửi được: bấm lại thì sửa khách này và gửi lại ảnh,
  /// không thêm khách thứ hai.
  WholesaleCustomer? _created;

  /// Hộp có ô nợ ban đầu: thêm khách mới, hoặc sửa khách thêm lúc mất mạng chưa gửi.
  bool get _openingShown => widget.edit == null;

  /// Hộp có ô ảnh: thêm khách mới hoặc sửa khách đã lên máy chủ (khách chờ gửi chưa có mã thật).
  bool get _photoAllowed =>
      widget.pending == null && !(widget.edit?.isLocal ?? false);

  /// Ảnh đang có trên máy chủ và vẫn giữ.
  String? get _serverPhoto =>
      _dropPhoto ? null : (_created?.imageUrl ?? widget.edit?.imageUrl);

  bool get _hasPhoto => _photoBytes != null || _serverPhoto != null;

  bool get _photoChanged => _photoBytes != null || _dropPhoto;

  Future<void> _pickPhoto(ImageSource source) async {
    if (widget.saving.value) return;
    final XFile? file;
    try {
      file = await ref.read(customerPhotoPickerProvider)(source);
    } on Exception {
      if (mounted) {
        setState(
          () => _photoError =
              'Không mở được máy ảnh hoặc thư viện ảnh. Kiểm tra quyền của app trong Cài đặt.',
        );
      }
      return;
    }
    if (file == null) return;
    final Uint8List bytes;
    try {
      bytes = await file.readAsBytes();
    } on Exception {
      if (mounted) setState(() => _photoError = 'Không đọc được ảnh đã chọn.');
      return;
    }
    if (!mounted) return;
    if (bytes.length > kCustomerPhotoMaxBytes) {
      setState(() => _photoError = 'Ảnh khách tối đa 5 MB. Chọn ảnh khác.');
      return;
    }
    setState(() {
      _photo = file;
      _photoBytes = bytes;
      _dropPhoto = false;
      _photoError = null;
    });
  }

  void _removePhoto() {
    if (widget.saving.value) return;
    setState(() {
      _photo = null;
      _photoBytes = null;
      _dropPhoto = (_created?.imageUrl ?? widget.edit?.imageUrl) != null;
      _photoError = null;
    });
  }

  /// Gửi ảnh mới hoặc lệnh bỏ ảnh cho khách [saved] vừa lưu. Trả khách kèm ảnh mới,
  /// hoặc `null` khi gửi lỗi (lỗi ghi vào [_photoError]).
  Future<WholesaleCustomer?> _sendPhoto(
    CustomerActions actions,
    WholesaleCustomer saved,
  ) async {
    final bytes = _photoBytes;
    try {
      final name = _photo?.name ?? '';
      return await actions.setCustomerImage(
        saved.id,
        data: bytes == null ? null : Stream.value(bytes),
        length: bytes?.length ?? 0,
        filename: name.isEmpty ? 'anh-khach.jpg' : name,
      );
    } on ApiException catch (e) {
      _photoError =
          'Đã lưu khách, chưa gửi được ảnh: ${e.fieldError('image') ?? e.message} '
          'Bấm lưu lần nữa để gửi lại, hoặc bỏ ảnh.';
    } catch (e) {
      _photoError =
          'Đã lưu khách, chưa gửi được ảnh: ${errorText(e)} '
          'Bấm lưu lần nữa để gửi lại, hoặc bỏ ảnh.';
    }
    return null;
  }

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    _note.dispose();
    _opening.dispose();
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
    final photoChanged = _photoAllowed && _photoChanged;
    if (photoChanged && !ref.read(networkProvider)) {
      setState(
        () => _photoError =
            'Mất mạng nên chưa gửi được ảnh. Bỏ ảnh để lưu khách trước, có mạng thì thêm ảnh sau.',
      );
      return;
    }
    widget.saving.value = true;
    setState(() {
      _nameError = _phoneError = _noteError = _openingError = _formError =
          _photoError = null;
    });
    final actions = ref.read(customerActionsProvider);
    final opening = _openingShown ? parseMoney(_opening.text) : 0;
    try {
      final edit = widget.edit ?? _created;
      final pending = widget.pending;
      var saved = pending != null
          ? await actions.updatePendingCustomer(
              pending,
              name: name,
              phone: _phone.text,
              note: _note.text,
              openingDebt: opening,
            )
          : edit == null
          ? await actions.createCustomer(
              name: name,
              phone: _phone.text,
              note: _note.text,
              openingDebt: opening,
              idempotencyKey: _idempotencyKey ??= ApiClient.newIdempotencyKey(),
            )
          : await actions.updateCustomer(
              edit.id,
              name: name,
              phone: _phone.text,
              note: _note.text,
            );
      // Mất phản hồi lúc thêm nên khách nằm trong hàng chờ (mã tạm): ảnh không gửi được, bỏ ảnh.
      if (photoChanged && !saved.isLocal) {
        final withPhoto = await _sendPhoto(actions, saved);
        if (!mounted) return;
        if (withPhoto == null) {
          widget.saving.value = false;
          setState(() {
            if (widget.edit == null) _created = saved;
          });
          return;
        }
        saved = withPhoto;
      }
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
          _openingError = e.fieldError('opening_debt');
          if (_nameError == null &&
              _phoneError == null &&
              _noteError == null &&
              _openingError == null) {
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

  /// Ô "Ảnh khách": ảnh tròn (hoặc ô máy ảnh khi chưa có) cạnh các nút chụp, chọn, bỏ ảnh.
  Widget _photoBlock({required bool tablet}) {
    final online = ref.watch(networkProvider);
    final has = _hasPhoto;
    final size = tablet ? 72.0 : 64.0;
    final canPick = online;
    final hint =
        _photoError ??
        (!online
            ? 'Mất mạng: có mạng lại mới thêm hoặc đổi ảnh được.'
            : _photoBytes != null
            ? 'Ảnh mới, lưu khách thì app gửi ảnh lên.'
            : _dropPhoto
            ? 'Lưu thay đổi thì bỏ ảnh của khách.'
            : has
            ? 'Ảnh đang dùng của khách.'
            : 'Không bắt buộc. Có ảnh thì dễ nhận mặt khách lúc bán.');
    final initials = _initial?.initials ?? '';
    final avatar = has
        ? CustomerAvatar(
            initials: initials,
            url: _photoBytes == null ? _serverPhoto : null,
            bytes: _photoBytes,
            size: size,
          )
        : Container(
            width: size,
            height: size,
            decoration: BoxDecoration(
              color: AppColors.primaryTint,
              shape: BoxShape.circle,
              border: Border.all(color: AppColors.primaryRing),
            ),
            alignment: Alignment.center,
            child: AppIcon(
              AppIcons.camera,
              size: size * 0.4,
              color: AppColors.primaryText,
            ),
          );
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          label: has ? 'Ảnh khách' : 'Chưa có ảnh khách',
          image: has,
          child: avatar,
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const FieldLabel('Ảnh khách'),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  CompactButton(
                    key: const ValueKey('customer-photo-camera'),
                    label: 'Chụp ảnh',
                    icon: AppIcons.camera,
                    height: 38,
                    onPressed: canPick
                        ? () => _pickPhoto(ImageSource.camera)
                        : null,
                  ),
                  CompactButton(
                    key: const ValueKey('customer-photo-gallery'),
                    label: has ? 'Chọn ảnh khác' : 'Chọn ảnh',
                    height: 38,
                    onPressed: canPick
                        ? () => _pickPhoto(ImageSource.gallery)
                        : null,
                  ),
                  if (has)
                    CompactButton(
                      key: const ValueKey('customer-photo-remove'),
                      label: 'Bỏ ảnh',
                      tone: CompactTone.dangerOutline,
                      height: 38,
                      onPressed: _removePhoto,
                    ),
                ],
              ),
              FieldHint(hint, error: _photoError != null),
            ],
          ),
        ),
      ],
    );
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
    // Khách đã thêm ở lần bấm trước (ảnh chưa gửi được): nợ ban đầu đã lên máy chủ, khóa lại.
    final openingLocked = _created != null;
    final openingField = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FieldLabel('Nợ ban đầu'),
        AppTextField(
          key: const ValueKey('customer-opening-debt'),
          controller: _opening,
          height: 48,
          hint: '0',
          textAlign: TextAlign.right,
          suffix: Text('đ', style: AppText.s(14, c: AppColors.textMuted)),
          keyboardType: TextInputType.number,
          inputFormatters: [
            LengthLimitingTextInputFormatter(15),
            MoneyInputFormatter(),
          ],
          enabled: !openingLocked,
          error: _openingError != null,
          textInputAction: TextInputAction.next,
          onChanged: (_) {
            if (_openingError != null || _formError != null) {
              setState(() => _openingError = _formError = null);
            }
          },
        ),
        FieldHint(
          _openingError ??
              (openingLocked
                  ? 'Đã lưu cùng khách, sửa ở CRM nếu cần.'
                  : 'Số khách đã nợ trước khi dùng app. Bỏ trống là 0.'),
          error: _openingError != null,
        ),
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
          ? 'Nợ của khách bắt đầu từ nợ ban đầu. Khách đã có giao dịch thì chỉ ngừng, không xóa.'
          : 'Sửa tên, điện thoại hoặc ghi chú. Nợ và sổ nợ của khách giữ nguyên.',
    );
    final edit = widget.edit;
    final activeBlock = [
      if (edit != null) ...[const SizedBox(height: 14), _activeBlock(edit)],
    ];
    final photo = [
      if (_photoAllowed) ...[
        _photoBlock(tablet: tablet),
        SizedBox(height: tablet ? 14 : 12),
      ],
    ];

    if (tablet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SizedBox(height: 1.5),
          ...photo,
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: nameField),
              const SizedBox(width: 14),
              Expanded(child: phoneField),
            ],
          ),
          const SizedBox(height: 13.5),
          if (_openingShown)
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(child: openingField),
                const SizedBox(width: 14),
                Expanded(child: noteField),
              ],
            )
          else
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
        ...photo,
        nameField,
        const SizedBox(height: 11.5),
        phoneField,
        const SizedBox(height: 11.5),
        if (_openingShown) ...[openingField, const SizedBox(height: 11.5)],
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
